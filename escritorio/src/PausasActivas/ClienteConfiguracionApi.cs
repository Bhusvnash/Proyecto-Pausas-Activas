using System.Net;
using System.Net.Http.Headers;
using System.Text;
using System.Text.Json;
using PausasActivas.Nucleo;

namespace PausasActivas;

internal enum EstadoClienteApi
{
    SinActivar,
    Conectado,
    ConectadoSinConfiguracion,
    SinConexionConCache,
    SinConexionSinConfiguracion,
    ServicioSuspendido
}

internal sealed record ResultadoActivacion(
    bool Exito,
    string Mensaje,
    ConfiguracionApp? Configuracion);

internal sealed class ClienteConfiguracionApi : IDisposable
{
    private const int MaxBytesImagen = 10 * 1024 * 1024; // 10 MB (RF-API-14)

    private readonly ConfiguracionApi _configInstalacion;
    private readonly AlmacenActivacion _almacenActivacion;
    private readonly AlmacenCacheConfiguracion _cache;
    private readonly ColaEventosPausa _colaEventos;
    private readonly HttpClient _http;
    private readonly bool _propioHttp;
    private readonly SemaphoreSlim _semaforo = new(1, 1);

    private DatosActivacion? _activacionActual;
    private System.Threading.Timer? _timerHeartbeat;
    private int _heartbeatEnCurso;
    private bool _disposed;

    public ClienteConfiguracionApi(
        ConfiguracionApi configInstalacion,
        AlmacenActivacion? almacenActivacion = null,
        AlmacenCacheConfiguracion? cache = null,
        ColaEventosPausa? colaEventos = null,
        HttpClient? httpClient = null)
    {
        _configInstalacion = configInstalacion;
        _almacenActivacion = almacenActivacion ?? new AlmacenActivacion();
        _cache = cache ?? new AlmacenCacheConfiguracion();
        _colaEventos = colaEventos ?? ColaEventosPausa.Cargar();
        _propioHttp = httpClient is null;
        _http = httpClient ?? new HttpClient
        {
            Timeout = TimeSpan.FromSeconds(Math.Max(2, configInstalacion.TimeoutSegundos))
        };

        IntervaloHeartbeatSegundos = Math.Clamp(
            configInstalacion.IntervaloHeartbeatSegundos,
            5,
            300);
        Estado = EstadoClienteApi.SinActivar;
        DetalleEstado = "Sin activar. Ingresa el token de tu empresa.";
    }

    public EstadoClienteApi Estado { get; private set; }
    public string DetalleEstado { get; private set; }
    public ConfiguracionApp? ConfiguracionActual { get; private set; }
    public int IntervaloHeartbeatSegundos { get; private set; }

    public bool EstaActivado => _activacionActual is not null;

    public bool EstaEnModoSinConexion =>
        Estado is EstadoClienteApi.SinConexionConCache or EstadoClienteApi.SinConexionSinConfiguracion;

    public string UrlBaseActual => _activacionActual?.UrlBaseApi ?? _configInstalacion.UrlBaseApi;

    public string HuellaDispositivo => _activacionActual?.HuellaDispositivo ?? _almacenActivacion.ObtenerOCrearHuella();

    public event EventHandler<ConfiguracionApp?>? ConfiguracionActualizada;
    public event EventHandler<(EstadoClienteApi Estado, string Detalle)>? EstadoCambiado;
    public event EventHandler<string>? ErrorConfiguracionRecibida;
    public event EventHandler<string>? ReActivacionRequerida;
    public event EventHandler? PausaForzadaSolicitada;
    public event EventHandler<MensajeRemoto>? MensajeRecibido;

    public async Task InicializarAsync(bool sesionDesbloqueada, CancellationToken ct = default)
    {
        _activacionActual = _almacenActivacion.Cargar();
        if (_activacionActual is not null)
        {
            await EjecutarHeartbeatAsync(sesionDesbloqueada, ct).ConfigureAwait(false);
            return;
        }

        // Si el instalador incluyó URL y token inicial en api.json, intentar activar automáticamente (P-03)
        if (ConfiguracionApi.EsUrlHttpValida(_configInstalacion.UrlBaseApi) &&
            !string.IsNullOrWhiteSpace(_configInstalacion.TokenInicial))
        {
            var res = await ActivarDispositivoAsync(
                _configInstalacion.UrlBaseApi,
                _configInstalacion.TokenInicial,
                ct).ConfigureAwait(false);

            if (res.Exito)
                return;
        }

        CambiarEstado(EstadoClienteApi.SinActivar, "Sin activar. Ingresa el token de la empresa para comenzar.");
    }

    public async Task<ResultadoActivacion> ActivarDispositivoAsync(
        string urlBaseApi,
        string token,
        CancellationToken ct = default)
    {
        var urlLimpia = (urlBaseApi ?? "").Trim().TrimEnd('/');
        var tokenLimpio = (token ?? "").Trim();

        if (!ConfiguracionApi.EsUrlHttpValida(urlLimpia))
            return new ResultadoActivacion(false, "Ingresa una URL de API válida (http:// o https://).", null);

        if (string.IsNullOrWhiteSpace(tokenLimpio))
            return new ResultadoActivacion(false, "Ingresa el token de activación de la empresa.", null);

        await _semaforo.WaitAsync(ct).ConfigureAwait(false);
        try
        {
            var huella = _almacenActivacion.ObtenerOCrearHuella();
            var payload = JsonSerializer.Serialize(new
            {
                nombre_equipo = Environment.MachineName,
                huella_dispositivo = huella,
                ip_local = ConfiguracionApi.ObtenerIpLocal()
            });

            using var req = new HttpRequestMessage(HttpMethod.Post, $"{urlLimpia}/api/dispositivos/activar")
            {
                Content = new StringContent(payload, Encoding.UTF8, "application/json")
            };
            AplicarCabeceras(req, tokenLimpio);

            using var resp = await _http.SendAsync(req, ct).ConfigureAwait(false);
            var body = await resp.Content.ReadAsStringAsync(ct).ConfigureAwait(false);

            if (!resp.IsSuccessStatusCode)
            {
                var motivo = ExtraerMensajeError(body, resp.StatusCode);
                CambiarEstado(EstadoClienteApi.SinActivar, motivo);
                return new ResultadoActivacion(false, motivo, null);
            }

            _activacionActual = _almacenActivacion.Guardar(urlLimpia, tokenLimpio);
            ProcesarIntervaloDesdeJson(body);

            var (tieneConfigProp, configNueva, errorValidacion) = ExtraerConfiguracionDesdeRespuesta(body);
            if (errorValidacion is not null)
            {
                ErrorConfiguracionRecibida?.Invoke(this, errorValidacion);
            }

            if (configNueva is not null)
            {
                ActualizarConfiguracionActiva(configNueva);
                CambiarEstado(EstadoClienteApi.Conectado, $"Equipo activado y sincronizado (v{configNueva.Version}).");
                return new ResultadoActivacion(true, $"Equipo activado correctamente (configuración v{configNueva.Version}).", configNueva);
            }

            if (!tieneConfigProp)
            {
                _cache.Borrar();
                ActualizarConfiguracionActiva(null);
            }

            CambiarEstado(
                EstadoClienteApi.ConectadoSinConfiguracion,
                "Equipo activado. La empresa aún no tiene un horario de pausas configurado.");
            return new ResultadoActivacion(
                true,
                "Equipo activado. Aún no hay horario configurado para esta empresa.",
                null);
        }
        catch (Exception ex) when (ex is HttpRequestException or TaskCanceledException or OperationCanceledException or JsonException)
        {
            var msg = $"No se pudo conectar con la API para activar el equipo: {ex.Message}";
            CambiarEstado(EstadoClienteApi.SinActivar, msg);
            return new ResultadoActivacion(false, msg, null);
        }
        finally
        {
            _semaforo.Release();
        }
    }

    public async Task<bool> EjecutarHeartbeatAsync(bool sesionDesbloqueada, CancellationToken ct = default)
    {
        var activacion = _activacionActual;
        if (activacion is null)
        {
            CambiarEstado(EstadoClienteApi.SinActivar, "Sin activar.");
            return false;
        }

        var dispararForzada = false;
        var mensajesRecibidos = new List<MensajeRemoto>();
        string? motivoReActivacion = null;

        await _semaforo.WaitAsync(ct).ConfigureAwait(false);
        try
        {
            var payload = JsonSerializer.Serialize(new
            {
                nombre_equipo = Environment.MachineName,
                huella_dispositivo = activacion.HuellaDispositivo,
                ip_local = ConfiguracionApi.ObtenerIpLocal(),
                version_config_reportada = ConfiguracionActual?.Version ?? 0,
                sesion_desbloqueada = sesionDesbloqueada
            });

            using var req = new HttpRequestMessage(HttpMethod.Post, $"{activacion.UrlBaseApi}/api/heartbeat")
            {
                Content = new StringContent(payload, Encoding.UTF8, "application/json")
            };
            AplicarCabeceras(req, activacion.Token);

            using var resp = await _http.SendAsync(req, ct).ConfigureAwait(false);
            var body = await resp.Content.ReadAsStringAsync(ct).ConfigureAwait(false);

            if (resp.StatusCode is HttpStatusCode.Unauthorized or HttpStatusCode.Forbidden or HttpStatusCode.NotFound)
            {
                // RF-ESC-02 y RF-ESC-04: si la API rechaza el token o corta el servicio, borrar siempre la caché
                _cache.Borrar();
                ActualizarConfiguracionActiva(null);

                var (esDesvinculacionDefinitiva, motivo) = ClasificarRechazo(resp.StatusCode, body);
                if (esDesvinculacionDefinitiva)
                {
                    _almacenActivacion.Borrar();
                    _activacionActual = null;
                    CambiarEstado(EstadoClienteApi.SinActivar, motivo);
                    motivoReActivacion = motivo;
                }
                else
                {
                    CambiarEstado(EstadoClienteApi.ServicioSuspendido, motivo);
                    return false;
                }
            }
            else if (!resp.IsSuccessStatusCode)
            {
                ActivarRespaldoSinConexion($"La API respondió HTTP {(int)resp.StatusCode}.");
                return false;
            }
            else
            {
                ProcesarIntervaloDesdeJson(body);

                using var doc = JsonDocument.Parse(body);
                var raiz = doc.RootElement;

                // 1. Evaluar configuración devuelta en el heartbeat
                if (raiz.TryGetProperty("sin_configuracion", out var sinCfgEl) && sinCfgEl.ValueKind == JsonValueKind.True)
                {
                    _cache.Borrar();
                    ActualizarConfiguracionActiva(null);
                }
                else if (IntentarObtenerElementoConfig(raiz, out var cfgEl))
                {
                    var validada = LectorConfiguracion.LeerDesdeElemento(cfgEl, "API");
                    if (validada.Error is not null)
                    {
                        // RF-ESC-02: si es inválida se descarta, se informa y se mantiene la última válida (si existe)
                        ErrorConfiguracionRecibida?.Invoke(this, validada.Error);
                        if (ConfiguracionActual is null)
                        {
                            var desdeCache = _cache.Cargar();
                            if (desdeCache is not null)
                                ActualizarConfiguracionActiva(desdeCache);
                        }
                    }
                    else if (validada.Configuracion is not null)
                    {
                        _cache.Guardar(cfgEl.GetRawText());
                        ActualizarConfiguracionActiva(validada.Configuracion);
                    }
                }
                else if (ConfiguracionActual is null)
                {
                    // Si el servidor no reenvió config porque la versión reportada coincidía o aún no estaba cargada en memoria
                    var desdeCache = _cache.Cargar();
                    if (desdeCache is not null)
                        ActualizarConfiguracionActiva(desdeCache);
                }

                // 2. Evaluar comando remoto (pausa_forzada)
                var comando = ExtraerComando(raiz);
                if (string.Equals(comando, "pausa_forzada", StringComparison.OrdinalIgnoreCase) ||
                    string.Equals(comando, "lanzar_alerta", StringComparison.OrdinalIgnoreCase))
                {
                    dispararForzada = true;
                }

                // 3. Evaluar mensajes pendientes (notificaciones y alarmas)
                if (raiz.TryGetProperty("mensajes", out var msgsEl) && msgsEl.ValueKind == JsonValueKind.Array)
                {
                    foreach (var item in msgsEl.EnumerateArray())
                    {
                        var msg = MensajeRemoto.IntentarLeer(item);
                        if (msg is not null)
                            mensajesRecibidos.Add(msg);
                    }
                }

                if (ConfiguracionActual is not null)
                {
                    CambiarEstado(EstadoClienteApi.Conectado, $"Conectado · Configuración v{ConfiguracionActual.Version} activa.");
                }
                else
                {
                    CambiarEstado(
                        EstadoClienteApi.ConectadoSinConfiguracion,
                        "Conectado · La empresa aún no tiene un horario de pausas definido.");
                }
            }
        }
        catch (Exception ex) when (ex is HttpRequestException or TaskCanceledException or OperationCanceledException or JsonException)
        {
            ActivarRespaldoSinConexion("Sin conexión con el servidor.");
            return false;
        }
        finally
        {
            _semaforo.Release();
        }

        if (motivoReActivacion is not null)
        {
            ReActivacionRequerida?.Invoke(this, motivoReActivacion);
            return false;
        }

        _ = VaciarColaEventosAsync(ct);

        if (dispararForzada)
        {
            PausaForzadaSolicitada?.Invoke(this, EventArgs.Empty);
        }

        foreach (var msg in mensajesRecibidos)
        {
            MensajeRecibido?.Invoke(this, msg);
        }

        return true;
    }

    public void IniciarHeartbeatPeriodico(Func<bool> obtenerSesionDesbloqueada)
    {
        if (_disposed)
            return;

        ReprogramarTimerHeartbeat(obtenerSesionDesbloqueada);
    }

    private void ReprogramarTimerHeartbeat(Func<bool> obtenerSesionDesbloqueada)
    {
        var periodo = TimeSpan.FromSeconds(Math.Clamp(IntervaloHeartbeatSegundos, 5, 300));
        _timerHeartbeat?.Dispose();
        _timerHeartbeat = new System.Threading.Timer(
            async _ =>
            {
                if (_disposed || !EstaActivado || Interlocked.Exchange(ref _heartbeatEnCurso, 1) == 1)
                    return;

                try
                {
                    var intervaloPrevio = IntervaloHeartbeatSegundos;
                    await EjecutarHeartbeatAsync(obtenerSesionDesbloqueada(), CancellationToken.None).ConfigureAwait(false);
                    if (IntervaloHeartbeatSegundos != intervaloPrevio && !_disposed)
                    {
                        ReprogramarTimerHeartbeat(obtenerSesionDesbloqueada);
                    }
                }
                catch
                {
                    // El heartbeat periódico nunca debe cerrar la aplicación
                }
                finally
                {
                    Interlocked.Exchange(ref _heartbeatEnCurso, 0);
                }
            },
            null,
            periodo,
            periodo);
    }

    public async Task EncolarYEnviarEventoPausaAsync(EventoPausa evento, CancellationToken ct = default)
    {
        _colaEventos.Encolar(evento);
        await VaciarColaEventosAsync(ct).ConfigureAwait(false);
    }

    public async Task<bool> VaciarColaEventosAsync(CancellationToken ct = default)
    {
        var activacion = _activacionActual;
        if (activacion is null)
            return false;

        var pendientes = _colaEventos.ObtenerPendientes();
        if (pendientes.Count == 0)
            return true;

        try
        {
            var payload = JsonSerializer.Serialize(new
            {
                nombre_equipo = Environment.MachineName,
                huella_dispositivo = activacion.HuellaDispositivo,
                eventos = pendientes
            });

            using var req = new HttpRequestMessage(HttpMethod.Post, $"{activacion.UrlBaseApi}/api/eventos-pausa")
            {
                Content = new StringContent(payload, Encoding.UTF8, "application/json")
            };
            AplicarCabeceras(req, activacion.Token);

            using var resp = await _http.SendAsync(req, ct).ConfigureAwait(false);
            if (!resp.IsSuccessStatusCode)
                return false;

            _colaEventos.ConfirmarEnviados(pendientes.Select(e => e.EventoUuid));
            return true;
        }
        catch (Exception ex) when (ex is HttpRequestException or TaskCanceledException or OperationCanceledException)
        {
            return false;
        }
    }

    public Task<bool> ReportarEntregaMensajeAsync(MensajeRemoto mensaje, CancellationToken ct = default) =>
        ReportarEstadoMensajeInternoAsync(mensaje, "entregado", ct);

    public Task<bool> ReportarConfirmacionAlarmaAsync(MensajeRemoto alarma, CancellationToken ct = default) =>
        ReportarEstadoMensajeInternoAsync(alarma, "confirmado", ct);

    private async Task<bool> ReportarEstadoMensajeInternoAsync(MensajeRemoto mensaje, string estado, CancellationToken ct)
    {
        var activacion = _activacionActual;
        if (activacion is null)
            return false;

        try
        {
            var payload = JsonSerializer.Serialize(new
            {
                huella_dispositivo = activacion.HuellaDispositivo,
                entrega_id = mensaje.EntregaId,
                mensaje_id = mensaje.MensajeId,
                estado_entrega = estado,
                estado
            });

            var ruta = mensaje.EntregaId is > 0
                ? $"{activacion.UrlBaseApi}/api/entregas/{mensaje.EntregaId.Value}/estado"
                : $"{activacion.UrlBaseApi}/api/mensajes/estado";

            using var req = new HttpRequestMessage(HttpMethod.Post, ruta)
            {
                Content = new StringContent(payload, Encoding.UTF8, "application/json")
            };
            AplicarCabeceras(req, activacion.Token);

            using var resp = await _http.SendAsync(req, ct).ConfigureAwait(false);
            return resp.IsSuccessStatusCode;
        }
        catch (Exception ex) when (ex is HttpRequestException or TaskCanceledException or OperationCanceledException)
        {
            return false;
        }
    }

    public async Task<Image?> DescargarImagenAsync(string? url, CancellationToken ct = default)
    {
        var urlResuelta = ResolverUrlImagen(url);
        if (!ConfiguracionApi.EsUrlHttpValida(urlResuelta))
            return null;

        try
        {
            using var req = new HttpRequestMessage(HttpMethod.Get, urlResuelta);
            req.Headers.TryAddWithoutValidation("ngrok-skip-browser-warning", "true");

            using var resp = await _http.SendAsync(req, HttpCompletionOption.ResponseHeadersRead, ct).ConfigureAwait(false);
            if (!resp.IsSuccessStatusCode)
                return null;

            if (resp.Content.Headers.ContentLength is > MaxBytesImagen)
                return null;

            await using var netStream = await resp.Content.ReadAsStreamAsync(ct).ConfigureAwait(false);
            using var mem = new MemoryStream();
            var buffer = new byte[16384];
            int leidos;
            while ((leidos = await netStream.ReadAsync(buffer, ct).ConfigureAwait(false)) > 0)
            {
                if (mem.Length + leidos > MaxBytesImagen)
                    return null;

                mem.Write(buffer, 0, leidos);
            }

            mem.Position = 0;
            using var temporal = Image.FromStream(mem);
            return new Bitmap(temporal);
        }
        catch
        {
            return null;
        }
    }

    private void ActivarRespaldoSinConexion(string causa)
    {
        if (ConfiguracionActual is null)
        {
            var desdeCache = _cache.Cargar();
            if (desdeCache is not null)
                ActualizarConfiguracionActiva(desdeCache);
        }

        if (ConfiguracionActual is not null)
        {
            CambiarEstado(
                EstadoClienteApi.SinConexionConCache,
                $"{causa} Operando sin conexión con la última configuración recibida (v{ConfiguracionActual.Version}).");
        }
        else
        {
            CambiarEstado(
                EstadoClienteApi.SinConexionSinConfiguracion,
                $"{causa} No hay configuración guardada en este equipo.");
        }
    }

    private void ActualizarConfiguracionActiva(ConfiguracionApp? nueva)
    {
        var cambio = (ConfiguracionActual is null) != (nueva is null) ||
                     (ConfiguracionActual is not null && nueva is not null && !SonEquivalentes(ConfiguracionActual, nueva));

        ConfiguracionActual = nueva;
        if (cambio)
        {
            ConfiguracionActualizada?.Invoke(this, nueva);
        }
    }

    private void CambiarEstado(EstadoClienteApi nuevoEstado, string detalle)
    {
        var cambio = Estado != nuevoEstado || !string.Equals(DetalleEstado, detalle, StringComparison.Ordinal);
        Estado = nuevoEstado;
        DetalleEstado = detalle;
        if (cambio)
        {
            EstadoCambiado?.Invoke(this, (nuevoEstado, detalle));
        }
    }

    private void ProcesarIntervaloDesdeJson(string json)
    {
        try
        {
            using var doc = JsonDocument.Parse(json);
            var raiz = doc.RootElement;
            if (raiz.ValueKind != JsonValueKind.Object)
                return;

            if ((raiz.TryGetProperty("intervalo_heartbeat_segundos", out var el) ||
                 raiz.TryGetProperty("intervaloHeartbeatSegundos", out el)) &&
                el.ValueKind == JsonValueKind.Number &&
                el.TryGetInt32(out var seg))
            {
                IntervaloHeartbeatSegundos = Math.Clamp(seg, 5, 300);
            }
        }
        catch (JsonException)
        {
        }
    }

    private string? ResolverUrlImagen(string? url)
    {
        if (string.IsNullOrWhiteSpace(url))
            return null;

        var limpia = url.Trim();
        if (ConfiguracionApi.EsUrlHttpValida(limpia))
            return limpia;

        if (limpia.StartsWith('/') && ConfiguracionApi.EsUrlHttpValida(UrlBaseActual))
            return $"{UrlBaseActual.TrimEnd('/')}{limpia}";

        return null;
    }

    private static bool IntentarObtenerElementoConfig(JsonElement raiz, out JsonElement cfgEl)
    {
        if (raiz.TryGetProperty("configuracion", out cfgEl) && cfgEl.ValueKind != JsonValueKind.Null)
            return true;

        if (raiz.TryGetProperty("config", out cfgEl) && cfgEl.ValueKind != JsonValueKind.Null)
            return true;

        cfgEl = default;
        return false;
    }

    private (bool TienePropiedadConfig, ConfiguracionApp? Config, string? ErrorValidacion) ExtraerConfiguracionDesdeRespuesta(string json)
    {
        try
        {
            using var doc = JsonDocument.Parse(json);
            var raiz = doc.RootElement;
            if (raiz.ValueKind != JsonValueKind.Object)
                return (false, null, "La respuesta de activación no es un objeto JSON.");

            if (!IntentarObtenerElementoConfig(raiz, out var cfgEl))
                return (false, null, null);

            var res = LectorConfiguracion.LeerDesdeElemento(cfgEl, "API");
            if (res.Configuracion is not null)
            {
                _cache.Guardar(cfgEl.GetRawText());
                return (true, res.Configuracion, null);
            }

            return (true, null, res.Error);
        }
        catch (JsonException ex)
        {
            return (false, null, $"Respuesta JSON inválida: {ex.Message}");
        }
    }

    private static string? ExtraerComando(JsonElement raiz)
    {
        if (raiz.TryGetProperty("comando_pendiente", out var c1) && c1.ValueKind == JsonValueKind.String)
            return c1.GetString();
        if (raiz.TryGetProperty("comando", out var c2) && c2.ValueKind == JsonValueKind.String)
            return c2.GetString();
        return null;
    }

    private static (bool RequiereReActivacion, string Motivo) ClasificarRechazo(HttpStatusCode status, string body)
    {
        var mensaje = ExtraerMensajeError(body, status);
        var codigo = "";

        try
        {
            using var doc = JsonDocument.Parse(body);
            if (doc.RootElement.ValueKind == JsonValueKind.Object &&
                doc.RootElement.TryGetProperty("codigo", out var codEl) &&
                codEl.ValueKind == JsonValueKind.String)
            {
                codigo = (codEl.GetString() ?? "").ToLowerInvariant();
            }
        }
        catch (JsonException)
        {
        }

        var textoLower = $"{codigo} {mensaje}".ToLowerInvariant();

        // Si el equipo fue borrado/desvinculado en la web o el token es inválido/revocado/expirado -> pedir activación de nuevo (P-03 / A2)
        if (status is HttpStatusCode.Unauthorized or HttpStatusCode.NotFound ||
            textoLower.Contains("desvincul") ||
            textoLower.Contains("eliminad") ||
            textoLower.Contains("no registrad") ||
            textoLower.Contains("revocad") ||
            textoLower.Contains("expirad") ||
            textoLower.Contains("inválid") ||
            textoLower.Contains("invalid"))
        {
            return (true, mensaje);
        }

        // 403 Servicio suspendido (corte temporal por Root): conserva token para recuperarse si Root reactiva (RF-ESC-04)
        return (false, string.IsNullOrWhiteSpace(mensaje) ? "Servicio suspendido por el administrador." : mensaje);
    }

    private static string ExtraerMensajeError(string body, HttpStatusCode status)
    {
        if (!string.IsNullOrWhiteSpace(body))
        {
            try
            {
                using var doc = JsonDocument.Parse(body);
                var raiz = doc.RootElement;
                if (raiz.ValueKind == JsonValueKind.Object)
                {
                    if (raiz.TryGetProperty("error", out var err) && err.ValueKind == JsonValueKind.String && !string.IsNullOrWhiteSpace(err.GetString()))
                        return err.GetString()!.Trim();
                    if (raiz.TryGetProperty("mensaje", out var msg) && msg.ValueKind == JsonValueKind.String && !string.IsNullOrWhiteSpace(msg.GetString()))
                        return msg.GetString()!.Trim();
                    if (raiz.TryGetProperty("message", out var msgEn) && msgEn.ValueKind == JsonValueKind.String && !string.IsNullOrWhiteSpace(msgEn.GetString()))
                        return msgEn.GetString()!.Trim();
                }
            }
            catch (JsonException)
            {
            }
        }

        return status switch
        {
            HttpStatusCode.Unauthorized => "Token inválido o no autorizado.",
            HttpStatusCode.Forbidden => "Servicio suspendido.",
            HttpStatusCode.NotFound => "Equipo desvinculado del servidor. Actívalo nuevamente.",
            HttpStatusCode.Conflict => "Cupo de dispositivos agotado para este token.",
            _ => $"La API rechazó la solicitud (HTTP {(int)status})."
        };
    }

    private static void AplicarCabeceras(HttpRequestMessage req, string token)
    {
        req.Headers.TryAddWithoutValidation("ngrok-skip-browser-warning", "true");
        req.Headers.Accept.Add(new MediaTypeWithQualityHeaderValue("application/json"));
        req.Headers.TryAddWithoutValidation("X-Api-Key", token);
    }

    internal static bool SonEquivalentes(ConfiguracionApp a, ConfiguracionApp b) =>
        a.Version == b.Version &&
        a.DuracionSegundos == b.DuracionSegundos &&
        a.PosponerMinutos == b.PosponerMinutos &&
        a.MaxPosposiciones == b.MaxPosposiciones &&
        a.MaxSaltosDia == b.MaxSaltosDia &&
        a.HorasPausa.SequenceEqual(b.HorasPausa) &&
        a.DiasLaborables.SequenceEqual(b.DiasLaborables);

    public void Dispose()
    {
        if (_disposed) return;
        _disposed = true;
        _timerHeartbeat?.Dispose();
        _semaforo.Dispose();
        if (_propioHttp)
            _http.Dispose();
    }
}
