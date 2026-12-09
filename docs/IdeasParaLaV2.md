# Propuesta de Evolución — Pausas Activas SST (Versión 2.0)

Este documento define las ideas principales, reglas de negocio, requerimientos funcionales y modelo de base de datos en **MySQL** para la **Versión 2.0** del sistema de Pausas Activas SST, incorporando **control multi-empresa por Token (cupo de PCs y corte de servicio)**, **arquitectura de 3 roles (`Root`, `Administrador`, `Empleado`)** y **modo estricto sin salida en la pausa activa**.

---

## 1. Licenciamiento por Token, Empresas y Control de Acceso (3 Roles)

### Idea central de control por Token (`API Key`)
* Cada **Empresa** registrada recibe uno o más **Tokens (`API Keys`)** generados por el rol **Root**.
* Cada token tiene un **límite configurable de computadores (`max_dispositivos`)**: por defecto **`1 token → 10 PCs máximo`**, pero **Root** puede asignar cualquier límite (`5`, `10`, `25`, `100`, etc.) según el plan o necesidad de la empresa.
* El sistema lleva el **conteo exacto** de cuántos computadores están vinculados a cada token (`dispositivos_registrados / max_dispositivos`). Si una empresa alcanza su tope, el servidor rechaza el registro de nuevos equipos hasta que el Administrador libere un cupo o Root amplíe el límite del token.
* **Corte de servicio:** Root puede suspender o revocar en cualquier momento un token (o una empresa completa), cortando de inmediato la sincronización, el registro de equipos y el despacho de alertas/pausas remotas.

### Definición de los 3 Roles

1. **Rol `Root` (Superadministrador global):**
   * Crea, edita y administra las **Empresas** clientes.
   * Genera **Tokens (`API Keys`)** vinculados a cada empresa.
   * Configura y modifica libremente **cuántas computadoras máximas** (`max_dispositivos`) se pueden relacionar a cada token (no necesariamente 10) y supervisa el conteo de dispositivos usados vs. permitidos.
   * Puede **cortar o reactivar el servicio** de cualquier token o empresa con efecto inmediato.
   * Crea y gestiona los usuarios con rol **Administrador** de cada empresa.

2. **Rol `Administrador` (Encargado SST / TI en la Empresa):**
   * Recibe el **Token** entregado por `Root` para vincular y registrar los computadores de su empresa (hasta el cupo máximo autorizado en su token).
   * Puede desvincular/reemplazar computadores dentro de su empresa para liberar cupos de su token.
   * Gestiona de forma completa las **pausas activas** (horarios globales e individuales y disparo forzado), las **notificaciones** y las **alertas críticas** para los computadores de su empresa.
   * Gestiona las cuentas de rol **Empleado / Usuario** pertenecientes a su empresa.

3. **Rol `Empleado / Usuario` (Operador SST en la Empresa):**
   * Opera únicamente dentro de su empresa con alcance operativo.
   * Puede gestionar los **horarios de pausas** y crear/enviar **notificaciones** informativas.
   * **No puede** gestionar tokens, registrar o eliminar computadores, ver parámetros técnicos de red ni enviar alertas críticas.

### Matriz de Permisos por Rol

| Acción / Módulo | Empleado / Usuario | Administrador (Empresa) | Root (Global) |
| --- | :---: | :---: | :---: |
| Gestionar empresas y crear cuentas Administrador | No | No | **Sí** |
| Generar tokens (`API Keys`) y definir cupo máximo de PCs (`max_dispositivos`) | No | No | **Sí** |
| Ver conteo global de dispositivos por token y **cortar/reactivar el servicio** | No | No | **Sí** |
| Registrar/vincular computadores con el token de su empresa (según cupo) | No | **Sí** | **Sí** |
| Ver cupo disponible de su token (`usados / máximo`) y liberar PCs | No | **Sí** | **Sí** |
| Configurar **horarios de pausas** (globales e individuales) | **Sí** | **Sí** | **Sí** |
| Crear y enviar **Notificaciones** | **Sí** | **Sí** | **Sí** |
| Lanzar **Pausas forzadas** y **Alertas críticas** | No | **Sí** | **Sí** |

---

## 2. Pausa Activa Obligatoria en el Aplicativo (Sin Opción de Saltar y en Pantalla Completa)

> **Regla clave de cumplimiento SST:** En el aplicativo de escritorio (`PausasActivas.exe`), **la pausa activa NO se puede saltar** y debe mostrarse en **pantalla completa** para que las personas **no puedan ignorarla**, minimizarla ni seguir trabajando detrás de la ventana.

* **Prohibido saltar la pausa:** se elimina por completo el botón **"Saltar"** y cualquier mecanismo para omitir la pausa activa.
* **Pantalla completa imposible de ignorar (`Full Screen`):**
  * Al dispararse la pausa, la ventana ocupa el **100 % de la pantalla** (incluyendo cubrir la barra de tareas de Windows, sin bordes, sin botón de minimizar y sin botón `X` de cierre).
  * Permanece bloqueada siempre al frente (`TopMost`) y recupera el foco automáticamente si alguna aplicación intenta superponerse, evitando que el trabajador cambie de ventana o continúe usando otros programas mientras corre el tiempo de descanso.
  * Si el equipo cuenta con varios monitores, se oscurecen/cubren las pantallas secundarias para impedir que la persona mueva su trabajo a otro monitor e ignore la pausa.
* **Bloqueo de evasión del usuario:**
  * Se inhabilitan atajos de cierre de ventana como `Alt + F4` y `Esc` mientras el contador esté en marcha.
  * Se deshabilita la opción **"Salir"** del icono en la bandeja del sistema durante la pausa activa para evitar que cierren el aplicativo.
* **Únicas acciones posibles durante la pausa:**
  1. **Posponer (si está permitido):** solo disponible mientras queden posposiciones autorizadas por la empresa (`max_posposiciones > 0`). Si no quedan intentos (o el límite configurado es `0`), tampoco podrá posponer.
  2. **Cumplir con la pausa completa:** realizar los ejercicios en pantalla (con avance de imagen cada minuto) hasta que el contador llegue a **`00:00`**, momento en el que suena la alerta final y aparece el botón **"Terminé"** para liberar el computador.

---

## 3. Requerimientos Funcionales Consolidados (V2)

| ID | Nombre | Descripción funcional |
| --- | --- | --- |
| **RF-01** | **Persistencia Relacional en MySQL** | Migrar el almacenamiento en archivos JSON a una base de datos **MySQL** estructurada alrededor de las 3 entidades principales: **Empresas**, **API Keys (Tokens)** y **Usuarios**, complementadas por **Dispositivos**, **Configuraciones de Pausas** y **Notificaciones/Alertas**. |
| **RF-02** | **Control de Cupos por Token y Corte de Servicio** | Validar en cada registro y *heartbeat* de un computador que el **Token** exista, esté en estado `activo`, pertenezca a una empresa con `servicio_activo = 1` y no supere `max_dispositivos` (ej. 10 PCs por defecto, ajustable por Root). Si Root corta el servicio, los equipos reciben rechazo inmediato (`403 Servicio suspendido`). |
| **RF-03** | **Autenticación y Autorización de 3 Roles** | Soportar sesiones diferenciadas para **Root**, **Administrador** y **Empleado/Usuario**, aislando los datos por `empresa_id` (multi-tenant) para que cada Administrador y Empleado solo vea y opere los recursos de su propia empresa. |
| **RF-04** | **Vinculación y Conteo Automático de PCs** | Al conectar un aplicativo `.exe` con el token de la empresa, registrar automáticamente el equipo (`nombre_equipo`, huella/identificador, IP, estado de *heartbeat*) descontando 1 cupo del token si es un equipo nuevo, o actualizando su estado si ya estaba registrado. |
| **RF-05** | **Panel Web con Sidebar Dinámico por Rol** | Incorporar un menú lateral (`sidebar`) que adapte sus vistas según el rol autenticado:<br>• **Root:** *Empresas*, *Tokens y Cupos*, *Usuarios Administradores*.<br>• **Administrador:** *Horarios de Pausas*, *Panel de Control y Equipos (cupo del token)*, *Notificaciones y Alertas*, *Empleados*.<br>• **Empleado:** *Horarios de Pausas*, *Notificaciones*. |
| **RF-06** | **Configuración Global e Individual de Horarios** | Permitir configurar franjas horarias, días laborables, duración de la pausa y reglas de posposición a nivel global de la empresa ("Guardar y aplicar a todos") o sobrescribir el horario para un computador específico. |
| **RF-07** | **Despacho Individual y Masivo (Pausas, Notificaciones y Alertas)** | Permitir enviar notificaciones (Administrador y Empleado) y lanzar pausas forzadas o alertas críticas (solo Administrador) hacia un computador específico o hacia todos los computadores conectados de la empresa mediante modal con título, descripción e imagen por URL. |
| **RF-08** | **Eliminación de Salto de Pausa** | En el aplicativo `PausasActivas.exe`, eliminar por completo la opción **"Saltar"**, inhabilitar `Alt + F4` / `Esc` y bloquear la opción *"Salir"* de la bandeja durante la pausa, de manera que el trabajador **no pueda omitir la pausa** y solo pueda posponerla (si tiene intentos disponibles) o cumplirla hasta que el contador llegue a `00:00`. |
| **RF-09** | **Pantalla Completa Anti-Ignorar** | Presentar la pausa activa en **pantalla completa real** cubriendo el 100 % del escritorio (incluida la barra de tareas y pantallas secundarias si existen) y manteniéndose forzada en primer plano (`TopMost`) con retención de foco, impidiendo minimizarla, moverla o seguir trabajando en segundo plano para **evitar que las personas la ignoren**. |

---

## 4. Diseño de Base de Datos MySQL (`pausas_activas_sst`)

El esquema completo ejecutable se encuentra en [`database/schema_v2_mysql.sql`](../database/schema_v2_mysql.sql). Se construye sobre las **3 tablas principales** solicitadas (`empresas`, `api_keys`, `usuarios`) más las tablas operativas que permiten llevar el conteo exacto de dispositivos por token y gestionar horarios/mensajes.

### Diagrama Entidad-Relación

```mermaid
erDiagram
    EMPRESAS ||--o{ API_KEYS : "tiene asignados"
    EMPRESAS ||--o{ USUARIOS : "pertenece a (NULL si es root)"
    API_KEYS ||--o{ DISPOSITIVOS : "vincula y cuenta cupos"
    EMPRESAS ||--o{ DISPOSITIVOS : "posee"
    EMPRESAS ||--o{ CONFIGURACIONES_PAUSA : "define horario"
    DISPOSITIVOS |o--o| CONFIGURACIONES_PAUSA : "excepcion opcional"
    EMPRESAS ||--o{ NOTIFICACIONES_ALERTAS : "registra"
    USUARIOS ||--o{ NOTIFICACIONES_ALERTAS : "crea"

    EMPRESAS {
        INT id PK
        VARCHAR nombre
        VARCHAR nit
        TINYINT servicio_activo "1=Activo, 0=Cortado por Root"
    }

    API_KEYS {
        INT id PK
        INT empresa_id FK
        VARCHAR token_key UK
        INT max_dispositivos "Default 10, editable por Root"
        INT dispositivos_registrados "Conteo actual"
        ENUM estado "activo | suspendido | revocado"
    }

    USUARIOS {
        INT id PK
        INT empresa_id FK "NULL para Root"
        VARCHAR username UK
        VARCHAR password_hash
        ENUM rol "root | administrador | empleado"
        TINYINT activo
    }

    DISPOSITIVOS {
        INT id PK
        INT empresa_id FK
        INT api_key_id FK
        VARCHAR nombre_equipo
        VARCHAR huella_dispositivo
        DATETIME ultimo_heartbeat
    }
```

### Resumen de las 3 Tablas Principales

1. **`empresas`**: identifica a cada cliente/organización y posee el interruptor maestro `servicio_activo` para que `Root` pueda habilitar o cortar el servicio completo de la empresa.
2. **`api_keys` (Tokens)**: relaciona cada token con una `empresa_id`, almacena `token_key`, define `max_dispositivos` (por defecto `10`, modificable a cualquier cantidad por `Root`), mantiene `dispositivos_registrados` y tiene su propio `estado` (`activo`, `suspendido`, `revocado`) para cortar o reactivar un token puntual.
3. **`usuarios`**: centraliza el acceso con el campo `rol` (`root`, `administrador`, `empleado`) y vincula a los administradores y empleados con su respectiva `empresa_id` (`NULL` únicamente para cuentas globales `root`).
