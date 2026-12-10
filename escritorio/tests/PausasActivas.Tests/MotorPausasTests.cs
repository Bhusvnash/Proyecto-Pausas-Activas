using PausasActivas.Nucleo;

namespace PausasActivas.Tests;

public class MotorPausasTests
{
    private static ConfiguracionApp CrearConfig(
        IReadOnlyList<TimeOnly>? horas = null,
        IReadOnlyList<DayOfWeek>? dias = null,
        int duracionSegundos = 300,
        int posponerMinutos = 10,
        int maxPosposiciones = 2,
        int maxSaltosDia = 1,
        int version = 1) =>
        new(
            horas ?? [new TimeOnly(8, 0), new TimeOnly(10, 0), new TimeOnly(12, 0), new TimeOnly(14, 0), new TimeOnly(16, 0)],
            dias ?? [DayOfWeek.Monday, DayOfWeek.Tuesday, DayOfWeek.Wednesday, DayOfWeek.Thursday, DayOfWeek.Friday],
            duracionSegundos,
            posponerMinutos,
            maxPosposiciones,
            maxSaltosDia,
            version);

    private readonly MotorPausas _motor = new();

    [Fact]
    public void Dispara_dentro_de_60_segundos_y_terminar_genera_evento_cumplida()
    {
        var cfg = CrearConfig(version: 3);
        var inicio = new DateTime(2026, 11, 17, 10, 0, 20); // Martes

        var primera = _motor.Tick(inicio, sesionActiva: true, cfg, indiceNuevo: 4, sinConexion: true, saltosRestantesHoy: 1);
        var segunda = _motor.Tick(inicio.AddSeconds(30), sesionActiva: true, cfg, indiceNuevo: 5);

        Assert.Equal(TipoDecision.MostrarNueva, primera.Tipo);
        Assert.Equal(4, primera.IndiceImagen);
        Assert.True(primera.ConsumirIndice);
        Assert.Equal(2, primera.PosposicionesRestantes);
        Assert.Equal(TipoDecision.Ninguna, segunda.Tipo);

        var fin = inicio.AddMinutes(5);
        var evento = _motor.Terminar(fin, saltosRestantesHoy: 1);

        Assert.NotNull(evento);
        Assert.Equal(EventoPausa.OrigenProgramada, evento!.Origen);
        Assert.Equal(EventoPausa.ResultadoCumplida, evento.Resultado);
        Assert.Equal(new DateTime(2026, 11, 17, 10, 0, 0), evento.HoraProgramada);
        Assert.Equal(inicio, evento.MostradaEn);
        Assert.Equal(fin, evento.FinalizadaEn);
        Assert.Equal(0, evento.PosposicionesUsadas);
        Assert.Equal(1, evento.SaltosRestantesDia);
        Assert.Equal(300, evento.DuracionConfiguradaSegundos);
        Assert.Equal(3, evento.VersionConfig);
        Assert.True(evento.SinConexion);
    }

    [Fact]
    public void Sesion_bloqueada_descarta_pausa_y_emite_evento_perdida()
    {
        var cfg = CrearConfig();
        var bloqueada = _motor.Tick(new DateTime(2026, 11, 17, 12, 0, 10), sesionActiva: false, cfg, indiceNuevo: 2, saltosRestantesHoy: 2);
        var despues = _motor.Tick(new DateTime(2026, 11, 17, 12, 0, 40), sesionActiva: true, cfg, indiceNuevo: 2);

        Assert.Equal(TipoDecision.Ninguna, bloqueada.Tipo);
        Assert.NotNull(bloqueada.EventoGenerado);
        Assert.Equal(EventoPausa.ResultadoPerdida, bloqueada.EventoGenerado!.Resultado);
        Assert.Null(bloqueada.EventoGenerado.MostradaEn);
        Assert.Equal(TipoDecision.Ninguna, despues.Tipo);
    }

    [Fact]
    public void Posponer_y_saltar_registra_posposiciones_usadas_y_saltos_restantes()
    {
        var cfg = CrearConfig(posponerMinutos: 5, maxPosposiciones: 2, maxSaltosDia: 2);
        var ahora = new DateTime(2026, 11, 17, 10, 0, 0);

        _motor.Tick(ahora, true, cfg, 3);
        Assert.True(_motor.Posponer(ahora, cfg.PosponerMinutos, cfg.MaxPosposiciones));

        var reapertura = _motor.Tick(ahora.AddMinutes(5), true, cfg, 99);
        Assert.Equal(TipoDecision.Reabrir, reapertura.Tipo);
        Assert.Equal(3, reapertura.IndiceImagen);
        Assert.Equal(1, reapertura.PosposicionesRestantes);

        var eventoSalto = _motor.Saltar(ahora.AddMinutes(5).AddSeconds(12), saltosRestantesDespues: 1);
        Assert.NotNull(eventoSalto);
        Assert.Equal(EventoPausa.ResultadoSaltada, eventoSalto!.Resultado);
        Assert.Equal(1, eventoSalto.PosposicionesUsadas);
        Assert.Equal(1, eventoSalto.SaltosRestantesDia);
    }

    [Fact]
    public void Pausa_forzada_permite_posponer_y_reporta_origen_forzada()
    {
        var cfg = CrearConfig(posponerMinutos: 2, maxPosposiciones: 1);
        var ahora = new DateTime(2026, 11, 17, 11, 15, 0);

        var decision = _motor.IniciarForzada(ahora, sesionActiva: true, cfg, indiceNuevo: 1, sinConexion: false, saltosRestantesHoy: 0);
        Assert.Equal(TipoDecision.MostrarNueva, decision.Tipo);
        Assert.Equal(1, decision.PosposicionesRestantes);

        Assert.True(_motor.Posponer(ahora, cfg.PosponerMinutos, cfg.MaxPosposiciones));
        var reabierta = _motor.Tick(ahora.AddMinutes(2), true, cfg, 2);
        Assert.Equal(TipoDecision.Reabrir, reabierta.Tipo);
        Assert.Equal(0, reabierta.PosposicionesRestantes);
        Assert.False(_motor.Posponer(ahora.AddMinutes(2), cfg.PosponerMinutos, cfg.MaxPosposiciones));

        var evento = _motor.Terminar(ahora.AddMinutes(7), saltosRestantesHoy: 0);
        Assert.NotNull(evento);
        Assert.Equal(EventoPausa.OrigenForzada, evento!.Origen);
        Assert.Equal(EventoPausa.ResultadoCumplida, evento.Resultado);
        Assert.Equal(1, evento.PosposicionesUsadas);
    }

    [Fact]
    public void Pausa_nueva_reemplaza_abierta_y_emite_perdida_de_la_anterior()
    {
        var cfg = CrearConfig(horas: [new TimeOnly(10, 0), new TimeOnly(10, 1)]);
        _motor.Tick(new DateTime(2026, 11, 17, 10, 0, 0), true, cfg, 1);

        var reemplazo = _motor.Tick(new DateTime(2026, 11, 17, 10, 1, 0), true, cfg, 2);
        Assert.Equal(TipoDecision.Reemplazar, reemplazo.Tipo);
        Assert.NotNull(reemplazo.EventoGenerado);
        Assert.Equal(EventoPausa.ResultadoPerdida, reemplazo.EventoGenerado!.Resultado);
    }
}
