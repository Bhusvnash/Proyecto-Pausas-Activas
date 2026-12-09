using System.Net;
using System.Text;
using PausasActivas.Nucleo;

namespace PausasActivas.Tests;

public class SincronizacionApiTests : IDisposable
{
    private readonly string _directorio = Path.Combine(Path.GetTempPath(), "pausas-api-test-" + Guid.NewGuid().ToString("N"));

    public SincronizacionApiTests() => Directory.CreateDirectory(_directorio);

    public void Dispose()
    {
        if (Directory.Exists(_directorio))
            Directory.Delete(_directorio, recursive: true);
    }

    [Fact]
    public async Task Sincronizar_descarga_valida_guarda_cache_y_dispara_evento()
    {
        var jsonApi = """
            {
              "version": 3,
              "horasPausa": ["09:00", "14:30"],
              "diasLaborables": ["Monday", "Wednesday", "Friday"],
              "duracionSegundos": 120,
              "posponerMinutos": 5,
              "maxPosposiciones": 1
            }
            """;

        string? apiKeyRecibida = null;
        var handler = new FakeHttpHandler(req =>
        {
            if (req.Headers.TryGetValues("X-Api-Key", out var vals))
                apiKeyRecibida = vals.FirstOrDefault();

            return new HttpResponseMessage(HttpStatusCode.OK)
            {
                Content = new StringContent(jsonApi, Encoding.UTF8, "application/json")
            };
        });

        var apiConfig = new ConfiguracionApi("http://localhost:8080", "secreto-123", 5055, false, "", 300, 5);
        var rutaCache = Path.Combine(_directorio, "config.cache.json");
        using var http = new HttpClient(handler);
        using var cliente = new ClienteConfiguracionApi(apiConfig, http, rutaCache);

        ConfiguracionApp? eventoRecibido = null;
        cliente.ConfiguracionActualizada += (_, cfg) => eventoRecibido = cfg;

        var res = await cliente.SincronizarAsync();

        Assert.True(res.Exito);
        Assert.True(res.HuboCambios);
        Assert.Equal("secreto-123", apiKeyRecibida);
        Assert.NotNull(eventoRecibido);
        Assert.Equal(3, eventoRecibido!.Version);
        Assert.Equal(120, eventoRecibido.DuracionSegundos);
        Assert.Equal(5, eventoRecibido.PosponerMinutos);
        Assert.Equal(1, eventoRecibido.MaxPosposiciones);
        Assert.True(File.Exists(rutaCache));
    }

    [Fact]
    public async Task CargarInicial_si_api_falla_usa_cache_antes_que_local()
    {
        var rutaCache = Path.Combine(_directorio, "config.cache.json");
        var rutaLocal = Path.Combine(_directorio, "config.json");

        File.WriteAllText(rutaCache, """
            {
              "version": 9,
              "horasPausa": ["11:11"],
              "diasLaborables": ["Tuesday"],
              "duracionSegundos": 60
            }
            """);

        File.WriteAllText(rutaLocal, """
            {
              "horasPausa": ["08:00"],
              "diasLaborables": ["Monday"]
            }
            """);

        var handler = new FakeHttpHandler(_ => throw new HttpRequestException("Servidor apagado"));
        var apiConfig = new ConfiguracionApi("http://localhost:8080", "key", 5055, false, "", 300, 5);
        using var http = new HttpClient(handler);
        using var cliente = new ClienteConfiguracionApi(apiConfig, http, rutaCache);

        var (cfg, advertencia) = await cliente.CargarInicialAsync(rutaLocal);

        Assert.Null(advertencia);
        Assert.Equal(9, cfg.Version);
        Assert.Equal([new TimeOnly(11, 11)], cfg.HorasPausa);
        Assert.Equal(60, cfg.DuracionSegundos);
    }

    [Fact]
    public async Task ServidorNotificaciones_valida_api_key_y_dispara_descarga()
    {
        var tcsNotificado = new TaskCompletionSource<bool>(TaskCreationOptions.RunContinuationsAsynchronously);
        using var servidor = new ServidorNotificaciones(
            puerto: 0,
            apiKey: "token-prueba",
            alNotificar: () =>
            {
                tcsNotificado.TrySetResult(true);
                return Task.CompletedTask;
            });

        servidor.Iniciar();
        var baseUrl = $"http://127.0.0.1:{servidor.PuertoActual}";

        using var http = new HttpClient();

        // 1. Sin API key -> 401
        using var respSinKey = await http.PostAsync($"{baseUrl}/api/notificar", new StringContent("{}"));
        Assert.Equal(HttpStatusCode.Unauthorized, respSinKey.StatusCode);

        // 2. Método GET -> 405
        using var reqGet = new HttpRequestMessage(HttpMethod.Get, $"{baseUrl}/api/notificar");
        reqGet.Headers.Add("X-Api-Key", "token-prueba");
        using var respGet = await http.SendAsync(reqGet);
        Assert.Equal(HttpStatusCode.MethodNotAllowed, respGet.StatusCode);

        // 3. Ruta desconocida -> 404
        using var req404 = new HttpRequestMessage(HttpMethod.Post, $"{baseUrl}/otra-ruta");
        req404.Headers.Add("X-Api-Key", "token-prueba");
        using var resp404 = await http.SendAsync(req404);
        Assert.Equal(HttpStatusCode.NotFound, resp404.StatusCode);

        // 4. POST válido -> 202 y ejecuta callback
        using var reqOk = new HttpRequestMessage(HttpMethod.Post, $"{baseUrl}/api/notificar")
        {
            Content = new StringContent("""{"evento":"config_actualizada"}""", Encoding.UTF8, "application/json")
        };
        reqOk.Headers.Add("X-Api-Key", "token-prueba");
        using var respOk = await http.SendAsync(reqOk);

        Assert.Equal(HttpStatusCode.Accepted, respOk.StatusCode);
        var completado = await Task.WhenAny(tcsNotificado.Task, Task.Delay(3000));
        Assert.Same(tcsNotificado.Task, completado);
        Assert.True(await tcsNotificado.Task);
    }

    [Fact]
    public async Task ServidorNotificaciones_expone_estado_y_lanzar_alerta()
    {
        var alertaLanzada = false;
        using var servidor = new ServidorNotificaciones(
            puerto: 0,
            apiKey: "token-prueba",
            alNotificar: () => Task.CompletedTask,
            obtenerEstado: () => new
            {
                ok = true,
                nombreEquipo = "PC-PRUEBA",
                version = 5,
                duracionSegundos = 20,
                sesionDesbloqueada = true
            },
            alLanzarAlerta: _ =>
            {
                alertaLanzada = true;
                return Task.FromResult((true, "Alerta SST lanzada (20 s)."));
            });

        servidor.Iniciar();
        var baseUrl = $"http://127.0.0.1:{servidor.PuertoActual}";
        using var http = new HttpClient();

        // 1. Estado sin key -> 401
        using var resp401 = await http.GetAsync($"{baseUrl}/api/estado");
        Assert.Equal(HttpStatusCode.Unauthorized, resp401.StatusCode);

        // 2. Estado con key -> 200 y JSON esperado
        using var reqEstado = new HttpRequestMessage(HttpMethod.Get, $"{baseUrl}/api/estado");
        reqEstado.Headers.Add("X-Api-Key", "token-prueba");
        using var respEstado = await http.SendAsync(reqEstado);
        Assert.Equal(HttpStatusCode.OK, respEstado.StatusCode);
        var jsonEstado = await respEstado.Content.ReadAsStringAsync();
        Assert.Contains("PC-PRUEBA", jsonEstado, StringComparison.Ordinal);
        Assert.Contains("\"version\":5", jsonEstado, StringComparison.Ordinal);

        // 3. Lanzar alerta con key -> 200
        using var reqAlerta = new HttpRequestMessage(HttpMethod.Post, $"{baseUrl}/api/lanzar-alerta")
        {
            Content = new StringContent("{}", Encoding.UTF8, "application/json")
        };
        reqAlerta.Headers.Add("X-Api-Key", "token-prueba");
        using var respAlerta = await http.SendAsync(reqAlerta);
        Assert.Equal(HttpStatusCode.OK, respAlerta.StatusCode);
        Assert.True(alertaLanzada);
    }

    [Fact]
    public async Task Heartbeat_actualiza_configuracion_y_ejecuta_alerta_remota()
    {
        var respJson = """
            {
              "ok": true,
              "versionConfig": 8,
              "comando": "lanzar_alerta",
              "config": {
                "version": 8,
                "horasPausa": ["09:00", "15:00"],
                "diasLaborables": ["Monday", "Tuesday"],
                "duracionSegundos": 25,
                "posponerMinutos": 2,
                "maxPosposiciones": 1
              }
            }
            """;

        bool envioHeaderNgrok = false;
        var handler = new FakeHttpHandler(req =>
        {
            envioHeaderNgrok = req.Headers.Contains("ngrok-skip-browser-warning");
            return new HttpResponseMessage(HttpStatusCode.OK)
            {
                Content = new StringContent(respJson, Encoding.UTF8, "application/json")
            };
        });

        var apiConfig = new ConfiguracionApi("https://ejemplo.ngrok-free.app", "key-1", 5055, true, "", 300, 5, 10);
        var rutaCache = Path.Combine(_directorio, "hb.cache.json");
        using var http = new HttpClient(handler);
        using var cliente = new ClienteConfiguracionApi(apiConfig, http, rutaCache);

        ConfiguracionApp? cfgEvento = null;
        string? alertaConfig = null;
        cliente.ConfiguracionActualizada += (_, c) => cfgEvento = c;
        cliente.AlertaRemotaSolicitada += (_, json) => alertaConfig = json;

        var ok = await cliente.EnviarHeartbeatAsync("http://10.207.10.33:5055/api/notificar", sesionDesbloqueada: true);

        Assert.True(ok);
        Assert.True(envioHeaderNgrok);
        Assert.NotNull(cfgEvento);
        Assert.Equal(8, cfgEvento!.Version);
        Assert.Equal(25, cfgEvento.DuracionSegundos);
        Assert.NotNull(alertaConfig);
    }

    private sealed class FakeHttpHandler(Func<HttpRequestMessage, HttpResponseMessage> responder) : HttpMessageHandler
    {
        protected override Task<HttpResponseMessage> SendAsync(HttpRequestMessage request, CancellationToken cancellationToken) =>
            Task.FromResult(responder(request));
    }
}
