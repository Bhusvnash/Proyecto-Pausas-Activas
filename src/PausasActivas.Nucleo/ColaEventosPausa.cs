using System.Text;
using System.Text.Json;

namespace PausasActivas.Nucleo;

/// <summary>
/// Cola persistente en disco para almacenar eventos de pausa generados sin conexión y reenviarlos
/// en lote cuando la API vuelva a responder (RF-ESC-11).
/// </summary>
public sealed class ColaEventosPausa
{
    private static readonly JsonSerializerOptions OpcionesJson = new() { WriteIndented = true };
    private readonly string _ruta;
    private readonly object _lock = new();
    private readonly List<EventoPausa> _eventos;

    private ColaEventosPausa(string ruta, List<EventoPausa> eventos)
    {
        _ruta = ruta;
        _eventos = eventos;
    }

    public static string RutaPorDefecto =>
        Path.Combine(
            Environment.GetFolderPath(Environment.SpecialFolder.LocalApplicationData),
            "PausasActivas",
            "eventos_pendientes.json");

    public int Cantidad
    {
        get
        {
            lock (_lock)
            {
                return _eventos.Count;
            }
        }
    }

    public static ColaEventosPausa Cargar(string? ruta = null)
    {
        ruta ??= RutaPorDefecto;
        if (!File.Exists(ruta))
            return new ColaEventosPausa(ruta, []);

        try
        {
            var contenido = File.ReadAllText(ruta, Encoding.UTF8);
            var lista = JsonSerializer.Deserialize<List<EventoPausa>>(contenido, OpcionesJson) ?? [];
            var sinDuplicados = lista
                .Where(e => !string.IsNullOrWhiteSpace(e.EventoUuid))
                .DistinctBy(e => e.EventoUuid, StringComparer.OrdinalIgnoreCase)
                .ToList();
            return new ColaEventosPausa(ruta, sinDuplicados);
        }
        catch (Exception ex) when (ex is JsonException or IOException or UnauthorizedAccessException)
        {
            return new ColaEventosPausa(ruta, []);
        }
    }

    public void Encolar(EventoPausa evento)
    {
        if (string.IsNullOrWhiteSpace(evento.EventoUuid))
            return;

        lock (_lock)
        {
            if (_eventos.Any(e => string.Equals(e.EventoUuid, evento.EventoUuid, StringComparison.OrdinalIgnoreCase)))
                return;

            _eventos.Add(evento);
            GuardarInterno();
        }
    }

    public IReadOnlyList<EventoPausa> ObtenerPendientes()
    {
        lock (_lock)
        {
            return _eventos.ToList();
        }
    }

    public void ConfirmarEnviados(IEnumerable<string> eventoUuids)
    {
        var conjunto = new HashSet<string>(eventoUuids, StringComparer.OrdinalIgnoreCase);
        if (conjunto.Count == 0)
            return;

        lock (_lock)
        {
            var eliminados = _eventos.RemoveAll(e => conjunto.Contains(e.EventoUuid));
            if (eliminados > 0)
            {
                GuardarInterno();
            }
        }
    }

    public void Limpiar()
    {
        lock (_lock)
        {
            _eventos.Clear();
            try
            {
                if (File.Exists(_ruta))
                    File.Delete(_ruta);
            }
            catch (Exception ex) when (ex is IOException or UnauthorizedAccessException)
            {
                System.Diagnostics.Debug.WriteLine($"No se pudo eliminar cola de eventos: {ex.Message}");
            }
        }
    }

    private void GuardarInterno()
    {
        try
        {
            var dir = Path.GetDirectoryName(_ruta);
            if (!string.IsNullOrEmpty(dir))
                Directory.CreateDirectory(dir);

            var tmp = _ruta + ".tmp";
            var json = JsonSerializer.Serialize(_eventos, OpcionesJson);
            File.WriteAllText(tmp, json, Encoding.UTF8);
            File.Move(tmp, _ruta, overwrite: true);
        }
        catch (Exception ex) when (ex is IOException or UnauthorizedAccessException)
        {
            System.Diagnostics.Debug.WriteLine($"No se pudo guardar eventos_pendientes.json: {ex.Message}");
        }
    }
}
