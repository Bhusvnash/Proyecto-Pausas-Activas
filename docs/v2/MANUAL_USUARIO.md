# Manual de Usuario — Sistema de Pausas Activas SST

**Versión:** 2.0  
**Dirigido a:** Administradores SST y usuarios de la plataforma

---

## Índice

1. [Introducción](#1-introducción)
2. [Perfiles de acceso al panel web](#2-perfiles-de-acceso-al-panel-web)
3. [Manual para el Administrador (Panel Web)](#3-manual-para-el-administrador-panel-web)
   - [3.1 Inicio de sesión](#31-inicio-de-sesión)
   - [3.2 Navegación principal](#32-navegación-principal)
   - [3.3 Configuración de Horarios y pausas](#33-configuración-de-horarios-y-pausas)
   - [3.4 Computadores vinculados y pruebas de alerta SST](#34-computadores-vinculados-y-pruebas-de-alerta-sst)
   - [3.5 Descarga del aplicativo para nuevos equipos](#35-descarga-del-aplicativo-para-nuevos-equipos)
4. [Manual para el Usuario (Panel Web)](#4-manual-para-el-usuario-panel-web)
5. [Manual del Aplicativo de Escritorio (`PausasActivas.exe`)](#5-manual-del-aplicativo-de-escritorio-pausasactivasexe)
   - [5.1 Instalación en el equipo](#51-instalación-en-el-equipo)
   - [5.2 Apartado «Estado y conexión»](#52-apartado-estado-y-conexión)
   - [5.3 Menú de la bandeja del sistema](#53-menú-de-la-bandeja-del-sistema)
   - [5.4 Durante una pausa activa](#54-durante-una-pausa-activa)
6. [Preguntas frecuentes y soporte](#6-preguntas-frecuentes-y-soporte)

---

## 1. Introducción

El sistema **Pausas Activas SST** facilita la gestión y realización de pausas activas durante la jornada laboral. La solución ya se encuentra desplegada y configurada para operar de forma centralizada mediante dos componentes:

1. **Panel Web de Pausas Activas:** plataforma en línea desde donde se administran los horarios, los días laborables y las reglas de cada pausa.
2. **Aplicativo de Escritorio (`PausasActivas.exe`):** aplicación instalada en cada computador Windows que se conecta automáticamente con la plataforma web (utilizando la dirección fija del servidor ya configurada) y muestra las pausas activas en pantalla a las horas definidas.

---

## 2. Perfiles de acceso al panel web

El panel web cuenta con dos perfiles con permisos diferenciados:

| Acción disponible | Administrador | Usuario |
|---|:---:|:---:|
| Ingresar al panel web con usuario y contraseña | Sí | Sí |
| Consultar y editar **Horarios y pausas** | Sí | Sí |
| Guardar cambios y aplicarlos a los equipos | Sí | Sí |
| Ver y gestionar **Computadores vinculados** | Sí | No |
| Verificar conexión en vivo y **Lanzar alerta SST** | Sí | No |
| Consultar la **Clave de conexión (API Key)** | Sí | No |
| Descargar el aplicativo de escritorio (`.zip` / `.exe`) | Sí | No |

> Las credenciales de acceso para cada perfil son entregadas por el área de sistemas o el responsable de SST.

---

## 3. Manual para el Administrador (Panel Web)

### 3.1 Inicio de sesión

1. Abre tu navegador web e ingresa a la dirección del panel de **Pausas Activas** entregada por tu organización.
2. Escribe tu **Usuario** y **Contraseña** de administrador.
3. Haz clic en **Entrar al horario**.
4. En la parte superior derecha podrás confirmar tu sesión activa y cerrar sesión en cualquier momento mediante el enlace **Cerrar sesión**.

---

### 3.2 Navegación principal

Al ingresar como administrador encontrarás una barra de navegación superior dividida en tres apartados:

1. **Horarios y pausas:** permite definir a qué horas, en qué días y bajo qué reglas aparecerán las pausas activas.
2. **Computadores vinculados:** muestra cuántos equipos están registrados, permite verificar en tiempo real si están conectados y lanzar alertas SST de prueba.
3. **Descargar aplicativo (.exe):** ofrece el instalador ya configurado y listo para usar en nuevos computadores, junto con la clave de conexión.

> Puedes alternar entre pestañas libremente sin perder cambios pendientes en el formulario de horarios.

---

### 3.3 Configuración de Horarios y pausas

Desde esta pantalla se controla la programación que recibirán todas las computadoras:

1. **A qué horas aparece la pausa:**
   - **Grilla de horarios (Mañana / Tarde):** haz clic en cada hora para activarla (marcada con pausa) o desactivarla (sin pausa).
   - **Horarios habituales (bloques guardados):** selecciona un bloque predefinido para cargarlo de inmediato, o pulsa **+ Agregar bloque** para crear, editar o eliminar horarios frecuentes (por ejemplo, por turno o área).
   - **Otra hora:** si necesitas una hora específica fuera de la grilla, selecciónala en el campo de hora y pulsa **Añadir esa hora**.
   - **Quitar todas las horas:** limpia la selección actual para definir un horario nuevo desde cero.

2. **Qué días de la semana:**
   - Marca los días laborables (de Lunes a Domingo). En los días que no estén seleccionados no se mostrarán pausas.

3. **Cómo es cada pausa:**
   - **Duración:** elige `3 minutos`, `5 minutos` (recomendado en oficina), `10 minutos`, `Prueba corta (15 segundos)` u **Otra** (de 1 a 60 minutos).
   - **Si pospone, cuántos minutos espera:** indica cuántos minutos pasarán antes de volver a mostrar la pausa cuando un colaborador pulse *Posponer* (1 a 60 minutos).
   - **Veces que puede posponer:** define el máximo de aplazamientos permitidos por pausa (`0` impide posponer).

4. **Guardar y aplicar:**
   - En la parte superior verás un resumen en texto claro de cómo quedará la jornada y un aviso si tienes cambios pendientes por guardar.
   - Usa **Descartar cambios** si deseas volver a la última configuración guardada.
   - Pulsa **Guardar y aplicar a las computadoras** para guardar los cambios. Los equipos conectados recibirán la nueva configuración automáticamente sin necesidad de reiniciar la aplicación.

---

### 3.4 Computadores vinculados y pruebas de alerta SST

Este apartado está reservado al administrador para supervisar los equipos y realizar pruebas:

1. **Estado de conexión en tiempo real:**
   - Al entrar en la pestaña, la plataforma verifica automáticamente cada computador registrado:
     - **● Conectado:** el aplicativo está abierto y listo para recibir horarios y alertas.
     - **○ Desconectado:** el computador está apagado, el aplicativo está cerrado o sin conexión con el servidor.
   - Puedes actualizar el estado en cualquier momento pulsando **Verificar conexión**.

2. **Acciones por computador:**
   - **Lanzar alerta SST:** muestra de inmediato la ventana de pausa activa en ese computador con la configuración actual guardada en el panel.
   - **Sincronizar horario:** envía una solicitud al equipo para que actualice su horario en ese momento.

3. **Historial de computadoras registradas:**
   - Muestra el listado de equipos vinculados, cuándo se conectaron por última vez y si recibieron el último aviso de horario.
   - Puedes pulsar **Comprobar si reciben el horario** para validar todos los equipos, o **Quitar de la lista** para eliminar un registro que ya no se utilice.

---

### 3.5 Descarga del aplicativo para nuevos equipos

El ejecutable ya está compilado y preparado para funcionar en Windows 10 y Windows 11 sin requerir instalaciones adicionales. Desde la pestaña **Descargar aplicativo (.exe)** dispones de:

1. **Paquete listo para otras computadoras (`.zip`) — Opción recomendada:**
   - Incluye el ejecutable `PausasActivas.exe`, la configuración ya apuntando a la dirección fija del servidor web, la clave de conexión y el horario vigente.
   - Solo pulsa **Descargar paquete listo (.zip)** y entrega el archivo al equipo donde se instalará.

2. **Solo el ejecutable (`.exe`):**
   - Descarga únicamente `PausasActivas.exe` (útil si el equipo ya tiene su configuración previa o si se desea ingresar la clave manualmente desde la app).

3. **Clave de conexión (API Key):**
   - Visible mediante el botón **Mostrar / Ocultar** y copiable con **Copiar API Key**, en caso de que necesites ingresarla manualmente en la ventana de conexión del aplicativo.

---

## 4. Manual para el Usuario (Panel Web)

El perfil **Usuario** permite gestionar únicamente la programación de pausas activas de forma sencilla y segura:

1. Ingresa a la dirección del panel web con tu **Usuario** y **Contraseña**.
2. Accederás directamente al apartado **Horarios y pausas**.
3. Desde allí podrás:
   - Activar o quitar horas en la grilla, usar bloques guardados o añadir horas puntuales.
   - Marcar los días laborables.
   - Elegir la duración de cada pausa y las reglas del botón *Posponer*.
   - Pulsar **Guardar y aplicar a las computadoras** para que el nuevo horario entre en vigencia.
4. Al finalizar, puedes cerrar tu sesión desde **Cerrar sesión** en la esquina superior derecha.

> Los apartados de **Computadores vinculados**, **Clave de conexión** y **Descarga del aplicativo** son exclusivos del perfil Administrador.

---

## 5. Manual del Aplicativo de Escritorio (`PausasActivas.exe`)

### 5.1 Instalación en el equipo

El aplicativo ya viene listo y preconfigurado con la dirección fija del servidor:

1. Descarga el archivo **PausasActivas-Windows.zip** (proporcionado por el administrador).
2. Descomprime todos los archivos en una carpeta fija del computador (por ejemplo, `C:\PausasActivas`).
3. Haz doble clic en **`PausasActivas.exe`**.
4. Si Windows muestra un aviso de permiso de red (Firewall), selecciona **Permitir acceso** para que el equipo pueda recibir las actualizaciones y alertas SST.
5. A partir de ese momento, el programa quedará configurado para **iniciar automáticamente con Windows** de forma silenciosa en la bandeja del sistema (junto al reloj).

---

### 5.2 Apartado «Estado y conexión»

La aplicación cuenta con una ventana propia para comprobar en cualquier momento que el equipo está conectado con el panel web y ver qué horario tiene activo.

#### Cómo abrirla
- Al ejecutar `PausasActivas.exe` manualmente.
- Haciendo **doble clic** sobre el icono de **Pausas Activas** en la bandeja del sistema (junto al reloj de Windows).
- Haciendo **clic derecho** en el icono de la bandeja y seleccionando **Estado y conexión…**.

#### Qué muestra esta ventana

1. **Conexión con el panel web:**
   - **Indicador de estado:**
     - **● CONECTADO:** el computador está comunicado con la plataforma y recibiendo el horario vigente.
     - **○ SIN CONEXIÓN:** no se pudo establecer comunicación con el servidor en ese momento (el mensaje inferior explica el motivo).
     - **… VERIFICANDO:** comprobando la conexión.
   - **URL del servidor web y API Key:** ya vienen diligenciadas con la dirección fija y la clave correspondiente. Solo en caso de que el administrador indique un cambio de clave, se puede actualizar aquí y pulsar **Guardar y conectar**.

2. **Configuración activa cargada:**
   - Muestra la versión actual del horario, la duración de cada pausa, las reglas de posposición, las horas programadas y los días laborables activos en ese computador.

3. **Botones disponibles:**
   - **Verificar conexión ahora:** comprueba de inmediato la comunicación con el panel web y descarga cualquier cambio reciente.
   - **Probar alerta SST aquí:** abre la ventana de pausa activa al instante para verificar que se visualiza y suena correctamente.
   - **Ocultar en bandeja:** minimiza la ventana para que el programa continúe trabajando en segundo plano. *(Pulsar la `X` de esta ventana también la oculta en la bandeja sin cerrar la aplicación).*

---

### 5.3 Menú de la bandeja del sistema

Al hacer clic derecho sobre el icono de **Pausas Activas** junto al reloj de Windows verás tres opciones:

- **Estado y conexión…:** abre la ventana descrita anteriormente.
- **Sincronizar ahora:** actualiza de inmediato el horario desde el panel web.
- **Salir:** cierra por completo la aplicación por el resto de la sesión (volverá a abrirse automáticamente al iniciar sesión en Windows o al abrirla manualmente).

---

### 5.4 Durante una pausa activa

Cuando llega una hora programada en un día laborable (y la sesión de Windows está activa y desbloqueada):

1. **Aparición automática:** se abre la ventana de pausa activa centrada y al frente en el monitor principal con el contador regresivo en marcha.
2. **Secuencia automática de ejercicios:**
   - Cada pausa inicia siempre en la **imagen 1**.
   - **Cada minuto (60 segundos)** avanza automáticamente a la siguiente imagen de ejercicios (`1 → 2 → 3 → 4 → 5…`). Si la pausa dura más minutos que la cantidad de imágenes disponibles, la secuencia vuelve a iniciar desde la imagen 1.
3. **Opciones durante la pausa:**
   - **Posponer (N):** cierra temporalmente la ventana y la vuelve a abrir pasados los minutos configurados. El número entre paréntesis indica cuántos aplazamientos quedan disponibles.
   - **Saltar** *(o `Alt + F4`)*: omite la pausa actual hasta la siguiente hora programada.
4. **Finalización:**
   - Cuando el contador llega a **`00:00`**, suena una alerta sonora breve y aparece el botón **Terminé** para cerrar la ventana y continuar con el trabajo.
5. **Equipo bloqueado o suspendido:**
   - Si el computador estaba bloqueado o suspendido a la hora de la pausa, esta no se acumula ni aparece atrasada al regresar; simplemente se espera a la siguiente hora programada.

---

## 6. Preguntas frecuentes y soporte

- **¿Qué pasa si se cae momentáneamente el internet o el servidor web?**  
  El aplicativo conserva en el equipo la última configuración descargada y sigue mostrando las pausas con normalidad. Apenas se restablezca la conexión, volverá a sincronizar automáticamente.

- **En el panel web mi equipo aparece «○ Desconectado», ¿qué debo revisar?**  
  1. Confirma que el icono de **Pausas Activas** esté visible en la bandeja del sistema.  
  2. Haz doble clic en el icono para abrir **Estado y conexión** y pulsa **Verificar conexión ahora**.  
  3. Si sigue sin conectar, informa al área de sistemas para verificar los permisos de red del equipo.

- **Cerré la ventana de «Estado y conexión» con la X, ¿se cerró el programa?**  
  No. Cerrar esa ventana solo la oculta en la bandeja del sistema para que no estorbe. El programa continúa activo en segundo plano.

- **¿Por qué no apareció la alerta SST cuando la lancé desde el panel web?**  
  Si el computador destino tiene la sesión de Windows bloqueada (`Win + L`), el sistema protege la sesión y no abre la ventana hasta que el equipo esté desbloqueado.
