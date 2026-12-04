using PausasActivas.Nucleo;

namespace PausasActivas.Presentacion;

internal sealed class VentanaEstadoConexion : Form
{
    private readonly Func<ConfiguracionApp> _obtenerConfig;
    private readonly Func<ConfiguracionApi> _obtenerApiConfig;
    private readonly Func<int?> _obtenerPuertoLocal;
    private readonly Func<string, string, Task<(bool Conectado, bool Registrado, string Mensaje)>> _verificarYGuardar;
    private readonly Func<Task<(bool Ok, string Mensaje)>> _probarAlerta;

    private readonly Label _lblEstadoBadge = new();
    private readonly Label _lblEstadoDetalle = new();
    private readonly TextBox _txtUrlApi = new();
    private readonly TextBox _txtApiKey = new();
    private readonly Label _lblPuerto = new();
    private readonly TextBox _txtUrlLocal = new();
    private readonly TextBox _txtUrlLan = new();
    private readonly Label _lblResumenConfig = new();
    private readonly Button _btnVerificar = new();
    private readonly Button _btnGuardarConectar = new();
    private readonly Button _btnProbarAlerta = new();
    private readonly Button _btnCopiarLan = new();
    private readonly Button _btnOcultar = new();
    private bool _cierreDefinitivo;

    public VentanaEstadoConexion(
        Func<ConfiguracionApp> obtenerConfig,
        Func<ConfiguracionApi> obtenerApiConfig,
        Func<int?> obtenerPuertoLocal,
        Func<string, string, Task<(bool Conectado, bool Registrado, string Mensaje)>> verificarYGuardar,
        Func<Task<(bool Ok, string Mensaje)>> probarAlerta)
    {
        _obtenerConfig = obtenerConfig;
        _obtenerApiConfig = obtenerApiConfig;
        _obtenerPuertoLocal = obtenerPuertoLocal;
        _verificarYGuardar = verificarYGuardar;
        _probarAlerta = probarAlerta;

        ConstruirInterfaz();
        CargarDatosActuales();
    }

    public void MostrarYVerificar()
    {
        CargarDatosActuales();
        if (!Visible)
            Show();

        WindowState = FormWindowState.Normal;
        BringToFront();
        Activate();
        _ = EjecutarVerificacionAsync(guardar: false);
    }

    public void ActualizarResumen()
    {
        if (IsDisposed)
            return;

        if (InvokeRequired)
        {
            BeginInvoke(ActualizarResumen);
            return;
        }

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

    private void CargarDatosActuales()
    {
        var api = _obtenerApiConfig();
        _txtUrlApi.Text = api.UrlBaseApi;
        _txtApiKey.Text = api.ApiKey;

        var puerto = _obtenerPuertoLocal();
        if (puerto.HasValue)
        {
            _lblPuerto.Text = $"● Servicio local activo en puerto {puerto.Value} (escuchando en red local)";
            _lblPuerto.ForeColor = Color.FromArgb(20, 83, 45);
            _txtUrlLocal.Text = $"http://127.0.0.1:{puerto.Value}/api/notificar";
            var ipLan = ConfiguracionApi.ObtenerIpLan();
            _txtUrlLan.Text = ipLan is not null
                ? $"http://{ipLan}:{puerto.Value}/api/notificar"
                : $"http://127.0.0.1:{puerto.Value}/api/notificar";
        }
        else
        {
            _lblPuerto.Text = "○ Servicio local no iniciado (revisa api.json o si el puerto está ocupado)";
            _lblPuerto.ForeColor = Color.FromArgb(155, 28, 28);
            _txtUrlLocal.Text = "No disponible";
            _txtUrlLan.Text = "No disponible";
        }

        CargarResumenConfig();
    }

    private void CargarResumenConfig()
    {
        var cfg = _obtenerConfig();
        var horas = string.Join(", ", cfg.HorasPausa.Select(h => h.ToString("HH:mm")));
        var dias = string.Join(", ", cfg.DiasLaborables);
        _lblResumenConfig.Text =
            $"Versión: v{cfg.Version}   |   Duración: {cfg.DuracionSegundos} s   |   Posponer: {cfg.PosponerMinutos} min (máx. {cfg.MaxPosposiciones})\n" +
            $"Horarios: {horas}\n" +
            $"Días: {dias}";
    }

    private async Task EjecutarVerificacionAsync(bool guardar)
    {
        CambiarEstadoBotones(habilitados: false);
        EstablecerEstadoVisual(null, "Verificando conexión con el servidor web…");

        try
        {
            var url = guardar ? _txtUrlApi.Text.Trim() : _obtenerApiConfig().UrlBaseApi;
            var key = guardar ? _txtApiKey.Text.Trim() : _obtenerApiConfig().ApiKey;

            var (conectado, registrado, mensaje) = await _verificarYGuardar(url, key);
            CargarDatosActuales();

            if (conectado && registrado)
            {
                EstablecerEstadoVisual(true, $"Conectado y vinculado con la web · {mensaje}");
            }
            else if (conectado)
            {
                EstablecerEstadoVisual(true, $"Conectado con la web (aviso: no se pudo registrar el PC) · {mensaje}");
            }
            else
            {
                EstablecerEstadoVisual(false, mensaje);
            }
        }
        catch (Exception ex)
        {
            EstablecerEstadoVisual(false, $"Error al verificar conexión: {ex.Message}");
        }
        finally
        {
            CambiarEstadoBotones(habilitados: true);
        }
    }

    private void EstablecerEstadoVisual(bool? ok, string detalle)
    {
        if (ok is true)
        {
            _lblEstadoBadge.Text = "● CONECTADO";
            _lblEstadoBadge.BackColor = Color.FromArgb(228, 240, 230);
            _lblEstadoBadge.ForeColor = Color.FromArgb(27, 77, 50);
        }
        else if (ok is false)
        {
            _lblEstadoBadge.Text = "○ SIN CONEXIÓN";
            _lblEstadoBadge.BackColor = Color.FromArgb(246, 228, 216);
            _lblEstadoBadge.ForeColor = Color.FromArgb(122, 46, 22);
        }
        else
        {
            _lblEstadoBadge.Text = "… VERIFICANDO";
            _lblEstadoBadge.BackColor = Color.FromArgb(239, 230, 208);
            _lblEstadoBadge.ForeColor = Color.FromArgb(74, 67, 59);
        }

        _lblEstadoDetalle.Text = detalle;
    }

    private void CambiarEstadoBotones(bool habilitados)
    {
        _btnVerificar.Enabled = habilitados;
        _btnGuardarConectar.Enabled = habilitados;
        _btnProbarAlerta.Enabled = habilitados;
    }

    private void ConstruirInterfaz()
    {
        var verde = Color.FromArgb(28, 69, 50);
        var crema = Color.FromArgb(245, 247, 244);
        var borde = Color.FromArgb(212, 222, 215);

        Text = $"Pausas Activas — Estado y conexión ({Environment.MachineName})";
        FormBorderStyle = FormBorderStyle.FixedSingle;
        MaximizeBox = false;
        StartPosition = FormStartPosition.CenterScreen;
        ClientSize = new Size(680, 565);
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
            Text = "Conexión y pruebas SST",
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

        // Tarjeta 1: Estado y servidor web
        var cardWeb = CrearTarjeta("1. Conexión con el panel web (PHP)", 16, 14, 640, 175, borde);
        _lblEstadoBadge.Location = new Point(16, 36);
        _lblEstadoBadge.AutoSize = true;
        _lblEstadoBadge.Padding = new Padding(10, 4, 10, 4);
        _lblEstadoBadge.Font = new Font("Segoe UI", 9F, FontStyle.Bold);

        _lblEstadoDetalle.Location = new Point(16, 68);
        _lblEstadoDetalle.Size = new Size(604, 24);
        _lblEstadoDetalle.ForeColor = Color.FromArgb(74, 85, 78);

        var lblUrl = new Label { Text = "URL del servidor web:", Location = new Point(16, 100), AutoSize = true };
        _txtUrlApi.Location = new Point(16, 120);
        _txtUrlApi.Size = new Size(290, 26);

        var lblKey = new Label { Text = "API Key:", Location = new Point(320, 100), AutoSize = true };
        _txtApiKey.Location = new Point(320, 120);
        _txtApiKey.Size = new Size(175, 26);

        _btnGuardarConectar.Text = "Guardar y conectar";
        _btnGuardarConectar.Location = new Point(504, 118);
        _btnGuardarConectar.Size = new Size(120, 30);
        EstilizarBoton(_btnGuardarConectar, verde, Color.White, verde);
        _btnGuardarConectar.Click += async (_, _) => await EjecutarVerificacionAsync(guardar: true);

        cardWeb.Controls.AddRange([_lblEstadoBadge, _lblEstadoDetalle, lblUrl, _txtUrlApi, lblKey, _txtApiKey, _btnGuardarConectar]);

        // Tarjeta 2: Servicio local (para pruebas desde la web)
        var cardLocal = CrearTarjeta("2. Servicio local de este PC (para recibir alertas de la web)", 16, 202, 640, 130, borde);
        _lblPuerto.Location = new Point(16, 34);
        _lblPuerto.Size = new Size(604, 22);
        _lblPuerto.Font = new Font("Segoe UI", 9.5F, FontStyle.Bold);

        var lblLocal = new Label { Text = "URL en este PC:", Location = new Point(16, 64), AutoSize = true };
        _txtUrlLocal.Location = new Point(120, 61);
        _txtUrlLocal.Size = new Size(375, 24);
        _txtUrlLocal.ReadOnly = true;
        _txtUrlLocal.BackColor = crema;

        var lblLan = new Label { Text = "URL en red LAN:", Location = new Point(16, 94), AutoSize = true };
        _txtUrlLan.Location = new Point(120, 91);
        _txtUrlLan.Size = new Size(375, 24);
        _txtUrlLan.ReadOnly = true;
        _txtUrlLan.BackColor = crema;

        _btnCopiarLan.Text = "Copiar URL LAN";
        _btnCopiarLan.Location = new Point(504, 89);
        _btnCopiarLan.Size = new Size(120, 28);
        EstilizarBoton(_btnCopiarLan, Color.White, verde, borde);
        _btnCopiarLan.Click += (_, _) =>
        {
            if (!string.IsNullOrWhiteSpace(_txtUrlLan.Text) && _txtUrlLan.Text.StartsWith("http", StringComparison.OrdinalIgnoreCase))
            {
                Clipboard.SetText(_txtUrlLan.Text);
                EstablecerEstadoVisual(true, $"Copiada al portapapeles: {_txtUrlLan.Text}");
            }
        };

        cardLocal.Controls.AddRange([_lblPuerto, lblLocal, _txtUrlLocal, lblLan, _txtUrlLan, _btnCopiarLan]);

        // Tarjeta 3: Configuración activa
        var cardCfg = CrearTarjeta("3. Configuración activa cargada", 16, 344, 640, 102, borde);
        _lblResumenConfig.Location = new Point(16, 34);
        _lblResumenConfig.Size = new Size(604, 58);
        _lblResumenConfig.ForeColor = Color.FromArgb(40, 52, 45);
        cardCfg.Controls.Add(_lblResumenConfig);

        // Barra de botones inferior
        _btnVerificar.Text = "Verificar conexión ahora";
        _btnVerificar.Location = new Point(16, 460);
        _btnVerificar.Size = new Size(185, 34);
        EstilizarBoton(_btnVerificar, verde, Color.White, verde);
        _btnVerificar.Click += async (_, _) => await EjecutarVerificacionAsync(guardar: false);

        _btnProbarAlerta.Text = "Probar alerta SST aquí";
        _btnProbarAlerta.Location = new Point(212, 460);
        _btnProbarAlerta.Size = new Size(175, 34);
        EstilizarBoton(_btnProbarAlerta, Color.White, verde, verde);
        _btnProbarAlerta.Click += async (_, _) =>
        {
            var (ok, msg) = await _probarAlerta();
            EstablecerEstadoVisual(ok, msg);
        };

        _btnOcultar.Text = "Ocultar en bandeja";
        _btnOcultar.Location = new Point(516, 460);
        _btnOcultar.Size = new Size(140, 34);
        EstilizarBoton(_btnOcultar, Color.White, Color.FromArgb(90, 98, 92), borde);
        _btnOcultar.Click += (_, _) => Hide();

        contenido.Controls.AddRange([cardWeb, cardLocal, cardCfg, _btnVerificar, _btnProbarAlerta, _btnOcultar]);
        Controls.Add(contenido);
        Controls.Add(header);

        EstablecerEstadoVisual(null, "Listo para verificar conexión.");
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
