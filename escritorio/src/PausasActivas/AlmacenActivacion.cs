using System.Security.Cryptography;
using System.Text;
using System.Text.Json;

namespace PausasActivas;

internal sealed record DatosActivacion(
    string UrlBaseApi,
    string Token,
    string HuellaDispositivo,
    DateTime ActivadoEn);

/// <summary>
/// Guarda y recupera el token de activación cifrado con Windows DPAPI (CurrentUser)
/// en %LOCALAPPDATA%\PausasActivas\activacion.dat y mantiene una huella única por equipo (RF-ESC-01, P-04).
/// </summary>
internal sealed class AlmacenActivacion
{
    private static readonly byte[] Entropia = "PausasActivas.SST.v2.DPAPI"u8.ToArray();
    private readonly string _rutaActivacion;
    private readonly string _rutaHuella;

    public AlmacenActivacion(string? directorioBase = null)
    {
        var dir = directorioBase ?? Path.Combine(
            Environment.GetFolderPath(Environment.SpecialFolder.LocalApplicationData),
            "PausasActivas");
        _rutaActivacion = Path.Combine(dir, "activacion.dat");
        _rutaHuella = Path.Combine(dir, "huella.txt");
    }

    public string ObtenerOCrearHuella()
    {
        try
        {
            if (File.Exists(_rutaHuella))
            {
                var existente = File.ReadAllText(_rutaHuella, Encoding.UTF8).Trim();
                if (!string.IsNullOrWhiteSpace(existente) && existente.Length >= 16)
                    return existente;
            }

            var dir = Path.GetDirectoryName(_rutaHuella);
            if (!string.IsNullOrEmpty(dir))
                Directory.CreateDirectory(dir);

            var nueva = $"{Environment.MachineName}-{Guid.NewGuid():N}";
            File.WriteAllText(_rutaHuella, nueva, Encoding.UTF8);
            return nueva;
        }
        catch (Exception ex) when (ex is IOException or UnauthorizedAccessException)
        {
            return $"{Environment.MachineName}-fallback";
        }
    }

    public DatosActivacion? Cargar()
    {
        if (!File.Exists(_rutaActivacion))
            return null;

        try
        {
            var cifrado = File.ReadAllBytes(_rutaActivacion);
            var plano = ProtectedData.Unprotect(cifrado, Entropia, DataProtectionScope.CurrentUser);
            var json = Encoding.UTF8.GetString(plano);
            var dto = JsonSerializer.Deserialize<DatosActivacion>(json);
            if (dto is null || string.IsNullOrWhiteSpace(dto.UrlBaseApi) || string.IsNullOrWhiteSpace(dto.Token))
                return null;

            var huella = string.IsNullOrWhiteSpace(dto.HuellaDispositivo)
                ? ObtenerOCrearHuella()
                : dto.HuellaDispositivo;

            return dto with { HuellaDispositivo = huella };
        }
        catch (Exception ex) when (ex is CryptographicException or JsonException or IOException or UnauthorizedAccessException)
        {
            return null;
        }
    }

    public DatosActivacion Guardar(string urlBaseApi, string token)
    {
        var huella = ObtenerOCrearHuella();
        var datos = new DatosActivacion(
            UrlBaseApi: urlBaseApi.Trim().TrimEnd('/'),
            Token: token.Trim(),
            HuellaDispositivo: huella,
            ActivadoEn: DateTime.UtcNow);

        var dir = Path.GetDirectoryName(_rutaActivacion);
        if (!string.IsNullOrEmpty(dir))
            Directory.CreateDirectory(dir);

        var json = JsonSerializer.Serialize(datos);
        var bytesPlano = Encoding.UTF8.GetBytes(json);
        var bytesCifrados = ProtectedData.Protect(bytesPlano, Entropia, DataProtectionScope.CurrentUser);

        var tmp = _rutaActivacion + ".tmp";
        File.WriteAllBytes(tmp, bytesCifrados);
        File.Move(tmp, _rutaActivacion, overwrite: true);

        return datos;
    }

    public void Borrar()
    {
        try
        {
            if (File.Exists(_rutaActivacion))
                File.Delete(_rutaActivacion);
        }
        catch (Exception ex) when (ex is IOException or UnauthorizedAccessException)
        {
            System.Diagnostics.Debug.WriteLine($"No se pudo borrar activacion.dat: {ex.Message}");
        }
    }
}
