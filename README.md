# Proyecto Pausas Activas

Aplicación de escritorio para Windows (`.NET 10` / WinForms) conectada a un panel web y API REST en `PHP 8.x` para programar, sincronizar y mostrar pausas activas.

## Estructura principal

- `src/PausasActivas.Nucleo/`: motor de pausas, validación de configuración y persistencia de estado.
- `src/PausasActivas/`: app de bandeja en Windows, cliente API, receptor local de avisos y ventana de pausa.
- `web/`: panel de administración (`index.php`, `login.php`), bloques de horarios en `localStorage` (`assets/app.js`) y endpoints API (`api/configuracion.php`, `api/clientes.php`).
- `tests/PausasActivas.Tests/`: suite de pruebas unitarias y de integración.
- `docs/`: requisitos funcionales y guías ([RFs_Pausas_Activas.md](docs/v1/RFs_Pausas_Activas.md), [RFs_Pausas_Activas_v2.md](docs/v2/RFs_Pausas_Activas_v2.md)).

## Flujo actual

```mermaid
flowchart TD
    A["Administrador inicia sesión en web/login.php"] --> B["Configura horarios, días, duración y posposiciones o usa bloques en localStorage"]
    B --> C["Guarda cambios en web/index.php"]
    C --> D{"¿Datos válidos en RepositorioConfig?"}
    D -->|No| E["Muestra errores en el panel"]
    E --> B
    D -->|Sí| F["Guarda en web/storage/configuracion.json e incrementa version"]
    F --> G["App Windows consulta GET /api/configuracion.php al iniciar o por polling"]
    G --> H{"¿API disponible?"}
    H -->|Sí| I["Descarga horario actualizado con ETag y guarda caché local"]
    H -->|No| J["Usa config.cache.json, config.json local o valores por defecto"]
    I --> K["Recarga MotorPausas en caliente sin reiniciar"]
    J --> K
    K --> L{"¿Hora y día coinciden y sesión desbloqueada?"}
    L -->|No| M["Espera o descarta si superó 60 s de bloqueo"]
    L -->|Sí| N["Muestra VentanaPausa con imagen y contador"]
    N --> O{"¿Acción del usuario?"}
    O -->|Posponer| P["Reprograma según posponerMinutos y maxPosposiciones"]
    O -->|Saltar o completar| Q["Guarda índice de imagen y vuelve a bandeja"]
```

## Cómo abarca los casos de uso

- **CU-01 (Configurar horario):** reglas editables desde el panel web (con bloques reutilizables en `localStorage`) y servidas por `GET /api/configuracion.php`.
- **CU-02 (JSON inválido o ausente):** respaldo en cascada desde `ClienteConfiguracionApi` (API → `config.cache.json` → `config.json` → valores por defecto).
- **CU-03 (Secuencia de imágenes):** `AlmacenEstado` guarda el índice de la última imagen para continuar tras reinicios.
- **CU-04 y CU-05 (Inicio con Windows y salida):** `RegistroInicioWindows` configura el arranque automático; `InstanciaUnica` y `AplicacionBandeja` gestionan la ejecución y salida desde bandeja.
- **CU-06 y CU-07 (Pausa programada y sesión bloqueada):** `MotorPausas` y `DetectorSesion` solo muestran la pausa si la sesión está activa, descartándola si supera la tolerancia de 60 s.
- **CU-08 a CU-12 (Ventana, Alt+F4, posponer, saltar, completar):** `VentanaPausa` muestra la imagen y cuenta regresiva dinámica, controla el cierre, permite posponer según `maxPosposiciones` o saltar/completar la pausa.
- **Extensión v2 (Sincronización):** autenticación web con CSRF, API con `X-Api-Key` y `ETag`, registro de clientes en `POST /api/clientes.php`, polling periódico y recarga en caliente.

## Ejecución y pruebas

1. **Panel Web y API (PHP):**
   ```pwsh
   php -S 127.0.0.1:8080 -t web
   ```
   Acceso por defecto en `http://127.0.0.1:8080/login.php` (`admin` / `admin123`, configurable en `web/config/app.php` o variables de entorno).

2. **App de escritorio (.NET 10):**
   ```pwsh
   dotnet run --project src/PausasActivas/PausasActivas.csproj
   ```

3. **Pruebas verificadas:**
   - `dotnet test tests/PausasActivas.Tests/PausasActivas.Tests.csproj --no-restore`: **62 superadas, 0 con error, 0 omitidas**.
   - `php -l` en todos los `.php` de `web/`: sin errores de sintaxis.
