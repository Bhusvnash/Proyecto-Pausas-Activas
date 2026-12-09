
---

### 1. Arquitectura de Datos y Control de Acceso (RBAC)

| ID | Nombre | Descripción funcional |
| --- | --- | --- |
| **RF-01** | **Persistencia en Base de Datos** | El sistema debe migrar el almacenamiento actual a una base de datos relacional que gestione: **Usuarios** (credenciales y rol asignado), **Computadores** (nombre del equipo, dirección IP, puerto, estado de conexión y horario asignado), **Configuraciones de Pausas** (global e individual) y **Notificaciones/Alertas** (título, descripción, URL de imagen, tipo y registro de envíos). |
| **RF-02** | **Gestión de Roles y Permisos** | El sistema debe autenticar usuarios y restringir acciones según dos roles:<br>

<br>• **Rol Usuario (Operador SST):** Puede configurar horarios globales/individuales, lanzar pausas forzadas, y **crear y enviar notificaciones**.<br>

<br>• **Rol Administrador:** Posee todos los permisos del Usuario, más la facultad exclusiva de **crear y enviar alertas críticas** y visualizar información técnica de red (`IP:puerto`) y herramientas de diagnóstico. |
| **RF-03** | **Auto-registro de Equipos Cliente** | Cuando el aplicativo de escritorio (`.exe`) se ejecute en un computador de la red, debe enviarse automáticamente su nombre de equipo (`hostname`), `IP` y `puerto` al servidor para registrarse o actualizar su estado en la base de datos sin intervención manual en la web. |

---

### 2. Interfaz de Usuario (UI) y Navegación Administrativa

| ID | Nombre | Descripción funcional |
| --- | --- | --- |
| **RF-04** | **Panel Administrativo con Sidebar** | Reemplazar la barra de pestañas superior por un **menú de navegación lateral (`sidebar`)** tipo dashboard administrativo que organice el sistema en **3 vistas principales**:<br>

<br>1. **Horarios de Pausas**<br>

<br>2. **Panel de Control Rápido**<br>

<br>3. **Notificaciones y Alertas** |
| **RF-05** | **Limpieza de Lenguaje Técnico** | Eliminar mensajes de depuración, códigos de estado internos y etiquetas de desarrollo (ej. *"SOLO PARA PRUEBAS"*) de la interfaz general. Reemplazar la jerga técnica por mensajes claros orientados al usuario final, ocultando los datos de `IP:puerto` cuando la sesión pertenezca al **Rol Usuario**. |

---

### 3. Requerimientos por Vista

#### Vista 1: Configuración Global de Horarios de Pausas

| ID | Nombre | Descripción funcional |
| --- | --- | --- |
| **RF-06** | **Configuración y Actualización Global Única** | Permitir definir las franjas horarias (mañana/tarde), horas personalizadas, días activos de la semana, duración de la pausa y reglas de posposición mediante un **único botón de acción ("Guardar y aplicar a todos")**, el cual actualiza la base de datos y sincroniza el horario general con todos los equipos conectados. |

#### Vista 2: Panel de Control Rápido (Despacho y Edición por Equipo)

| ID | Nombre | Descripción funcional |
| --- | --- | --- |
| **RF-07** | **Acciones Masivas Globales (Cabecera)** | Mostrar en la parte superior del panel un bloque de control con **3 botones de disparo masivo** hacia todos los equipos conectados: **Lanzar Pausa a Todos**, **Enviar Notificación a Todos** y **Lanzar Alerta a Todos** (este último visible/habilitado únicamente para el rol **Administrador**). |
| **RF-08** | **Tarjetas Individuales por Computador (`Cards`)** | Listar cada computador registrado en formato de tarjeta (`card`) mostrando su nombre e indicador visual de estado (conectado/desconectado), acompañado de botones de acción individual para disparar exclusivamente a ese equipo: **Pausa**, **Notificación** y **Alerta** (según rol). |
| **RF-09** | **Personalización de Horario por Computador** | Incluir dentro de cada tarjeta de computador una opción para **modificar su horario de pausas de forma individual** (sobrescribiendo la configuración global únicamente para ese equipo y guardando dicha excepción en la base de datos). |

#### Vista 3: Gestión y Envío de Notificaciones y Alertas

| ID | Nombre | Descripción funcional |
| --- | --- | --- |
| **RF-10** | **Creación mediante Ventana Modal** | Disponer de un botón **"Crear"** que abra un **modal** con los campos:<br>

<br>• **Tipo:** Notificación o Alerta (opción de Alerta restringida a Administrador).<br>

<br>• **Título** (texto corto).<br>

<br>• **Descripción** (cuerpo del mensaje).<br>

<br>• **Imagen** (campo para pegar una **URL externa** con vista previa opcional). |
| **RF-11** | **Envío Selectivo o Masivo y Listado Historial** | Permitir enviar el mensaje recién creado (o reutilizar uno existente desde el listado/historial ubicado en la parte inferior de la vista) eligiendo como destino **un computador específico** o **todos los computadores conectados**, manteniendo en la parte inferior de la pantalla el listado de equipos disponibles/destinatarios para envío directo. |

---

### Resumen de Matriz de Permisos (Regla de Negocio)

| Acción / Elemento | Rol Usuario | Rol Administrador |
| --- | --- | --- |
| Configurar horarios globales e individuales | Sí | Sí |
| Lanzar **Pausa Forzada** (1 PC o Todos) | Sí | Sí |
| Crear y enviar **Notificaciones** (Modal con URL) | Sí | Sí |
| Crear y enviar **Alertas Críticas** (Modal con URL) | No | Sí |
| Ver datos técnicos (`IP:puerto` / diagnósticos) | No (Oculto) | Sí |
