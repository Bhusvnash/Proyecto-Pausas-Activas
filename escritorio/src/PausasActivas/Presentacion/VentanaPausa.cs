using System.ComponentModel;
using PausasActivas.Recursos;

namespace PausasActivas.Presentacion;

/// <summary>
/// Ventana de pausa activa v2: pantalla completa real (100 % incluyendo barra de tareas y cubiertas en
/// monitores secundarios), TopMost con retención de foco, bloqueo de Alt+F4/Esc y límites dinámicos
/// de Posponer y Saltar (RF-ESC-06 a RF-ESC-10).
/// </summary>
internal sealed class VentanaPausa : Form, IPresentadorPausa
{
    private const int WmSysCommand = 0x0112;
    private const int ScMove = 0xF010;
    private const int ScMinimize = 0xF020;

    private readonly IReproductorSonido _sonido;
    private readonly PictureBox _imagen = new();
    private readonly Label _contador = new();
    private readonly Button _posponer = new();
    private readonly Button _saltar = new();
    private readonly Button _termine = new();
    private readonly System.Windows.Forms.Timer _timer = new() { Interval = 1000 };
    private readonly List<CubiertaMonitorSecundario> _cubiertasSecundarias = [];

    private IReadOnlyList<Image> _secuenciaImagenes = [];
    private int _segundosRestantes;
    private int _segundosTranscurridos;
    private int _segundosPorImagen = 60;
    private int _indiceImagenActual;
    private bool _contando;
    private bool _cierreInterno;

    public VentanaPausa(IReproductorSonido sonido)
    {
        _sonido = sonido;
        AplicarApariencia();
        _posponer.Click += (_, _) => PosponerSolicitado?.Invoke(this, EventArgs.Empty);
        _saltar.Click += (_, _) => SaltarSolicitado?.Invoke(this, EventArgs.Empty);
        _termine.Click += (_, _) => TermineSolicitado?.Invoke(this, EventArgs.Empty);
        _timer.Tick += (_, _) => AvanzarContador();
    }

    public event EventHandler? PosponerSolicitado;
    public event EventHandler? SaltarSolicitado;
    public event EventHandler? TermineSolicitado;

    public bool EstaAbierta => Visible;

    [DesignerSerializationVisibility(DesignerSerializationVisibility.Hidden)]
    public bool RetenerFoco { get; set; } = true;

    public void MostrarSecuencia(
        IReadOnlyList<Image> imagenes,
        int posposicionesRestantes,
        int saltosRestantesDia,
        int duracionSegundos,
        int segundosPorImagen = 60)
    {
        if (imagenes.Count == 0)
            throw new ArgumentException("Debe proporcionarse al menos una imagen.", nameof(imagenes));

        _secuenciaImagenes = imagenes;
        _segundosPorImagen = Math.Max(1, segundosPorImagen);
        _segundosTranscurridos = 0;
        _indiceImagenActual = 0;
        _imagen.Image = _secuenciaImagenes[0];
        _segundosRestantes = Math.Max(1, duracionSegundos);
        _contando = true;
        _contador.Text = Formatear(_segundosRestantes);

        _posponer.Visible = true;
        _saltar.Visible = true;
        _termine.Visible = false;

        _posponer.Enabled = posposicionesRestantes > 0;
        _posponer.Text = $"Posponer ({Math.Max(0, posposicionesRestantes)})";

        AplicarEstadoSaltos(saltosRestantesDia);

        ExpandirPantallaCompletaYCubiertas();

        if (!Visible)
            Show();

        TopMost = true;
        BringToFront();
        Activate();
        ActiveControl = null;
        _timer.Start();
    }

    public void ActualizarLimitesEnVivo(int saltosRestantesDia)
    {
        if (IsDisposed)
            return;

        if (InvokeRequired)
        {
            BeginInvoke(() => ActualizarLimitesEnVivo(saltosRestantesDia));
            return;
        }

        if (_contando)
        {
            AplicarEstadoSaltos(saltosRestantesDia);
        }
    }

    private void AplicarEstadoSaltos(int saltosRestantesDia)
    {
        var restantes = Math.Max(0, saltosRestantesDia);
        _saltar.Enabled = restantes > 0;
        _saltar.Text = $"Saltar ({restantes})";
    }

    public void Cerrar()
    {
        _cierreInterno = true;
        _timer.Stop();
        _contando = false;
        CerrarCubiertasSecundarias();
        Hide();
        _cierreInterno = false;
    }

    protected override void Dispose(bool disposing)
    {
        if (disposing)
        {
            _timer.Stop();
            _timer.Dispose();
            CerrarCubiertasSecundarias();
        }
        base.Dispose(disposing);
    }

    // RF-ESC-07: bloquear Alt+F4 y Esc mientras la ventana de pausa está abierta
    protected override bool ProcessCmdKey(ref Message msg, Keys keyData)
    {
        if (keyData == (Keys.Alt | Keys.F4) || keyData == Keys.Escape)
            return true;

        return base.ProcessCmdKey(ref msg, keyData);
    }

    protected override void WndProc(ref Message m)
    {
        if (m.Msg == WmSysCommand)
        {
            var comando = m.WParam.ToInt32() & 0xFFF0;
            if (comando is ScMove or ScMinimize)
                return;
        }

        base.WndProc(ref m);
    }

    protected override void OnFormClosing(FormClosingEventArgs e)
    {
        if (!_cierreInterno && e.CloseReason == CloseReason.UserClosing)
        {
            e.Cancel = true;
            return;
        }

        base.OnFormClosing(e);
    }

    private void AvanzarContador()
    {
        // RF-ESC-06: retener primer plano y foco si otra ventana intenta superponerse
        if (Visible && RetenerFoco)
        {
            TopMost = true;
            if (!ContainsFocus)
            {
                BringToFront();
                Activate();
            }
        }

        if (!_contando)
            return;

        if (_segundosRestantes > 0)
        {
            _segundosRestantes--;
            _segundosTranscurridos++;
        }

        _contador.Text = Formatear(_segundosRestantes);
        if (_segundosRestantes > 0)
        {
            if (_secuenciaImagenes.Count > 1)
            {
                var nuevoIndice = CalcularIndiceSecuencia(_segundosTranscurridos, _segundosPorImagen, _secuenciaImagenes.Count);
                if (nuevoIndice != _indiceImagenActual)
                {
                    _indiceImagenActual = nuevoIndice;
                    _imagen.Image = _secuenciaImagenes[_indiceImagenActual];
                }
            }
            return;
        }

        _contando = false;
        _posponer.Visible = false;
        _saltar.Visible = false;
        _termine.Visible = true;
        ActiveControl = null;
        _sonido.Reproducir();
    }

    internal static int CalcularIndiceSecuencia(int segundosTranscurridos, int segundosPorImagen, int totalImagenes)
    {
        if (totalImagenes <= 1)
            return 0;

        var paso = Math.Max(1, segundosPorImagen);
        return Math.Max(0, segundosTranscurridos) / paso % totalImagenes;
    }

    private void ExpandirPantallaCompletaYCubiertas()
    {
        var principal = Screen.PrimaryScreen?.Bounds ?? new Rectangle(0, 0, 1920, 1080);
        WindowState = FormWindowState.Normal;
        Bounds = principal;

        CerrarCubiertasSecundarias();
        foreach (var pantalla in Screen.AllScreens)
        {
            if (pantalla.Primary)
                continue;

            var cubierta = new CubiertaMonitorSecundario(pantalla.Bounds);
            _cubiertasSecundarias.Add(cubierta);
            cubierta.Show();
        }
    }

    private void CerrarCubiertasSecundarias()
    {
        foreach (var cubierta in _cubiertasSecundarias)
        {
            try
            {
                cubierta.PermitirCierre = true;
                cubierta.Close();
                cubierta.Dispose();
            }
            catch
            {
            }
        }
        _cubiertasSecundarias.Clear();
    }

    private void AplicarApariencia()
    {
        var verde = Color.FromArgb(28, 69, 50);
        var crema = Color.FromArgb(245, 247, 244);
        var borde = Color.FromArgb(223, 231, 225);

        Text = "Pausa activa";
        FormBorderStyle = FormBorderStyle.None;
        ControlBox = false;
        MaximizeBox = false;
        MinimizeBox = false;
        ShowInTaskbar = false;
        TopMost = true;
        StartPosition = FormStartPosition.Manual;
        BackColor = crema;
        Font = new Font("Segoe UI", 11F);

        var encabezado = new Panel { Dock = DockStyle.Top, Height = 72, BackColor = verde };
        var marca = new Label
        {
            Dock = DockStyle.Left,
            Width = 480,
            Text = "PAUSA ACTIVA · SST",
            ForeColor = Color.White,
            TextAlign = ContentAlignment.MiddleLeft,
            Padding = new Padding(36, 0, 0, 0),
            Font = new Font("Segoe UI", 16F, FontStyle.Bold)
        };
        var lema = new Label
        {
            Dock = DockStyle.Fill,
            Text = "Respira  ·  Estira  ·  Cuida tu salud",
            ForeColor = Color.FromArgb(196, 219, 206),
            TextAlign = ContentAlignment.MiddleRight,
            Padding = new Padding(0, 0, 36, 0),
            Font = new Font("Segoe UI", 11F)
        };
        encabezado.Controls.Add(lema);
        encabezado.Controls.Add(marca);

        var marcoImagen = new Panel
        {
            Dock = DockStyle.Fill,
            Padding = new Padding(48, 28, 48, 20),
            BackColor = crema
        };
        _imagen.Dock = DockStyle.Fill;
        _imagen.SizeMode = PictureBoxSizeMode.Zoom;
        _imagen.BackColor = Color.White;
        _imagen.TabStop = false;
        _imagen.Paint += (_, e) =>
        {
            using var lapiz = new Pen(borde);
            e.Graphics.DrawRectangle(lapiz, 0, 0, _imagen.Width - 1, _imagen.Height - 1);
        };
        marcoImagen.Controls.Add(_imagen);

        _contador.AutoSize = false;
        _contador.TextAlign = ContentAlignment.MiddleCenter;
        _contador.Dock = DockStyle.Top;
        _contador.Height = 96;
        _contador.Font = new Font("Segoe UI", 42F, FontStyle.Bold);
        _contador.ForeColor = verde;
        _contador.BackColor = crema;
        _contador.Text = "05:00";

        ConfigurarBoton(_posponer, "Posponer (2)", Color.White, verde, verde);
        ConfigurarBoton(_saltar, "Saltar (0)", Color.White, Color.FromArgb(96, 108, 101), borde);
        ConfigurarBoton(_termine, "Terminé", verde, Color.White, verde);
        _termine.Visible = false;

        var botonera = new FlowLayoutPanel
        {
            AutoSize = true,
            AutoSizeMode = AutoSizeMode.GrowAndShrink,
            WrapContents = false,
            FlowDirection = FlowDirection.LeftToRight,
            BackColor = crema,
            Margin = Padding.Empty
        };
        botonera.Controls.Add(_posponer);
        botonera.Controls.Add(_saltar);
        botonera.Controls.Add(_termine);

        var zonaBotones = new Panel { Dock = DockStyle.Fill, BackColor = crema };
        zonaBotones.Controls.Add(botonera);
        void Centrar()
        {
            botonera.Left = Math.Max(0, (zonaBotones.ClientSize.Width - botonera.Width) / 2);
            botonera.Top = Math.Max(0, (zonaBotones.ClientSize.Height - botonera.Height) / 2);
        }
        zonaBotones.Resize += (_, _) => Centrar();
        botonera.SizeChanged += (_, _) => Centrar();
        Centrar();

        var pie = new Panel { Dock = DockStyle.Bottom, Height = 168, BackColor = crema };
        pie.Paint += (_, e) =>
        {
            using var lapiz = new Pen(borde);
            e.Graphics.DrawLine(lapiz, 48, 0, pie.Width - 48, 0);
        };
        pie.Controls.Add(zonaBotones);
        pie.Controls.Add(_contador);

        Controls.Add(marcoImagen);
        Controls.Add(pie);
        Controls.Add(encabezado);
    }

    private static void ConfigurarBoton(Button boton, string texto, Color fondo, Color frente, Color borde)
    {
        boton.Text = texto;
        boton.AutoSize = true;
        boton.AutoSizeMode = AutoSizeMode.GrowAndShrink;
        boton.MinimumSize = new Size(190, 54);
        boton.Padding = new Padding(24, 0, 24, 0);
        boton.Margin = new Padding(12, 0, 12, 0);
        boton.FlatStyle = FlatStyle.Flat;
        boton.FlatAppearance.BorderSize = 1;
        boton.FlatAppearance.BorderColor = borde;
        boton.FlatAppearance.MouseOverBackColor = Color.FromArgb(235, 242, 237);
        boton.BackColor = fondo;
        boton.ForeColor = frente;
        boton.Font = new Font("Segoe UI", 11.5F, FontStyle.Bold);
        boton.Cursor = Cursors.Hand;
    }

    private static string Formatear(int segundos) =>
        $"{segundos / 60:00}:{segundos % 60:00}";

    internal sealed class CubiertaMonitorSecundario : Form
    {
        [DesignerSerializationVisibility(DesignerSerializationVisibility.Hidden)]
        public bool PermitirCierre { get; set; }

        public CubiertaMonitorSecundario(Rectangle limites)
        {
            FormBorderStyle = FormBorderStyle.None;
            ControlBox = false;
            ShowInTaskbar = false;
            TopMost = true;
            StartPosition = FormStartPosition.Manual;
            Bounds = limites;
            BackColor = Color.FromArgb(20, 46, 34);

            Controls.Add(new Label
            {
                Dock = DockStyle.Fill,
                Text = "PAUSA ACTIVA EN CURSO\n\nRealiza tus ejercicios siguiendo la pantalla principal.",
                ForeColor = Color.FromArgb(212, 230, 219),
                TextAlign = ContentAlignment.MiddleCenter,
                Font = new Font("Segoe UI", 18F, FontStyle.Bold)
            });
        }

        protected override bool ProcessCmdKey(ref Message msg, Keys keyData)
        {
            if (keyData == (Keys.Alt | Keys.F4) || keyData == Keys.Escape)
                return true;

            return base.ProcessCmdKey(ref msg, keyData);
        }

        protected override void OnFormClosing(FormClosingEventArgs e)
        {
            if (!PermitirCierre && e.CloseReason == CloseReason.UserClosing)
            {
                e.Cancel = true;
                return;
            }
            base.OnFormClosing(e);
        }
    }
}
