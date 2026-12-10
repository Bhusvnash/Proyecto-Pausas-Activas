using PausasActivas.Nucleo;
using PausasActivas.Recursos;

namespace PausasActivas.Presentacion;

/// <summary>
/// Alarma crítica a pantalla completa con sonido repetido hasta que el trabajador pulse
/// el botón de confirmación ("Entendido" o texto configurado) (RF-ESC-13).
/// </summary>
internal sealed class VentanaAlarma : Form
{
    private readonly IReproductorSonido _sonido;
    private readonly Image? _imagenDescargada;
    private readonly Action _alConfirmar;
    private readonly System.Windows.Forms.Timer _timerSonido = new() { Interval = 4000 };
    private readonly System.Windows.Forms.Timer _timerFoco = new() { Interval = 1000 };
    private readonly List<VentanaPausa.CubiertaMonitorSecundario> _cubiertas = [];
    private bool _confirmada;

    public VentanaAlarma(MensajeRemoto alarma, Image? imagen, IReproductorSonido sonido, Action alConfirmar)
    {
        _sonido = sonido;
        _imagenDescargada = imagen;
        _alConfirmar = alConfirmar;

        ConstruirInterfaz(alarma, imagen);

        _timerSonido.Tick += (_, _) =>
        {
            if (!_confirmada)
                _sonido.Reproducir();
        };

        _timerFoco.Tick += (_, _) =>
        {
            if (!_confirmada && Visible)
            {
                TopMost = true;
                if (!ContainsFocus)
                {
                    BringToFront();
                    Activate();
                }
            }
        };
    }

    protected override void OnShown(EventArgs e)
    {
        base.OnShown(e);
        AbrirCubiertasSecundarias();
        _sonido.Reproducir();
        _timerSonido.Start();
        _timerFoco.Start();
        ActiveControl = null;
    }

    protected override bool ProcessCmdKey(ref Message msg, Keys keyData)
    {
        if (keyData == (Keys.Alt | Keys.F4) || keyData == Keys.Escape)
            return true;

        return base.ProcessCmdKey(ref msg, keyData);
    }

    protected override void OnFormClosing(FormClosingEventArgs e)
    {
        if (!_confirmada && e.CloseReason == CloseReason.UserClosing)
        {
            e.Cancel = true;
            return;
        }
        base.OnFormClosing(e);
    }

    protected override void Dispose(bool disposing)
    {
        if (disposing)
        {
            _timerSonido.Stop();
            _timerSonido.Dispose();
            _timerFoco.Stop();
            _timerFoco.Dispose();
            CerrarCubiertasSecundarias();
            _imagenDescargada?.Dispose();
        }
        base.Dispose(disposing);
    }

    private void ConfirmarYCerrar()
    {
        if (_confirmada)
            return;

        _confirmada = true;
        _timerSonido.Stop();
        _timerFoco.Stop();
        CerrarCubiertasSecundarias();
        try
        {
            _alConfirmar();
        }
        finally
        {
            Close();
        }
    }

    private void AbrirCubiertasSecundarias()
    {
        CerrarCubiertasSecundarias();
        foreach (var pantalla in Screen.AllScreens)
        {
            if (pantalla.Primary)
                continue;

            var cubierta = new VentanaPausa.CubiertaMonitorSecundario(pantalla.Bounds)
            {
                BackColor = Color.FromArgb(95, 22, 22)
            };
            _cubiertas.Add(cubierta);
            cubierta.Show();
        }
    }

    private void CerrarCubiertasSecundarias()
    {
        foreach (var c in _cubiertas)
        {
            try
            {
                c.PermitirCierre = true;
                c.Close();
                c.Dispose();
            }
            catch
            {
            }
        }
        _cubiertas.Clear();
    }

    private void ConstruirInterfaz(MensajeRemoto alarma, Image? imagen)
    {
        var rojoUrgente = Color.FromArgb(145, 28, 28);
        var fondoSuave = Color.FromArgb(253, 245, 244);

        Text = "Alarma SST";
        FormBorderStyle = FormBorderStyle.None;
        ControlBox = false;
        ShowInTaskbar = false;
        TopMost = true;
        StartPosition = FormStartPosition.Manual;
        Bounds = Screen.PrimaryScreen?.Bounds ?? new Rectangle(0, 0, 1920, 1080);
        BackColor = fondoSuave;
        Font = new Font("Segoe UI", 12F);

        var header = new Panel { Dock = DockStyle.Top, Height = 84, BackColor = rojoUrgente };
        header.Controls.Add(new Label
        {
            Dock = DockStyle.Fill,
            Text = "⚠  ALARMA URGENTE · SEGURIDAD Y SALUD EN EL TRABAJO",
            ForeColor = Color.White,
            Font = new Font("Segoe UI", 17F, FontStyle.Bold),
            TextAlign = ContentAlignment.MiddleCenter
        });

        var pie = new Panel { Dock = DockStyle.Bottom, Height = 120, BackColor = fondoSuave };
        var btnConfirmar = new Button
        {
            Text = string.IsNullOrWhiteSpace(alarma.TextoBotonConfirmar) ? "Entendido" : alarma.TextoBotonConfirmar,
            AutoSize = true,
            AutoSizeMode = AutoSizeMode.GrowAndShrink,
            MinimumSize = new Size(240, 58),
            Padding = new Padding(28, 0, 28, 0),
            FlatStyle = FlatStyle.Flat,
            BackColor = rojoUrgente,
            ForeColor = Color.White,
            Font = new Font("Segoe UI", 13F, FontStyle.Bold),
            Cursor = Cursors.Hand
        };
        btnConfirmar.FlatAppearance.BorderSize = 0;
        btnConfirmar.Click += (_, _) => ConfirmarYCerrar();
        pie.Controls.Add(btnConfirmar);
        void CentrarBoton()
        {
            btnConfirmar.Left = Math.Max(0, (pie.ClientSize.Width - btnConfirmar.Width) / 2);
            btnConfirmar.Top = Math.Max(0, (pie.ClientSize.Height - btnConfirmar.Height) / 2);
        }
        pie.Resize += (_, _) => CentrarBoton();
        btnConfirmar.SizeChanged += (_, _) => CentrarBoton();

        var cuerpo = new Panel
        {
            Dock = DockStyle.Fill,
            Padding = new Padding(80, 36, 80, 24),
            BackColor = fondoSuave
        };

        var centrado = string.Equals(alarma.Alineacion, "centro", StringComparison.OrdinalIgnoreCase);

        var lblTitulo = new Label
        {
            Dock = DockStyle.Top,
            Height = 64,
            Text = string.IsNullOrWhiteSpace(alarma.Titulo) ? "Aviso prioritario SST" : alarma.Titulo,
            Font = new Font("Segoe UI", 24F, FontStyle.Bold),
            ForeColor = rojoUrgente,
            TextAlign = ContentAlignment.MiddleCenter
        };

        var lblTexto = new Label
        {
            Dock = DockStyle.Top,
            Height = 130,
            Text = alarma.Texto,
            Font = new Font("Segoe UI", 15F),
            ForeColor = Color.FromArgb(40, 22, 22),
            TextAlign = centrado ? ContentAlignment.TopCenter : ContentAlignment.TopLeft,
            Padding = new Padding(0, 12, 0, 0)
        };

        if (imagen is not null)
        {
            var cajaImagen = new PictureBox
            {
                Dock = DockStyle.Fill,
                Image = imagen,
                SizeMode = PictureBoxSizeMode.Zoom,
                BackColor = Color.White
            };
            cuerpo.Controls.Add(cajaImagen);
        }

        cuerpo.Controls.Add(lblTexto);
        cuerpo.Controls.Add(lblTitulo);

        Controls.Add(cuerpo);
        Controls.Add(pie);
        Controls.Add(header);
    }
}
