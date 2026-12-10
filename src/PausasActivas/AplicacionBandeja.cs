using PausasActivas.Nucleo;
using PausasActivas.Presentacion;
using PausasActivas.Recursos;

namespace PausasActivas;

internal sealed class AplicacionBandeja : ApplicationContext
{
    private readonly object _configLock = new();
    private ConfiguracionApp? _config;
    private readonly AlmacenEstado _estado;
    private readonly MotorPausas _motor;
    private readonly BancoImagenes _banco;
    private readonly IReproductorSonido _sonido;
    private readonly IPresentadorPausa _presentador;
    private readonly ClienteConfiguracionApi _clienteApi;
    private readonly string _rutaApiConfig;
    private readonly SynchronizationContext? _uiContext;
    private readonly NotifyIcon _icono;
    private readonly ToolStripMenuItem _itemEstado;
    private readonly ToolStripMenuItem _itemSincronizar;
    private readonly ToolStripMenuItem _itemSalir;
    private readonly System.Windows.Forms.Timer _timer;
    private readonly List<Form> _ventanasMensajes = [];
    private readonly HashSet<long> _entregasProcesadas = [];
    private readonly object _entregasLock = new();

    private VentanaEstadoConexion? _ventanaEstado;
    private int _alarmasAbiertas;

    public AplicacionBandeja(
        AlmacenEstado estado,
        ClienteConfiguracionApi clienteApi,
        IPresentadorPausa? presentador = null,
        MotorPausas? motor = null,
        BancoImagenes? banco = null,
        IReproductorSonido? sonido = null,
        string? rutaApiConfig = null,
        bool mostrarVentanaAlIniciar = false,
        bool evaluarVentanaInicial = true)
    {
        _estado = estado;
        _clienteApi = clienteApi;
        _config = clienteApi.ConfiguracionActual;
        _motor = motor ?? new MotorPausas();
        _banco = banco ?? new BancoImagenes();
        _sonido = sonido ?? new ReproductorSonido();
        _presentador = presentador ?? new VentanaPausa(_sonido);
        _rutaApiConfig = rutaApiConfig ?? Path.Combine(AppContext.BaseDirectory, "api.json");
        _uiContext = SynchronizationContext.Current;

        _clienteApi.ConfiguracionActualizada += AlActualizarConfiguracion;
        _clienteApi.EstadoCambiado += AlCambiarEstadoCliente;
        _clienteApi.ErrorConfiguracionRecibida += AlRecibirErrorConfiguracion;
        _clienteApi.ReActivacionRequerida += AlRequerirReActivacion;
        _clienteApi.PausaForzadaSolicitada += AlSolicitarPausaForzada;
        _clienteApi.MensajeRecibido += AlRecibirMensajeRemoto;

        _presentador.PosponerSolicitado += (_, _) => AlPosponer();
        _presentador.SaltarSolicitado += (_, _) => AlSaltar();
        _presentador.TermineSolicitado += (_, _) => AlTerminar();

        var menu = new ContextMenuStrip();
        _itemEstado = new ToolStripMenuItem("Activación y estado…", null, (_, _) => AbrirVentanaEstado());
        _itemSincronizar = new ToolStripMenuItem("Sincronizar ahora", null, (_, _) => _ = _clienteApi.EjecutarHeartbeatAsync(DetectorSesion.EstaDesbloqueada()));
        _itemSalir = new ToolStripMenuItem("Salir", null, (_, _) => IntentarSalir());

        menu.Items.Add(_itemEstado);
        menu.Items.Add(_itemSincronizar);
        menu.Items.Add(new ToolStripSeparator());
        menu.Items.Add(_itemSalir);
        menu.Opening += (_, _) => ActualizarDisponibilidadMenu();

        _icono = new NotifyIcon
        {
            Icon = (Icon)SystemIcons.Application.Clone(),
            Visible = true,
            Text = ConstruirTextoTooltip(),
            ContextMenuStrip = menu
        };
        _icono.DoubleClick += (_, _) => AbrirVentanaEstado();

        _timer = new System.Windows.Forms.Timer { Interval = 1000 };
        _timer.Tick += (_, _) => Evaluar();
        _timer.Start();

        // RF-ESC-01: si el equipo no está activado, pedir activación; o abrir si el usuario lanzó el .exe manualmente
        if (evaluarVentanaInicial && (!_clienteApi.EstaActivado || mostrarVentanaAlIniciar))
        {
            AbrirVentanaEstado();
        }
    }

    internal void AbrirVentanaEstado(string? aviso = null)
    {
        if (_ventanaEstado is null || _ventanaEstado.IsDisposed)
        {
            _ventanaEstado = new VentanaEstadoConexion(
                obtenerEstadoCliente: () => (
                    _clienteApi.Estado,
                    _clienteApi.DetalleEstado,
                    _clienteApi.UrlBaseActual,
                    _clienteApi.EstaActivado),
                obtenerConfig: ObtenerConfiguracionActual,
                obtenerSaltosRestantesHoy: () =>
                {
                    var cfg = ObtenerConfiguracionActual();
                    return cfg is null ? 0 : ObtenerSaltosRestantesHoy(cfg);
                },
                activarEquipo: async (url, token) =>
                {
                    var res = await _clienteApi.ActivarDispositivoAsync(url, token).ConfigureAwait(false);
                    if (res.Exito)
                    {
                        ConfiguracionApi.GuardarUrlBase(_rutaApiConfig, url, _clienteApi.IntervaloHeartbeatSegundos);
                        _clienteApi.IniciarHeartbeatPeriodico(DetectorSesion.EstaDesbloqueada);
                    }
                    return res;
                },
                sincronizarAhora: () => _clienteApi.EjecutarHeartbeatAsync(DetectorSesion.EstaDesbloqueada()));
        }

        _ventanaEstado.MostrarVentana(aviso);
    }

    private ConfiguracionApp? ObtenerConfiguracionActual()
    {
        lock (_configLock)
        {
            return _config;
        }
    }

    private int ObtenerSaltosRestantesHoy(ConfiguracionApp config) =>
        _estado.ObtenerSaltosRestantes(DateOnly.FromDateTime(DateTime.Now), config.MaxSaltosDia);

    private void AlPosponer()
    {
        var config = ObtenerConfiguracionActual();
        if (config is null)
            return;

        if (_motor.Posponer(DateTime.Now, config.PosponerMinutos, config.MaxPosposiciones))
        {
            _presentador.Cerrar();
            ActualizarDisponibilidadMenu();
        }
    }

    private void AlSaltar()
    {
        var config = ObtenerConfiguracionActual();
        if (config is null)
            return;

        var hoy = DateOnly.FromDateTime(DateTime.Now);
        if (_estado.ObtenerSaltosRestantes(hoy, config.MaxSaltosDia) <= 0)
        {
            _presentador.ActualizarLimitesEnVivo(0);
            return;
        }

        var restantesDespues = _estado.RegistrarSalto(hoy, config.MaxSaltosDia);
        var evento = _motor.Saltar(DateTime.Now, restantesDespues);
        _presentador.Cerrar();
        ActualizarDisponibilidadMenu();
        _ventanaEstado?.RefrescarVista();

        if (evento is not null)
        {
            _ = _clienteApi.EncolarYEnviarEventoPausaAsync(evento);
        }
    }

    private void AlTerminar()
    {
        var config = ObtenerConfiguracionActual();
        var restantes = config is null ? (int?)null : ObtenerSaltosRestantesHoy(config);
        var evento = _motor.Terminar(DateTime.Now, restantes);
        _presentador.Cerrar();
        ActualizarDisponibilidadMenu();

        if (evento is not null)
        {
            _ = _clienteApi.EncolarYEnviarEventoPausaAsync(evento);
        }
    }

    private void AlActualizarConfiguracion(object? sender, ConfiguracionApp? nueva)
    {
        lock (_configLock)
        {
            _config = nueva;
        }

        EjecutarEnHiloUi(() =>
        {
            if (nueva is null)
            {
                _motor.CancelarPorSuspension();
                _presentador.Cerrar();
            }
            else
            {
                // RF-ESC-08: si la configuración cambia durante el día, aplicar nuevo límite a los saltos restantes
                _presentador.ActualizarLimitesEnVivo(ObtenerSaltosRestantesHoy(nueva));
            }

            ActualizarTooltipYMenu();
            _ventanaEstado?.RefrescarVista();
        });
    }

    private void AlCambiarEstadoCliente(object? sender, (EstadoClienteApi Estado, string Detalle) info)
    {
        EjecutarEnHiloUi(() =>
        {
            if (info.Estado is EstadoClienteApi.ServicioSuspendido or EstadoClienteApi.SinActivar)
            {
                _motor.CancelarPorSuspension();
                _presentador.Cerrar();

                if (info.Estado == EstadoClienteApi.ServicioSuspendido && _icono.Visible)
                {
                    _icono.ShowBalloonTip(4000, "Pausas Activas", info.Detalle, ToolTipIcon.Warning);
                }
            }

            ActualizarTooltipYMenu();
            _ventanaEstado?.RefrescarVista();
        });
    }

    private void AlRecibirErrorConfiguracion(object? sender, string error)
    {
        EjecutarEnHiloUi(() =>
        {
            if (_icono.Visible)
            {
                _icono.ShowBalloonTip(
                    4000,
                    "Configuración descartada",
                    $"La API envió una configuración inválida ({error}). Se conserva la anterior.",
                    ToolTipIcon.Warning);
            }
        });
    }

    private void AlRequerirReActivacion(object? sender, string motivo)
    {
        EjecutarEnHiloUi(() =>
        {
            _motor.CancelarPorSuspension();
            _presentador.Cerrar();
            ActualizarTooltipYMenu();
            AbrirVentanaEstado(motivo);

            if (_icono.Visible)
            {
                _icono.ShowBalloonTip(4500, "Activación requerida", motivo, ToolTipIcon.Warning);
            }
        });
    }

    private void AlSolicitarPausaForzada(object? sender, EventArgs e)
    {
        EjecutarEnHiloUi(() =>
        {
            var config = ObtenerConfiguracionActual();
            if (config is null || !_clienteApi.EstaActivado)
                return;

            var ahora = DateTime.Now;
            var saltosRestantes = ObtenerSaltosRestantesHoy(config);
            var indice = _estado.PrevisualizarSiguiente(_banco.Cantidad);
            var decision = _motor.IniciarForzada(
                ahora,
                DetectorSesion.EstaDesbloqueada(),
                config,
                indice,
                _clienteApi.EstaEnModoSinConexion,
                saltosRestantes);

            ProcesarDecisionMotor(decision, config, saltosRestantes);
        });
    }

    private void AlRecibirMensajeRemoto(object? sender, MensajeRemoto mensaje)
    {
        if (mensaje.EntregaId is > 0)
        {
            lock (_entregasLock)
            {
                if (!_entregasProcesadas.Add(mensaje.EntregaId.Value))
                    return;
            }
        }

        _ = Task.Run(async () =>
        {
            var imagen = await _clienteApi.DescargarImagenAsync(mensaje.ImagenUrl).ConfigureAwait(false);
            _ = _clienteApi.ReportarEntregaMensajeAsync(mensaje);

            EjecutarEnHiloUi(() =>
            {
                if (mensaje.EsAlarma)
                {
                    _alarmasAbiertas++;
                    _presentador.RetenerFoco = false;
                    ActualizarDisponibilidadMenu();

                    var ventanaAlarma = new VentanaAlarma(
                        mensaje,
                        imagen,
                        _sonido,
                        alConfirmar: () => _ = _clienteApi.ReportarConfirmacionAlarmaAsync(mensaje));

                    ventanaAlarma.FormClosed += (_, _) =>
                    {
                        _ventanasMensajes.Remove(ventanaAlarma);
                        _alarmasAbiertas = Math.Max(0, _alarmasAbiertas - 1);
                        if (_alarmasAbiertas == 0)
                        {
                            _presentador.RetenerFoco = true;
                        }
                        ActualizarDisponibilidadMenu();
                        ventanaAlarma.Dispose();
                    };

                    _ventanasMensajes.Add(ventanaAlarma);
                    ventanaAlarma.Show();
                }
                else
                {
                    var ventanaNotif = new VentanaNotificacion(mensaje, imagen);
                    ventanaNotif.FormClosed += (_, _) =>
                    {
                        _ventanasMensajes.Remove(ventanaNotif);
                        ventanaNotif.Dispose();
                    };
                    _ventanasMensajes.Add(ventanaNotif);
                    ventanaNotif.Show();
                }
            });
        });
    }

    private void Evaluar()
    {
        try
        {
            if (!_clienteApi.EstaActivado)
                return;

            var config = ObtenerConfiguracionActual();
            if (config is null)
                return;

            var ahora = DateTime.Now;
            var saltosRestantes = ObtenerSaltosRestantesHoy(config);
            var indice = _estado.PrevisualizarSiguiente(_banco.Cantidad);
            var decision = _motor.Tick(
                ahora,
                DetectorSesion.EstaDesbloqueada(),
                config,
                indice,
                _clienteApi.EstaEnModoSinConexion,
                saltosRestantes);

            ProcesarDecisionMotor(decision, config, saltosRestantes);
        }
        catch (Exception ex) when (ex is IOException or InvalidOperationException or UnauthorizedAccessException)
        {
            System.Diagnostics.Debug.WriteLine(ex);
        }
    }

    private void ProcesarDecisionMotor(DecisionPausa decision, ConfiguracionApp config, int saltosRestantes)
    {
        if (decision.EventoGenerado is not null)
        {
            _ = _clienteApi.EncolarYEnviarEventoPausaAsync(decision.EventoGenerado);
        }

        if (decision.Tipo == TipoDecision.Ninguna)
            return;

        if (decision.ConsumirIndice)
            _estado.ConfirmarMostrada(decision.IndiceImagen);

        _presentador.MostrarSecuencia(
            _banco.Todas,
            decision.PosposicionesRestantes,
            saltosRestantes,
            config.DuracionSegundos,
            segundosPorImagen: 60);

        ActualizarDisponibilidadMenu();
    }

    private void ActualizarTooltipYMenu()
    {
        _icono.Text = ConstruirTextoTooltip();
        ActualizarDisponibilidadMenu();
    }

    private void ActualizarDisponibilidadMenu()
    {
        _itemSincronizar.Enabled = _clienteApi.EstaActivado;
        // RF-ESC-07: deshabilitar Salir mientras hay una pausa o alarma urgente activa
        _itemSalir.Enabled = !_presentador.EstaAbierta && _alarmasAbiertas == 0;
    }

    private string ConstruirTextoTooltip()
    {
        var texto = _clienteApi.Estado switch
        {
            EstadoClienteApi.SinActivar => "Pausas Activas — Sin activar",
            EstadoClienteApi.Conectado => $"Pausas Activas — Activo (v{_config?.Version ?? 0})",
            EstadoClienteApi.ConectadoSinConfiguracion => "Pausas Activas — Sin horario en servidor",
            EstadoClienteApi.SinConexionConCache => "Pausas Activas — Sin conexión (caché)",
            EstadoClienteApi.SinConexionSinConfiguracion => "Pausas Activas — Sin conexión (sin horario)",
            EstadoClienteApi.ServicioSuspendido => "Pausas Activas — Servicio suspendido",
            _ => "Pausas Activas"
        };

        return texto.Length <= 63 ? texto : texto[..63];
    }

    private void EjecutarEnHiloUi(Action accion)
    {
        if (_uiContext is not null)
        {
            _uiContext.Post(_ => accion(), null);
        }
        else
        {
            accion();
        }
    }

    private void IntentarSalir()
    {
        if (_presentador.EstaAbierta || _alarmasAbiertas > 0)
            return;

        Salir();
    }

    private void Salir()
    {
        _timer.Stop();
        _clienteApi.ConfiguracionActualizada -= AlActualizarConfiguracion;
        _clienteApi.EstadoCambiado -= AlCambiarEstadoCliente;
        _clienteApi.ErrorConfiguracionRecibida -= AlRecibirErrorConfiguracion;
        _clienteApi.ReActivacionRequerida -= AlRequerirReActivacion;
        _clienteApi.PausaForzadaSolicitada -= AlSolicitarPausaForzada;
        _clienteApi.MensajeRecibido -= AlRecibirMensajeRemoto;

        foreach (var v in _ventanasMensajes.ToList())
        {
            try { v.Dispose(); } catch { }
        }
        _ventanasMensajes.Clear();

        _ventanaEstado?.CerrarDefinitivo();
        _ventanaEstado?.Dispose();
        _clienteApi.Dispose();
        _presentador.Cerrar();
        (_presentador as IDisposable)?.Dispose();
        (_banco as IDisposable)?.Dispose();
        _icono.Visible = false;
        _icono.Dispose();
        ExitThread();
    }
}
