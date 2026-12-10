using System.Net;
using System.Net.Sockets;
using System.Text.Json;
using PausasActivas.Nucleo;

namespace PausasActivas;

/// <summary>
/// Datos iniciales instalados junto al ejecutable (api.json) para prellenar la URL de la API
/// y, si el instalador incluye un token inicial, activar el equipo en el primer arranque (P-03).
/// </summary>
internal sealed record ConfiguracionApi(
    string UrlBaseApi,
    string TokenInicial,
    int IntervaloHeartbeatSegundos,
    int TimeoutSegundos)
{
    public static ConfiguracionApi PorDefecto { get; } = new(
        UrlBaseApi: "",
        TokenInicial: "",
        IntervaloHeartbeatSegundos: ConstantesPausa.IntervaloHeartbeatSegundosPorDefecto,
        TimeoutSegundos: 20);

    public static bool EsUrlHttpValida(string? url) =>
        !string.IsNullOrWhiteSpace(url) &&
        Uri.TryCreate(url.Trim().TrimEnd('/') + "/", UriKind.Absolute, out var uri) &&
        (uri.Scheme == Uri.UriSchemeHttp || uri.Scheme == Uri.UriSchemeHttps);

    public static string? ObtenerIpLocal()
    {
        try
        {
            using var socket = new Socket(AddressFamily.InterNetwork, SocketType.Dgram, 0);
            socket.Connect("8.8.8.8", 80);
            return (socket.LocalEndPoint as IPEndPoint)?.Address.ToString();
        }
        catch
        {
            try
            {
                return Dns.GetHostEntry(Dns.GetHostName())
                    .AddressList
                    .FirstOrDefault(ip => ip.AddressFamily == AddressFamily.InterNetwork && !IPAddress.IsLoopback(ip))
                    ?.ToString();
            }
            catch
            {
                return null;
            }
        }
    }

    public static ConfiguracionApi Leer(string ruta)
    {
        if (!File.Exists(ruta))
            return PorDefecto;

        try
        {
            using var doc = JsonDocument.Parse(File.ReadAllText(ruta), new JsonDocumentOptions
            {
                CommentHandling = JsonCommentHandling.Skip,
                AllowTrailingCommas = true
            });

            var raiz = doc.RootElement;
            if (raiz.ValueKind != JsonValueKind.Object)
                return PorDefecto;

            var url = LeerString(raiz, "urlBaseApi", "").TrimEnd('/');
            var token = LeerString(raiz, "token", "");
            if (string.IsNullOrWhiteSpace(token))
                token = LeerString(raiz, "apiKey", "");

            return new ConfiguracionApi(
                UrlBaseApi: url,
                TokenInicial: token,
                IntervaloHeartbeatSegundos: LeerInt(
                    raiz,
                    "intervaloHeartbeatSegundos",
                    ConstantesPausa.IntervaloHeartbeatSegundosPorDefecto,
                    5,
                    300),
                TimeoutSegundos: LeerInt(raiz, "timeoutSegundos", 20, 2, 60));
        }
        catch (Exception ex) when (ex is IOException or UnauthorizedAccessException or JsonException)
        {
            return PorDefecto;
        }
    }

    public static void GuardarUrlBase(string ruta, string urlBaseApi, int intervaloHeartbeatSegundos = ConstantesPausa.IntervaloHeartbeatSegundosPorDefecto)
    {
        try
        {
            var dto = new
            {
                urlBaseApi = urlBaseApi.Trim().TrimEnd('/'),
                intervaloHeartbeatSegundos = Math.Clamp(intervaloHeartbeatSegundos, 5, 300),
                timeoutSegundos = 20
            };
            var json = JsonSerializer.Serialize(dto, new JsonSerializerOptions { WriteIndented = true });
            File.WriteAllText(ruta, json);
        }
        catch (Exception ex) when (ex is IOException or UnauthorizedAccessException)
        {
            System.Diagnostics.Debug.WriteLine($"No se pudo actualizar api.json: {ex.Message}");
        }
    }

    private static string LeerString(JsonElement raiz, string prop, string defecto) =>
        raiz.TryGetProperty(prop, out var el) && el.ValueKind == JsonValueKind.String
            ? (el.GetString() ?? defecto).Trim()
            : defecto;

    private static int LeerInt(JsonElement raiz, string prop, int defecto, int min, int max) =>
        raiz.TryGetProperty(prop, out var el) && el.ValueKind == JsonValueKind.Number && el.TryGetInt32(out var val)
            ? Math.Clamp(val, min, max)
            : defecto;
}
