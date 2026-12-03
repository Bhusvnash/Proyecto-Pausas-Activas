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
    private readonly SynchronizationContext? _uiContext;
    private readonly NotifyIcon _icono;
    private readonly System.Windows.Forms.Timer _timer;

    public AplicacionBandeja(
        ConfiguracionApp config,
        AlmacenEstado estado,
        IPresentadorPausa? presentador = null,
        MotorPausas? motor = null,
        BancoImagenes? banco = null,
        ClienteConfiguracionApi? clienteApi = null,
        ServidorNotificaciones? servidorNotificaciones = null)
    {
        _config = config;
        _estado = estado;
        _motor = motor ?? new MotorPausas();
        _banco = banco ?? new BancoImagenes();
        _presentador = presentador ?? new VentanaPausa(new ReproductorSonido());
        _clienteApi = clienteApi;
        _servidorNotificaciones = servidorNotificaciones;
        _uiContext = SynchronizationContext.Current;

        if (_clienteApi is not null)
        {
            _clienteApi.ConfiguracionActualizada += AlActualizarConfiguracion;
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
        if (_clienteApi is not null)
        {
            menu.Items.Add("Sincronizar ahora", null, (_, _) => _ = SincronizarManualAsync());
        }
        menu.Items.Add("Salir", null, (_, _) => Salir());

        _icono = new NotifyIcon
        {
            Icon = (Icon)SystemIcons.Application.Clone(),
            Visible = true,
            Text = "Pausas Activas",
            ContextMenuStrip = menu
        };

        _timer = new System.Windows.Forms.Timer { Interval = 1000 };
        _timer.Tick += (_, _) => Evaluar();
        _timer.Start();
    }

    private ConfiguracionApp ObtenerConfiguracionActual()
    {
        lock (_configLock)
        {
            return _config;
        }
    }

    private void AlActualizarConfiguracion(object? sender, ConfiguracionApp nueva)
    {
        lock (_configLock)
        {
            _config = nueva;
        }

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

    private async Task SincronizarManualAsync()
    {
        if (_clienteApi is null)
            return;

        var resultado = await _clienteApi.SincronizarAsync().ConfigureAwait(false);
        if (_uiContext is not null)
        {
            _uiContext.Post(_ =>
            {
                if (_icono.Visible)
                {
                    _icono.ShowBalloonTip(
                        3000,
                        "Pausas Activas",
                        resultado.Mensaje,
                        resultado.Exito ? ToolTipIcon.Info : ToolTipIcon.Warning);
                }
            }, null);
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

            _presentador.Mostrar(
                _banco.Obtener(decision.IndiceImagen),
                decision.PosposicionesRestantes,
                config.DuracionSegundos);
        }
        catch (Exception ex) when (ex is IOException or InvalidOperationException or UnauthorizedAccessException)
        {
            System.Diagnostics.Debug.WriteLine(ex);
        }
    }

    private void Salir()
    {
        _timer.Stop();
        if (_clienteApi is not null)
        {
            _clienteApi.ConfiguracionActualizada -= AlActualizarConfiguracion;
        }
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
