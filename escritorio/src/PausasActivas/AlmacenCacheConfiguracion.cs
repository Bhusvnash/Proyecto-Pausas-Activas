using System.Text;
using PausasActivas.Nucleo;

namespace PausasActivas;

/// <summary>
/// Administra la copia en caché local de la última configuración válida recibida de la API
/// (%LOCALAPPDATA%\PausasActivas\config.cache.json). No caduca por tiempo y se borra si la API rechaza el token (RF-ESC-02).
/// </summary>
internal sealed class AlmacenCacheConfiguracion
{
    private readonly string _ruta;

    public AlmacenCacheConfiguracion(string? ruta = null)
    {
        _ruta = ruta ?? RutaPorDefecto;
    }

    public static string RutaPorDefecto =>
        Path.Combine(
            Environment.GetFolderPath(Environment.SpecialFolder.LocalApplicationData),
            "PausasActivas",
            "config.cache.json");

    public bool Existe => File.Exists(_ruta);

    public ConfiguracionApp? Cargar()
    {
        if (!File.Exists(_ruta))
            return null;

        try
        {
            var json = File.ReadAllText(_ruta, Encoding.UTF8);
            var res = LectorConfiguracion.LeerDesdeJson(json, "caché local");
            return res.Error is null ? res.Configuracion : null;
        }
        catch (Exception ex) when (ex is IOException or UnauthorizedAccessException)
        {
            return null;
        }
    }

    public void Guardar(string jsonValidado)
    {
        try
        {
            var dir = Path.GetDirectoryName(_ruta);
            if (!string.IsNullOrEmpty(dir))
                Directory.CreateDirectory(dir);

            var tmp = _ruta + ".tmp";
            File.WriteAllText(tmp, jsonValidado, Encoding.UTF8);
            File.Move(tmp, _ruta, overwrite: true);
        }
        catch (Exception ex) when (ex is IOException or UnauthorizedAccessException)
        {
            System.Diagnostics.Debug.WriteLine($"No se pudo escribir config.cache.json: {ex.Message}");
        }
    }

    public void Borrar()
    {
        try
        {
            if (File.Exists(_ruta))
                File.Delete(_ruta);
        }
        catch (Exception ex) when (ex is IOException or UnauthorizedAccessException)
        {
            System.Diagnostics.Debug.WriteLine($"No se pudo eliminar config.cache.json: {ex.Message}");
        }
    }
}
