# Requerimientos v2 — Pausas Activas SST

**Versión:** 2.0 · **Fecha:** 2026-12-09
**Stack:** Escritorio C# (.NET 10, WinForms) · API REST PHP 8.x (PDO) · Frontend React (SPA) · MySQL (`pausas_activas_sst`)
**Fuente:** [IdeasParaLaV2.md](IdeasParaLaV2.md) · **Esquema:** [schema_v2_mysql.sql](../../database/schema_v2_mysql.sql)

---

## 1. Resumen del cambio respecto a v1.0

En la v1.0 ([RFs_Pausas_Activas.md](../v1/RFs_Pausas_Activas.md)) la aplicación leía un `config.json` local y usaba valores por defecto cuando faltaba o era inválido.

En la **v2.0**:

1. El sistema pasa a ser **multi-empresa** y se licencia por **Token (`API Key`)**, con un cupo de PCs y la posibilidad de cortar el servicio.
2. Se definen **3 roles**: `root`, `administrador` y `empleado`.
3. La web se divide en un **Frontend en React** y un **Backend PHP** que funciona solo como API REST JSON, con datos en **MySQL**.
4. La configuración del `.exe` llega **siempre desde la API**. Sin un token activo, el equipo no funciona.
5. La pausa se muestra a **pantalla completa**, el botón "Saltar" tiene un límite configurable y se registran las estadísticas de cumplimiento.

## 2. Decisiones cerradas

| Tema | Decisión |
|---|---|
| Licenciamiento | Root genera tokens para cada empresa, cada uno con `max_dispositivos`: 10 por defecto y editable a cualquier valor. |
| Activación del equipo | Root crea el token y se lo entrega al Administrador. El Administrador descarga el `.exe` desde el panel y lo activa con ese token. |
| Origen de la configuración | **Siempre la API.** El `.exe` no tiene valores por defecto locales ni `config.json`. Sin token válido, no hay pausas. |
| Caché local | El `.exe` guarda la **última configuración recibida de la API** y la usa solo cuando no hay conexión con la API. No caduca por tiempo (dura indefinidamente o hasta que se actualice desde la API). Si la API rechaza el token, la caché se borra. |
| Corte de servicio | Root suspende o revoca un token, o corta una empresa completa. El efecto es inmediato (`403 Servicio suspendido`). |
| Roles | `root` (global), `administrador` (empresa) y `empleado` (empresa, alcance operativo). |
| Botón "Saltar" | Se mantiene, limitado por `max_saltos_dia` (`0` = no se puede saltar). Aplica a las pausas programadas y a las forzadas. |
| `max_saltos_dia` | Es una configuración más, **obligatoria**, que define el Empleado o el Administrador. No tiene valor por defecto ni un rango de negocio fijo. |
| Posponer | Empleado y Administrador configuran `posponer_minutos` (cuánto tiempo) y `max_posposiciones` (cuántas veces). Aplica a las pausas programadas y a las forzadas. |
| Presentación de la pausa | Pantalla completa en todos los monitores, `TopMost`, sin cierre por teclado ni desde la bandeja. |
| Contadores de pausa | El `.exe` mantiene el conteo de saltos y posposiciones y reporta el resultado de cada pausa a la API. Se guarda en la tabla `eventos_pausa` y alimenta el dashboard de estadísticas, visible solo para el Administrador (sección 10). |
| Imágenes de mensajes | Archivo subido (`JPG`, `PNG`, `WEBP`, **máximo 10 MB**) o URL externa. |
| Web | SPA en React. PHP no genera HTML. |
| Base de datos | MySQL, según `database/schema_v2_mysql.sql`. |

> [!IMPORTANT]
> **Regla de configuración:** el `.exe` no trae ninguna configuración predeterminada en local. Toda la configuración (horarios, días, duración, saltos y posposiciones) viene de la API, y para obtenerla siempre hace falta un token válido. Lo único que se guarda en el equipo es una copia de la última configuración recibida de la API, para seguir funcionando sin conexión. Esta regla reemplaza RF-02 y RF-03 de la v1 y el fallback a `config.json` y valores por defecto de la versión anterior de este documento.

## 3. Actores y matriz de permisos

- **Root (superadministrador global):** gestiona empresas, tokens, cupos, el corte de servicio y las cuentas de Administrador.
- **Administrador (encargado SST/TI de la empresa):** recibe el token, descarga y activa el `.exe`, libera cupos y gestiona pausas, notificaciones, alarmas y las cuentas de Empleado de su empresa.
- **Empleado / Usuario (operador SST de la empresa):** gestiona horarios de pausas y notificaciones. No ve tokens ni parámetros técnicos de red.
- **Trabajador:** persona frente al PC que recibe las pausas, notificaciones y alarmas. No inicia sesión en la web.

| Acción / Módulo | Empleado | Administrador | Root |
| --- | :---: | :---: | :---: |
| Gestionar empresas y crear cuentas Administrador | No | No | **Sí** |
| Generar tokens y definir el cupo máximo de PCs (`max_dispositivos`) | No | No | **Sí** |
| Ver el conteo global de dispositivos por token y **cortar/reactivar el servicio** | No | No | **Sí** |
| Descargar el `.exe` y activar computadores con el token de su empresa (según cupo) | No | **Sí** | **Sí** |
| Ver el cupo disponible de su token (`usados / máximo`) y liberar PCs | No | **Sí** | **Sí** |
| Gestionar cuentas Empleado de su empresa | No | **Sí** | — |
| Configurar **horarios de pausas** (globales e individuales), saltos y posposiciones | **Sí** | **Sí** | **Sí** |
| Ver **estadísticas** de su empresa | No | **Sí** | No |
| Crear y enviar **Notificaciones** | **Sí** | **Sí** | **Sí** |
| Lanzar **Pausas forzadas** y **Alarmas** | No | **Sí** | **Sí** |

## 4. Mapa de requerimientos

| Grupo | IDs | Contenido |
|---|---|---|
| Escritorio (`PausasActivas.exe`) | RF-ESC-01 a RF-ESC-14 | Activación, configuración remota, pausa a pantalla completa, saltos, posposiciones, mensajes y reporte de eventos. |
| PHP (API REST + MySQL) | RF-API-01 a RF-API-18 | Seguridad, multi-empresa, tokens y cupos, dispositivos, horarios, mensajes, imágenes y estadísticas. |
| Front (React) | RF-FE-01 a RF-FE-13 | SPA por rol, cliente HTTP y pantallas de Root, Administrador y Empleado. |

---

## 5. Requerimientos — Escritorio (`PausasActivas.exe`)

- **RF-ESC-01. Activación con token.** Si el equipo no está activado, el `.exe` arranca en la bandeja con el estado "Sin activar" y pide el token de la empresa (para los datos de conexión, ver P-03).
  - Mientras no esté activado, no programa ni muestra pausas, notificaciones ni alarmas.
  - Al activar, envía a la API el token, `nombre_equipo`, `huella_dispositivo` e `ip_local`.
  - Si la activación es correcta, guarda el token en el equipo para los siguientes arranques (ver P-04) y descarga la configuración.
  - Si la API rechaza el token, muestra la causa (token inválido, suspendido, revocado o expirado; empresa cortada; cupo agotado) y el equipo sigue sin activar.

- **RF-ESC-02. Configuración solo desde la API, con caché de la última recibida.** Horarios, días, duración, saltos y posposiciones se obtienen únicamente de la API.
  - Se eliminan los valores por defecto locales y la lectura de `config.json`.
  - El JSON recibido se valida. Si es inválido, se descarta, se informa el error y se sigue usando la última configuración válida (si existe).
  - Cada configuración válida que llega de la API se guarda en la caché local, junto con su `version`. La versión actual del código la guarda en `%LOCALAPPDATA%\PausasActivas\config.cache.json`.
  - La caché se usa **solo** cuando la API no responde (sin red, timeout o error del servidor). Las pausas ejecutadas así se marcan como "sin conexión" (RF-ESC-11).
  - Si la API **rechaza** el token (inválido, suspendido, revocado o expirado; empresa cortada; equipo desvinculado), la caché se borra y no se usa.
  - Si el equipo nunca recibió una configuración (recién activado y sin red, o empresa sin configuración definida), no se muestran pausas y la bandeja lo indica.
  - La caché no caduca por tiempo: permanece vigente indefinidamente hasta que la API envíe una actualización o rechace el token.

- **RF-ESC-03. Heartbeat y sincronización.** El `.exe` hace un `POST /api/heartbeat` periódico con `X-Api-Key` (intervalo en P-11).
  - Recibe la configuración cuando su `version` cambió, los mensajes pendientes y los comandos remotos (por ejemplo, la pausa forzada).
  - Aplica la nueva configuración en caliente, sin reiniciar la aplicación.

- **RF-ESC-04. Corte de servicio.** Si la API responde `403 Servicio suspendido`, o indica que el token está revocado o el equipo desvinculado, el `.exe` deja de programar pausas y de mostrar mensajes, borra la caché de configuración (RF-ESC-02) y la bandeja muestra el motivo.
  - Si Root reactiva el servicio, el equipo vuelve a funcionar cuando la API acepte el token de nuevo.

- **RF-ESC-05. Programación de pausas.** Las pausas se disparan según `horas_pausa`, `dias_laborables` y `duracion_segundos` recibidos de la API. Si el equipo tiene una excepción propia, esta prevalece sobre el horario global de la empresa.

- **RF-ESC-06. Pantalla completa anti-ignorar.** Al dispararse, la pausa cubre el 100 % de la pantalla: incluye la barra de tareas y no tiene bordes, botón minimizar ni botón `X`.
  - Queda en primer plano (`TopMost`) y recupera el foco si otra ventana intenta superponerse.
  - Con varios monitores, cubre también las pantallas secundarias.
  - No se puede mover ni minimizar.

- **RF-ESC-07. Bloqueo de evasión.** Mientras corre el contador, `Alt + F4` y `Esc` no cierran la ventana y la opción "Salir" de la bandeja está deshabilitada.

- **RF-ESC-08. Saltar limitado por configuración.** La cantidad de saltos diarios es la que definió el Empleado o el Administrador en `max_saltos_dia` (RF-API-10). El botón "Saltar" solo está habilitado si `max_saltos_dia > 0` y quedan saltos en el día.
  - Al saltar, se omite la pausa actual y se descuenta 1 salto.
  - Si `max_saltos_dia = 0` o se agotaron los saltos, el botón queda deshabilitado.
  - Las pausas programadas y las forzadas usan el mismo contador de saltos del día.
  - Si la configuración cambia durante el día, el nuevo límite se aplica a los saltos que quedan.
  - Cuándo se reinicia el contador diario queda pendiente (ver P-13).

- **RF-ESC-09. Posponer limitado por configuración.** "Posponer" está disponible mientras queden posposiciones (`max_posposiciones > 0`).
  - Aplica a las pausas programadas y a las forzadas.
  - Cada posposición aplaza la pausa `posponer_minutos`.
  - Al agotar las posposiciones, o si el límite es `0`, no se puede posponer.

- **RF-ESC-10. Cumplir la pausa.** Durante la pausa, la imagen de ejercicios avanza cada minuto. Cuando el contador llega a `00:00`, suena la alerta final y aparece el botón "Terminé" para liberar el equipo.

- **RF-ESC-11. Reporte de eventos de pausa.** Al cerrar cada pausa (programada o forzada), el `.exe` genera un evento con los campos de la tabla `eventos_pausa` (RF-API-17):
  - `evento_uuid`;
  - origen;
  - resultado (`cumplida`, `saltada` o `perdida`);
  - hora programada;
  - mostrada y finalizada;
  - posposiciones usadas;
  - saltos restantes en el día;
  - duración configurada;
  - versión de configuración;
  - si ocurrió sin conexión.

  Si no hay conexión, el evento se guarda en el equipo y se reenvía cuando la API vuelva a responder. El `evento_uuid` evita que se cuente dos veces.

- **RF-ESC-12. Mostrar notificación.** Se muestra una tarjeta informativa cerrable, con sonido suave, título, texto e imagen (si la tiene).
  - Se cierra al pulsar cerrar o cuando se cumple `duracionVisibleSegundos`.
  - El `.exe` informa a la API que la notificación fue entregada.

- **RF-ESC-13. Mostrar alarma.** Se muestra a pantalla completa con sonido de alarma repetido, título, texto e imagen.
  - Sigue activa hasta que el trabajador pulsa el botón de confirmación ("Entendido" o el texto configurado).
  - El `.exe` informa la entrega y la confirmación a la API.

- **RF-ESC-14. Pausa forzada.** Al recibir el comando de pausa forzada, el `.exe` abre la pausa de inmediato, con la misma presentación de RF-ESC-06 y RF-ESC-07.
  - Se puede saltar según `max_saltos_dia`, con el mismo contador del día que las pausas programadas (RF-ESC-08).
  - Se puede posponer según `posponer_minutos` y `max_posposiciones` de la configuración vigente (RF-ESC-09).
  - Se reporta con origen `forzada` (RF-ESC-11).

---

## 6. Requerimientos — PHP (API REST + MySQL)

- **RF-API-01. API REST pura.** PHP responde solo JSON, sin vistas HTML, con CORS habilitado para el frontend y acceso a MySQL mediante `PDO` y consultas preparadas.
  - Códigos de respuesta: `200`/`201` (éxito), `401` (no autenticado), `403` (sin permiso o servicio suspendido) y `422` (validación, con el detalle de cada campo).

- **RF-API-02. Autenticación web.** El login valida usuario y contraseña contra `usuarios.password_hash` y solo acepta usuarios con `activo = 1`.
  - Emite un token de sesión que React envía como `Authorization: Bearer <token>` (formato y expiración en P-09).
  - Registra `ultimo_login_en`.

- **RF-API-03. Autorización por rol y aislamiento multi-empresa.** En cada petición se valida que el rol tenga permiso para la acción, según la matriz de la sección 3.
  - Administrador y Empleado solo leen o modifican recursos de su propio `empresa_id`. Root tiene alcance global.
  - Los datos JSON recibidos se validan por tipo y rango.

- **RF-API-04. Gestión de empresas (Root).** Crear, editar y listar empresas (`nombre`, `nit`, `contacto_nombre`, `contacto_email`).
  - Cortar o reactivar el servicio (`servicio_activo`) con `motivo_suspension`.

- **RF-API-05. Gestión de tokens (Root).** Generar un `token_key` único asociado a una empresa, con `etiqueta`, `max_dispositivos` (10 por defecto) y `expira_en`.
  - Editar el cupo, cambiar el `estado` (`activo`, `suspendido`, `revocado`) y consultar `dispositivos_registrados / max_dispositivos`.

- **RF-API-06. Gestión de usuarios.** Root crea y gestiona las cuentas `administrador` de cada empresa. El Administrador crea y gestiona las cuentas `empleado` de su empresa.

- **RF-API-07. Activación y registro de dispositivo (`X-Api-Key`).** Se valida que el token exista, esté `activo` y no haya expirado, y que su empresa tenga `servicio_activo = 1`.
  - Si la `huella_dispositivo` ya existe para ese token, actualiza los datos del equipo sin consumir cupo.
  - Si es un equipo nuevo y hay cupo, lo crea y suma 1 a `dispositivos_registrados`. Si no hay cupo, rechaza el registro con el mensaje "cupo agotado" (código en P-12).
  - El conteo y la inserción se hacen en una transacción, para que dos activaciones simultáneas no superen `max_dispositivos`.
  - Devuelve la configuración vigente del equipo: la global o su excepción. Si la empresa todavía no tiene una configuración definida, el equipo queda activado pero sin configuración (no muestra pausas) hasta que el Empleado o el Administrador la definan.

- **RF-API-08. Heartbeat.** En cada llamada se repiten las validaciones de token y empresa de RF-API-07. Si fallan, responde `403 Servicio suspendido`.
  - Actualiza `ultimo_heartbeat_en`, `ip_local`, `version_config_reportada` y `sesion_desbloqueada`.
  - Devuelve la configuración si su versión cambió, los mensajes pendientes del equipo y `comando_pendiente`.

- **RF-API-09. Liberar cupo.** El Administrador (o Root) desvincula un dispositivo de su empresa. Se resta 1 a `dispositivos_registrados` y el equipo desvinculado deja de recibir servicio.

- **RF-API-10. Configuración de pausas.** Consultar y guardar la configuración global de la empresa (`dispositivo_id = NULL`) o una excepción por equipo. Incluye la opción "Guardar y aplicar a todos".
  - Validaciones:
    - `horas_pausa` en formato `HH:mm`;
    - `dias_laborables` entre `Monday` y `Sunday`;
    - `duracion_segundos` entre 5 y 3600;
    - `posponer_minutos` entre 1 y 60;
    - `max_posposiciones` entre 0 y 10;
    - `max_saltos_dia` **obligatorio**: lo define el Empleado o el Administrador y la API no le asigna ningún valor por defecto. Debe ser un entero ≥ 0 (`0` = no se puede saltar). El único tope es el técnico de la columna (`TINYINT UNSIGNED` = 255).
  - Al guardar, incrementa `version` y registra `actualizado_por_usuario_id`.

- **RF-API-11. Creación de mensajes (`POST /api/mensajes`).** Valida el tipo según el rol (Empleado solo `notificacion`; Administrador y Root también `alarma`), que los destinatarios pertenezcan a la empresa y que la programación sea coherente.
  - Guarda el mensaje en `notificaciones_alertas` y crea una fila en `entregas_notificaciones_alarmas` por cada equipo destino.
  - Responde `201` con la cantidad de destinatarios.

- **RF-API-12. Despacho programado.** Los mensajes `inmediato` quedan disponibles de inmediato. Los `una_vez` se entregan en `fecha_hora_unica` y los `diario` en `hora_diaria` de los `dias_semana` indicados (mecanismo en P-10).

- **RF-API-13. Entregas y confirmaciones.** Registra el `estado_entrega` de cada equipo (`pendiente`, `entregado`, `confirmado`) con `entregado_en` y `confirmado_en`.

- **RF-API-14. Subida de imágenes (`POST /api/uploads/imagen`).** Acepta `FormData` con `JPG`, `PNG` o `WEBP` de **máximo 10 MB**.
  - Comprueba el tipo real del archivo, no solo su extensión.
  - Guarda la imagen separada por empresa y devuelve su URL.
  - Las URL externas deben ser `http` o `https` válidas.

- **RF-API-15. Pausa forzada.** El Administrador (o Root) encola el comando de pausa forzada en `comando_pendiente` de los equipos seleccionados de su empresa.

- **RF-API-16. Descarga del `.exe`.** Solo los usuarios autenticados con rol Administrador o Root pueden descargar el instalador o ejecutable.

- **RF-API-17. Eventos de pausa y estadísticas.** Recibe los eventos de RF-ESC-11 autenticados con `X-Api-Key`. Acepta un lote para los eventos acumulados sin conexión.
  - Valida que el equipo pertenezca al token. Ignora los eventos cuyo `evento_uuid` ya existe, sin devolver error.
  - Guarda cada evento en la tabla `eventos_pausa`, con `empresa_id`, `dispositivo_id` y una copia de `nombre_equipo`.
  - Entrega los indicadores de la sección 10 únicamente al rol `administrador`, filtrables por rango de fechas, equipo y origen, respetando el aislamiento por empresa (RF-API-03).

- **RF-API-18. Persistencia en MySQL.** Los datos se guardan según `database/schema_v2_mysql.sql`:
  - `empresas`
  - `api_keys`
  - `usuarios`
  - `dispositivos`
  - `configuraciones_pausa`
  - `notificaciones_alertas`
  - `entregas_notificaciones_alarmas`
  - `eventos_pausa`

  Reemplaza el almacenamiento en archivos JSON.

---

## 7. Requerimientos — Front (React)

- **RF-FE-01. SPA con rutas protegidas y sidebar por rol.**
  - **Root:** Empresas, Tokens y Cupos, Usuarios Administradores.
  - **Administrador:** Horarios de Pausas, Panel de Control y Equipos, Notificaciones y Alarmas, Empleados, Estadísticas.
  - **Empleado:** Horarios de Pausas, Notificaciones.
  - Las rutas que no corresponden al rol no se muestran y, si se accede directamente, redirigen.

- **RF-FE-02. Login y sesión.** Pantalla de login, guardado del token de sesión y cierre de sesión. Ante un `401`, la app vuelve al login.

- **RF-FE-03. Cliente HTTP (`apiClient.js`).** Arma los JSON estandarizados y adjunta `Authorization: Bearer <token>`.
  - Hace las peticiones `GET`, `POST`, `PUT` y `DELETE` y procesa `200`, `201`, `401`, `403` y `422`.
  - Muestra los errores de validación junto a cada campo y actualiza la interfaz sin recargar la página.

- **RF-FE-04. Empresas (Root).** Lista, alta y edición de empresas, y corte o reactivación del servicio con motivo.

- **RF-FE-05. Tokens y Cupos (Root).** Generar tokens por empresa, editar `max_dispositivos` y `expira_en`, suspender, revocar o reactivar, y ver `usados / máximo`.

- **RF-FE-06. Usuarios Administradores (Root).** Alta, edición y desactivación de las cuentas Administrador de cada empresa.

- **RF-FE-07. Panel de Control y Equipos (Administrador).** Muestra el cupo del token (`usados / máximo`) y la lista de equipos con su último heartbeat.
  - Permite desvincular equipos para liberar cupo y descargar el `.exe`.
  - Si el token se muestra en esta pantalla queda en P-08.

- **RF-FE-08. Empleados (Administrador).** Alta, edición y desactivación de las cuentas Empleado de su empresa.

- **RF-FE-09. Horarios de Pausas (Empleado y Administrador).** Configuración global o por equipo:
  - horas;
  - días laborables;
  - duración;
  - minutos y cantidad de posposiciones;
  - cantidad de saltos por día: campo obligatorio, vacío al crear una configuración nueva (sin valor sugerido).

  Incluye la opción "Guardar y aplicar a todos" y valida en el cliente los mismos rangos de RF-API-10 antes de enviar.

- **RF-FE-10. Notificaciones y Alarmas.** Formulario con título, texto libre, alineación y destinatarios (1 equipo, varios seleccionados o todos).
  - Imagen por archivo (se valida el tipo y que no supere 10 MB antes de subirla) o por URL externa.
  - Programación `inmediato`, `una_vez` o `diario` (con días de la semana).
  - Vista previa en vivo de cómo se verá el mensaje.
  - El tipo "Alarma" solo aparece para Administrador y Root.

- **RF-FE-11. Pausa forzada (Administrador y Root).** Seleccionar uno, varios o todos los equipos de la empresa y lanzar la pausa forzada.

- **RF-FE-12. Dashboard de estadísticas.** Página exclusiva para el rol **Administrador**, con los indicadores de su empresa (sección 10), filtrable por rango de fechas, equipo y origen de la pausa. Los indicadores definitivos de la v2 están en P-07.

- **RF-FE-13. Ocultar datos técnicos al Empleado.** El rol Empleado no ve tokens, IP, puertos ni otros parámetros técnicos de red.

---

## 8. Trazabilidad con `IdeasParaLaV2.md`

| RF de las ideas | Cubierto por |
|---|---|
| RF-01 Persistencia MySQL | RF-API-18 |
| RF-02 Cupos por token y corte de servicio | RF-API-05, RF-API-07, RF-API-08, RF-ESC-04, RF-FE-05 |
| RF-03 Autenticación de 3 roles | RF-API-02, RF-API-03, RF-API-06, RF-FE-01, RF-FE-02 |
| RF-04 Vinculación y conteo de PCs | RF-ESC-01, RF-API-07, RF-API-09, RF-FE-07 |
| RF-05 Frontend React con sidebar por rol | RF-FE-01 a RF-FE-13 |
| RF-06 Backend PHP como API REST | RF-API-01 |
| RF-07 Horarios globales e individuales | RF-API-10, RF-FE-09, RF-ESC-05 |
| RF-08 Notificaciones y alarmas | RF-API-11 a RF-API-14, RF-FE-10, RF-ESC-12, RF-ESC-13 |
| RF-09 Control de saltos | RF-ESC-07, RF-ESC-08, RF-ESC-09 |
| RF-10 Pantalla completa anti-ignorar | RF-ESC-06 |

Requerimientos que no estaban como RF en las ideas:

- **RF-ESC-02:** configuración solo desde la API, con caché de la última recibida (decisión del 2026-12-09).
- **RF-ESC-11 y RF-API-17:** registro de eventos de pausa en `eventos_pausa`. **RF-FE-12:** dashboard de estadísticas (exclusivo de Administrador).
- **RF-ESC-14, RF-API-15 y RF-FE-11:** pausa forzada (aparece en la matriz de permisos).
- **RF-API-16:** descarga del `.exe`.

---

## 9. Pendientes por definir

| ID | Tema | Pregunta |
|---|---|---|
| P-07 | Estadísticas | El acceso ya quedó definido (solo Administrador). Falta confirmar qué indicadores de la sección 10 entran en la v2. |
| P-08 | Entrega del token | ¿El Administrador ve el token en su panel o Root se lo entrega fuera del sistema? |
| P-09 | Sesión web | Formato del token de sesión (JWT u opaco guardado en BD) y su expiración. |
| P-10 | Despacho programado | ¿Se evalúa en cada heartbeat o con una tarea programada (cron) en el servidor? |
| P-12 | Cupo agotado | Código HTTP y mensaje para el rechazo por cupo agotado. |
| P-15 | Valor por defecto en el esquema | `configuraciones_pausa.max_saltos_dia` tiene `DEFAULT 1` en `schema_v2_mysql.sql` y lo usa el dato semilla. ¿Se quita el `DEFAULT` para que la base también exija definirlo? |

**Resueltos el 2026-12-09:**

- **P-01:** la pausa forzada se puede saltar (según `max_saltos_dia`) y también se puede posponer (RF-ESC-09, RF-ESC-14).
- **P-02:** entrega solo por *heartbeat* saliente desde el `.exe` hacia la API (se elimina el puerto local 5055).
- **P-03:** al instalarse incluye los datos iniciales (`api.json`); si el Administrador desvincula/borra el equipo desde la web, el `.exe` lo detecta en el *heartbeat*, borra activación/caché y vuelve a pedir la API y el token.
- **P-04:** el token se guarda cifrado con Windows DPAPI (`ProtectedData` / `CurrentUser`) en `%LOCALAPPDATA%\PausasActivas\activacion.dat`.
- **P-05:** se guarda la última configuración recibida (RF-ESC-02).
- **P-06:** `max_saltos_dia` es una configuración obligatoria sin rango de negocio (RF-API-10).
- **P-07 (parcial):** tabla `eventos_pausa` creada, eventos sin conexión reenviados con `evento_uuid`, y el dashboard lo ve **solo el Administrador**. Sigue pendiente confirmar qué indicadores entran en la v2.
- **P-11:** intervalo de *heartbeat* de `15 s` por defecto, ajustable dinámicamente si la API envía `intervalo_heartbeat_segundos`.
- **P-13:** el conteo diario de saltos se reinicia a medianoche (`00:00`) según la hora local del PC (`estado.json`).
- **P-14:** la caché local dura indefinidamente hasta que la API envíe una actualización o rechace el token (RF-ESC-02).

---

## 10. Propuesta de estadísticas y dashboard

> [!NOTE]
> Las estadísticas son **por equipo, no por persona**. El trabajador no inicia sesión en el `.exe`, así que no hay forma de saber quién estaba frente al PC.

**Definiciones usadas en las tablas:**

- **Pausas evaluadas** = cumplidas + saltadas + perdidas del período, todas de `eventos_pausa`.
- **En línea** = `ultimo_heartbeat_en` dentro del intervalo del heartbeat (P-11).

### 10.1 Dashboard de empresa (solo Administrador)

**Cumplimiento de pausas**

| Indicador | Cómo se calcula | Fuente | Para qué sirve |
|---|---|---|---|
| % de cumplimiento | cumplidas / pausas evaluadas | `eventos_pausa` | KPI principal de SST. |
| Pausas cumplidas, saltadas y perdidas | Conteo por `resultado` | `eventos_pausa` | Ver el volumen de cada resultado. |
| Minutos de pausa realizados | Suma de `duracion_configurada_segundos` de las cumplidas / 60 | `eventos_pausa` | Evidencia de cumplimiento para auditorías SST. |
| Promedio de posposiciones por pausa | Promedio de `posposiciones_usadas` | `eventos_pausa` | Detectar si los horarios interrumpen el trabajo. |
| Tiempo medio de reacción | Promedio de (`mostrada_en` − `hora_programada`) | `eventos_pausa` | Cuánto se demora la pausa en empezar realmente, incluidas las posposiciones. |
| Equipos que agotan los saltos | Equipos o días con un evento `saltada` y `saltos_restantes_dia = 0` | `eventos_pausa` | Revisar si `max_saltos_dia` está bien calibrado. |
| Tendencia de cumplimiento | % de cumplimiento por día o semana (gráfico de líneas) | `eventos_pausa` | Ver si mejora o empeora con el tiempo. |
| Mapa de calor día × hora | % de saltadas y perdidas por día de la semana y hora programada | `eventos_pausa` | Encontrar las franjas donde la pausa molesta más y ajustar los horarios. |
| Ranking de equipos | Equipos con menor % de cumplimiento o más saltos | `eventos_pausa` | Hacer seguimiento puntual. |
| Pausas forzadas | Cantidad y % de cumplimiento con `origen = forzada` | `eventos_pausa` | Medir el efecto de las pausas lanzadas a mano. |
| Pausas sin conexión | Conteo con `sin_conexion = 1` | `eventos_pausa` | Detectar equipos con problemas de red. |

**Estado de los equipos**

| Indicador | Cómo se calcula | Fuente | Para qué sirve |
|---|---|---|---|
| Equipos en línea / fuera de línea | Según `ultimo_heartbeat_en` | `dispositivos` | Saber qué PCs están recibiendo pausas. |
| Equipos con configuración desactualizada | `version_config_reportada` < `version` vigente | `dispositivos`, `configuraciones_pausa` | Detectar los PCs que no aplicaron el último cambio. |
| Cupo del token | `dispositivos_registrados / max_dispositivos` | `vw_resumen_tokens_empresas` | Planificar cuándo hace falta ampliar el cupo. |

**Notificaciones y alarmas**

| Indicador | Cómo se calcula | Fuente | Para qué sirve |
|---|---|---|---|
| Mensajes enviados por tipo | Conteo por `tipo` | `notificaciones_alertas` | Volumen de comunicación. |
| % de entrega | entregados / destinatarios | `entregas_notificaciones_alarmas` | Verificar que los mensajes llegan. |
| % de alarmas confirmadas | confirmadas / entregadas (solo alarmas) | `entregas_notificaciones_alarmas` | Seguimiento de simulacros y avisos críticos. |
| Tiempo medio de confirmación | Promedio de (`confirmado_en` − `entregado_en`) | `entregas_notificaciones_alarmas` | Medir la respuesta ante alarmas. |
| Alarmas pendientes de confirmar | Entregas de alarmas en estado `entregado` | `entregas_notificaciones_alarmas` | Saber qué equipos no han confirmado. |

### 10.2 Dashboard global (Root — fuera de alcance en v2)

> [!NOTE]
> Se definió que el dashboard de estadísticas lo ve **solo el Administrador**. Se conserva esta lista como referencia por si en el futuro se habilitan métricas globales para Root.

| Indicador | Cómo se calcula | Fuente |
|---|---|---|
| Empresas activas y cortadas | Conteo por `servicio_activo` | `empresas` |
| Tokens por estado | Conteo por `estado` | `api_keys` |
| Tokens por expirar | `expira_en` dentro de los próximos 30 días | `api_keys` |
| Tokens cerca del tope | Uso de cupo ≥ 90 % | `vw_resumen_tokens_empresas` |
| Equipos registrados vs. en línea por empresa | Conteo y `ultimo_heartbeat_en` | `dispositivos` |
| Empresas sin actividad | Ningún heartbeat en los últimos N días | `dispositivos` |
| Cumplimiento por empresa | % de cumplimiento de cada empresa (comparativo) | `eventos_pausa` |

### 10.3 Filtros y extras

- **Filtros:** rango de fechas (hoy, 7 días, 30 días, personalizado), equipo, origen (programada o forzada) y resultado.
- **Distribución sugerida:**
  - una fila de tarjetas con los KPI (% de cumplimiento, minutos realizados, saltos, equipos en línea);
  - debajo, la tendencia y el mapa de calor;
  - al final, el ranking de equipos y las alarmas pendientes.
- **Exportar a CSV o PDF** para auditorías SST: idea opcional, no incluida en los RF.
