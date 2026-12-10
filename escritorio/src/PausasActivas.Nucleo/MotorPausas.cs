namespace PausasActivas.Nucleo;

public enum TipoDecision
{
    Ninguna,
    MostrarNueva,
    Reabrir,
    Reemplazar
}

public readonly record struct DecisionPausa(
    TipoDecision Tipo,
    int IndiceImagen,
    int PosposicionesRestantes,
    bool ConsumirIndice,
    EventoPausa? EventoGenerado = null)
{
    public static DecisionPausa Ninguna { get; } = new(TipoDecision.Ninguna, 0, 0, false, null);
}

public sealed class MotorPausas
{
    private DateOnly? _dia;
    private readonly HashSet<TimeOnly> _atendidas = [];
    private bool _esperandoReapertura;
    private DateTime _reaperturaEn;
    private int _posposicionesUsadas;
    private int _indiceEnCurso;
    private bool _ventanaAbierta;
    private SesionPausaEnCurso? _sesionActual;

    public bool TienePausaAbierta => _ventanaAbierta;

    public DecisionPausa Tick(
        DateTime ahora,
        bool sesionActiva,
        ConfiguracionApp config,
        int indiceNuevo,
        bool sinConexion = false,
        int? saltosRestantesHoy = null)
    {
        EventoPausa? eventoPrevio = null;
        var hoy = DateOnly.FromDateTime(ahora);
        if (_dia != hoy)
        {
            if (_sesionActual is not null && (_ventanaAbierta || _esperandoReapertura))
            {
                eventoPrevio = ConstruirEvento(_sesionActual, EventoPausa.ResultadoPerdida, ahora, saltosRestantesHoy);
            }

            _dia = hoy;
            _atendidas.Clear();
            _esperandoReapertura = false;
            _ventanaAbierta = false;
            _sesionActual = null;
        }

        var diaLaborable = config.DiasLaborables.Contains(ahora.DayOfWeek);
        if (diaLaborable)
        {
            foreach (var hora in config.HorasPausa.OrderBy(h => h))
            {
                if (_atendidas.Contains(hora) || !EnVentana(ahora, hora))
                    continue;

                _atendidas.Add(hora);
                var horaProgramada = hoy.ToDateTime(hora);

                if (!sesionActiva)
                {
                    var perdida = new EventoPausa(
                        EventoUuid: Guid.NewGuid().ToString(),
                        Origen: EventoPausa.OrigenProgramada,
                        Resultado: EventoPausa.ResultadoPerdida,
                        HoraProgramada: horaProgramada,
                        MostradaEn: null,
                        FinalizadaEn: null,
                        PosposicionesUsadas: 0,
                        SaltosRestantesDia: saltosRestantesHoy,
                        DuracionConfiguradaSegundos: config.DuracionSegundos,
                        VersionConfig: config.Version,
                        SinConexion: sinConexion);
                    return new DecisionPausa(TipoDecision.Ninguna, 0, 0, false, perdida);
                }

                var reemplazo = _ventanaAbierta || _esperandoReapertura;
                if (reemplazo && _sesionActual is not null)
                {
                    eventoPrevio = ConstruirEvento(_sesionActual, EventoPausa.ResultadoPerdida, ahora, saltosRestantesHoy);
                }

                _esperandoReapertura = false;
                _posposicionesUsadas = 0;
                _indiceEnCurso = indiceNuevo;
                _ventanaAbierta = true;
                _sesionActual = new SesionPausaEnCurso(
                    Guid.NewGuid().ToString(),
                    EventoPausa.OrigenProgramada,
                    horaProgramada,
                    ahora,
                    config.DuracionSegundos,
                    config.Version,
                    sinConexion);

                return new DecisionPausa(
                    reemplazo ? TipoDecision.Reemplazar : TipoDecision.MostrarNueva,
                    indiceNuevo,
                    Math.Max(0, config.MaxPosposiciones),
                    ConsumirIndice: true,
                    EventoGenerado: eventoPrevio);
            }
        }

        if (_esperandoReapertura && ahora >= _reaperturaEn)
        {
            _esperandoReapertura = false;
            if (!sesionActiva || ahora > _reaperturaEn + ConstantesPausa.Tolerancia)
            {
                _ventanaAbierta = false;
                var eventoPerdida = _sesionActual is not null
                    ? ConstruirEvento(_sesionActual, EventoPausa.ResultadoPerdida, null, saltosRestantesHoy)
                    : eventoPrevio;
                _sesionActual = null;
                return new DecisionPausa(TipoDecision.Ninguna, 0, 0, false, eventoPerdida);
            }

            _ventanaAbierta = true;
            return new DecisionPausa(
                TipoDecision.Reabrir,
                _indiceEnCurso,
                Math.Max(0, config.MaxPosposiciones - _posposicionesUsadas),
                ConsumirIndice: false,
                EventoGenerado: eventoPrevio);
        }

        return eventoPrevio is null
            ? DecisionPausa.Ninguna
            : new DecisionPausa(TipoDecision.Ninguna, 0, 0, false, eventoPrevio);
    }

    public DecisionPausa IniciarForzada(
        DateTime ahora,
        bool sesionActiva,
        ConfiguracionApp config,
        int indiceNuevo,
        bool sinConexion = false,
        int? saltosRestantesHoy = null)
    {
        var hoy = DateOnly.FromDateTime(ahora);
        if (_dia != hoy)
        {
            _dia = hoy;
            _atendidas.Clear();
        }

        if (!sesionActiva)
        {
            var perdida = new EventoPausa(
                EventoUuid: Guid.NewGuid().ToString(),
                Origen: EventoPausa.OrigenForzada,
                Resultado: EventoPausa.ResultadoPerdida,
                HoraProgramada: ahora,
                MostradaEn: null,
                FinalizadaEn: null,
                PosposicionesUsadas: 0,
                SaltosRestantesDia: saltosRestantesHoy,
                DuracionConfiguradaSegundos: config.DuracionSegundos,
                VersionConfig: config.Version,
                SinConexion: sinConexion);
            return new DecisionPausa(TipoDecision.Ninguna, 0, 0, false, perdida);
        }

        EventoPausa? eventoPrevio = null;
        var reemplazo = _ventanaAbierta || _esperandoReapertura;
        if (reemplazo && _sesionActual is not null)
        {
            eventoPrevio = ConstruirEvento(_sesionActual, EventoPausa.ResultadoPerdida, ahora, saltosRestantesHoy);
        }

        _esperandoReapertura = false;
        _posposicionesUsadas = 0;
        _indiceEnCurso = indiceNuevo;
        _ventanaAbierta = true;
        _sesionActual = new SesionPausaEnCurso(
            Guid.NewGuid().ToString(),
            EventoPausa.OrigenForzada,
            ahora,
            ahora,
            config.DuracionSegundos,
            config.Version,
            sinConexion);

        return new DecisionPausa(
            reemplazo ? TipoDecision.Reemplazar : TipoDecision.MostrarNueva,
            indiceNuevo,
            Math.Max(0, config.MaxPosposiciones),
            ConsumirIndice: true,
            EventoGenerado: eventoPrevio);
    }

    public bool Posponer(DateTime ahora, int posponerMinutos, int maxPosposiciones)
    {
        if (!_ventanaAbierta || _posposicionesUsadas >= maxPosposiciones)
            return false;

        _posposicionesUsadas++;
        _ventanaAbierta = false;
        _esperandoReapertura = true;
        _reaperturaEn = ahora.AddMinutes(Math.Max(1, posponerMinutos));
        return true;
    }

    public EventoPausa? Saltar(DateTime ahora, int? saltosRestantesDespues = null)
    {
        if (!_ventanaAbierta && !_esperandoReapertura)
            return null;

        var evento = _sesionActual is not null
            ? ConstruirEvento(_sesionActual, EventoPausa.ResultadoSaltada, ahora, saltosRestantesDespues)
            : null;

        _ventanaAbierta = false;
        _esperandoReapertura = false;
        _sesionActual = null;
        return evento;
    }

    public EventoPausa? Terminar(DateTime ahora, int? saltosRestantesHoy = null)
    {
        if (!_ventanaAbierta && !_esperandoReapertura)
            return null;

        var evento = _sesionActual is not null
            ? ConstruirEvento(_sesionActual, EventoPausa.ResultadoCumplida, ahora, saltosRestantesHoy)
            : null;

        _ventanaAbierta = false;
        _esperandoReapertura = false;
        _sesionActual = null;
        return evento;
    }

    public void CancelarPorSuspension()
    {
        _ventanaAbierta = false;
        _esperandoReapertura = false;
        _sesionActual = null;
    }

    private EventoPausa ConstruirEvento(
        SesionPausaEnCurso sesion,
        string resultado,
        DateTime? finalizadaEn,
        int? saltosRestantesDia) =>
        new(
            EventoUuid: sesion.EventoUuid,
            Origen: sesion.Origen,
            Resultado: resultado,
            HoraProgramada: sesion.HoraProgramada,
            MostradaEn: sesion.MostradaEn,
            FinalizadaEn: finalizadaEn,
            PosposicionesUsadas: _posposicionesUsadas,
            SaltosRestantesDia: saltosRestantesDia,
            DuracionConfiguradaSegundos: sesion.DuracionSegundos,
            VersionConfig: sesion.VersionConfig,
            SinConexion: sesion.SinConexion);

    private static bool EnVentana(DateTime ahora, TimeOnly hora)
    {
        var actual = TimeOnly.FromDateTime(ahora);
        var fin = hora.Add(ConstantesPausa.Tolerancia);
        if (fin > hora)
            return actual >= hora && actual < fin;

        return actual >= hora || actual < fin;
    }

    private sealed record SesionPausaEnCurso(
        string EventoUuid,
        string Origen,
        DateTime HoraProgramada,
        DateTime MostradaEn,
        int DuracionSegundos,
        int VersionConfig,
        bool SinConexion);
}
