using System.Net;
using System.Net.Sockets;
using System.Security.Cryptography;
using System.Text;

namespace PausasActivas;

internal sealed class ServidorNotificaciones : IDisposable
{
    private readonly int _puertoSolicitado;
    private readonly string _apiKey;
    private readonly Func<Task> _alNotificar;
    private readonly bool _escucharTodasInterfaces;
    private readonly CancellationTokenSource _cts = new();
    private TcpListener? _listener;
    private Task? _bucle;
    private bool _disposed;

    public ServidorNotificaciones(
        int puerto,
        string apiKey,
        Func<Task> alNotificar,
        bool escucharTodasInterfaces = false)
    {
        _puertoSolicitado = puerto;
        _apiKey = apiKey;
        _alNotificar = alNotificar;
        _escucharTodasInterfaces = escucharTodasInterfaces;
    }

    public int PuertoActual { get; private set; }

    public void Iniciar()
    {
        if (_listener is not null)
            return;

        var ip = _escucharTodasInterfaces ? IPAddress.Any : IPAddress.Loopback;
        _listener = new TcpListener(ip, _puertoSolicitado);
        _listener.Start();
        PuertoActual = ((IPEndPoint)_listener.LocalEndpoint).Port;
        _bucle = Task.Run(() => AceptarConexionesAsync(_cts.Token));
    }

    private async Task AceptarConexionesAsync(CancellationToken ct)
    {
        while (!ct.IsCancellationRequested && _listener is not null)
        {
            TcpClient? cliente = null;
            try
            {
                cliente = await _listener.AcceptTcpClientAsync(ct).ConfigureAwait(false);
                _ = Task.Run(() => ProcesarClienteAsync(cliente, ct), ct);
            }
            catch (OperationCanceledException)
            {
                cliente?.Dispose();
                break;
            }
            catch (ObjectDisposedException)
            {
                cliente?.Dispose();
                break;
            }
            catch (SocketException)
            {
                cliente?.Dispose();
                if (ct.IsCancellationRequested)
                    break;
            }
        }
    }

    private async Task ProcesarClienteAsync(TcpClient cliente, CancellationToken ct)
    {
        using (cliente)
        {
            cliente.ReceiveTimeout = 3000;
            cliente.SendTimeout = 3000;

            await using var stream = cliente.GetStream();
            using var reader = new StreamReader(stream, Encoding.UTF8, detectEncodingFromByteOrderMarks: false, leaveOpen: true);

            var lineaPeticion = await reader.ReadLineAsync(ct).ConfigureAwait(false);
            if (string.IsNullOrWhiteSpace(lineaPeticion))
                return;

            var partes = lineaPeticion.Split(' ', StringSplitOptions.RemoveEmptyEntries);
            if (partes.Length < 2)
            {
                await EscribirRespuestaAsync(stream, 400, "Bad Request", """{"ok":false,"error":"Solicitud HTTP inválida"}""").ConfigureAwait(false);
                return;
            }

            var metodo = partes[0].ToUpperInvariant();
            var rutaCompleta = partes[1];
            var ruta = rutaCompleta.Split('?')[0].TrimEnd('/');

            var headers = new Dictionary<string, string>(StringComparer.OrdinalIgnoreCase);
            string? linea;
            while (!string.IsNullOrEmpty(linea = await reader.ReadLineAsync(ct).ConfigureAwait(false)))
            {
                var idx = linea.IndexOf(':');
                if (idx > 0)
                {
                    var nombre = linea[..idx].Trim();
                    var valor = linea[(idx + 1)..].Trim();
                    headers[nombre] = valor;
                }
            }

            if (!string.Equals(ruta, "/api/notificar", StringComparison.OrdinalIgnoreCase))
            {
                await EscribirRespuestaAsync(stream, 404, "Not Found", """{"ok":false,"error":"Ruta no encontrada"}""").ConfigureAwait(false);
                return;
            }

            if (metodo != "POST")
            {
                await EscribirRespuestaAsync(stream, 405, "Method Not Allowed", """{"ok":false,"error":"Usa POST"}""").ConfigureAwait(false);
                return;
            }

            if (!ValidarApiKey(headers))
            {
                await EscribirRespuestaAsync(stream, 401, "Unauthorized", """{"ok":false,"error":"API Key inválida"}""").ConfigureAwait(false);
                return;
            }

            // Drenar body si viene Content-Length pequeño para cierre limpio
            if (headers.TryGetValue("Content-Length", out var clStr) && int.TryParse(clStr, out var cl) && cl > 0 && cl <= 65536)
            {
                var buffer = new char[cl];
                var leidos = 0;
                while (leidos < cl)
                {
                    var n = await reader.ReadAsync(buffer.AsMemory(leidos, cl - leidos), ct).ConfigureAwait(false);
                    if (n == 0) break;
                    leidos += n;
                }
            }

            await EscribirRespuestaAsync(stream, 202, "Accepted", """{"ok":true,"mensaje":"Actualización programada"}""").ConfigureAwait(false);

            _ = Task.Run(async () =>
            {
                try
                {
                    await _alNotificar().ConfigureAwait(false);
                }
                catch (Exception ex)
                {
                    System.Diagnostics.Debug.WriteLine($"Error al procesar notificación push: {ex.Message}");
                }
            });
        }
    }

    private bool ValidarApiKey(Dictionary<string, string> headers)
    {
        if (string.IsNullOrEmpty(_apiKey))
            return true;

        var recibida = "";
        if (headers.TryGetValue("X-Api-Key", out var xKey))
        {
            recibida = xKey;
        }
        else if (headers.TryGetValue("Authorization", out var auth) &&
                 auth.StartsWith("Bearer ", StringComparison.OrdinalIgnoreCase))
        {
            recibida = auth[7..].Trim();
        }

        if (string.IsNullOrEmpty(recibida))
            return false;

        var esperados = Encoding.UTF8.GetBytes(_apiKey);
        var actuales = Encoding.UTF8.GetBytes(recibida);
        return esperados.Length == actuales.Length &&
               CryptographicOperations.FixedTimeEquals(esperados, actuales);
    }

    private static async Task EscribirRespuestaAsync(NetworkStream stream, int codigo, string estado, string jsonCuerpo)
    {
        var cuerpoBytes = Encoding.UTF8.GetBytes(jsonCuerpo);
        var encabezado =
            $"HTTP/1.1 {codigo} {estado}\r\n" +
            "Content-Type: application/json; charset=utf-8\r\n" +
            $"Content-Length: {cuerpoBytes.Length}\r\n" +
            "Connection: close\r\n\r\n";
        var encabezadoBytes = Encoding.ASCII.GetBytes(encabezado);

        await stream.WriteAsync(encabezadoBytes).ConfigureAwait(false);
        await stream.WriteAsync(cuerpoBytes).ConfigureAwait(false);
        await stream.FlushAsync().ConfigureAwait(false);
    }

    public void Dispose()
    {
        if (_disposed) return;
        _disposed = true;
        _cts.Cancel();
        try { _listener?.Stop(); } catch { }
        try { _bucle?.Wait(500); } catch { }
        _cts.Dispose();
    }
}
