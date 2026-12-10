---
version: 1
slug: "web-views-src-app-jsx"
primary_target: "web/views/src/App.jsx"
related_targets: []
---

# Pausas Activas SST v2 — Web SPA

- **Scope & Mode:** `web/views/` SPA multi-rol (`root`, `administrador`, `empleado`) · Visitor mode: `operate` (code-led).
- **Audience & Job:** Coordinadores SG-SST, administradores TI y superadministrador Root que licencian empresas por cupo de PCs, configuran horarios/saltos/posposiciones, despachan notificaciones y alarmas a escritorio Windows y auditan el cumplimiento ergonómico.
- **Constraints:** Token del Administrador enmascarado (`••••`) con revelar/copiar (`P-08`); dashboard del Administrador con los 7 bloques de la sección 10.1 + exportación CSV (`P-07`); `max_saltos_dia` obligatorio y vacío en configuraciones nuevas (`RF-FE-09`); rol Empleado sin datos técnicos de red (`RF-FE-13`); datos temporales JSON en carpeta aislada fácil de eliminar.

## Direction contract

THESIS: El panel opera como una Bitácora Auditable SG-SST / ISO 45001 viva donde cada regla ergonómica, cupo de licencia y evento por computador se lee con precisión documental verificable, rechazando el dashboard SaaS genérico de tarjetas flotantes con sombras difusas, gradientes decorativos y métricas infladas.

OWN-WORLD: Superficie de papel técnico hueso cálido (`#F7F6F1`) con capa secundaria mineral (`#EFECE4`) para navegación lateral y cabeceras de tabla, tinta pizarra profunda (`#18241E`), pino institucional SST (`#1C4532`) para acciones primarias y selección activa, divisiones estructurales nítidas de `1px` (`#D8D5CA`), y sellos semánticos planos de alto contraste para cumplimiento (`#165B3D`), precaución/posposición (`#9A4D08`) y alarma/corte crítico (`#911C1C`), con tipografía `Public Sans` en escala fija `rem` y `JetBrains Mono` reservado exclusivamente a tokens, IPs, huellas y marcas de tiempo tabulares.

STORY: Al entrar según su rol, el usuario identifica de inmediato el estado operativo de su alcance (empresas y cupos globales en Root; pulso de equipos, token, horarios y evidencia SST en Administrador; programación limpia y avisos en Empleado), ejecuta cambios validados campo por campo sin recargar la página y obtiene confirmación auditable o exportación CSV lista para inspección SG-SST.

FIRST VIEWPORT: En acceso no autenticado, una portada dividida de expediente SG-SST con formulario de ingreso directo y selector rápido de credenciales demo por rol (`root`, `administrador`, `empleado`) para verificación inmediata; una vez autenticado (`1440x900`), riel lateral izquierdo fijo (`256px`) en pino/mineral con identidad de empresa, rol activo y módulos permitidos, barra superior compacta de contexto y acción primaria ubicada arriba a la derecha del área de trabajo, seguida por el bloque operativo principal sin héroes decorativos (banda de estado documental y tabla/matriz interactiva visible completa sobre el pliegue).

FORM: Bitácora Auditable SG-SST (posición #1 de la lista fundamentada, elegida como `IMPECCABLE'S PICK`), `seed:bb9de1f47f67b779`. Movimiento firma: transición de sello/estado y despliegue de bandeja de inspección lateral en `180ms` con curva exponencial `cubic-bezier(0.16, 1, 0.3, 1)`, más previsualizador vivo 1:1 de la tarjeta `VentanaNotificacion` y pantalla completa `VentanaAlarma` del agente Windows.

FINISH: unreviewed and undocumented is unfinished; this build ends with the finish review, the verdict, DESIGN.md, and every shipping raster carrying its provenance
