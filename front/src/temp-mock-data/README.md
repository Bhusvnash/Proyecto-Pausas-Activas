# Datos JSON Temporales (`temp-mock-data`)

> **Carpeta temporal de desarrollo (fácil de eliminar):**
> Todos los archivos JSON de simulación viven únicamente dentro de `web/views/src/temp-mock-data/`.
> Siguen exactamente los mismos nombres de campos, rutas y códigos HTTP (`200`, `201`, `401`, `403`, `422`) definidos en `docs/v2/RFs_Pausas_Activas_v2.md` y `database/schema_v2_mysql.sql`.

## Cómo desconectar y eliminar esta carpeta cuando la API PHP esté lista

1. Define `VITE_USE_MOCKS=false` en `web/views/.env.local` (o pon `USE_TEMP_MOCKS = false` en `src/services/apiClient.js` y elimina el bloque `if (USE_TEMP_MOCKS)`).
2. Borra por completo la carpeta `web/views/src/temp-mock-data/`.

## Credenciales de prueba incluidas (contraseña: `demo123` o cualquier clave ≥ 6 caracteres)

- **Root:** `root_sistema`
- **Administrador:** `admin_demo` (Manufacturas Andinas S.A.S.)
- **Empleado:** `empleado_demo` (Manufacturas Andinas S.A.S.)
