using System.Net.Sockets;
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

        AplicacionBandeja? bandeja = null;
        ServidorNotificaciones? servidor = null;

        try
        {
            servidor = new ServidorNotificaciones(
                apiConfig.PuertoEscuchaLocal,
                apiConfig.ApiKey,
                () => clienteApi.SincronizarAsync(),
                apiConfig.EscucharEnTodasLasInterfaces,
                obtenerEstado: () => new
                {
                    ok = true,
                    nombreEquipo = Environment.MachineName,
                    version = bandeja?.ConfiguracionActual.Version ?? configInicial.Version,
                    duracionSegundos = bandeja?.ConfiguracionActual.DuracionSegundos ?? configInicial.DuracionSegundos,
                    sesionDesbloqueada = DetectorSesion.EstaDesbloqueada(),
                    puerto = servidor?.PuertoActual ?? apiConfig.PuertoEscuchaLocal
                },
                alLanzarAlerta: cuerpoJson => bandeja is not null
                    ? bandeja.LanzarAlertaPruebaAsync(cuerpoJson)
                    : Task.FromResult((false, "La aplicación aún está iniciando.")));

            servidor.Iniciar();

            if (apiConfig.EstaHabilitada)
            {
                var urlNotificacion = apiConfig.ResolverUrlNotificacion(servidor.PuertoActual);
                _ = clienteApi.RegistrarClienteAsync(urlNotificacion);
                clienteApi.IniciarHeartbeat(urlNotificacion, DetectorSesion.EstaDesbloqueada);
                clienteApi.IniciarRespaldoPeriodico(urlNotificacion);
            }
        }
        catch (SocketException ex)
        {
            System.Diagnostics.Debug.WriteLine($"No se pudo iniciar receptor HTTP local: {ex.Message}");
            servidor?.Dispose();
            servidor = null;
            if (apiConfig.EstaHabilitada)
            {
                clienteApi.IniciarHeartbeat(null, DetectorSesion.EstaDesbloqueada);
                clienteApi.IniciarRespaldoPeriodico();
            }
        }

        bandeja = new AplicacionBandeja(
            configInicial,
            AlmacenEstado.Cargar(),
            clienteApi: clienteApi,
            servidorNotificaciones: servidor,
            rutaApiConfig: rutaApiConfig,
            mostrarVentanaAlIniciar: !iniciarSoloEnBandeja);

        Application.Run(bandeja);
    }
}
