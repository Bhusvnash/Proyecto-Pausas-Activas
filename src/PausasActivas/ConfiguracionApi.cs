using System.Net;
using System.Net.Sockets;
using System.Text.Json;

namespace PausasActivas;

internal sealed record ConfiguracionApi(
    string UrlBaseApi,
    string ApiKey,
    int PuertoEscuchaLocal,
    bool EscucharEnTodasLasInterfaces,
    string UrlNotificacionPublica,
    int IntervaloRespaldoSegundos,
    int TimeoutSegundos,
    int IntervaloHeartbeatSegundos = 10)
{
    public static ConfiguracionApi PorDefecto { get; } = new(
        UrlBaseApi: "",
        ApiKey: "",
        PuertoEscuchaLocal: 5055,
        EscucharEnTodasLasInterfaces: true,
        UrlNotificacionPublica: "",
        IntervaloRespaldoSegundos: 300,
        TimeoutSegundos: 5,
        IntervaloHeartbeatSegundos: 10);

    public bool EstaHabilitada =>
        !string.IsNullOrWhiteSpace(UrlBaseApi) &&
        Uri.TryCreate(UrlBaseApi.TrimEnd('/') + "/", UriKind.Absolute, out var uri) &&
        (uri.Scheme == Uri.UriSchemeHttp || uri.Scheme == Uri.UriSchemeHttps);

    public string ResolverUrlNotificacion(int puertoReal)
    {
        if (!string.IsNullOrWhiteSpace(UrlNotificacionPublica))
            return UrlNotificacionPublica.Trim();

        var host = "127.0.0.1";
        if (EscucharEnTodasLasInterfaces &&
            Uri.TryCreate(UrlBaseApi, UriKind.Absolute, out var uriApi) &&
            !uriApi.IsLoopback)
        {
            host = ObtenerIpLocalSaliente(uriApi.Host) ?? host;
        }

        return $"http://{host}:{puertoReal}/api/notificar";
    }

    private static string? ObtenerIpLocalSaliente(string hostRemoto)
    {
        try
        {
            using var socket = new Socket(AddressFamily.InterNetwork, SocketType.Dgram, 0);
            socket.Connect(hostRemoto, 80);
            return (socket.LocalEndPoint as IPEndPoint)?.Address.ToString();
        }
        catch
        {
            return null;
        }
    }

    public static string? ObtenerIpLan() =>
        ObtenerIpLocalSaliente("8.8.8.8") ?? ObtenerIpLocalSaliente("192.168.1.1");

    public void Guardar(string ruta)
    {
        var dto = new
        {
            urlBaseApi = UrlBaseApi,
            apiKey = ApiKey,
            puertoEscuchaLocal = PuertoEscuchaLocal,
            escucharEnTodasLasInterfaces = EscucharEnTodasLasInterfaces,
            urlNotificacionPublica = UrlNotificacionPublica,
            intervaloRespaldoSegundos = IntervaloRespaldoSegundos,
            timeoutSegundos = TimeoutSegundos,
            intervaloHeartbeatSegundos = IntervaloHeartbeatSegundos
        };

        var json = JsonSerializer.Serialize(dto, new JsonSerializerOptions { WriteIndented = true });
        File.WriteAllText(ruta, json);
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

            return new ConfiguracionApi(
                UrlBaseApi: LeerString(raiz, "urlBaseApi", "").TrimEnd('/'),
                ApiKey: LeerString(raiz, "apiKey", ""),
                PuertoEscuchaLocal: LeerInt(raiz, "puertoEscuchaLocal", 5055, 1, 65535),
                EscucharEnTodasLasInterfaces: LeerBool(raiz, "escucharEnTodasLasInterfaces", false),
                UrlNotificacionPublica: LeerString(raiz, "urlNotificacionPublica", ""),
                IntervaloRespaldoSegundos: LeerInt(raiz, "intervaloRespaldoSegundos", 300, 10, 86400),
                TimeoutSegundos: LeerInt(raiz, "timeoutSegundos", 5, 1, 60),
                IntervaloHeartbeatSegundos: LeerInt(raiz, "intervaloHeartbeatSegundos", 10, 5, 300));
        }
        catch (Exception ex) when (ex is IOException or UnauthorizedAccessException or JsonException)
        {
            System.Diagnostics.Debug.WriteLine($"No se pudo leer api.json: {ex.Message}");
            return PorDefecto;
        }
    }

    private static string LeerString(JsonElement raiz, string prop, string defecto) =>
        raiz.TryGetProperty(prop, out var el) && el.ValueKind == JsonValueKind.String
            ? (el.GetString() ?? defecto).Trim()
            : defecto;

    private static int LeerInt(JsonElement raiz, string prop, int defecto, int min, int max)
    {
        if (!raiz.TryGetProperty(prop, out var el) || el.ValueKind != JsonValueKind.Number || !el.TryGetInt32(out var val))
            return defecto;

        return Math.Clamp(val, min, max);
    }

    private static bool LeerBool(JsonElement raiz, string prop, bool defecto) =>
        raiz.TryGetProperty(prop, out var el) && (el.ValueKind == JsonValueKind.True || el.ValueKind == JsonValueKind.False)
            ? el.GetBoolean()
            : defecto;
}
