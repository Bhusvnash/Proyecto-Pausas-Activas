using System.Globalization;
using System.Text.Json;

namespace PausasActivas.Nucleo;

/// <summary>
/// Persiste el estado local del equipo en %LOCALAPPDATA%\PausasActivas\estado.json:
/// índice de secuencia de imágenes y conteo diario de saltos (reiniciado a medianoche hora local del PC, RF-ESC-08 / P-13).
/// </summary>
public sealed class AlmacenEstado
{
    private readonly string _ruta;
    private DateOnly? _fechaSaltos;
    private int _saltosUsadosHoy;

    private AlmacenEstado(string ruta, int ultimoIndice, DateOnly? fechaSaltos, int saltosUsadosHoy)
    {
        _ruta = ruta;
        UltimoIndice = ultimoIndice;
        _fechaSaltos = fechaSaltos;
        _saltosUsadosHoy = Math.Max(0, saltosUsadosHoy);
    }

    public int UltimoIndice { get; private set; }

    public static string RutaPorDefecto =>
        Path.Combine(
            Environment.GetFolderPath(Environment.SpecialFolder.LocalApplicationData),
            "PausasActivas",
            "estado.json");

    public static AlmacenEstado Cargar(string? ruta = null)
    {
        ruta ??= RutaPorDefecto;
        if (!File.Exists(ruta))
            return new AlmacenEstado(ruta, 0, null, 0);

        try
        {
            using var documento = JsonDocument.Parse(File.ReadAllText(ruta));
            var raiz = documento.RootElement;
            if (raiz.ValueKind != JsonValueKind.Object)
                return new AlmacenEstado(ruta, 0, null, 0);

            var ultimoIndice = 0;
            if (raiz.TryGetProperty("ultimoIndice", out var indiceEl) &&
                indiceEl.TryGetInt32(out var valIndice) &&
                valIndice >= 0)
            {
                ultimoIndice = valIndice;
            }

            DateOnly? fechaSaltos = null;
            if (raiz.TryGetProperty("fechaSaltos", out var fechaEl) &&
                fechaEl.ValueKind == JsonValueKind.String &&
                DateOnly.TryParseExact(fechaEl.GetString(), "yyyy-MM-dd", CultureInfo.InvariantCulture, DateTimeStyles.None, out var fecha))
            {
                fechaSaltos = fecha;
            }

            var saltosUsados = 0;
            if (raiz.TryGetProperty("saltosUsadosHoy", out var saltosEl) &&
                saltosEl.TryGetInt32(out var valSaltos) &&
                valSaltos >= 0)
            {
                saltosUsados = valSaltos;
            }

            return new AlmacenEstado(ruta, ultimoIndice, fechaSaltos, saltosUsados);
        }
        catch (JsonException)
        {
            return new AlmacenEstado(ruta, 0, null, 0);
        }
        catch (Exception ex) when (ex is IOException or UnauthorizedAccessException)
        {
            return new AlmacenEstado(ruta, 0, null, 0);
        }
    }

    public int PrevisualizarSiguiente(int cantidad)
    {
        if (cantidad < 1 || UltimoIndice < 1)
            return 1;

        return (UltimoIndice % cantidad) + 1;
    }

    public void ConfirmarMostrada(int indice)
    {
        UltimoIndice = indice;
        Guardar();
    }

    public int ObtenerSaltosUsados(DateOnly hoy)
    {
        SincronizarDia(hoy);
        return _saltosUsadosHoy;
    }

    public int ObtenerSaltosRestantes(DateOnly hoy, int maxSaltosDia)
    {
        SincronizarDia(hoy);
        return Math.Max(0, maxSaltosDia - _saltosUsadosHoy);
    }

    public int RegistrarSalto(DateOnly hoy, int maxSaltosDia)
    {
        SincronizarDia(hoy);
        _saltosUsadosHoy++;
        Guardar();
        return Math.Max(0, maxSaltosDia - _saltosUsadosHoy);
    }

    private void SincronizarDia(DateOnly hoy)
    {
        if (_fechaSaltos != hoy)
        {
            _fechaSaltos = hoy;
            _saltosUsadosHoy = 0;
        }
    }

    private void Guardar()
    {
        try
        {
            var directorio = Path.GetDirectoryName(_ruta);
            if (!string.IsNullOrEmpty(directorio))
                Directory.CreateDirectory(directorio);

            var dto = new EstadoDto(
                UltimoIndice,
                _fechaSaltos?.ToString("yyyy-MM-dd", CultureInfo.InvariantCulture),
                _saltosUsadosHoy);

            var json = JsonSerializer.Serialize(dto, EstadoDto.Opciones);
            File.WriteAllText(_ruta, json);
        }
        catch (Exception ex) when (ex is IOException or UnauthorizedAccessException)
        {
            System.Diagnostics.Debug.WriteLine($"No se pudo guardar estado.json: {ex.Message}");
        }
    }

    private sealed record EstadoDto(int ultimoIndice, string? fechaSaltos, int saltosUsadosHoy)
    {
        public static JsonSerializerOptions Opciones { get; } = new() { WriteIndented = true };
    }
}
