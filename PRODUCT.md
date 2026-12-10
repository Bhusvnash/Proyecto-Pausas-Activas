# Product

<!-- impeccable:product-schema 1 -->

## Platform

web

## Stack

Vite + React + JavaScript en `web/views/` (SPA consumiendo contratos JSON compatibles con la API REST PHP v2; carpeta temporal aislada de datos JSON mock eliminable fácilmente mientras se integra la API del equipo).

## Users

- **Root (superadministrador global):** administra las empresas clientes, genera y controla tokens (`api_keys`) con cupo máximo de PCs (`max_dispositivos`), corta o reactiva el servicio con efecto inmediato y gestiona las cuentas de Administrador de cada empresa.
- **Administrador (encargado SST / TI de cada empresa):** descarga `PausasActivas.exe`, consulta el token de su empresa (enmascarado con opción de revelar/copiar) y su cupo (`usados / máximo`), supervisa los equipos conectados por heartbeat, libera cupos desvinculando PCs, lanza pausas forzadas, configura horarios/saltos/posposiciones, envía notificaciones y alarmas a pantalla completa, administra cuentas de Empleado y analiza el dashboard de cumplimiento SST con exportación a CSV.
- **Empleado / Operador SST:** gestiona la operación diaria de Seguridad y Salud en el Trabajo de su empresa (horarios globales o excepciones por equipo, límites de saltos/posposiciones y envío de notificaciones informativas), sin acceso a tokens, IPs, huellas de dispositivo ni parámetros técnicos de red.

## Product Purpose

Pausas Activas SST v2 centraliza el cumplimiento real y auditable de pausas activas ergonómicas, notificaciones preventivas y alarmas críticas en los computadores Windows de múltiples empresas, bajo un modelo licenciado por token y cupo de dispositivos. El éxito consiste en que los encargados SST configuren horarios y límites de evasión sin fricción técnica, garanticen la recepción en los equipos activos y obtengan evidencia verificable de cumplimiento para seguimiento y auditorías SST.

## Positioning

Combina un agente Windows ligero (`PausasActivas.exe`) gobernado exclusivamente por API —con bloqueo anti-evasión a pantalla completa en todos los monitores, conteo estricto de saltos/posposiciones diarios y cola offline deduplicada por `evento_uuid`— con un panel web multi-empresa licenciado por cupo de dispositivos y corte de servicio inmediato en cada heartbeat.

## Operating Context

- Entornos corporativos y oficinas en Colombia y Latinoamérica con programas de Seguridad y Salud en el Trabajo (SST), donde empresas con múltiples puestos Windows requieren pausas activas programadas, simulacros o avisos urgentes y reportes por equipo (el trabajador frente al PC no inicia sesión en la web).
- Despliegue separado en tres capas: agente de escritorio C# (.NET 10 WinForms), API REST PHP 8.x + MySQL (`pausas_activas_sst`) mantenida por el compañero de backend, y SPA React en `web/views/`.

## Capabilities and Constraints

- **Rutas y sidebar estrictos por rol (`RF-FE-01`):**
  - `root`: Empresas, Tokens y Cupos, Usuarios Administradores.
  - `administrador`: Horarios de Pausas, Panel de Control y Equipos, Notificaciones y Alarmas, Empleados, Estadísticas.
  - `empleado`: Horarios de Pausas, Notificaciones.
- **Cliente HTTP (`apiClient.js`, `RF-FE-03`):** peticiones `GET`, `POST`, `PUT`, `PATCH` y `DELETE` con `Authorization: Bearer <token>`, manejo uniforme de `200`, `201`, `401` (cierre de sesión y retorno a login), `403` y `422` (errores de validación por campo), con soporte temporal de datos JSON mock en una carpeta aislada fácil de eliminar al conectar la API real.
- **Reglas críticas de negocio:**
  - `max_saltos_dia` es obligatorio (`0..255`, `0` = no se puede saltar) y en configuraciones nuevas el campo inicia vacío sin valor sugerido (`RF-FE-09`).
  - Validaciones en cliente alineadas con `RF-API-10`: `horas_pausa` (`HH:mm`), `dias_laborables` (`Monday`..`Sunday`), `duracion_segundos` (`5..3600`), `posponer_minutos` (`1..60`), `max_posposiciones` (`0..10`), y opción "Guardar y aplicar a todos".
  - Imágenes en mensajes (`RF-FE-10`): validación previa de archivo (`JPG`, `PNG`, `WEBP`, máx. 10 MB) o URL externa `http`/`https`, programación (`inmediato`, `una_vez`, `diario`), vista previa en vivo, y tipo `alarma` restringido a Administrador/Root.
  - Token del Administrador (`P-08`): visible enmascarado (`••••`) en Panel de Control y Equipos con acción de revelar y copiar.
  - Privacidad operativa (`RF-FE-13`): el rol Empleado nunca ve tokens, IPs, puertos ni huellas técnicas.
  - Dashboard de estadísticas (`RF-FE-12` / `P-07`): exclusivo para Administrador, con los 7 bloques de la sección 10.1 (KPIs de cumplimiento, equipos que agotan saltos, tendencia, mapa de calor día×hora, ranking de equipos, estado de equipos y métricas de mensajes/alarmas), filtros por fecha/equipo/origen/resultado y exportación a CSV.
- **Frontera de trabajo:** no modificar los archivos PHP de `web/src/` ni `web/public/`; todo el frontend vive en `web/views/`.

## Evidence on Hand

- Especificación funcional completa en `docs/v2/RFs_Pausas_Activas_v2.md` y esquema `database/schema_v2_mysql.sql`.
- Cliente de escritorio real en `src/PausasActivas/` (referencia exacta de cómo se renderizan notificaciones y alarmas en Windows).
- Contratos REST reales ya definidos en `web/public/index.php` y `web/src/`.
- Los datos mostrados mientras no esté conectada la API en vivo son datos JSON de demostración alojados en una carpeta temporal claramente identificada y eliminable; no fabricar testimonios, clientes comerciales ni certificaciones legales externas.

## Product Principles

1. **Claridad operativa por rol:** cada actor ve únicamente las herramientas y datos técnicos que corresponden a su responsabilidad (gobierno global en Root, control integral y auditoría en Administrador, operación limpia sin ruido técnico en Empleado).
2. **Prevención explícita antes que valores ocultos:** parámetros sensibles de cumplimiento SST como `max_saltos_dia` o cortes de servicio exigen decisiones conscientes, validación inmediata por campo y confirmación clara del alcance (global vs. excepción por equipo).
3. **Evidencia accionable por equipo:** las métricas y estados conectan directamente el pulso técnico (`heartbeat`, versión de configuración, cupos) con las decisiones ergonómicas (ajustar franjas horarias conflictivas, detectar equipos que agotan saltos o confirmar alarmas críticas).
4. **Desacoplamiento limpio entre vistas y origen de datos:** la capa de datos temporales JSON debe ser intercambiable sin tocar los componentes de interfaz cuando se conecte la API PHP definitiva.
