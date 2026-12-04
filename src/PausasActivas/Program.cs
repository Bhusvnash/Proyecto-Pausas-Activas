using PausasActivas.Nucleo;

namespace PausasActivas;

internal static class Program
{
    [STAThread]
    private static void Main()
    {
        using var instancia = InstanciaUnica.IntentarAdquirir();
        if (instancia is null)
            return;

        ApplicationConfiguration.Initialize();

        var rutaConfigLocal = Path.Combine(AppContext.BaseDirectory, "config.json");
        var rutaApiConfig = Path.Combine(AppContext.BaseDirectory, "api.json");

        var apiConfig = ConfiguracionApi.Leer(rutaApiConfig);
        var clienteApi = new ClienteConfiguracionApi(apiConfig);
        var (configInicial, advertencia) = clienteApi.CargarInicialAsync(rutaConfigLocal).GetAwaiter().GetResult();

        if (advertencia is not null)
        {
            MessageBox.Show(
                advertencia,
                "Pausas Activas",
                MessageBoxButtons.OK,
                MessageBoxIcon.Warning);
        }

        try
        {
            RegistroInicioWindows.Asegurar();
        }
        catch (Exception ex) when (ex is IOException or UnauthorizedAccessException or System.Security.SecurityException)
        {
            MessageBox.Show(
                "No se pudo registrar el inicio con Windows: " + ex.Message,
                "Pausas Activas",
                MessageBoxButtons.OK,
                MessageBoxIcon.Warning);
        }

        Application.Run(new AplicacionBandeja(
            configInicial,
            AlmacenEstado.Cargar(),
            clienteApi: apiConfig.EstaHabilitada ? clienteApi : null));
    }
}
