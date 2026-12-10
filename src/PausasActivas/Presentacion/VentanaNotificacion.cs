using System.Media;
using PausasActivas.Nucleo;

namespace PausasActivas.Presentacion;

/// <summary>
/// Tarjeta informativa cerrable con sonido suave, título, texto libre e imagen opcional (RF-ESC-12).
/// </summary>
internal sealed class VentanaNotificacion : Form
{
    private readonly Image? _imagenDescargada;
    private readonly System.Windows.Forms.Timer _timer = new() { Interval = 1000 };
    private readonly Button _btnCerrar = new();
    private readonly bool _permitirCerrar;
    private int _segundosRestantes;
    private bool _cierreAutorizado;

    public VentanaNotificacion(MensajeRemoto mensaje, Image? imagen)
    {
        _imagenDescargada = imagen;
        _permitirCerrar = mensaje.PermitirCerrar;
        _segundosRestantes = Math.Max(5, mensaje.DuracionVisibleSegundos);

        ConstruirInterfaz(mensaje, imagen);

        _timer.Tick += (_, _) =>
        {
            _segundosRestantes--;
            if (_segundosRestantes <= 0)
            {
                CerrarTarjeta();
                return;
            }
            ActualizarTextoBoton();
        };
    }

    protected override void OnShown(EventArgs e)
    {
        base.OnShown(e);
        try
        {
            SystemSounds.Asterisk.Play();
        }
        catch
        {
        }
        _timer.Start();
    }

    protected override void OnFormClosing(FormClosingEventArgs e)
    {
        if (!_permitirCerrar && !_cierreAutorizado && e.CloseReason == CloseReason.UserClosing)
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
            _timer.Stop();
            _timer.Dispose();
            _imagenDescargada?.Dispose();
        }
        base.Dispose(disposing);
    }

    private void CerrarTarjeta()
    {
        _cierreAutorizado = true;
        _timer.Stop();
        Close();
    }

    private void ActualizarTextoBoton()
    {
        _btnCerrar.Text = _permitirCerrar
            ? $"Cerrar ({_segundosRestantes} s)"
            : $"Visible ({_segundosRestantes} s)";
    }

    private void ConstruirInterfaz(MensajeRemoto mensaje, Image? imagen)
    {
        var verde = Color.FromArgb(28, 69, 50);
        var crema = Color.FromArgb(248, 250, 247);
        var borde = Color.FromArgb(210, 222, 214);

        var tieneImagen = imagen is not null;
        var ancho = 430;
        var alto = tieneImagen ? 430 : 245;

        Text = "Notificación SST";
        FormBorderStyle = FormBorderStyle.None;
        ControlBox = false;
        ShowInTaskbar = false;
        TopMost = true;
        StartPosition = FormStartPosition.Manual;
        ClientSize = new Size(ancho, alto);
        BackColor = Color.White;
        Font = new Font("Segoe UI", 9.5F);

        var area = Screen.PrimaryScreen?.WorkingArea ?? new Rectangle(0, 0, 1280, 800);
        Location = new Point(
            Math.Max(area.Left + 16, area.Right - ancho - 20),
            Math.Max(area.Top + 16, area.Bottom - alto - 20));

        Paint += (_, e) =>
        {
            using var pen = new Pen(borde, 2);
            e.Graphics.DrawRectangle(pen, 0, 0, Width - 1, Height - 1);
        };

        var header = new Panel { Dock = DockStyle.Top, Height = 40, BackColor = verde };
        header.Controls.Add(new Label
        {
            Dock = DockStyle.Fill,
            Text = "NOTIFICACIÓN · SST",
            ForeColor = Color.White,
            Font = new Font("Segoe UI", 9.5F, FontStyle.Bold),
            TextAlign = ContentAlignment.MiddleLeft,
            Padding = new Padding(16, 0, 16, 0)
        });

        var pie = new Panel { Dock = DockStyle.Bottom, Height = 52, BackColor = crema };
        _btnCerrar.Enabled = _permitirCerrar;
        _btnCerrar.Size = new Size(140, 32);
        _btnCerrar.Location = new Point(ancho - 156, 10);
        _btnCerrar.FlatStyle = FlatStyle.Flat;
        _btnCerrar.FlatAppearance.BorderSize = 1;
        _btnCerrar.FlatAppearance.BorderColor = verde;
        _btnCerrar.BackColor = _permitirCerrar ? verde : Color.FromArgb(225, 232, 227);
        _btnCerrar.ForeColor = _permitirCerrar ? Color.White : Color.FromArgb(90, 100, 94);
        _btnCerrar.Font = new Font("Segoe UI", 9F, FontStyle.Bold);
        _btnCerrar.Cursor = _permitirCerrar ? Cursors.Hand : Cursors.Default;
        _btnCerrar.Click += (_, _) =>
        {
            if (_permitirCerrar)
                CerrarTarjeta();
        };
        ActualizarTextoBoton();
        pie.Controls.Add(_btnCerrar);

        var cuerpo = new Panel
        {
            Dock = DockStyle.Fill,
            Padding = new Padding(18, 14, 18, 10),
            BackColor = Color.White
        };

        var centrado = string.Equals(mensaje.Alineacion, "centro", StringComparison.OrdinalIgnoreCase);

        var lblTitulo = new Label
        {
            Dock = DockStyle.Top,
            AutoSize = false,
            Height = 30,
            Text = string.IsNullOrWhiteSpace(mensaje.Titulo) ? "Aviso SST" : mensaje.Titulo,
            Font = new Font("Segoe UI", 11F, FontStyle.Bold),
            ForeColor = verde,
            TextAlign = centrado ? ContentAlignment.MiddleCenter : ContentAlignment.MiddleLeft
        };

        var lblTexto = new Label
        {
            Dock = DockStyle.Fill,
            Text = mensaje.Texto,
            Font = new Font("Segoe UI", 9.8F),
            ForeColor = Color.FromArgb(35, 45, 39),
            TextAlign = centrado ? ContentAlignment.TopCenter : ContentAlignment.TopLeft,
            Padding = new Padding(0, 6, 0, 0)
        };

        cuerpo.Controls.Add(lblTexto);
        if (tieneImagen)
        {
            var cajaImg = new PictureBox
            {
                Dock = DockStyle.Top,
                Height = 175,
                Image = imagen,
                SizeMode = PictureBoxSizeMode.Zoom,
                BackColor = crema
            };
            cuerpo.Controls.Add(cajaImg);
        }
        cuerpo.Controls.Add(lblTitulo);

        Controls.Add(cuerpo);
        Controls.Add(pie);
        Controls.Add(header);
    }
}
