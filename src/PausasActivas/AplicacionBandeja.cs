using PausasActivas.Nucleo;
using PausasActivas.Presentacion;
using PausasActivas.Recursos;

namespace PausasActivas;

internal sealed class AplicacionBandeja : ApplicationContext
{
    private readonly object _configLock = new();
    private ConfiguracionApp _config;
    private readonly AlmacenEstado _estado;
    private readonly MotorPausas _motor;
    private readonly BancoImagenes _banco;
    private readonly IPresentadorPausa _presentador;
    private readonly ClienteConfiguracionApi? _clienteApi;
    private readonly ServidorNotificaciones? _servidorNotificaciones;
    private readonly string _rutaApiConfig;
    private readonly SynchronizationContext? _uiContext;
    private readonly NotifyIcon _icono;
    private readonly System.Windows.Forms.Timer _timer;
    private VentanaEstadoConexion? _ventanaEstado;
    private int _sincronizacionEnCurso;

    public AplicacionBandeja(
        ConfiguracionApp config,
        AlmacenEstado estado,
        IPresentadorPausa? presentador = null,
        MotorPausas? motor = null,
        BancoImagenes? banco = null,
        ClienteConfiguracionApi? clienteApi = null,
        ServidorNotificaciones? servidorNotificaciones = null,
        string? rutaApiConfig = null,
        bool mostrarVentanaAlIniciar = false)
    {
        _config = config;
        _estado = estado;
        _motor = motor ?? new MotorPausas();
        _banco = banco ?? new BancoImagenes();
        _presentador = presentador ?? new VentanaPausa(new ReproductorSonido());
        _clienteApi = clienteApi;
        _servidorNotificaciones = servidorNotificaciones;
        _rutaApiConfig = rutaApiConfig ?? Path.Combine(AppContext.BaseDirectory, "api.json");
        _uiContext = SynchronizationContext.Current;

        if (_clienteApi is not null)
        {
            _clienteApi.ConfiguracionActualizada += AlActualizarConfiguracion;
            _clienteApi.AlertaRemotaSolicitada += AlRecibirAlertaRemota;
        }

        _presentador.PosponerSolicitado += (_, _) =>
        {
            var actual = ObtenerConfiguracionActual();
            if (_motor.Posponer(DateTime.Now, actual.PosponerMinutos, actual.MaxPosposiciones))
                _presentador.Cerrar();
        };
        _presentador.SaltarSolicitado += (_, _) =>
        {
            _motor.Saltar();
            _presentador.Cerrar();
        };
        _presentador.TermineSolicitado += (_, _) =>
        {
            _motor.Terminar();
            _presentador.Cerrar();
        };

        var menu = new ContextMenuStrip();
        menu.Items.Add("Estado y conexión…", null, (_, _) => AbrirVentanaEstado());
        if (_clienteApi is not null)
        {
            menu.Items.Add("Sincronizar ahora", null, (_, _) => _ = SincronizarAlEjecutarPausaAsync());
        }
        menu.Items.Add(new ToolStripSeparator());
        menu.Items.Add("Salir", null, (_, _) => Salir());

        _icono = new NotifyIcon
        {
            Icon = (Icon)SystemIcons.Application.Clone(),
            Visible = true,
            Text = "Pausas Activas (doble clic para estado y conexión)",
            ContextMenuStrip = menu
        };
        _icono.DoubleClick += (_, _) => AbrirVentanaEstado();

        _timer = new System.Windows.Forms.Timer { Interval = 1000 };
        _timer.Tick += (_, _) => Evaluar();
        _timer.Start();

        if (mostrarVentanaAlIniciar)
        {
            AbrirVentanaEstado();
        }
    }

    internal ConfiguracionApp ConfiguracionActual => ObtenerConfiguracionActual();

    internal void AbrirVentanaEstado()
    {
        if (_ventanaEstado is null || _ventanaEstado.IsDisposed)
        {
            _ventanaEstado = new VentanaEstadoConexion(
                obtenerConfig: ObtenerConfiguracionActual,
                obtenerApiConfig: () => _clienteApi?.ConfigApiActual ?? ConfiguracionApi.PorDefecto,
                verificarYGuardar: VerificarYGuardarConexionAsync,
                probarAlerta: () => LanzarAlertaPruebaAsync());
        }

        _ventanaEstado.MostrarYVerificar();
    }

    private async Task<(bool Conectado, bool Registrado, string Mensaje)> VerificarYGuardarConexionAsync(string urlBaseApi, string apiKey)
    {
        if (_clienteApi is null)
            return (false, false, "El cliente API no está inicializado.");

        var actual = _clienteApi.ConfigApiActual;
        var nuevaUrl = urlBaseApi.Trim().TrimEnd('/');
        var nuevaKey = apiKey.Trim();

        if (!string.Equals(actual.UrlBaseApi, nuevaUrl, StringComparison.OrdinalIgnoreCase) ||
            !string.Equals(actual.ApiKey, nuevaKey, StringComparison.Ordinal))
        {
            var actualizada = actual with
            {
                UrlBaseApi = nuevaUrl,
                ApiKey = nuevaKey
            };

            try
            {
                actualizada.Guardar(_rutaApiConfig);
            }
            catch (Exception ex) when (ex is IOException or UnauthorizedAccessException)
            {
                return (false, false, $"No se pudo guardar api.json: {ex.Message}");
            }

            _clienteApi.ActualizarConfigApi(actualizada);
            _servidorNotificaciones?.ActualizarApiKey(nuevaKey);
        }

        var cfgApi = _clienteApi.ConfigApiActual;
        if (!cfgApi.EstaHabilitada)
            return (false, false, "Configura una URL válida (ej. http://127.0.0.1:8080).");

        var resSync = await _clienteApi.SincronizarAsync().ConfigureAwait(false);
        var registrado = false;

        var urlNotif = _servidorNotificaciones is not null && _servidorNotificaciones.PuertoActual > 0
            ? cfgApi.ResolverUrlNotificacion(_servidorNotificaciones.PuertoActual)
            : "http://127.0.0.1:5055/api/notificar";

        registrado = await _clienteApi.EnviarHeartbeatAsync(urlNotif, DetectorSesion.EstaDesbloqueada()).ConfigureAwait(false);
        if (!registrado)
        {
            registrado = await _clienteApi.RegistrarClienteAsync(urlNotif).ConfigureAwait(false);
        }
        _clienteApi.IniciarHeartbeat(urlNotif, DetectorSesion.EstaDesbloqueada);
        _clienteApi.IniciarRespaldoPeriodico(urlNotif);

        if (resSync.Exito)
        {
            lock (_configLock)
            {
                _config = resSync.Configuracion;
            }
        }

        return (resSync.Exito, registrado, resSync.Mensaje);
    }

    internal async Task<(bool Ok, string Mensaje)> LanzarAlertaPruebaAsync(string? configJson = null)
    {
        if (!string.IsNullOrWhiteSpace(configJson))
        {
            var parsed = LectorConfiguracion.LeerDesdeJson(configJson, "alerta manual");
            if (parsed.Advertencia is null)
            {
                lock (_configLock)
                {
                    _config = parsed.Configuracion;
                }
                _ventanaEstado?.ActualizarResumen();
            }
        }

        var tcs = new TaskCompletionSource<(bool Ok, string Mensaje)>(TaskCreationOptions.RunContinuationsAsynchronously);

        void EjecutarEnUi()
        {
            try
            {
                if (!DetectorSesion.EstaDesbloqueada())
                {
                    tcs.TrySetResult((false, "La sesión de Windows está bloqueada."));
                    return;
                }

                var config = ObtenerConfiguracionActual();
                var indice = _estado.PrevisualizarSiguiente(_banco.Cantidad);
                var decision = _motor.DispararManual(indice, config.MaxPosposiciones);

                if (decision.ConsumirIndice)
                    _estado.ConfirmarMostrada(decision.IndiceImagen);

                _presentador.MostrarSecuencia(
                    _banco.Todas,
                    decision.PosposicionesRestantes,
                    config.DuracionSegundos,
                    segundosPorImagen: 60);

                tcs.TrySetResult((true, $"Alerta SST lanzada ({config.DuracionSegundos} s)."));
            }
            catch (Exception ex)
            {
                tcs.TrySetResult((false, $"No se pudo mostrar la alerta: {ex.Message}"));
            }
        }

        if (_uiContext is not null)
        {
            _uiContext.Post(_ => EjecutarEnUi(), null);
        }
        else
        {
            EjecutarEnUi();
        }

        return await tcs.Task.ConfigureAwait(false);
    }

    private ConfiguracionApp ObtenerConfiguracionActual()
    {
        lock (_configLock)
        {
            return _config;
        }
    }

    private void AlRecibirAlertaRemota(object? sender, string? configJson)
    {
        _ = LanzarAlertaPruebaAsync(configJson);
    }

    private void AlActualizarConfiguracion(object? sender, ConfiguracionApp nueva)
    {
        lock (_configLock)
        {
            _config = nueva;
        }

        _ventanaEstado?.ActualizarResumen();

        void NotificarUi()
        {
            if (_icono.Visible)
            {
                _icono.ShowBalloonTip(
                    3000,
                    "Pausas Activas",
                    $"Configuración actualizada (v{nueva.Version}): {nueva.HorasPausa.Count} pausa(s), {nueva.DuracionSegundos} s.",
                    ToolTipIcon.Info);
            }
        }

        if (_uiContext is not null)
        {
            _uiContext.Post(_ => NotificarUi(), null);
        }
    }

    private void Evaluar()
    {
        try
        {
            var config = ObtenerConfiguracionActual();
            var ahora = DateTime.Now;
            var laborable = config.DiasLaborables.Contains(ahora.DayOfWeek);
            var indice = _estado.PrevisualizarSiguiente(_banco.Cantidad);
            var decision = _motor.Tick(
                ahora,
                DetectorSesion.EstaDesbloqueada(),
                laborable,
                config.HorasPausa,
                indice,
                config.MaxPosposiciones);

            if (decision.Tipo == TipoDecision.Ninguna)
                return;

            if (decision.ConsumirIndice)
                _estado.ConfirmarMostrada(decision.IndiceImagen);

            _presentador.MostrarSecuencia(
                _banco.Todas,
                decision.PosposicionesRestantes,
                config.DuracionSegundos,
                segundosPorImagen: 60);

            _ = SincronizarAlEjecutarPausaAsync();
        }
        catch (Exception ex) when (ex is IOException or InvalidOperationException or UnauthorizedAccessException)
        {
            System.Diagnostics.Debug.WriteLine(ex);
        }
    }

    private async Task SincronizarAlEjecutarPausaAsync()
    {
        if (_clienteApi is null)
            return;

        if (Interlocked.Exchange(ref _sincronizacionEnCurso, 1) == 1)
            return;

        try
        {
            await _clienteApi.SincronizarAsync().ConfigureAwait(false);
        }
        catch (Exception ex)
        {
            System.Diagnostics.Debug.WriteLine($"No se pudo sincronizar al ejecutar la pausa: {ex.Message}");
        }
        finally
        {
            Interlocked.Exchange(ref _sincronizacionEnCurso, 0);
        }
    }

    private void Salir()
    {
        _timer.Stop();
        if (_clienteApi is not null)
        {
            _clienteApi.ConfiguracionActualizada -= AlActualizarConfiguracion;
            _clienteApi.AlertaRemotaSolicitada -= AlRecibirAlertaRemota;
        }
        _ventanaEstado?.CerrarDefinitivo();
        _ventanaEstado?.Dispose();
        _servidorNotificaciones?.Dispose();
        _clienteApi?.Dispose();
        _presentador.Cerrar();
        (_presentador as IDisposable)?.Dispose();
        (_banco as IDisposable)?.Dispose();
        _icono.Visible = false;
        _icono.Dispose();
        ExitThread();
    }
}
