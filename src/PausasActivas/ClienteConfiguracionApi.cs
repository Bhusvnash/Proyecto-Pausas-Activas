using System.Net.Http.Headers;
using System.Text;
using System.Text.Json;
using PausasActivas.Nucleo;

namespace PausasActivas;

internal sealed record ResultadoSincronizacion(bool Exito, bool HuboCambios, string Mensaje, ConfiguracionApp Configuracion);

internal sealed class ClienteConfiguracionApi : IDisposable
{
    private ConfiguracionApi _apiConfig;
    private readonly HttpClient _http;
    private readonly bool _propioHttp;
    private readonly string _rutaCache;
    private readonly SemaphoreSlim _semaforo = new(1, 1);
    private System.Threading.Timer? _timerRespaldo;
    private System.Threading.Timer? _timerHeartbeat;
    private int _heartbeatEnCurso;
    private bool _disposed;

    public ClienteConfiguracionApi(
        ConfiguracionApi apiConfig,
        HttpClient? httpClient = null,
        string? rutaCache = null)
    {
        _apiConfig = apiConfig;
        _propioHttp = httpClient is null;
        _http = httpClient ?? new HttpClient
        {
            Timeout = TimeSpan.FromSeconds(Math.Max(1, apiConfig.TimeoutSegundos))
        };
        _rutaCache = rutaCache ?? RutaCachePorDefecto;
        ConfiguracionActual = ConstantesPausa.PorDefecto;
    }

    public ConfiguracionApi ConfigApiActual => _apiConfig;

    public void ActualizarConfigApi(ConfiguracionApi nuevaConfig)
    {
        _apiConfig = nuevaConfig;
    }

    public static string RutaCachePorDefecto =>
        Path.Combine(
            Environment.GetFolderPath(Environment.SpecialFolder.LocalApplicationData),
            "PausasActivas",
            "config.cache.json");

    public ConfiguracionApp ConfiguracionActual { get; private set; }

    public event EventHandler<ConfiguracionApp>? ConfiguracionActualizada;
    public event EventHandler<string?>? AlertaRemotaSolicitada;

    public async Task<(ConfiguracionApp Configuracion, string? Advertencia)> CargarInicialAsync(
        string rutaConfigLocal,
        CancellationToken ct = default)
    {
        if (_apiConfig.EstaHabilitada)
        {
            var resApi = await SincronizarAsync(notificarEvento: false, ct).ConfigureAwait(false);
            if (resApi.Exito)
            {
                return (resApi.Configuracion, null);
            }
        }

        if (File.Exists(_rutaCache))
        {
            var resCache = LectorConfiguracion.Leer(_rutaCache);
            if (resCache.Advertencia is null)
            {
                ConfiguracionActual = resCache.Configuracion;
                return (resCache.Configuracion, null);
            }
        }

        var resLocal = LectorConfiguracion.Leer(rutaConfigLocal);
        ConfiguracionActual = resLocal.Configuracion;
        return (resLocal.Configuracion, resLocal.Advertencia);
    }

    public Task<ResultadoSincronizacion> SincronizarAsync(CancellationToken ct = default) =>
        SincronizarAsync(notificarEvento: true, ct);

    private async Task<ResultadoSincronizacion> SincronizarAsync(bool notificarEvento, CancellationToken ct)
    {
        if (!_apiConfig.EstaHabilitada)
        {
            return new ResultadoSincronizacion(false, false, "La API remota no está configurada.", ConfiguracionActual);
        }

        await _semaforo.WaitAsync(ct).ConfigureAwait(false);
        try
        {
            var url = $"{_apiConfig.UrlBaseApi.TrimEnd('/')}/api/configuracion.php";
            using var req = new HttpRequestMessage(HttpMethod.Get, url);
            AplicarAuth(req);

            using var resp = await _http.SendAsync(req, ct).ConfigureAwait(false);
            if (!resp.IsSuccessStatusCode)
            {
                return new ResultadoSincronizacion(
                    false,
                    false,
                    $"La API respondió HTTP {(int)resp.StatusCode}.",
                    ConfiguracionActual);
            }

            var json = await resp.Content.ReadAsStringAsync(ct).ConfigureAwait(false);
            var parsed = LectorConfiguracion.LeerDesdeJson(json, "API PHP");
            if (parsed.Advertencia is not null)
            {
                return new ResultadoSincronizacion(false, false, parsed.Advertencia, ConfiguracionActual);
            }

            GuardarCacheSeguro(json);

            var anterior = ConfiguracionActual;
            var huboCambios = !SonEquivalentes(anterior, parsed.Configuracion);
            ConfiguracionActual = parsed.Configuracion;

            if (notificarEvento && huboCambios)
            {
                ConfiguracionActualizada?.Invoke(this, parsed.Configuracion);
            }

            return new ResultadoSincronizacion(
                true,
                huboCambios,
                huboCambios ? $"Configuración actualizada (v{parsed.Configuracion.Version})." : "Configuración sin cambios.",
                parsed.Configuracion);
        }
        catch (Exception ex) when (ex is HttpRequestException or TaskCanceledException or OperationCanceledException)
        {
            return new ResultadoSincronizacion(false, false, $"No se pudo conectar con la API: {ex.Message}", ConfiguracionActual);
        }
        finally
        {
            _semaforo.Release();
        }
    }

    public async Task<bool> RegistrarClienteAsync(string urlNotificacion, CancellationToken ct = default)
    {
        if (!_apiConfig.EstaHabilitada || string.IsNullOrWhiteSpace(urlNotificacion))
            return false;

        try
        {
            var url = $"{_apiConfig.UrlBaseApi.TrimEnd('/')}/api/clientes.php";
            var payload = JsonSerializer.Serialize(new
            {
                nombreEquipo = Environment.MachineName,
                urlNotificacion
            });

            using var req = new HttpRequestMessage(HttpMethod.Post, url)
            {
                Content = new StringContent(payload, Encoding.UTF8, "application/json")
            };
            AplicarAuth(req);

            using var resp = await _http.SendAsync(req, ct).ConfigureAwait(false);
            return resp.IsSuccessStatusCode;
        }
        catch (Exception ex) when (ex is HttpRequestException or TaskCanceledException or OperationCanceledException)
        {
            System.Diagnostics.Debug.WriteLine($"No se pudo registrar cliente en PHP: {ex.Message}");
            return false;
        }
    }

    public void IniciarRespaldoPeriodico(string? urlNotificacion = null)
    {
        if (!_apiConfig.EstaHabilitada || _disposed)
            return;

        var periodo = TimeSpan.FromSeconds(Math.Max(10, _apiConfig.IntervaloRespaldoSegundos));
        _timerRespaldo?.Dispose();
        _timerRespaldo = new System.Threading.Timer(
            async _ =>
            {
                if (_disposed) return;
                try
                {
                    if (!string.IsNullOrWhiteSpace(urlNotificacion))
                    {
                        await RegistrarClienteAsync(urlNotificacion, CancellationToken.None).ConfigureAwait(false);
                    }
                    await SincronizarAsync(CancellationToken.None).ConfigureAwait(false);
                }
                catch
                {
                    // El polling de respaldo nunca debe tumbar la aplicación
                }
            },
            null,
            periodo,
            periodo);
    }

    public async Task<bool> EnviarHeartbeatAsync(
        string? urlNotificacion,
        bool sesionDesbloqueada,
        CancellationToken ct = default)
    {
        if (!_apiConfig.EstaHabilitada)
            return false;

        try
        {
            var url = $"{_apiConfig.UrlBaseApi.TrimEnd('/')}/api/heartbeat.php";
            var payload = JsonSerializer.Serialize(new
            {
                nombreEquipo = Environment.MachineName,
                urlNotificacion = string.IsNullOrWhiteSpace(urlNotificacion)
                    ? "http://127.0.0.1:5055/api/notificar"
                    : urlNotificacion,
                version = ConfiguracionActual.Version,
                sesionDesbloqueada
            });

            using var req = new HttpRequestMessage(HttpMethod.Post, url)
            {
                Content = new StringContent(payload, Encoding.UTF8, "application/json")
            };
            AplicarAuth(req);

            using var resp = await _http.SendAsync(req, ct).ConfigureAwait(false);
            if (!resp.IsSuccessStatusCode)
                return false;

            var body = await resp.Content.ReadAsStringAsync(ct).ConfigureAwait(false);
            using var doc = JsonDocument.Parse(body);
            var raiz = doc.RootElement;
            if (raiz.ValueKind != JsonValueKind.Object)
                return false;

            string? configJson = null;
            if (raiz.TryGetProperty("config", out var cfgEl) && cfgEl.ValueKind == JsonValueKind.Object)
            {
                configJson = cfgEl.GetRawText();
                var parsed = LectorConfiguracion.LeerDesdeJson(configJson, "API PHP");
                if (parsed.Advertencia is null)
                {
                    GuardarCacheSeguro(configJson);
                    var huboCambios = !SonEquivalentes(ConfiguracionActual, parsed.Configuracion);
                    ConfiguracionActual = parsed.Configuracion;
                    if (huboCambios)
                    {
                        ConfiguracionActualizada?.Invoke(this, parsed.Configuracion);
                    }
                }
            }

            if (raiz.TryGetProperty("comando", out var cmdEl) && cmdEl.ValueKind == JsonValueKind.String)
            {
                var comando = (cmdEl.GetString() ?? "").Trim();
                if (string.Equals(comando, "lanzar_alerta", StringComparison.OrdinalIgnoreCase))
                {
                    AlertaRemotaSolicitada?.Invoke(this, configJson);
                }
                else if (string.Equals(comando, "sincronizar", StringComparison.OrdinalIgnoreCase) && configJson is null)
                {
                    await SincronizarAsync(ct).ConfigureAwait(false);
                }
            }

            return true;
        }
        catch (Exception ex) when (ex is HttpRequestException or TaskCanceledException or OperationCanceledException or JsonException)
        {
            System.Diagnostics.Debug.WriteLine($"Error en heartbeat con PHP: {ex.Message}");
            return false;
        }
    }

    public void IniciarHeartbeat(string? urlNotificacion, Func<bool> obtenerSesionDesbloqueada)
    {
        if (!_apiConfig.EstaHabilitada || _disposed)
            return;

        var periodo = TimeSpan.FromSeconds(Math.Clamp(_apiConfig.IntervaloHeartbeatSegundos, 5, 300));
        _timerHeartbeat?.Dispose();
        _timerHeartbeat = new System.Threading.Timer(
            async _ =>
            {
                if (_disposed || Interlocked.Exchange(ref _heartbeatEnCurso, 1) == 1)
                    return;

                try
                {
                    await EnviarHeartbeatAsync(urlNotificacion, obtenerSesionDesbloqueada(), CancellationToken.None)
                        .ConfigureAwait(false);
                }
                catch
                {
                    // El heartbeat nunca debe cerrar la aplicación
                }
                finally
                {
                    Interlocked.Exchange(ref _heartbeatEnCurso, 0);
                }
            },
            null,
            TimeSpan.FromSeconds(1),
            periodo);
    }

    private void AplicarAuth(HttpRequestMessage req)
    {
        req.Headers.TryAddWithoutValidation("ngrok-skip-browser-warning", "true");
        if (string.IsNullOrWhiteSpace(_apiConfig.ApiKey))
            return;

        req.Headers.TryAddWithoutValidation("X-Api-Key", _apiConfig.ApiKey);
        req.Headers.Authorization = new AuthenticationHeaderValue("Bearer", _apiConfig.ApiKey);
    }

    private void GuardarCacheSeguro(string json)
    {
        try
        {
            var dir = Path.GetDirectoryName(_rutaCache);
            if (!string.IsNullOrEmpty(dir))
                Directory.CreateDirectory(dir);

            var tmp = _rutaCache + ".tmp";
            File.WriteAllText(tmp, json, Encoding.UTF8);
            File.Move(tmp, _rutaCache, overwrite: true);
        }
        catch (Exception ex) when (ex is IOException or UnauthorizedAccessException)
        {
            System.Diagnostics.Debug.WriteLine($"No se pudo guardar config.cache.json: {ex.Message}");
        }
    }

    internal static bool SonEquivalentes(ConfiguracionApp a, ConfiguracionApp b) =>
        a.Version == b.Version &&
        a.DuracionSegundos == b.DuracionSegundos &&
        a.PosponerMinutos == b.PosponerMinutos &&
        a.MaxPosposiciones == b.MaxPosposiciones &&
        a.HorasPausa.SequenceEqual(b.HorasPausa) &&
        a.DiasLaborables.SequenceEqual(b.DiasLaborables);

    public void Dispose()
    {
        if (_disposed) return;
        _disposed = true;
        _timerHeartbeat?.Dispose();
        _timerRespaldo?.Dispose();
        _semaforo.Dispose();
        if (_propioHttp)
            _http.Dispose();
    }
}
