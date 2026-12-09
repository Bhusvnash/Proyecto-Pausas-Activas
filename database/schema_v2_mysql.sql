-- ============================================================================
-- PAUSAS ACTIVAS SST — Esquema de Base de Datos MySQL (Versión 2.0)
-- Motor: MySQL 8.0+ / InnoDB / utf8mb4
--
-- Tablas principales del modelo:
--   1. empresas   -> Organizaciones clientes y estado del servicio (corte por Root)
--   2. api_keys   -> Tokens asignados por empresa con límite de PCs (ej. 10 por defecto)
--   3. usuarios   -> Roles: 'root', 'administrador' y 'empleado'
--
-- Tablas operativas vinculadas:
--   4. dispositivos           -> PCs registrados con un token (lleva el conteo real)
--   5. configuraciones_pausa  -> Horarios, lapsos, saltos permitidos y pantalla completa
--   6. notificaciones_alertas -> Notificaciones y alertas enviadas por empresa
--   8. eventos_pausa          -> Resultado de cada pausa por PC (base de estadísticas)
-- ============================================================================

CREATE DATABASE IF NOT EXISTS pausas_activas_sst
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE pausas_activas_sst;

-- ----------------------------------------------------------------------------
-- 1. TABLA PRINCIPAL: empresas
-- Representa cada empresa registrada por el rol Root.
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS empresas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(150) NOT NULL,
    nit VARCHAR(40) NULL UNIQUE,
    contacto_nombre VARCHAR(120) NULL,
    contacto_email VARCHAR(150) NULL,
    servicio_activo TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1 = Servicio activo, 0 = Servicio cortado por Root',
    motivo_suspension VARCHAR(255) NULL,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. TABLA PRINCIPAL: api_keys (Tokens por empresa)
-- Cada token se asigna a una empresa y define cuántos PCs máximos permite
-- (por defecto 10, pero Root puede asignar cualquier cantidad y cortar servicio).
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS api_keys (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    empresa_id INT UNSIGNED NOT NULL,
    token_key VARCHAR(96) NOT NULL UNIQUE COMMENT 'Llave/token entregada por Root al Administrador',
    etiqueta VARCHAR(100) NOT NULL DEFAULT 'Token principal',
    max_dispositivos INT UNSIGNED NOT NULL DEFAULT 10 COMMENT 'Cupo máximo de PCs permitidos para este token',
    dispositivos_registrados INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Conteo actual de PCs vinculados al token',
    estado ENUM('activo', 'suspendido', 'revocado') NOT NULL DEFAULT 'activo' COMMENT 'Permite a Root cortar el servicio del token',
    expira_en DATETIME NULL,
    ultimo_uso_en DATETIME NULL,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_api_keys_empresa_estado (empresa_id, estado),
    CONSTRAINT fk_api_keys_empresa
        FOREIGN KEY (empresa_id) REFERENCES empresas(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT chk_api_keys_max_dispositivos
        CHECK (max_dispositivos >= 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. TABLA PRINCIPAL: usuarios
-- Maneja los 3 roles del sistema:
--   - 'root'          : empresa_id NULL, gestiona empresas, cupos de tokens y corte de servicio
--   - 'administrador' : pertenece a una empresa, vincula PCs con su token, gestiona pausas/notificaciones/alertas
--   - 'empleado'      : pertenece a una empresa, gestiona únicamente horarios y notificaciones
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS usuarios (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    empresa_id INT UNSIGNED NULL COMMENT 'NULL para usuarios globales con rol root',
    nombre_completo VARCHAR(140) NOT NULL,
    username VARCHAR(60) NOT NULL UNIQUE,
    email VARCHAR(150) NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    rol ENUM('root', 'administrador', 'empleado') NOT NULL DEFAULT 'empleado',
    activo TINYINT(1) NOT NULL DEFAULT 1,
    ultimo_login_en DATETIME NULL,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_usuarios_empresa_rol (empresa_id, rol),
    CONSTRAINT fk_usuarios_empresa
        FOREIGN KEY (empresa_id) REFERENCES empresas(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. TABLA OPERATIVA: dispositivos
-- Registra cada computador vinculado mediante un api_key (token) y respalda
-- el conteo exacto de dispositivos contra max_dispositivos.
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS dispositivos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    empresa_id INT UNSIGNED NOT NULL,
    api_key_id INT UNSIGNED NOT NULL,
    nombre_equipo VARCHAR(120) NOT NULL,
    huella_dispositivo VARCHAR(128) NOT NULL COMMENT 'Identificador único del equipo (ej. hostname/MAC/GUID)',
    ip_local VARCHAR(45) NULL,
    puerto SMALLINT UNSIGNED NOT NULL DEFAULT 5055,
    version_config_reportada INT UNSIGNED NOT NULL DEFAULT 0,
    sesion_desbloqueada TINYINT(1) NOT NULL DEFAULT 1,
    comando_pendiente VARCHAR(40) NULL COMMENT 'Cola remota: lanzar_alerta, sincronizar, etc.',
    ultimo_heartbeat_en DATETIME NULL,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    registrado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_dispositivo_token_huella (api_key_id, huella_dispositivo),
    KEY idx_dispositivos_heartbeat (empresa_id, ultimo_heartbeat_en),
    CONSTRAINT fk_dispositivos_empresa
        FOREIGN KEY (empresa_id) REFERENCES empresas(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT fk_dispositivos_api_key
        FOREIGN KEY (api_key_id) REFERENCES api_keys(id)
        ON DELETE RESTRICT
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. TABLA OPERATIVA: configuraciones_pausa
-- Configuración global por empresa (dispositivo_id IS NULL) o individual por PC,
-- incluyendo límite de saltos por día y bloqueo en pantalla completa.
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS configuraciones_pausa (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    empresa_id INT UNSIGNED NOT NULL,
    dispositivo_id INT UNSIGNED NULL COMMENT 'NULL = horario global de la empresa; con valor = excepción por PC',
    version INT UNSIGNED NOT NULL DEFAULT 1,
    horas_pausa JSON NOT NULL COMMENT 'Ej: ["08:00", "10:00", "12:00", "14:00", "16:00"]',
    dias_laborables JSON NOT NULL COMMENT 'Ej: ["Monday", "Tuesday", "Wednesday", "Thursday", "Friday"]',
    duracion_segundos INT UNSIGNED NOT NULL DEFAULT 300,
    posponer_minutos INT UNSIGNED NOT NULL DEFAULT 10,
    max_posposiciones TINYINT UNSIGNED NOT NULL DEFAULT 2,
    max_saltos_dia TINYINT UNSIGNED NOT NULL DEFAULT 1 COMMENT 'Máximo de saltos permitidos por día (0 = no se puede saltar)',
    bloqueo_pantalla_completa TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1 = Pantalla completa obligatoria sin cierre del sistema; botón Saltar sujeto a max_saltos_dia',
    actualizado_por_usuario_id INT UNSIGNED NULL,
    actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_config_empresa
        FOREIGN KEY (empresa_id) REFERENCES empresas(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT fk_config_dispositivo
        FOREIGN KEY (dispositivo_id) REFERENCES dispositivos(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT fk_config_usuario
        FOREIGN KEY (actualizado_por_usuario_id) REFERENCES usuarios(id)
        ON DELETE SET NULL
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. TABLA OPERATIVA: notificaciones_alertas
-- Catálogo, programación e historial de notificaciones (Admin/Empleado)
-- y alarmas urgentes a pantalla completa (exclusivas de Admin).
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS notificaciones_alertas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    empresa_id INT UNSIGNED NOT NULL,
    creado_por_usuario_id INT UNSIGNED NULL,
    tipo ENUM('notificacion', 'alarma') NOT NULL DEFAULT 'notificacion',
    prioridad ENUM('normal', 'alta', 'critica') NOT NULL DEFAULT 'normal',
    titulo VARCHAR(140) NOT NULL,
    texto_mensaje TEXT NOT NULL,
    alineacion_texto ENUM('izquierda', 'centro') NOT NULL DEFAULT 'izquierda',
    imagen_origen ENUM('ninguna', 'archivo_subido', 'url_externa') NOT NULL DEFAULT 'ninguna',
    imagen_url VARCHAR(500) NULL,
    imagen_alt VARCHAR(180) NULL,
    programacion_modo ENUM('inmediato', 'una_vez', 'diario') NOT NULL DEFAULT 'inmediato',
    fecha_hora_unica DATETIME NULL,
    hora_diaria TIME NULL,
    dias_semana JSON NULL COMMENT 'Días activos si programacion_modo = diario',
    alcance_destinatarios ENUM('todos', 'seleccionados') NOT NULL DEFAULT 'todos',
    payload_json JSON NOT NULL COMMENT 'Contrato JSON completo de presentación / alarma',
    activo TINYINT(1) NOT NULL DEFAULT 1,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_notif_empresa_programacion (empresa_id, activo, programacion_modo),
    CONSTRAINT fk_notif_empresa
        FOREIGN KEY (empresa_id) REFERENCES empresas(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT fk_notif_usuario
        FOREIGN KEY (creado_por_usuario_id) REFERENCES usuarios(id)
        ON DELETE SET NULL
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 7. TABLA OPERATIVA: entregas_notificaciones_alarmas
-- Controla a qué computadores va dirigida cada notificación/alarma y registra
-- cuándo fue recibida y cuándo el usuario pulsó "Entendido" en una alarma.
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS entregas_notificaciones_alarmas (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    mensaje_id INT UNSIGNED NOT NULL,
    dispositivo_id INT UNSIGNED NOT NULL,
    estado_entrega ENUM('pendiente', 'entregado', 'confirmado') NOT NULL DEFAULT 'pendiente',
    entregado_en DATETIME NULL,
    confirmado_en DATETIME NULL COMMENT 'Fecha/hora en que pulsó Entendido (alarmas)',
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_entregas_dispositivo_estado (dispositivo_id, estado_entrega),
    CONSTRAINT fk_entrega_mensaje
        FOREIGN KEY (mensaje_id) REFERENCES notificaciones_alertas(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT fk_entrega_dispositivo
        FOREIGN KEY (dispositivo_id) REFERENCES dispositivos(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 8. TABLA OPERATIVA: eventos_pausa
-- Una fila por cada pausa (programada o forzada) con su resultado final,
-- reportada por PausasActivas.exe. Es la base del dashboard de estadísticas.
-- dispositivo_id queda en NULL si el PC se desvincula (liberar cupo borra la
-- fila de dispositivos); nombre_equipo conserva el historial legible.
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS eventos_pausa (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    empresa_id INT UNSIGNED NOT NULL,
    dispositivo_id INT UNSIGNED NULL COMMENT 'NULL si el PC fue desvinculado después del evento',
    nombre_equipo VARCHAR(120) NOT NULL COMMENT 'Copia del nombre del PC al momento del evento',
    evento_uuid CHAR(36) NOT NULL UNIQUE COMMENT 'Generado por el .exe; evita duplicados al reenviar eventos guardados sin conexión',
    origen ENUM('programada', 'forzada') NOT NULL,
    resultado ENUM('cumplida', 'saltada', 'perdida') NOT NULL COMMENT 'perdida = no se mostró o no se completó (sesión bloqueada, equipo suspendido o app cerrada)',
    hora_programada DATETIME NOT NULL COMMENT 'Hora en que debía iniciar la pausa (hora del PC); en forzadas, hora en que se recibió el comando',
    mostrada_en DATETIME NULL COMMENT 'Primera vez que se mostró la ventana de pausa',
    finalizada_en DATETIME NULL COMMENT 'Momento en que pulsó Terminé o Saltar',
    posposiciones_usadas TINYINT UNSIGNED NOT NULL DEFAULT 0,
    saltos_restantes_dia TINYINT UNSIGNED NULL COMMENT 'Saltos que le quedaban en el día al cerrar la pausa',
    duracion_configurada_segundos INT UNSIGNED NOT NULL,
    version_config INT UNSIGNED NOT NULL COMMENT 'Versión de configuración con la que se ejecutó la pausa',
    sin_conexion TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = se ejecutó con la configuración guardada en caché (sin acceso a la API)',
    recibido_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Momento en que la API recibió el evento',
    KEY idx_eventos_empresa_fecha (empresa_id, hora_programada),
    KEY idx_eventos_dispositivo_fecha (dispositivo_id, hora_programada),
    CONSTRAINT fk_eventos_empresa
        FOREIGN KEY (empresa_id) REFERENCES empresas(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT fk_eventos_dispositivo
        FOREIGN KEY (dispositivo_id) REFERENCES dispositivos(id)
        ON DELETE SET NULL
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- TRIGGERS DE CONTROL DE CUPO Y ESTADO DE SERVICIO POR TOKEN
-- Garantizan a nivel de motor MySQL que:
--   1. No se puedan vincular PCs si Root cortó el servicio de la empresa o del token.
--   2. No se supere max_dispositivos del token (ej. 1 token -> máx. 10 PCs).
--   3. api_keys.dispositivos_registrados lleve siempre el conteo exacto.
-- ============================================================================
DROP TRIGGER IF EXISTS trg_usuarios_validar_rol_insert;
DROP TRIGGER IF EXISTS trg_usuarios_validar_rol_update;
DROP TRIGGER IF EXISTS trg_dispositivos_validar_cupo_insert;
DROP TRIGGER IF EXISTS trg_dispositivos_sumar_conteo;
DROP TRIGGER IF EXISTS trg_dispositivos_restar_conteo;

DELIMITER $$

CREATE TRIGGER trg_usuarios_validar_rol_insert
BEFORE INSERT ON usuarios
FOR EACH ROW
BEGIN
    IF NEW.rol = 'root' AND NEW.empresa_id IS NOT NULL THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Un usuario con rol root no debe tener empresa_id asignada.';
    END IF;

    IF NEW.rol IN ('administrador', 'empleado') AND NEW.empresa_id IS NULL THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Los roles administrador y empleado requieren una empresa_id.';
    END IF;
END$$

CREATE TRIGGER trg_usuarios_validar_rol_update
BEFORE UPDATE ON usuarios
FOR EACH ROW
BEGIN
    IF NEW.rol = 'root' AND NEW.empresa_id IS NOT NULL THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Un usuario con rol root no debe tener empresa_id asignada.';
    END IF;

    IF NEW.rol IN ('administrador', 'empleado') AND NEW.empresa_id IS NULL THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Los roles administrador y empleado requieren una empresa_id.';
    END IF;
END$$

CREATE TRIGGER trg_dispositivos_validar_cupo_insert
BEFORE INSERT ON dispositivos
FOR EACH ROW
BEGIN
    DECLARE v_empresa_id INT UNSIGNED;
    DECLARE v_servicio_activo TINYINT(1);
    DECLARE v_estado_token VARCHAR(20);
    DECLARE v_expira_en DATETIME;
    DECLARE v_max_disp INT UNSIGNED;
    DECLARE v_actuales INT UNSIGNED;

    SELECT
        ak.empresa_id,
        e.servicio_activo,
        ak.estado,
        ak.expira_en,
        ak.max_dispositivos,
        ak.dispositivos_registrados
    INTO
        v_empresa_id,
        v_servicio_activo,
        v_estado_token,
        v_expira_en,
        v_max_disp,
        v_actuales
    FROM api_keys ak
    INNER JOIN empresas e ON e.id = ak.empresa_id
    WHERE ak.id = NEW.api_key_id
    FOR UPDATE;

    IF v_empresa_id IS NULL OR v_empresa_id <> NEW.empresa_id THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'El token no pertenece a la empresa indicada.';
    END IF;

    IF v_servicio_activo = 0 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Servicio suspendido para esta empresa por el administrador Root.';
    END IF;

    IF v_estado_token <> 'activo' THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'El token no se encuentra activo (servicio cortado o revocado).';
    END IF;

    IF v_expira_en IS NOT NULL AND v_expira_en < NOW() THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'El token ha expirado.';
    END IF;

    IF v_actuales >= v_max_disp THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Límite de computadores alcanzado para este token.';
    END IF;
END$$

CREATE TRIGGER trg_dispositivos_sumar_conteo
AFTER INSERT ON dispositivos
FOR EACH ROW
BEGIN
    UPDATE api_keys
    SET dispositivos_registrados = dispositivos_registrados + 1,
        ultimo_uso_en = NOW()
    WHERE id = NEW.api_key_id;
END$$

CREATE TRIGGER trg_dispositivos_restar_conteo
AFTER DELETE ON dispositivos
FOR EACH ROW
BEGIN
    UPDATE api_keys
    SET dispositivos_registrados = IF(dispositivos_registrados > 0, dispositivos_registrados - 1, 0)
    WHERE id = OLD.api_key_id;
END$$

DELIMITER ;

-- ============================================================================
-- VISTA DE RESUMEN DE CUPOS POR TOKEN Y EMPRESA (para panel Root y Admin)
-- ============================================================================
CREATE OR REPLACE VIEW vw_resumen_tokens_empresas AS
SELECT
    ak.id AS api_key_id,
    e.id AS empresa_id,
    e.nombre AS empresa_nombre,
    e.servicio_activo AS empresa_activa,
    ak.etiqueta,
    ak.token_key,
    ak.estado AS estado_token,
    ak.dispositivos_registrados,
    ak.max_dispositivos,
    (CAST(ak.max_dispositivos AS SIGNED) - CAST(ak.dispositivos_registrados AS SIGNED)) AS cupos_disponibles,
    (e.servicio_activo = 1 AND ak.estado = 'activo' AND (ak.expira_en IS NULL OR ak.expira_en >= NOW())) AS token_operativo
FROM api_keys ak
INNER JOIN empresas e ON e.id = ak.empresa_id;

-- ============================================================================
-- DATOS SEMILLA INICIALES (Demostración de los 3 roles y token de 10 PCs)
-- Contraseñas hash bcrypt de ejemplo (reemplazar en producción con password_hash PHP)
-- ============================================================================
INSERT INTO empresas (id, nombre, nit, contacto_nombre, contacto_email, servicio_activo)
VALUES (1, 'Empresa Demo SST', '900123456-7', 'Encargado SST', 'sst@empresademo.local', 1)
ON DUPLICATE KEY UPDATE nombre = VALUES(nombre);

INSERT INTO api_keys (id, empresa_id, token_key, etiqueta, max_dispositivos, estado)
VALUES (1, 1, 'tok_demo_sst_10pcs_2026_9f8e7d6c5b4a', 'Licencia Inicial 10 PCs', 10, 'activo')
ON DUPLICATE KEY UPDATE max_dispositivos = VALUES(max_dispositivos);

INSERT INTO usuarios (empresa_id, nombre_completo, username, email, password_hash, rol, activo)
VALUES
    (NULL, 'Superusuario Root', 'root_sistema', 'root@pausas-sst.local', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'root', 1),
    (1, 'Administrador Empresa Demo', 'admin_demo', 'admin@empresademo.local', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'administrador', 1),
    (1, 'Empleado Operador SST', 'empleado_demo', 'empleado@empresademo.local', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'empleado', 1)
ON DUPLICATE KEY UPDATE nombre_completo = VALUES(nombre_completo);

INSERT INTO configuraciones_pausa (
    id, empresa_id, dispositivo_id, version, horas_pausa, dias_laborables,
    duracion_segundos, posponer_minutos, max_posposiciones, max_saltos_dia, bloqueo_pantalla_completa
)
VALUES (
    1,
    1,
    NULL,
    1,
    JSON_ARRAY('08:00', '10:00', '12:00', '14:00', '16:00'),
    JSON_ARRAY('Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'),
    300,
    10,
    2,
    1,
    1
)
ON DUPLICATE KEY UPDATE
    max_saltos_dia = VALUES(max_saltos_dia),
    bloqueo_pantalla_completa = VALUES(bloqueo_pantalla_completa);
