using System.Net;
using System.Text;
using PausasActivas.Nucleo;

namespace PausasActivas.Tests;

public class SincronizacionApiTests : IDisposable
{
    private readonly string _directorio = Path.Combine(Path.GetTempPath(), "pausas-v2-api-" + Guid.NewGuid().ToString("N"));

    public SincronizacionApiTests() => Directory.CreateDirectory(_directorio);

    public void Dispose()
    {
        if (Directory.Exists(_directorio))
            Directory.Delete(_directorio, recursive: true);
    }

    private const string JsonConfigValido = """
        {
          "version": 5,
          "horas_pausa": ["09:00", "14:00"],
          "dias_laborables": ["Monday", "Wednesday", "Friday"],
          "duracion_segundos": 180,
          "posponer_minutos": 5,
          "max_posposiciones": 2,
          "max_saltos_dia": 1
        }
        """;

    [Fact]
    public void AlmacenActivacion_cifra_token_con_DPAPI_y_recupera_datos()
    {
        var almacen = new AlmacenActivacion(_directorio);
        var guardado = almacen.Guardar("https://api.empresa.com/", "tok_secreto_123456");

        var archivoDat = Path.Combine(_directorio, "activacion.dat");
        Assert.True(File.Exists(archivoDat));

        var textoCrudo = Encoding.UTF8.GetString(File.ReadAllBytes(archivoDat));
        Assert.DoesNotContain("tok_secreto_123456", textoCrudo, StringComparison.Ordinal);

        var cargado = almacen.Cargar();
        Assert.NotNull(cargado);
        Assert.Equal("https://api.empresa.com", cargado!.UrlBaseApi);
        Assert.Equal("tok_secreto_123456", cargado.Token);
        Assert.Equal(guardado.HuellaDispositivo, cargado.HuellaDispositivo);

        almacen.Borrar();
        Assert.Null(almacen.Cargar());
    }

    [Fact]
    public async Task Activacion_rechazada_por_cupo_agotado_mantiene_equipo_sin_activar()
    {
        var handler = new FakeHttpHandler(_ => new HttpResponseMessage(HttpStatusCode.Conflict)
        {
            Content = new StringContent("""{"error":"Cupo agotado para este token (10/10)."}""", Encoding.UTF8, "application/json")
        });

        using var http = new HttpClient(handler);
        using var cliente = CrearCliente(http);

        var res = await cliente.ActivarDispositivoAsync("https://api.sst.local", "tok_lleno");

        Assert.False(res.Exito);
        Assert.Contains("Cupo agotado", res.Mensaje, StringComparison.OrdinalIgnoreCase);
        Assert.False(cliente.EstaActivado);
        Assert.Equal(EstadoClienteApi.SinActivar, cliente.Estado);
    }

    [Fact]
    public async Task Activacion_exitosa_guarda_cache_y_funciona_sin_conexion_pero_suspension_403_borra_cache()
    {
        var modo = "activar_ok";
        var handler = new FakeHttpHandler(_ => modo switch
        {
            "activar_ok" => new HttpResponseMessage(HttpStatusCode.OK)
            {
                Content = new StringContent($$"""{"ok":true,"config":{{JsonConfigValido}}}""", Encoding.UTF8, "application/json")
            },
            "sin_red" => throw new HttpRequestException("Sin red"),
            "suspendido" => new HttpResponseMessage(HttpStatusCode.Forbidden)
            {
                Content = new StringContent("""{"codigo":"servicio_suspendido","error":"Servicio suspendido por Root."}""", Encoding.UTF8, "application/json")
            },
            "reactivado" => new HttpResponseMessage(HttpStatusCode.OK)
            {
                Content = new StringContent($$"""{"ok":true,"config":{{JsonConfigValido}}}""", Encoding.UTF8, "application/json")
            },
            _ => new HttpResponseMessage(HttpStatusCode.InternalServerError)
        });

        var rutaCache = Path.Combine(_directorio, "config.cache.json");
        using var http = new HttpClient(handler);
        using var cliente = CrearCliente(http, rutaCache);

        // 1. Activar
        var act = await cliente.ActivarDispositivoAsync("https://api.sst.local", "tok_valido");
        Assert.True(act.Exito);
        Assert.True(File.Exists(rutaCache));
        Assert.Equal(5, cliente.ConfiguracionActual?.Version);

        // 2. Sin conexión en nuevo arranque: usa la caché indefinidamente
        modo = "sin_red";
        using var clienteOffline = CrearCliente(http, rutaCache);
        await clienteOffline.InicializarAsync(sesionDesbloqueada: true);
        Assert.Equal(EstadoClienteApi.SinConexionConCache, clienteOffline.Estado);
        Assert.True(clienteOffline.EstaEnModoSinConexion);
        Assert.Equal(5, clienteOffline.ConfiguracionActual?.Version);

        // 3. Root corta el servicio (403 Servicio suspendido) -> borra caché y anula config, pero conserva token
        modo = "suspendido";
        await clienteOffline.EjecutarHeartbeatAsync(sesionDesbloqueada: true);
        Assert.Equal(EstadoClienteApi.ServicioSuspendido, clienteOffline.Estado);
        Assert.Null(clienteOffline.ConfiguracionActual);
        Assert.False(File.Exists(rutaCache));
        Assert.True(clienteOffline.EstaActivado);

        // 4. Root reactiva el servicio -> el siguiente heartbeat recupera operación automáticamente
        modo = "reactivado";
        var okRecuperado = await clienteOffline.EjecutarHeartbeatAsync(sesionDesbloqueada: true);
        Assert.True(okRecuperado);
        Assert.Equal(EstadoClienteApi.Conectado, clienteOffline.Estado);
        Assert.NotNull(clienteOffline.ConfiguracionActual);
    }

    [Fact]
    public async Task Equipo_borrado_de_la_web_borra_activacion_y_pide_reactivar()
    {
        var desvinculado = false;
        var handler = new FakeHttpHandler(_ => !desvinculado
            ? new HttpResponseMessage(HttpStatusCode.OK)
            {
                Content = new StringContent($$"""{"ok":true,"config":{{JsonConfigValido}}}""", Encoding.UTF8, "application/json")
            }
            : new HttpResponseMessage(HttpStatusCode.NotFound)
            {
                Content = new StringContent("""{"codigo":"dispositivo_desvinculado","error":"El administrador desvinculó este computador."}""", Encoding.UTF8, "application/json")
            });

        var rutaCache = Path.Combine(_directorio, "config.cache.json");
        using var http = new HttpClient(handler);
        using var cliente = CrearCliente(http, rutaCache);

        await cliente.ActivarDispositivoAsync("https://api.sst.local", "tok_1");
        Assert.True(cliente.EstaActivado);

        string? motivoReActivacion = null;
        cliente.ReActivacionRequerida += (_, m) => motivoReActivacion = m;

        desvinculado = true;
        await cliente.EjecutarHeartbeatAsync(true);

        Assert.False(cliente.EstaActivado);
        Assert.Equal(EstadoClienteApi.SinActivar, cliente.Estado);
        Assert.False(File.Exists(rutaCache));
        Assert.NotNull(motivoReActivacion);
        Assert.Contains("desvinculó", motivoReActivacion, StringComparison.OrdinalIgnoreCase);
    }

    [Fact]
    public async Task Heartbeat_entrega_mensajes_comando_forzado_y_reenvia_eventos_pendientes()
    {
        var rutasLlamadas = new List<string>();
        var handler = new FakeHttpHandler(req =>
        {
            var path = req.RequestUri?.AbsolutePath ?? "";
            rutasLlamadas.Add(path);

            if (path.EndsWith("/activar", StringComparison.Ordinal))
            {
                return new HttpResponseMessage(HttpStatusCode.OK)
                {
                    Content = new StringContent($$"""{"ok":true,"configuracion":{{JsonConfigValido}}}""", Encoding.UTF8, "application/json")
                };
            }

            if (path.EndsWith("/heartbeat", StringComparison.Ordinal))
            {
                var hb = """
                    {
                      "ok": true,
                      "comando_pendiente": "pausa_forzada",
                      "mensajes": [
                        {
                          "entrega_id": 44,
                          "id": 10,
                          "tipo": "alarma",
                          "titulo": "Simulacro SST",
                          "payload_json": {
                            "contenido": { "texto": "Evacuar al punto de encuentro", "alineacion": "centro" },
                            "comportamientoAlarma": { "textoBotonConfirmar": "Voy en camino" }
                          }
                        }
                      ]
                    }
                    """;
                return new HttpResponseMessage(HttpStatusCode.OK)
                {
                    Content = new StringContent(hb, Encoding.UTF8, "application/json")
                };
            }

            return new HttpResponseMessage(HttpStatusCode.OK)
            {
                Content = new StringContent("""{"ok":true}""", Encoding.UTF8, "application/json")
            };
        });

        var cola = ColaEventosPausa.Cargar(Path.Combine(_directorio, "eventos.json"));
        cola.Encolar(new EventoPausa(
            Guid.NewGuid().ToString(),
            EventoPausa.OrigenProgramada,
            EventoPausa.ResultadoCumplida,
            DateTime.Now.AddMinutes(-10),
            DateTime.Now.AddMinutes(-10),
            DateTime.Now.AddMinutes(-5),
            0,
            1,
            300,
            5,
            SinConexion: true));

        using var http = new HttpClient(handler);
        using var cliente = new ClienteConfiguracionApi(
            ConfiguracionApi.PorDefecto,
            new AlmacenActivacion(_directorio),
            new AlmacenCacheConfiguracion(Path.Combine(_directorio, "cache.json")),
            cola,
            http);

        await cliente.ActivarDispositivoAsync("https://api.sst.local", "tok_ok");

        var forzada = false;
        MensajeRemoto? msgRecibido = null;
        cliente.PausaForzadaSolicitada += (_, _) => forzada = true;
        cliente.MensajeRecibido += (_, m) => msgRecibido = m;

        await cliente.EjecutarHeartbeatAsync(true);
        await cliente.VaciarColaEventosAsync();

        Assert.True(forzada);
        Assert.NotNull(msgRecibido);
        Assert.True(msgRecibido!.EsAlarma);
        Assert.Equal("Voy en camino", msgRecibido.TextoBotonConfirmar);
        Assert.Equal(0, cola.Cantidad);

        Assert.True(await cliente.ReportarEntregaMensajeAsync(msgRecibido));
        Assert.True(await cliente.ReportarConfirmacionAlarmaAsync(msgRecibido));
        Assert.Contains(rutasLlamadas, r => r.EndsWith("/api/eventos-pausa", StringComparison.Ordinal));
        Assert.Contains(rutasLlamadas, r => r.EndsWith("/api/entregas/44/estado", StringComparison.Ordinal));
    }

    private ClienteConfiguracionApi CrearCliente(HttpClient http, string? rutaCache = null) =>
        new(
            ConfiguracionApi.PorDefecto,
            new AlmacenActivacion(_directorio),
            new AlmacenCacheConfiguracion(rutaCache ?? Path.Combine(_directorio, "config.cache.json")),
            ColaEventosPausa.Cargar(Path.Combine(_directorio, "eventos.json")),
            http);

    private sealed class FakeHttpHandler(Func<HttpRequestMessage, HttpResponseMessage> responder) : HttpMessageHandler
    {
        protected override Task<HttpResponseMessage> SendAsync(HttpRequestMessage request, CancellationToken cancellationToken) =>
            Task.FromResult(responder(request));
    }
}
