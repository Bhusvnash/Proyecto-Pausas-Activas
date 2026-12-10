---
name: Pausas Activas SST v2
description: Bitácora auditable SG-SST para control multi-empresa de pausas activas, cupos y alarmas
colors:
  accent-pine: "#1c4532"
  accent-pine-hover: "#143325"
  accent-pine-wash: "#e3eee8"
  bg-rail: "#173828"
  bg-rail-elevated: "#1f4835"
  bg-ground: "#f7f6f1"
  bg-sheet: "#fcfbf8"
  bg-mineral: "#edeae0"
  ink-primary: "#18241e"
  ink-secondary: "#394b42"
  ink-muted: "#506359"
  ink-on-dark: "#f5f7f4"
  rule-subtle: "#dcd8cb"
  rule-strong: "#bfb9a7"
  ok-ink: "#135035"
  ok-bg: "#e2f1ea"
  warn-ink: "#783705"
  warn-bg: "#faeee0"
  crit-solid: "#911c1c"
  crit-ink: "#8a1818"
  crit-bg: "#fbe9e7"
  info-ink: "#1b4461"
  info-bg: "#e5eff6"
typography:
  headline:
    fontFamily: "Public Sans, -apple-system, BlinkMacSystemFont, Segoe UI, sans-serif"
    fontSize: "1.5rem"
    fontWeight: 700
    lineHeight: 1.25
    letterSpacing: "-0.02em"
  title:
    fontFamily: "Public Sans, -apple-system, BlinkMacSystemFont, Segoe UI, sans-serif"
    fontSize: "1.0625rem"
    fontWeight: 700
    lineHeight: 1.25
    letterSpacing: "-0.02em"
  body:
    fontFamily: "Public Sans, -apple-system, BlinkMacSystemFont, Segoe UI, sans-serif"
    fontSize: "0.9375rem"
    fontWeight: 400
    lineHeight: 1.5
  label:
    fontFamily: "JetBrains Mono, ui-monospace, SFMono-Regular, Consolas, monospace"
    fontSize: "0.8125rem"
    fontWeight: 600
    lineHeight: 1.4
rounded:
  sm: "6px"
  control: "8px"
  sheet: "12px"
  pill: "999px"
spacing:
  xs: "6px"
  sm: "10px"
  md: "16px"
  lg: "22px"
  xl: "32px"
components:
  button-primary:
    backgroundColor: "{colors.accent-pine}"
    textColor: "{colors.ink-on-dark}"
    rounded: "{rounded.control}"
    padding: "9px 15px"
  button-primary-hover:
    backgroundColor: "{colors.accent-pine-hover}"
  button-secondary:
    backgroundColor: "{colors.bg-sheet}"
    textColor: "{colors.ink-primary}"
    rounded: "{rounded.control}"
    padding: "9px 15px"
  button-danger:
    backgroundColor: "{colors.crit-solid}"
    textColor: "#ffffff"
    rounded: "{rounded.control}"
    padding: "9px 15px"
  sheet:
    backgroundColor: "{colors.bg-sheet}"
    textColor: "{colors.ink-primary}"
    rounded: "{rounded.sheet}"
    padding: "22px 24px"
---

# Design System: Pausas Activas SST v2

## Overview

**Creative North Star: "La Bitácora Auditable SG-SST"**

El sistema visual traduce la precisión documental de un expediente técnico ISO 45001 / SG-SST colombiano a una superficie operativa moderna. Está diseñado para coordinadores de Seguridad y Salud en el Trabajo, administradores TI y operadores bajo iluminación diurna de oficina, priorizando legibilidad inmediata, jerarquía tabular sin ruido ornamental y correspondencia visual directa con las ventanas reales del agente Windows (`VentanaNotificacion` en `#1c4532` y `VentanaAlarma` en `#911c1c`).

Rechaza explícitamente el dashboard SaaS genérico de tarjetas flotantes con sombras difusas, gradientes decorativos, cejas (*eyebrows*) sobre encabezados y bordes laterales de un solo lado.

**Key Characteristics:**
- Papel técnico hueso cálido (`#f7f6f1`) y hojas bond (`#fcfbf8`) contrastadas contra un riel institucional en pino profundo (`#173828`).
- Elevación estructural por capas tonales y reglas nítidas de `1px` (`#dcd8cb`), reservando sombras exclusivamente para diálogos modales de confirmación crítica.
- Tipografía única de trabajo (`Public Sans`) en escala fija `rem` acompañada por `JetBrains Mono` estrictamente para datos técnicos, tokens, IPs y cifras tabulares.
- Sellos semánticos planos de alto contraste para distinguir cumplimiento, precaución y alarmas urgentes a simple vista.

## Colors

Paleta contenida de papel mineral cálido y tinta pizarra teñida de pino institucional, donde el color saturado aparece únicamente para indicar acción primaria o estado auditable.

### Primary
- **Pino Institucional SST** (`#1c4532`): Acción primaria, selección activa de días/alcances y cabecera nativa de las notificaciones del agente de escritorio.
- **Pino Profundo Hover** (`#143325`): Estado hover/activo de controles primarios.
- **Aguada de Pino** (`#e3eee8`): Selección de filas y chips de horas programadas.

### Secondary
- **Bermellón de Alarma Crítica** (`#911c1c`): Reservado para corte de servicio, desvinculación destructiva y alarmas urgentes a pantalla completa.
- **Ámbar de Precaución** (`#783705` sobre `#faeee0`): Cupos próximos al límite, equipos fuera de línea o posposiciones elevadas.
- **Azul de Excepción Operativa** (`#1b4461` sobre `#e5eff6`): Equipos con horario propio o sesión bloqueada.

### Neutral
- **Papel Hueso Técnico** (`#f7f6f1`): Lienzo base del área de trabajo.
- **Hoja Bond** (`#fcfbf8`): Superficie de tablas, formularios y bandas de métricas.
- **Mineral de Cabecera** (`#edeae0`): Cabeceras de tabla y barras de herramientas internas.
- **Riel de Pino Oscuro** (`#173828` / `#1f4835`): Navegación lateral persistente por rol.
- **Tinta Pizarra** (`#18241e`), **Pizarra Secundaria** (`#394b42`) y **Pizarra Atenuada** (`#506359`): Jerarquía de lectura con contraste verificado ≥ 4.5:1 incluso en placeholders.
- **Regla Mineral** (`#dcd8cb` / `#bfb9a7`): Divisiones estructurales de `1px` y bordes de campos.

### Named Rules
**The Tinted Neutral Rule.** Ningún texto secundario ni superficie usa gris puro acromático; todos los neutros conservan un matiz mineral cálido o pino para mantener cohesión cromática.
**The Semantic Alarm Rule.** El rojo bermellón (`#911c1c`) jamás se usa como acento decorativo; su aparición significa siempre corte de servicio, acción destructiva o alarma SST a pantalla completa.

## Typography

**Display Font:** Public Sans (con `-apple-system, BlinkMacSystemFont, Segoe UI, sans-serif`)
**Body Font:** Public Sans (con `-apple-system, BlinkMacSystemFont, Segoe UI, sans-serif`)
**Label/Mono Font:** JetBrains Mono (con `ui-monospace, SFMono-Regular, Consolas, monospace`)

**Character:** Una sola familia sans-serif de alta legibilidad institucional gobierna títulos, etiquetas y tablas sin contrastes teatrales, mientras la monoespaciada entra únicamente donde los caracteres representan identificadores exactos o mediciones.

### Hierarchy
- **Headline** (`700`, `1.5rem`, `1.25`): Encabezado principal de cada módulo operativo (`h1`).
- **Title** (`700`, `1.0625rem`–`1.25rem`, `1.25`): Encabezados de sección, paneles y diálogos (`h2`, `h3`).
- **Body** (`400`–`600`, `0.875rem`–`0.9375rem`, `1.5`): Texto de tablas, formularios y descripciones (máximo `72ch` en prosa).
- **Label** (`600`, `0.75rem`–`0.8125rem`, `1.4`): Cabeceras de columna, sellos de estado y datos técnicos en `JetBrains Mono` con `tabular-nums`.

### Named Rules
**The Fixed Scale Rule.** En pantallas operativas la escala tipográfica es fija en `rem` (ratio ~1.18), nunca fluida con `clamp()`, garantizando densidad predecible en monitores de escritorio.
**The Honest Monospace Rule.** `JetBrains Mono` solo se aplica a tokens, IPs, huellas, versiones, fechas y conteos tabulares, nunca como disfraz estético en subtítulos o botones.

## Layout

Estructura de dos columnas en escritorio (`264px` riel lateral fijo + contenedor fluido centrado hasta `1320px` con `28px 32px` de relleno). Bajo `980px`, el riel colapsa en un cajón deslizable controlado desde una barra superior compacta, y las grillas compuestas (compositor de mensajes + vista previa Windows, paneles dobles de estadísticas y barra de filtros) pasan a una sola columna estructural. Los encabezados de sección mantienen siempre mayor separación superior (`30px`) que inferior (`12px`).

## Elevation & Depth

El sistema es plano por defecto y construye jerarquía mediante capas tonales (`#f7f6f1` → `#fcfbf8` → `#edeae0`) delimitadas por bordes completos de `1px` (`#dcd8cb`). No combina bordes de `1px` con sombras difusas en tarjetas en reposo.

### Shadow Vocabulary
- **Diálogo Flotante** (`box-shadow: 0 16px 36px -8px rgba(24, 36, 30, 0.22)`): Reservado exclusivamente para modales nativos de confirmación crítica sobre fondo atenuado.

### Named Rules
**The Single Elevation Declaration Rule.** Cada contenedor declara su límite una sola vez: o borde estructural de `1px` sobre hoja plana, o sombra con desplazamiento vertical en superposiciones flotantes, nunca ambos a la vez.

## Shapes

Esquinas contenidas y técnicas: `12px` para hojas de bitácora y paneles principales, `8px` para botones, entradas y selectores, `6px` para celdas de mapa de calor y bloques de código de token, y `999px` reservado estrictamente para sellos compactos de estado y pistas de progreso de cupo. Todos los contenedores informativos o de alerta usan borde perimetral completo de `1px`, nunca barras laterales en un solo borde.

## Components

### Buttons
- **Shape:** Rectángulo técnico de bordes suaves (`8px` radius).
- **Primary:** Fondo Pino Institucional (`#1c4532`), texto claro (`#f5f7f4`), `9px 15px` de relleno, peso `600`.
- **Hover / Focus:** Transición de `160ms` con curva exponencial (`cubic-bezier(0.16, 1, 0.3, 1)`) hacia `#143325`; anillo `:focus-visible` de `2px solid #1c4532` con `2px` de separación.
- **Secondary / Danger:** Secundario sobre hoja `#fcfbf8` con borde `#bfb9a7` y hover mineral `#edeae0`; destructivo sólido en `#911c1c` o contorno `#dfa29f` sobre fondo claro.

### Chips
- **Style:** Selectores de día (`.day-toggle`) en `#fcfbf8` con borde `#bfb9a7`, y chips de hora programada (`.time-chip`) en `#e3eee8` con borde `#9bc4b0` y fuente monoespaciada.
- **State:** Al activarse (`aria-pressed="true"`), los selectores toman fondo `#1c4532` y texto `#f5f7f4`.

### Cards / Containers
- **Corner Style:** `12px` radius en hojas `.sheet` y bandas `.ledger-strip`.
- **Background:** `#fcfbf8` con barras de herramientas internas en `#edeae0`.
- **Shadow Strategy:** Sin sombra en reposo (ver Elevation & Depth).
- **Border:** `1px solid #dcd8cb` (o `#bfb9a7` en cajones de edición desplegados `.inline-drawer`).
- **Internal Padding:** `22px 24px` en hojas de formulario; `16px 20px` en celdas de banda de resumen divididas por reglas verticales de `1px`.

### Inputs / Fields
- **Style:** Borde `1px solid #bfb9a7`, fondo `#fcfbf8`, radio `8px`, relleno `9px 12px`.
- **Focus:** Anillo exterior `2px solid #1c4532` con `outline-offset: 2px`.
- **Error / Disabled:** Estado `.has-error` con borde `#911c1c`, fondo `#fffafa` y mensaje `.field-error` debajo del control; deshabilitado al `55%` de opacidad.

### Navigation
- **Style:** Riel izquierdo fijo de `264px` en `#173828`, bloque de alcance de empresa/rol en `#1f4835` y enlaces de módulo con íconos SVG de trazo uniforme (`1.85px`). Estado activo en `#275a42` con borde `#468666`.

### Previsualizador en Vivo del Agente Windows
Replica a escala real dentro del compositor de mensajes las dos superficies de `PausasActivas.exe`: la tarjeta flotante `VentanaNotificacion` (cabecera `#1c4532`, pie `#f8faf7`, borde `#d2ded6`) y la cobertura completa `VentanaAlarma` (cabecera y botón de confirmación en `#911c1c` sobre `#fdf5f4`).

## Do's and Don'ts

### Do:
- **Do** usar bandas horizontales `.ledger-strip` divididas por reglas de `1px` y tablas `.ledger-table` para presentar métricas y listados densos sin anidar tarjetas.
- **Do** aplicar `font-variant-numeric: tabular-nums` en todo conteo, porcentaje, hora, cupo (`usados / máximo`) y tabla estadística.
- **Do** preferir formularios desplegables en línea (`.inline-drawer`) para altas y ediciones, reservando los modales para confirmaciones destructivas con foco protegido.

### Don't:
- **Don't** colocar etiquetas pequeñas en mayúsculas (*kickers* o *eyebrows*) encima de los encabezados `h1`, `h2` o `h3`.
- **Don't** usar barras de color en un solo borde (`border-left`) sobre cajas redondeadas ni combinar borde de `1px` con sombra difusa (*ghost cards*).
- **Don't** exponer tokens, direcciones IP ni huellas de dispositivo en vistas accesibles al rol `empleado`.
