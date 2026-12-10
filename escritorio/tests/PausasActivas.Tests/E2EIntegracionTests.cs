using PausasActivas.Nucleo;

namespace PausasActivas.Tests;

/// <summary>
/// Pruebas E2E v2 integrando LectorConfiguracion (JSON de API), AlmacenEstado (saltos diarios e imágenes),
/// MotorPausas y ColaEventosPausa.
/// </summary>
public class E2EIntegracionTests : IDisposable
{
    private readonly string _directorio = Path.Combine(
        Path.GetTempPath(),
        "pausas-e2e-v2-" + Guid.NewGuid().ToString("N"));

    private readonly string _rutaEstado;
    private readonly string _rutaColaEventos;

    public E2EIntegracionTests()
    {
        Directory.CreateDirectory(_directorio);
        _rutaEstado = Path.Combine(_directorio, "estado.json");
        _rutaColaEventos = Path.Combine(_directorio, "eventos_pendientes.json");
    }

    public void Dispose()
    {
        if (Directory.Exists(_directorio))
            Directory.Delete(_directorio, recursive: true);
    }

    private static ConfiguracionApp LeerConfigApi(int maxSaltosDia = 1)
    {
        var json = $$"""
            {
              "version": 2,
              "horas_pausa": ["08:00", "10:00", "12:00", "14:00", "16:00"],
              "dias_laborables": ["Monday", "Tuesday", "Wednesday", "Thursday", "Friday"],
              "duracion_segundos": 300,
              "posponer_minutos": 10,
              "max_posposiciones": 2,
              "max_saltos_dia": {{maxSaltosDia}}
            }
            """;
        var res = LectorConfiguracion.LeerDesdeJson(json);
        Assert.NotNull(res.Configuracion);
        return res.Configuracion!;
    }

    [Fact]
    public void Jornada_completa_con_cumplidas_salto_limitado_posposicion_y_cola_de_eventos()
    {
        var config = LeerConfigApi(maxSaltosDia: 1);
        var motor = new MotorPausas();
        var estado = AlmacenEstado.Cargar(_rutaEstado);
        var cola = ColaEventosPausa.Cargar(_rutaColaEventos);
        var dia = new DateOnly(2026, 11, 17); // Martes

        // 08:00 — Cumplida
        var t08 = new DateTime(2026, 11, 17, 8, 0, 5);
        var d08 = motor.Tick(t08, true, config, estado.PrevisualizarSiguiente(7), sinConexion: false, estado.ObtenerSaltosRestantes(dia, config.MaxSaltosDia));
        Assert.Equal(TipoDecision.MostrarNueva, d08.Tipo);
        estado.ConfirmarMostrada(d08.IndiceImagen);
        cola.Encolar(motor.Terminar(t08.AddMinutes(5), estado.ObtenerSaltosRestantes(dia, config.MaxSaltosDia))!);

        // 10:00 — Saltada (consume el único salto permitido del día -> quedan 0)
        var t10 = new DateTime(2026, 11, 17, 10, 0, 5);
        var d10 = motor.Tick(t10, true, config, estado.PrevisualizarSiguiente(7), sinConexion: false, estado.ObtenerSaltosRestantes(dia, config.MaxSaltosDia));
        Assert.Equal(TipoDecision.MostrarNueva, d10.Tipo);
        estado.ConfirmarMostrada(d10.IndiceImagen);
        var restantesTrasSalto = estado.RegistrarSalto(dia, config.MaxSaltosDia);
        Assert.Equal(0, restantesTrasSalto);
        cola.Encolar(motor.Saltar(t10.AddSeconds(10), restantesTrasSalto)!);

        // 12:00 — Sesión bloqueada -> Perdida
        var t12 = new DateTime(2026, 11, 17, 12, 0, 5);
        var d12 = motor.Tick(t12, sesionActiva: false, config, estado.PrevisualizarSiguiente(7), sinConexion: true, estado.ObtenerSaltosRestantes(dia, config.MaxSaltosDia));
        Assert.Equal(TipoDecision.Ninguna, d12.Tipo);
        Assert.NotNull(d12.EventoGenerado);
        Assert.True(d12.EventoGenerado!.SinConexion);
        cola.Encolar(d12.EventoGenerado);

        // 14:00 — Posponer 1 vez y luego cumplir
        var t14 = new DateTime(2026, 11, 17, 14, 0, 0);
        motor.Tick(t14, true, config, estado.PrevisualizarSiguiente(7));
        Assert.True(motor.Posponer(t14, config.PosponerMinutos, config.MaxPosposiciones));
        var d14Reabrir = motor.Tick(t14.AddMinutes(10), true, config, 99);
        Assert.Equal(TipoDecision.Reabrir, d14Reabrir.Tipo);
        cola.Encolar(motor.Terminar(t14.AddMinutes(15), 0)!);

        // Verificar persistencia de la cola de eventos
        var colaRecargada = ColaEventosPausa.Cargar(_rutaColaEventos);
        var eventos = colaRecargada.ObtenerPendientes();
        Assert.Equal(4, eventos.Count);
        Assert.Equal(2, eventos.Count(e => e.Resultado == EventoPausa.ResultadoCumplida));
        Assert.Equal(1, eventos.Count(e => e.Resultado == EventoPausa.ResultadoSaltada));
        Assert.Equal(1, eventos.Count(e => e.Resultado == EventoPausa.ResultadoPerdida));
    }
}
