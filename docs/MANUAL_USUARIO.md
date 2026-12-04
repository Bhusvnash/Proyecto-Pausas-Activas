# Manual de Usuario y Administrador — Pausas Activas SST

**Versión:** 2.0 · **Fecha:** 2026-12-04  
**Componentes:** Panel Web de Administración (PHP 8.x) + Aplicativo de Escritorio Windows (`PausasActivas.exe`, .NET 10)

---

## Índice

1. [Descripción general del sistema](#1-descripción-general-del-sistema)
2. [Roles y permisos](#2-roles-y-permisos)
3. [Manual del Administrador — Panel Web](#3-manual-del-administrador--panel-web)
   - [3.1 Inicio de sesión](#31-inicio-de-sesión)
   - [3.2 Navegación principal (Navbar)](#32-navegación-principal-navbar)
   - [3.3 Horarios y pausas](#33-horarios-y-pausas)
   - [3.4 Computadores vinculados (Conexión y pruebas SST)](#34-computadores-vinculados-conexión-y-pruebas-sst)
   - [3.5 Descargar aplicativo (.exe) y API Key](#35-descargar-aplicativo-exe-y-api-key)
   - [3.6 Despliegue en red local (varias computadoras)](#36-despliegue-en-red-local-varias-computadoras)
4. [Manual del Usuario — Panel Web (Rol Usuario)](#4-manual-del-usuario--panel-web-rol-usuario)
5. [Manual del Aplicativo de Escritorio (`PausasActivas.exe`)](#5-manual-del-aplicativo-de-escritorio-pausasactivasexe)
   - [5.1 Instalación y primer arranque](#51-instalación-y-primer-arranque)
   - [5.2 Apartado «Estado y conexión» en la aplicación](#52-apartado-estado-y-conexión-en-la-aplicación)
   - [5.3 Uso desde la bandeja del sistema](#53-uso-desde-la-bandeja-del-sistema)
   - [5.4 Cómo funciona la ventana de pausa activa](#54-cómo-funciona-la-ventana-de-pausa-activa)
6. [Solución de problemas frecuentes](#6-solución-de-problemas-frecuentes)

---

## 1. Descripción general del sistema

El sistema **Pausas Activas SST** recuerda a los colaboradores realizar estiramientos y ejercicios breves durante la jornada laboral. Está compuesto por dos piezas que trabajan juntas:

1. **Panel Web (`web/`):** interfaz en navegador desde donde se definen los horarios, días laborables y reglas de duración/posposición, y desde donde el administrador supervisa los equipos vinculados, lanza alertas SST de prueba y descarga el ejecutable listo para instalar.
2. **Aplicativo de Escritorio (`PausasActivas.exe`):** programa ligero para Windows 10/11 que corre en la bandeja del sistema, descarga automáticamente la configuración del panel web, escucha avisos en tiempo real y muestra la ventana de ejercicios a las horas programadas.

---

## 2. Roles y permisos

El panel web cuenta con dos roles configurados en `web/config/app.php`:

| Funcionalidad | Administrador (`admin`) | Usuario (`usuario`) |
|---|---|---|
| Iniciar sesión en el panel web | Sí | Sí |
| Ver y editar **Horarios y pausas** | Sí | Sí |
| Ver pestaña **Computadores vinculados** | Sí | No |
| Verificar conexión y **Lanzar alerta SST** | Sí | No |
| Ver/copiar la **API Key** del servidor | Sí | No |
| Descargar **Paquete (.zip)** o **`PausasActivas.exe`** | Sí | No |

### Credenciales por defecto (desarrollo)

| Rol | Usuario | Contraseña | Variables de entorno opcionales |
|---|---|---|---|
| Administrador | `admin` | `admin123` | `PAUSAS_ADMIN_USER`, `PAUSAS_ADMIN_PASS`, `PAUSAS_ADMIN_PASS_HASH` |
| Usuario | `usuario` | `usuario123` | `PAUSAS_USER_NAME`, `PAUSAS_USER_PASS`, `PAUSAS_USER_PASS_HASH` |

> **Importante:** Antes de usar el sistema en producción, cambia las contraseñas y la `api_key` en `web/config/app.php` (o mediante variables de entorno del servidor).

---

## 3. Manual del Administrador — Panel Web

### 3.1 Inicio de sesión

1. Abre el navegador y entra a la dirección del servidor, por ejemplo `http://127.0.0.1:8080/login.php` (o la IP del servidor en red local, ej. `http://192.168.1.10:8080/login.php`).
2. Ingresa el usuario y contraseña de administrador (`admin` / `admin123` por defecto).
3. Pulsa **Entrar al horario**.
4. En la esquina superior derecha verás tu sesión (`Sesión de admin (Administrador)`) y el enlace **Cerrar sesión**.

---

### 3.2 Navegación principal (Navbar)

Al ingresar como administrador, debajo del encabezado verde verás la barra de navegación con tres pestañas:

1. **Horarios y pausas:** configuración principal de horas, días, duración y posposición.
2. **Computadores vinculados:** muestra un contador con los equipos registrados, su estado de conexión en tiempo real y controles para pruebas SST.
3. **Descargar aplicativo (.exe):** acceso a la API Key y descarga del ejecutable individual o del paquete `.zip` preconfigurado.

> Cambiar de pestaña es instantáneo y conserva cualquier cambio sin guardar que tengas en el formulario de horarios.

---

### 3.3 Horarios y pausas

En esta pestaña defines el comportamiento de las pausas para todos los equipos:

1. **A qué horas aparece la pausa:**
   - **Grilla de horarios (Mañana / Tarde):** haz clic sobre cualquier hora para activarla o desactivarla.
   - **Horarios habituales (reglas guardadas):** puedes aplicar plantillas rápidas o crear/editar bloques propios con el botón **+ Agregar bloque** (nombre del bloque o empresa, horas, días y lapsos).
   - **Otra hora:** si necesitas una hora que no está en la grilla (por ejemplo `10:35`), selecciónala en el selector de hora y pulsa **Añadir esa hora**.
   - **Quitar todas las horas:** limpia la selección actual para empezar de cero.

2. **Qué días de la semana:**
   - Marca los días laborables (Lunes a Domingo). En los días sin marcar, la aplicación permanece en silencio.

3. **Cómo es cada pausa:**
   - **Duración:** elige entre `3 minutos`, `5 minutos` (habitual en oficina), `10 minutos`, `Prueba corta (15 segundos)` u **Otra** (en minutos, de 1 a 60).
   - **Si pospone, cuántos minutos espera:** tiempo (1 a 60 minutos) antes de reabrir la pausa cuando el colaborador pulsa *Posponer*.
   - **Veces que puede posponer:** de `0` (deshabilita el botón Posponer) hasta `10`.

4. **Guardar y aplicar:**
   - En la parte superior verás un resumen en texto claro de cómo quedará la jornada y un aviso si tienes cambios sin guardar.
   - Usa **Descartar cambios** para volver a la última configuración guardada.
   - Pulsa **Guardar y aplicar a las computadoras**: el sistema valida los datos, incrementa la versión de la configuración y notifica automáticamente a las computadoras conectadas para que descarguen los nuevos ajustes sin reiniciar el programa.

---

### 3.4 Computadores vinculados (Conexión y pruebas SST)

Esta pestaña es exclusiva del administrador y se divide en dos bloques:

#### A. Conexión en tiempo real y pruebas SST
- Al abrir esta pestaña, el panel consulta automáticamente cada equipo vinculado y muestra su estado:
  - **● Conectado:** `PausasActivas.exe` está abierto y respondiendo en ese equipo.
  - **○ Desconectado:** el equipo está apagado, el programa está cerrado o el Firewall bloquea el puerto `5055`.
- **Botones por equipo:**
  - **Lanzar alerta SST:** envía la configuración vigente del panel y abre de inmediato la ventana de pausa activa en la pantalla de esa computadora. *(Ideal para validar que el equipo recibe alertas y probar la visualización sin esperar a la hora programada).*
  - **Sincronizar horario:** indica a ese equipo que descargue la última versión del horario.
- **Botones superiores y vinculación manual:**
  - **Verificar conexión:** vuelve a comprobar el estado en vivo de todos los equipos.
  - **Vincular este PC (127.0.0.1:5055):** registra rápidamente el computador local donde corre el servidor web para pruebas rápidas.
  - **Vincular otro PC manualmente:** despliega un formulario para añadir un equipo por su IP en red local (ej. `http://192.168.1.50:5055/api/notificar`). *Nota: no uses `0.0.0.0`; siempre indica una IP real (`127.0.0.1` o `192.168.x.x`).*

#### B. Historial de computadoras registradas
- Muestra la lista de equipos registrados, cuándo fueron vistos por última vez y el resultado del último aviso enviado.
- **Comprobar si reciben el horario:** envía una notificación de prueba a todos los equipos de la lista.
- **Quitar de la lista:** elimina un equipo del listado (si vuelven a abrir el programa en ese PC, se volverá a registrar automáticamente).

---

### 3.5 Descargar aplicativo (.exe) y API Key

En esta pestaña obtienes todo lo necesario para instalar el programa en los equipos de la empresa:

1. **Clave de conexión (API Key):**
   - Aparece oculta por seguridad.
   - Usa **Mostrar / Ocultar** para verla o **Copiar API Key** para llevarla al portapapeles y pegarla en el aplicativo si realizas una configuración manual.

2. **Paquete listo para otras computadoras (`.zip`) — Recomendado:**
   - Escribe en **Dirección del servidor que usarán los equipos** la URL accesible desde la red local (por ejemplo `http://192.168.1.10:8080`).
   - Pulsa **Descargar paquete listo (.zip)**.
   - Se descargará `PausasActivas-Windows.zip` con todo preconfigurado:
     - `PausasActivas.exe` (ejecutable autocontenido; no requiere instalar .NET).
     - `api.json` ya configurado con la URL del servidor y la `API Key`.
     - `config.json` con el horario vigente como respaldo inicial.
     - `LEEME.txt` con las instrucciones rápidas.

3. **Solo el ejecutable (`.exe`):**
   - Descarga únicamente `PausasActivas.exe`. Si se ejecuta sin `api.json` al lado, el administrador puede escribir la URL y la API Key directamente desde la ventana **Estado y conexión** de la app.

---

### 3.6 Despliegue en red local (varias computadoras)

1. **En el PC servidor (donde vive la web PHP):**
   - Inicia PHP escuchando en todas las interfaces de red (o usa Apache/Laragon configurado en la IP de la red):
     ```pwsh
     php -S 0.0.0.0:8080 -t web
     ```
   - Permite el puerto TCP `8080` de entrada en el Firewall de Windows del servidor.
   - Consulta la IP local del servidor (ej. con `ipconfig`, por ejemplo `192.168.1.10`).

2. **En cada computador cliente:**
   - Descarga el **Paquete listo (.zip)** desde la pestaña **Descargar aplicativo (.exe)** indicando `http://192.168.1.10:8080` como dirección del servidor.
   - Descomprime en una carpeta fija (ej. `C:\PausasActivas`) y ejecuta `PausasActivas.exe`.
   - Acepta el permiso de Firewall de Windows (puerto TCP `5055` en red privada) para que el servidor pueda verificar conexión y enviar alertas SST al instante.
   - El equipo aparecerá automáticamente en la pestaña **Computadores vinculados** del administrador.

3. **Actualizar el ejecutable tras cambios en el código:**
   - Desde la raíz del proyecto ejecuta:
     ```pwsh
     powershell -ExecutionPolicy Bypass -File scripts\publicar_exe.ps1
     ```
   - Esto regenera `web/descargas/PausasActivas.exe` listo para descarga inmediata.

---

## 4. Manual del Usuario — Panel Web (Rol Usuario)

El rol **Usuario** está pensado para encargados de SST o supervisores que solo necesitan ajustar horarios y tiempos de las pausas sin acceder a configuraciones técnicas ni a la gestión de equipos.

1. Ingresa en `login.php` con tu cuenta de usuario (por defecto `usuario` / `usuario123`).
2. Verás directamente el panel de **Horarios y pausas** (sin barra de administración ni secciones técnicas).
3. Puedes:
   - Activar o desactivar horas de pausa en la grilla o añadir horas específicas.
   - Crear, aplicar o editar bloques de horarios habituales.
   - Seleccionar los días laborables.
   - Ajustar la duración de cada pausa, el tiempo de posposición y la cantidad máxima de posposiciones.
   - Pulsar **Guardar y aplicar a las computadoras** para que los cambios queden vigentes.
4. Por seguridad, el rol Usuario no tiene acceso a la lista de computadores, pruebas remotas, API Key ni descarga del aplicativo. Si necesitas vincular equipos o descargar el instalador, solicítalo al administrador.

---

## 5. Manual del Aplicativo de Escritorio (`PausasActivas.exe`)

### 5.1 Instalación y primer arranque

1. Si descargaste `PausasActivas-Windows.zip`, descomprime **todos los archivos** juntos en una carpeta fija (por ejemplo `C:\PausasActivas`).
2. Haz doble clic en `PausasActivas.exe`.
3. En el primer arranque:
   - La aplicación se registra automáticamente en el inicio de Windows (`HKCU\Software\Microsoft\Windows\CurrentVersion\Run` con el parámetro `--bandeja`), de modo que en futuros inicios de sesión arrancará en silencio en la bandeja del sistema.
   - Como la abriste manualmente, se mostrará la ventana **Estado y conexión** para que confirmes que quedó conectada al servidor.

---

### 5.2 Apartado «Estado y conexión» en la aplicación

Puedes abrir esta ventana en cualquier momento de tres formas:
- Al abrir `PausasActivas.exe` manualmente.
- Haciendo **doble clic** sobre el icono de **Pausas Activas** en la bandeja del sistema (junto al reloj de Windows).
- Haciendo **clic derecho** sobre el icono de la bandeja → **Estado y conexión…**.

La ventana tiene dos secciones:

#### 1. Conexión con el panel web (PHP)
- **Indicador de estado:**
  - **● CONECTADO:** el equipo se comunicó correctamente con la web PHP, descargó la configuración y quedó vinculado.
  - **○ SIN CONEXIÓN:** no se pudo alcanzar la URL configurada o la API Key no coincide. El texto inferior indica el motivo exacto.
  - **… VERIFICANDO:** consulta en curso.
- **URL del servidor web:** dirección del panel PHP (ej. `http://127.0.0.1:8080` en pruebas locales o `http://192.168.1.10:8080` en red local).
- **API Key:** clave de conexión proporcionada por el administrador (disponible en la pestaña *Descargar aplicativo* del panel web).
- **Guardar y conectar:** guarda los cambios en `api.json`, descarga la configuración actual del servidor y vincula el equipo en el panel web sin necesidad de reiniciar la aplicación.

#### 2. Configuración activa cargada
- Muestra un resumen de lectura con la configuración que está aplicando el programa en ese momento:
  - Versión (`v1`, `v2`, …), duración en segundos, minutos de posposición y máximo de posposiciones.
  - Lista de **horarios** programados.
  - **Días** laborables activos.

#### Botones inferiores
- **Verificar conexión ahora:** comprueba en ese instante la comunicación con la web y vuelve a sincronizar el horario.
- **Probar alerta SST aquí:** abre inmediatamente la ventana de pausa activa en tu pantalla para comprobar imágenes, contador y sonido.
- **Ocultar en bandeja:** oculta la ventana y deja el programa trabajando en segundo plano. *(Pulsar la `X` de esta ventana también la oculta en la bandeja; no cierra el programa).*

---

### 5.3 Uso desde la bandeja del sistema

Al hacer clic derecho sobre el icono de **Pausas Activas** en la bandeja del sistema verás:

- **Estado y conexión…:** abre la ventana de conexión y configuración activa.
- **Sincronizar ahora:** descarga inmediatamente la configuración más reciente desde el panel web.
- **Salir:** cierra por completo la aplicación (incluyendo cualquier ventana abierta). Volverá a ejecutarse en el próximo inicio de sesión o cuando la abras de nuevo.

---

### 5.4 Cómo funciona la ventana de pausa activa

Cuando llega una hora programada en un día laborable (y la sesión de Windows está desbloqueada):

1. **Aparición:** la ventana aparece centrada y siempre al frente en el monitor principal con el contador regresivo corriendo.
2. **Secuencia de imágenes cada minuto:**
   - Cada pausa inicia siempre en la **imagen 1** del banco de ejercicios.
   - **Cada 60 segundos** cambia automáticamente a la siguiente imagen (`1 → 2 → 3 → 4 → 5…`). Si la pausa dura más minutos que el total de imágenes disponibles, la secuencia vuelve a iniciar desde la imagen 1.
3. **Botones durante el contador:**
   - **Posponer (N):** cierra la ventana y la vuelve a abrir después de los minutos configurados (por defecto 10 minutos), descontando un intento. Al agotarse los intentos (o si el máximo es `0`), el botón queda deshabilitado.
   - **Saltar** (o `Alt + F4`): omite la pausa actual hasta la siguiente hora programada.
4. **Al terminar el contador (`00:00`):**
   - Suena el aviso de finalización (`fin.wav`), se ocultan *Posponer* y *Saltar*, y aparece el botón **Terminé** para cerrar la ventana.
5. **Sesión bloqueada o equipo suspendido:**
   - Si el equipo está bloqueado (`Win + L`) o suspendido a la hora de la pausa, esa pausa se descarta silenciosamente y no aparecerá atrasada al volver.

---

## 6. Solución de problemas frecuentes

| Situación | Causa probable | Cómo resolverlo |
|---|---|---|
| En el panel web el PC aparece **○ Desconectado** | `PausasActivas.exe` está cerrado o el Firewall bloquea el puerto `5055`. | Verifica que el icono esté en la bandeja del sistema; si es otro PC en LAN, permite el puerto TCP `5055` en el Firewall de Windows. |
| La app muestra **○ SIN CONEXIÓN · HTTP 401** | La `API Key` de la app no coincide con la del servidor PHP. | Copia la API Key desde la pestaña **Descargar aplicativo (.exe)** del panel web, pégala en **Estado y conexión** y pulsa **Guardar y conectar**. |
| El servidor PHP está apagado al encender el PC | No hay conectividad con la web en ese momento. | La app sigue funcionando automáticamente usando su última caché guardada (`%LOCALAPPDATA%\PausasActivas\config.cache.json`), luego `config.json` local, o los valores por defecto. Cuando el servidor vuelva, sincronizará sola. |
| Al pulsar **Lanzar alerta SST** indica que la sesión está bloqueada | El equipo tiene la pantalla bloqueada (`Win + L`). | Desbloquea la sesión de Windows en ese equipo y vuelve a intentar. |
| Al descargar el `.zip` otros PCs no conectan | Se dejó `http://127.0.0.1:8080` en el campo de dirección del servidor. | En **Descargar aplicativo (.exe)** escribe la IP de red local del servidor (ej. `http://192.168.1.10:8080`) antes de descargar el `.zip`, y asegúrate de correr PHP en `0.0.0.0:8080`. |
