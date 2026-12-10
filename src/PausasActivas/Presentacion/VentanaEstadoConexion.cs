using PausasActivas.Nucleo;

namespace PausasActivas.Presentacion;

/// <summary>
/// Ventana de activación con token y diagnóstico de estado del equipo en v2 (RF-ESC-01, RF-ESC-02, RF-ESC-04).
/// </summary>
internal sealed class VentanaEstadoConexion : Form
{
    private readonly Func<(EstadoClienteApi Estado, string Detalle, string UrlBase, bool EstaActivado)> _obtenerEstadoCliente;
    private readonly Func<ConfiguracionApp?> _obtenerConfig;
    private readonly Func<int> _obtenerSaltosRestantesHoy;
    private readonly Func<string, string, Task<ResultadoActivacion>> _activarEquipo;
    private readonly Func<Task<bool>> _sincronizarAhora;

    private readonly Label _lblEstadoBadge = new();
    private readonly Label _lblEstadoDetalle = new();
    private readonly TextBox _txtUrlApi = new();
    private readonly TextBox _txtToken = new();
    private readonly CheckBox _chkMostrarToken = new();
    private readonly Label _lblResumenConfig = new();
    private readonly Button _btnActivar = new();
    private readonly Button _btnSincronizar = new();
    private readonly Button _btnOcultar = new();
    private bool _cierreDefinitivo;

    public VentanaEstadoConexion(
        Func<(EstadoClienteApi Estado, string Detalle, string UrlBase, bool EstaActivado)> obtenerEstadoCliente,
        Func<ConfiguracionApp?> obtenerConfig,
        Func<int> obtenerSaltosRestantesHoy,
        Func<string, string, Task<ResultadoActivacion>> activarEquipo,
        Func<Task<bool>> sincronizarAhora)
    {
        _obtenerEstadoCliente = obtenerEstadoCliente;
        _obtenerConfig = obtenerConfig;
        _obtenerSaltosRestantesHoy = obtenerSaltosRestantesHoy;
        _activarEquipo = activarEquipo;
        _sincronizarAhora = sincronizarAhora;

        ConstruirInterfaz();
        RefrescarVista();
    }

    public void MostrarVentana(string? avisoPrioritario = null)
    {
        RefrescarVista();
        if (!string.IsNullOrWhiteSpace(avisoPrioritario))
        {
            _lblEstadoDetalle.Text = avisoPrioritario;
        }

        if (!Visible)
            Show();

        WindowState = FormWindowState.Normal;
        BringToFront();
        Activate();
    }

    public void RefrescarVista()
    {
        if (IsDisposed)
            return;

        if (InvokeRequired)
        {
            BeginInvoke(RefrescarVista);
            return;
        }

        var (estado, detalle, urlBase, estaActivado) = _obtenerEstadoCliente();
        if (string.IsNullOrWhiteSpace(_txtUrlApi.Text) && !string.IsNullOrWhiteSpace(urlBase))
        {
            _txtUrlApi.Text = urlBase;
        }

        _btnSincronizar.Enabled = estaActivado;
        _btnActivar.Text = estaActivado ? "Reactivar / Cambiar token" : "Activar equipo";

        AplicarBadgeEstado(estado, detalle);
        CargarResumenConfig();
    }

    public void CerrarDefinitivo()
    {
        _cierreDefinitivo = true;
        Close();
    }

    protected override void OnFormClosing(FormClosingEventArgs e)
    {
        if (!_cierreDefinitivo && e.CloseReason == CloseReason.UserClosing)
        {
            e.Cancel = true;
            Hide();
            return;
        }

        base.OnFormClosing(e);
    }

    private void AplicarBadgeEstado(EstadoClienteApi estado, string detalle)
    {
        switch (estado)
        {
            case EstadoClienteApi.Conectado:
            case EstadoClienteApi.ConectadoSinConfiguracion:
                _lblEstadoBadge.Text = "● CONECTADO";
                _lblEstadoBadge.BackColor = Color.FromArgb(228, 240, 230);
                _lblEstadoBadge.ForeColor = Color.FromArgb(27, 77, 50);
                break;

            case EstadoClienteApi.SinConexionConCache:
            case EstadoClienteApi.SinConexionSinConfiguracion:
                _lblEstadoBadge.Text = "● SIN CONEXIÓN (CACHÉ)";
                _lblEstadoBadge.BackColor = Color.FromArgb(239, 230, 208);
                _lblEstadoBadge.ForeColor = Color.FromArgb(95, 72, 22);
                break;

            case EstadoClienteApi.ServicioSuspendido:
                _lblEstadoBadge.Text = "⊘ SERVICIO SUSPENDIDO";
                _lblEstadoBadge.BackColor = Color.FromArgb(246, 228, 216);
                _lblEstadoBadge.ForeColor = Color.FromArgb(145, 28, 28);
                break;

            default:
                _lblEstadoBadge.Text = "○ SIN ACTIVAR";
                _lblEstadoBadge.BackColor = Color.FromArgb(246, 228, 216);
                _lblEstadoBadge.ForeColor = Color.FromArgb(122, 46, 22);
                break;
        }

        _lblEstadoDetalle.Text = detalle;
    }

    private void CargarResumenConfig()
    {
        var cfg = _obtenerConfig();
        if (cfg is null)
        {
            _lblResumenConfig.Text =
                "Sin configuración activa en este momento.\n" +
                "El equipo no mostrará pausas hasta estar activado con un token válido y recibir el horario desde la API.";
            return;
        }

        var horas = string.Join(", ", cfg.HorasPausa.Select(h => h.ToString("HH:mm")));
        var dias = string.Join(", ", cfg.DiasLaborables);
        var saltosRestantes = _obtenerSaltosRestantesHoy();
        _lblResumenConfig.Text =
            $"Versión: v{cfg.Version}  |  Duración: {cfg.DuracionSegundos} s  |  Posponer: {cfg.PosponerMinutos} min (máx. {cfg.MaxPosposiciones})  |  Saltos hoy: {saltosRestantes}/{cfg.MaxSaltosDia}\n" +
            $"Horarios: {horas}\n" +
            $"Días: {dias}";
    }

    private async Task EjecutarActivacionAsync()
    {
        CambiarBotones(false);
        _lblEstadoDetalle.Text = "Validando token y activando equipo con la API…";

        try
        {
            var res = await _activarEquipo(_txtUrlApi.Text.Trim(), _txtToken.Text.Trim());
            if (res.Exito)
            {
                _txtToken.Clear();
            }
            RefrescarVista();
            _lblEstadoDetalle.Text = res.Mensaje;
        }
        finally
        {
            CambiarBotones(true);
        }
    }

    private async Task EjecutarSincronizacionAsync()
    {
        CambiarBotones(false);
        _lblEstadoDetalle.Text = "Sincronizando con el servidor…";
        try
        {
            await _sincronizarAhora();
            RefrescarVista();
        }
        finally
        {
            CambiarBotones(true);
        }
    }

    private void CambiarBotones(bool habilitados)
    {
        _btnActivar.Enabled = habilitados;
        _btnSincronizar.Enabled = habilitados && _obtenerEstadoCliente().EstaActivado;
    }

    private void ConstruirInterfaz()
    {
        var verde = Color.FromArgb(28, 69, 50);
        var crema = Color.FromArgb(245, 247, 244);
        var borde = Color.FromArgb(212, 222, 215);

        Text = $"Pausas Activas — Activación y estado ({Environment.MachineName})";
        FormBorderStyle = FormBorderStyle.FixedSingle;
        MaximizeBox = false;
        StartPosition = FormStartPosition.CenterScreen;
        ClientSize = new Size(680, 445);
        BackColor = crema;
        Font = new Font("Segoe UI", 9.5F);

        var header = new Panel { Dock = DockStyle.Top, Height = 58, BackColor = verde };
        header.Controls.Add(new Label
        {
            Text = $"PAUSAS ACTIVAS · {Environment.MachineName}",
            ForeColor = Color.White,
            Font = new Font("Segoe UI", 12.5F, FontStyle.Bold),
            Dock = DockStyle.Left,
            Width = 420,
            TextAlign = ContentAlignment.MiddleLeft,
            Padding = new Padding(20, 0, 0, 0)
        });
        header.Controls.Add(new Label
        {
            Text = "Activación y sincronización SST",
            ForeColor = Color.FromArgb(196, 219, 206),
            Font = new Font("Segoe UI", 9.5F),
            Dock = DockStyle.Fill,
            TextAlign = ContentAlignment.MiddleRight,
            Padding = new Padding(0, 0, 20, 0)
        });

        var contenido = new Panel
        {
            Dock = DockStyle.Fill,
            Padding = new Padding(20, 14, 20, 14),
            BackColor = crema
        };

        var cardWeb = CrearTarjeta("1. Activación con token y conexión a la API", 16, 14, 640, 192, borde);
        _lblEstadoBadge.Location = new Point(16, 36);
        _lblEstadoBadge.AutoSize = true;
        _lblEstadoBadge.Padding = new Padding(10, 4, 10, 4);
        _lblEstadoBadge.Font = new Font("Segoe UI", 9F, FontStyle.Bold);

        _lblEstadoDetalle.Location = new Point(16, 68);
        _lblEstadoDetalle.Size = new Size(608, 36);
        _lblEstadoDetalle.ForeColor = Color.FromArgb(74, 85, 78);

        var lblUrl = new Label { Text = "URL de la API:", Location = new Point(16, 108), AutoSize = true };
        _txtUrlApi.Location = new Point(16, 128);
        _txtUrlApi.Size = new Size(250, 26);

        var lblToken = new Label { Text = "Token de la empresa (API Key):", Location = new Point(278, 108), AutoSize = true };
        _txtToken.Location = new Point(278, 128);
        _txtToken.Size = new Size(190, 26);
        _txtToken.UseSystemPasswordChar = true;

        _chkMostrarToken.Text = "Mostrar token";
        _chkMostrarToken.Location = new Point(278, 158);
        _chkMostrarToken.AutoSize = true;
        _chkMostrarToken.CheckedChanged += (_, _) => _txtToken.UseSystemPasswordChar = !_chkMostrarToken.Checked;

        _btnActivar.Text = "Activar equipo";
        _btnActivar.Location = new Point(478, 126);
        _btnActivar.Size = new Size(146, 30);
        EstilizarBoton(_btnActivar, verde, Color.White, verde);
        _btnActivar.Click += async (_, _) => await EjecutarActivacionAsync();

        cardWeb.Controls.AddRange([_lblEstadoBadge, _lblEstadoDetalle, lblUrl, _txtUrlApi, lblToken, _txtToken, _chkMostrarToken, _btnActivar]);

        var cardCfg = CrearTarjeta("2. Configuración recibida de la API", 16, 218, 640, 108, borde);
        _lblResumenConfig.Location = new Point(16, 34);
        _lblResumenConfig.Size = new Size(608, 62);
        _lblResumenConfig.ForeColor = Color.FromArgb(40, 52, 45);
        cardCfg.Controls.Add(_lblResumenConfig);

        _btnSincronizar.Text = "Sincronizar ahora";
        _btnSincronizar.Location = new Point(16, 340);
        _btnSincronizar.Size = new Size(175, 34);
        EstilizarBoton(_btnSincronizar, verde, Color.White, verde);
        _btnSincronizar.Click += async (_, _) => await EjecutarSincronizacionAsync();

        _btnOcultar.Text = "Ocultar en bandeja";
        _btnOcultar.Location = new Point(516, 340);
        _btnOcultar.Size = new Size(140, 34);
        EstilizarBoton(_btnOcultar, Color.White, Color.FromArgb(90, 98, 92), borde);
        _btnOcultar.Click += (_, _) => Hide();

        contenido.Controls.AddRange([cardWeb, cardCfg, _btnSincronizar, _btnOcultar]);
        Controls.Add(contenido);
        Controls.Add(header);
    }

    private static Panel CrearTarjeta(string titulo, int x, int y, int ancho, int alto, Color borde)
    {
        var panel = new Panel
        {
            Location = new Point(x, y),
            Size = new Size(ancho, alto),
            BackColor = Color.White
        };
        panel.Paint += (_, e) =>
        {
            using var pen = new Pen(borde);
            e.Graphics.DrawRectangle(pen, 0, 0, panel.Width - 1, panel.Height - 1);
        };
        panel.Controls.Add(new Label
        {
            Text = titulo,
            Location = new Point(16, 10),
            AutoSize = true,
            Font = new Font("Segoe UI", 9.5F, FontStyle.Bold),
            ForeColor = Color.FromArgb(28, 69, 50)
        });
        return panel;
    }

    private static void EstilizarBoton(Button boton, Color fondo, Color frente, Color borde)
    {
        boton.BackColor = fondo;
        boton.ForeColor = frente;
        boton.FlatStyle = FlatStyle.Flat;
        boton.FlatAppearance.BorderSize = 1;
        boton.FlatAppearance.BorderColor = borde;
        boton.Font = new Font("Segoe UI", 9F, FontStyle.Bold);
        boton.Cursor = Cursors.Hand;
    }
}
