using PausasActivas.Nucleo;

namespace PausasActivas;

internal static class Program
{
    [STAThread]
    private static void Main(string[] args)
    {
        using var instancia = InstanciaUnica.IntentarAdquirir();
        if (instancia is null)
            return;

        ApplicationConfiguration.Initialize();

        var iniciarSoloEnBandeja = args.Any(a =>
            string.Equals(a, "--bandeja", StringComparison.OrdinalIgnoreCase) ||
            string.Equals(a, "--silencioso", StringComparison.OrdinalIgnoreCase));

        var rutaApiConfig = Path.Combine(AppContext.BaseDirectory, "api.json");
        var apiConfig = ConfiguracionApi.Leer(rutaApiConfig);
        var clienteApi = new ClienteConfiguracionApi(apiConfig);

        var bandeja = new AplicacionBandeja(
            AlmacenEstado.Cargar(),
            clienteApi,
            rutaApiConfig: rutaApiConfig,
            mostrarVentanaAlIniciar: false,
            evaluarVentanaInicial: false);

        clienteApi.InicializarAsync(DetectorSesion.EstaDesbloqueada()).GetAwaiter().GetResult();
        if (clienteApi.EstaActivado)
        {
            clienteApi.IniciarHeartbeatPeriodico(DetectorSesion.EstaDesbloqueada);
        }

        if (!clienteApi.EstaActivado || !iniciarSoloEnBandeja)
        {
            bandeja.AbrirVentanaEstado();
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

        Application.Run(bandeja);
    }
}
