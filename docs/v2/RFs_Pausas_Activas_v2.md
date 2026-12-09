# Requisitos y Arquitectura v2 — Pausas Activas + Panel Web PHP

**Versión:** 2.0 · **Fecha:** 2026-12-03  
**Stack:** C# (.NET 10, WinForms) + Web Admin / API REST en PHP 8.x

---

## 1. Resumen del cambio respecto a v1.0

En la v1.0 ([RFs_Pausas_Activas.md](../v1/RFs_Pausas_Activas.md)), la aplicación leía `config.json` solo al arrancar y mantenía fijos la duración (`5 min`), posposición (`10 min`) y máximo de posposiciones (`2`).  

En la **v2.0** se agrega:
1. **Panel Web y API en PHP (`web/`)** para que el administrador configure horarios, días laborables y lapsos de tiempo desde una interfaz amigable.
2. **Sincronización y recarga en caliente en la App (.NET 10)** para descargar la configuración desde la API PHP, recibir notificaciones *push* cuando el administrador guarda cambios y aplicarlos sin reiniciar la aplicación.

---

## 2. Requerimientos — Parte Web / API (PHP)

| ID | Requisito | Implementación |
|---|---|---|
| **RF-WEB-01** | Autenticación de administrador con sesión segura y protección CSRF. | `web/login.php`, `web/logout.php`, `web/lib/Auth.php` |
| **RF-WEB-02** | Configuración de `horasPausa` (`HH:mm`) mediante generador por rango/intervalo o edición individual. | `web/index.php`, `web/assets/app.js` |
| **RF-WEB-03** | Selección de `diasLaborables` en español mapeados a `System.DayOfWeek` (`Monday`…`Sunday`). | `web/index.php`, `web/lib/RepositorioConfig.php` |
| **RF-WEB-04** | Configuración de lapsos: `duracionSegundos` (`5–3600`), `posponerMinutos` (`1–60`) y `maxPosposiciones` (`0–10`). | `web/index.php`, `web/lib/RepositorioConfig.php` |
| **RF-WEB-05** | Versionado incremental (`version`) y validación estricta antes de persistir. | `web/lib/RepositorioConfig.php` |
| **RF-WEB-06** | Endpoint `GET /api/configuracion.php` autenticado con `X-Api-Key` (o `Bearer`), soporte `ETag`. | `web/api/configuracion.php` |
| **RF-WEB-07** | Endpoint `POST /api/clientes.php` para registrar/actualizar la URL de notificación de cada equipo. | `web/api/clientes.php` |
| **RF-WEB-08** | Notificación `POST` automática a todos los clientes registrados cada vez que se guarda la configuración. | `web/lib/NotificadorClientes.php` |

---

## 3. Requerimientos y Módulos — Servicio / App (.NET 10)

| ID | Requisito | Módulo(s) |
|---|---|---|
| **RF-APP-01** | Lectura de enlace a la API (`api.json`: `urlBaseApi`, `apiKey`, `puertoEscuchaLocal`, `intervaloRespaldoSegundos`). | `src/PausasActivas/ConfiguracionApi.cs`, `src/PausasActivas/api.json` |
| **RF-APP-02** | Modelo ampliado con `DuracionSegundos`, `PosponerMinutos`, `MaxPosposiciones` y `Version`. | `src/PausasActivas.Nucleo/ConfiguracionApp.cs`, `ConstantesPausa.cs` |
| **RF-APP-03** | Validación unificada desde archivo o JSON remoto (`LeerDesdeJson`), compatible con `config.json` v1. | `src/PausasActivas.Nucleo/LectorConfiguracion.cs` |
| **RF-APP-04** | Descarga inicial desde PHP con fallback en cascada: API PHP → caché `%LOCALAPPDATA%\PausasActivas\config.cache.json` → `config.json` → valores por defecto. | `src/PausasActivas/ClienteConfiguracionApi.cs`, `Program.cs` |
| **RF-APP-05** | Receptor HTTP local (`POST /api/notificar` autenticado con `X-Api-Key`) que responde `202 Accepted` y dispara la descarga desde PHP. | `src/PausasActivas/ServidorNotificaciones.cs` |
| **RF-APP-06** | Polling periódico de respaldo por si el equipo estuvo apagado o sin conectividad al momento del push. | `src/PausasActivas/ClienteConfiguracionApi.cs` |
| **RF-APP-07** | Recarga en caliente en el hilo UI, botón de bandeja *"Sincronizar ahora"* y contador/posposición dinámicos. | `AplicacionBandeja.cs`, `MotorPausas.cs`, `IPresentadorPausa.cs`, `VentanaPausa.cs` |

---

## 4. Cómo ejecutar en local (desarrollo / pruebas)

1. **Levantar la Web PHP:**
   ```pwsh
   php -S 127.0.0.1:8080 -t web
   ```
   - Panel admin: `http://127.0.0.1:8080/login.php` (usuario por defecto: `admin`, contraseña: `admin123`, API key: `pausas-activas-dev-key-2026`, configurables en `web/config/app.php` o variables de entorno `PAUSAS_ADMIN_USER`, `PAUSAS_ADMIN_PASS`, `PAUSAS_API_KEY`).

2. **Ejecutar la App de escritorio:**
   - Verifica `src/PausasActivas/api.json` (`urlBaseApi`: `http://127.0.0.1:8080`, `apiKey` coincidente, `puertoEscuchaLocal`: `5055`).
   - Compila y ejecuta:
     ```pwsh
     dotnet run --project src/PausasActivas/PausasActivas.csproj
     ```
   - Al arrancar, la app descarga la configuración desde PHP y se registra automáticamente en el panel bajo **Servicios / Equipos**.

3. **Ejecutar pruebas:**
   ```pwsh
   dotnet test PausasActivas.slnx
   ```
