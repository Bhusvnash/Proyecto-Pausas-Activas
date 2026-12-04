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
    private readonly SynchronizationContext? _uiContext;
    private readonly NotifyIcon _icono;
    private readonly System.Windows.Forms.Timer _timer;
    private int _sincronizacionEnCurso;

    public AplicacionBandeja(
        ConfiguracionApp config,
        AlmacenEstado estado,
        IPresentadorPausa? presentador = null,
        MotorPausas? motor = null,
        BancoImagenes? banco = null,
        ClienteConfiguracionApi? clienteApi = null)
    {
        _config = config;
        _estado = estado;
        _motor = motor ?? new MotorPausas();
        _banco = banco ?? new BancoImagenes();
        _presentador = presentador ?? new VentanaPausa(new ReproductorSonido());
        _clienteApi = clienteApi;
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
        }
        _clienteApi?.Dispose();
        _presentador.Cerrar();
        (_presentador as IDisposable)?.Dispose();
        (_banco as IDisposable)?.Dispose();
        _icono.Visible = false;
        _icono.Dispose();
        ExitThread();
    }
}
