# Propuesta de Evolución — Pausas Activas SST (Versión 2.0)

Este documento define las ideas principales, reglas de negocio, arquitectura web (**Frontend en React + Backend PHP como API REST**), requerimientos funcionales y modelo de base de datos en **MySQL** para la **Versión 2.0** del sistema de Pausas Activas SST, incorporando **control multi-empresa por Token (cupo de PCs y corte de servicio)**, **arquitectura de 3 roles (`Root`, `Administrador`, `Empleado`)** y **pausa activa a pantalla completa con límite configurable de saltos**.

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

## 2. Pausa Activa en Pantalla Completa con Saltos Configurables

> **Regla clave de cumplimiento SST:** En el aplicativo de escritorio (`PausasActivas.exe`), **la pausa activa sí se puede saltar**, pero únicamente hasta la **cantidad definida en la configuración (`max_saltos_dia`)** por los roles **Empleado / Usuario** o **Administrador**, y debe mostrarse en **pantalla completa** para que las personas **no puedan ignorarla**, minimizarla ni seguir trabajando detrás de la ventana.

* **Botón "Saltar" controlado por configuración:**
  * A diferencia de la v1 (donde **"Saltar"** no tenía límite de cantidad y solo **Posponer** estaba limitado), en la v2 **se mantiene el botón "Saltar"** sujeto al límite configurado en `max_saltos_dia` (`0` = no se puede saltar; `N > 0` = hasta `N` saltos por día).
  * La cantidad permitida de saltos la definen los roles **Empleado / Usuario** y **Administrador** desde la configuración de pausas (global o por computador).
  * Si el límite configurado es `0` o el trabajador ya consumió todos sus saltos del día, el botón **"Saltar"** queda deshabilitado/bloqueado y solo podrá posponer (si le quedan intentos) o completar la pausa.
* **Pantalla completa imposible de ignorar (`Full Screen`):**
  * Al dispararse la pausa, la ventana ocupa el **100 % de la pantalla** (incluyendo cubrir la barra de tareas de Windows, sin bordes, sin botón de minimizar y sin botón `X` de cierre).
  * Permanece bloqueada siempre al frente (`TopMost`) y recupera el foco automáticamente si alguna aplicación intenta superponerse, evitando que el trabajador cambie de ventana o continúe usando otros programas mientras corre el tiempo de descanso.
  * Si el equipo cuenta con varios monitores, se oscurecen/cubren las pantallas secundarias para impedir que la persona mueva su trabajo a otro monitor e ignore la pausa.
* **Bloqueo de evasión del usuario:**
  * Se inhabilitan atajos de cierre de ventana como `Alt + F4` y `Esc` mientras el contador esté en marcha, evitando que el usuario evada el límite de saltos configurado (solo puede saltar mediante el botón **"Saltar"** si aún tiene saltos disponibles).
  * Se deshabilita la opción **"Salir"** del icono en la bandeja del sistema durante la pausa activa para evitar que cierren el aplicativo.
* **Acciones posibles durante la pausa:**
  1. **Posponer (si está permitido):** disponible mientras queden posposiciones autorizadas por la empresa (`max_posposiciones > 0`). Si no quedan intentos (o el límite configurado es `0`), no podrá posponer.
  2. **Saltar (según configuración):** disponible mientras queden saltos disponibles del día (`max_saltos_dia > 0` y no se haya alcanzado el tope). Omite la pausa actual hasta la siguiente hora programada y descuenta 1 salto disponible.
  3. **Cumplir con la pausa completa:** realizar los ejercicios en pantalla (con avance de imagen cada minuto) hasta que el contador llegue a **`00:00`**, momento en el que suena la alerta final y aparece el botón **"Terminé"** para liberar el computador.

---

## 3. Arquitectura Web Desacoplada: Separación entre React (JS) y PHP (API)

En la Versión 2.0 el apartado web deja de renderizar vistas HTML desde PHP y divide estrictamente las responsabilidades entre el **Frontend en React (JavaScript)** y el **Backend en PHP**:

```mermaid
flowchart LR
    React["Frontend React + JS\n(Lógica UI, armado JSON y peticiones)"] <-->|"HTTP JSON (Bearer Token)"| PHP["Backend API PHP 8.x\n(Comprobaciones, seguridad y comunicaciones)"]
    PHP <-->|"PDO / SQL"| MySQL[("MySQL\npausas_activas_sst")]
    App["Aplicativo Escritorio\n(PausasActivas.exe)"] <-->|"Heartbeat / Pull JSON (X-Api-Key)"| PHP
```

### 3.1 Responsabilidades del Frontend (React + JavaScript)
React concentra **toda la lógica de interacción, preparación de datos y gestión de peticiones**:
* **Procesamiento de lógica en cliente (JS):**
  * Control de estado de formularios, validaciones previas (campos requeridos, formato de horarios, tamaño/URL de imágenes) y **vista previa en vivo** de cómo se verá la notificación o la alarma con la imagen y el texto escritos por el administrador antes de enviarla.
  * Selección, filtrado y agrupación de computadores destino (1 equipo, varios seleccionados o todos los conectados de la empresa) y cálculo visual del cupo del token (`registrados / máximo`).
  * Enrutamiento protegido por rol (`Root`, `Administrador`, `Empleado`) mostrando u ocultando vistas y acciones en el `sidebar`.
* **Gestión de peticiones HTTP (`apiClient.js`):**
  * Arma los objetos JSON estandarizados (horarios, notificaciones, alarmas), adjunta automáticamente el token de sesión en cabeceras (`Authorization: Bearer <token>`), envía peticiones asíncronas (`GET`, `POST`, `PUT`, `DELETE`) hacia PHP y procesa los códigos de respuesta (`200`, `401`, `403`, `422`) para actualizar la interfaz sin recargar la página.

### 3.2 Responsabilidades del Backend (PHP como API de Comunicaciones y Comprobaciones)
PHP actúa **únicamente como capa de comprobación, seguridad, persistencia y puente de comunicación** (sin generar HTML):
* **Comprobaciones obligatorias en cada petición:**
  1. **Autenticación y Rol:** verifica que el token de sesión de React sea válido y que el rol tenga permiso para la acción solicitada (ej. solo `Administrador` o `Root` pueden disparar una **Alarma**; `Root` gestiona cupos y corte de servicio).
  2. **Estado del Servicio y Token (`API Key`):** comprueba en MySQL que la empresa tenga `servicio_activo = 1`, que el token esté `activo` (no suspendido ni expirado) y que el conteo de equipos no exceda `max_dispositivos`.
  3. **Aislamiento Multi-Empresa y Sanitización:** garantiza que un administrador solo consulte o envíe mensajes a dispositivos de su propio `empresa_id`, validando tipos y rangos del JSON recibido.
* **Comunicaciones con los computadores (`PausasActivas.exe`):**
  * Registra la notificación o alarma en MySQL, la encola para los dispositivos destino seleccionados y la entrega a cada computador cuando realiza su *heartbeat* periódico (o mediante aviso directo en red local), registrando qué equipos ya recibieron/confirmaron el mensaje.

### 3.3 Flujo de Comunicación (React ↔ PHP ↔ Aplicativo `.exe`)

```mermaid
sequenceDiagram
    participant Admin as Administrador (React + JS)
    participant PHP as API PHP (Comprobaciones)
    participant DB as MySQL
    participant PC as PausasActivas.exe

    Admin->>Admin: Redacta texto, adjunta imagen, previsualiza y arma JSON
    Admin->>PHP: POST /api/mensajes (Bearer Token + JSON Notificación/Alarma)
    PHP->>DB: Comprueba rol Admin, empresa activa y dispositivos destino
    DB-->>PHP: Validación OK
    PHP->>DB: Guarda mensaje y encola envío para PCs seleccionados
    PHP-->>Admin: 201 Created {"ok": true, "destinatarios": 8}
    PC->>PHP: POST /api/heartbeat (X-Api-Key)
    PHP->>DB: Verifica token activo y consulta cola pendiente del PC
    PHP-->>PC: 200 OK (entrega JSON de Notificación o Alarma con imagen y texto)
    PC->>PC: Muestra en pantalla la Notificación o dispara la Alarma
```

---

## 4. Notificaciones y Alarmas Personalizables (con Imagen, Texto Libre y Programación)

### Decisiones cerradas de diseño
1. **Permisos por rol:**
   * **Administrador:** puede crear, programar y enviar tanto **Notificaciones** como **Alarmas**.
   * **Empleado / Usuario:** solo puede crear, programar y enviar **Notificaciones** (además de gestionar horarios).
2. **Carga híbrida de imágenes (Archivo local o URL):**
   * En React, el formulario permite **subir una imagen desde el computador** (`JPG`, `PNG`, `WEBP` enviada por `FormData` a `POST /api/uploads/imagen`, donde PHP comprueba formato/peso, la guarda y devuelve su URL) **o pegar directamente una URL externa**, mostrando siempre una vista previa antes de enviar.
3. **Diferencia de comportamiento en el PC del trabajador (`PausasActivas.exe`):**
   * **Notificación (`notificacion`):** ventana/tarjeta informativa cerrable con **sonido suave**, mostrando el título, el texto libre redactado y la imagen adjunta (se cierra al pulsar cerrar o al cumplirse sus segundos visibles).
   * **Alarma (`alarma`):** **pantalla completa urgente** con **sonido de alarma repetido**, mostrando en grande el título, el texto del administrador y la imagen, permaneciendo activa hasta que el trabajador pulse explícitamente el botón de confirmación (ej. **"Entendido"**), registrando dicha confirmación en el servidor.
4. **Envío inmediato o programado:**
   * Tanto las notificaciones como las alarmas pueden despacharse **al instante (`inmediato`)**, **en una fecha y hora específica (`una_vez`)** o **de forma recurrente (`diario` en días seleccionados)**. React arma la regla de programación en el JSON y PHP comprueba/despacha cuando corresponde.

### 4.1 JSON Sugerido para una Notificación

```json
{
  "tipo": "notificacion",
  "empresaId": 1,
  "titulo": "Recuerda hidratarte durante la jornada",
  "contenido": {
    "texto": "Toma un vaso de agua y descansa la vista mirando a un punto lejano durante 20 segundos.",
    "alineacion": "izquierda"
  },
  "imagen": {
    "incluir": true,
    "origen": "archivo_subido",
    "url": "https://servidor-empresa.com/uploads/empresas/1/hidratacion.png",
    "textoAlternativo": "Recomendación de hidratación SST"
  },
  "presentacion": {
    "formato": "tarjeta_informativa",
    "sonido": "suave",
    "duracionVisibleSegundos": 30,
    "permitirCerrar": true
  },
  "programacion": {
    "modo": "diario",
    "fechaHoraUnica": null,
    "horaDiaria": "11:00",
    "diasSemana": ["Monday", "Tuesday", "Wednesday", "Thursday", "Friday"]
  },
  "destinatarios": {
    "alcance": "todos",
    "dispositivosIds": []
  }
}
```

### 4.2 JSON Sugerido para una Alarma (Exclusiva del Administrador)

```json
{
  "tipo": "alarma",
  "prioridad": "critica",
  "empresaId": 1,
  "titulo": "Simulacro de Evacuación SST",
  "contenido": {
    "texto": "Atención: inicia el simulacro programado. Guarda tu trabajo y dirígete de inmediato al punto de encuentro siguiendo las rutas señalizadas.",
    "alineacion": "centro"
  },
  "imagen": {
    "incluir": true,
    "origen": "url_externa",
    "url": "https://servidor-empresa.com/uploads/empresas/1/ruta-evacuacion.jpg",
    "textoAlternativo": "Mapa de ruta de evacuación"
  },
  "comportamientoAlarma": {
    "pantallaCompleta": true,
    "sonido": "alarma_intensa",
    "repetirSonidoHastaConfirmar": true,
    "requiereConfirmacion": true,
    "textoBotonConfirmar": "Entendido"
  },
  "programacion": {
    "modo": "inmediato",
    "fechaHoraUnica": null,
    "horaDiaria": null,
    "diasSemana": []
  },
  "destinatarios": {
    "alcance": "seleccionados",
    "dispositivosIds": [12, 15, 18]
  }
}
```

---

## 5. Requerimientos Funcionales Consolidados (V2)

| ID | Nombre | Descripción funcional |
| --- | --- | --- |
| **RF-01** | **Persistencia Relacional en MySQL** | Migrar el almacenamiento en archivos JSON a una base de datos **MySQL** estructurada alrededor de las 3 entidades principales: **Empresas**, **API Keys (Tokens)** y **Usuarios**, complementadas por **Dispositivos**, **Configuraciones de Pausas** y **Notificaciones/Alertas**. |
| **RF-02** | **Control de Cupos por Token y Corte de Servicio** | Validar en cada registro y *heartbeat* de un computador que el **Token** exista, esté en estado `activo`, pertenezca a una empresa con `servicio_activo = 1` y no supere `max_dispositivos` (ej. 10 PCs por defecto, ajustable por Root). Si Root corta el servicio, los equipos reciben rechazo inmediato (`403 Servicio suspendido`). |
| **RF-03** | **Autenticación y Autorización de 3 Roles** | Soportar sesiones/tokens diferenciados para **Root**, **Administrador** y **Empleado/Usuario**, aislando los datos por `empresa_id` (multi-tenant) para que cada Administrador y Empleado solo vea y opere los recursos de su propia empresa. |
| **RF-04** | **Vinculación y Conteo Automático de PCs** | Al conectar un aplicativo `.exe` con el token de la empresa, registrar automáticamente el equipo (`nombre_equipo`, huella/identificador, IP, estado de *heartbeat*) descontando 1 cupo del token si es un equipo nuevo, o actualizando su estado si ya estaba registrado. |
| **RF-05** | **Frontend en React con Sidebar Dinámico por Rol** | Construir toda la interfaz web como una SPA en **React** con rutas protegidas y menú lateral (`sidebar`) adaptado al rol autenticado:<br>• **Root:** *Empresas*, *Tokens y Cupos*, *Usuarios Administradores*.<br>• **Administrador:** *Horarios de Pausas*, *Panel de Control y Equipos (cupo del token)*, *Notificaciones y Alertas*, *Empleados*.<br>• **Empleado:** *Horarios de Pausas*, *Notificaciones*. |
| **RF-06** | **Backend PHP como API REST Pura** | Convertir la capa PHP exclusivamente en una **API REST JSON** (sin renderizado de vistas HTML), con manejo de CORS, autenticación para React y endpoints con `X-Api-Key` para `PausasActivas.exe` conectados a MySQL vía `PDO`. |
| **RF-07** | **Configuración Global e Individual de Horarios** | Permitir desde React (roles **Empleado / Usuario** y **Administrador**) configurar franjas horarias, días laborables, duración de la pausa, reglas de posposición y cantidad máxima de saltos por día (`max_saltos_dia`) a nivel global de la empresa ("Guardar y aplicar a todos") o sobrescribir la configuración para un computador específico. |
| **RF-08** | **Notificaciones y Alarmas con Imagen, Texto Libre y Programación** | Permitir desde React redactar texto libre, adjuntar imagen (**subiendo archivo desde el PC o pegando URL externa**) y elegir **envío inmediato o programado** (`una_vez` / `diario`) hacia 1 PC, varios seleccionados o todos los equipos de la empresa. El rol **Empleado** solo puede crear *Notificaciones* (tarjeta cerrable con sonido suave); el rol **Administrador** también puede crear *Alarmas* (pantalla completa urgente con sonido repetido hasta pulsar *"Entendido"*). |
| **RF-09** | **Control Configurable de Saltos de Pausa** | En el aplicativo `PausasActivas.exe`, mantener el botón **"Saltar"** limitado a la cantidad diaria definida en la configuración (`max_saltos_dia`, parametrizable por **Empleado / Usuario** y **Administrador**), inhabilitar `Alt + F4` / `Esc` y bloquear la opción *"Salir"* de la bandeja durante la pausa para evitar evasiones; si `max_saltos_dia = 0` o se agotan los saltos del día, **"Saltar"** queda deshabilitado y el trabajador solo podrá posponer (si tiene intentos) o cumplirla hasta que el contador llegue a `00:00`. |
| **RF-10** | **Pantalla Completa Anti-Ignorar** | Presentar la pausa activa en **pantalla completa real** cubriendo el 100 % del escritorio (incluida la barra de tareas y pantallas secundarias si existen) y manteniéndose forzada en primer plano (`TopMost`) con retención de foco, impidiendo minimizarla, moverla o seguir trabajando en segundo plano para **evitar que las personas la ignoren**. |

---

## 6. Diseño de Base de Datos MySQL (`pausas_activas_sst`)

El esquema completo ejecutable se encuentra en [`database/schema_v2_mysql.sql`](../../database/schema_v2_mysql.sql). Se construye sobre las **3 tablas principales** solicitadas (`empresas`, `api_keys`, `usuarios`) más las tablas operativas que permiten llevar el conteo exacto de dispositivos por token y gestionar horarios/mensajes.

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
