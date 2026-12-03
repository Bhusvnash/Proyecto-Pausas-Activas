namespace PausasActivas.Nucleo;

public sealed record ConfiguracionApp(
    IReadOnlyList<TimeOnly> HorasPausa,
    IReadOnlyList<DayOfWeek> DiasLaborables,
    int DuracionSegundos = ConstantesPausa.DuracionSegundos,
    int PosponerMinutos = ConstantesPausa.PosponerMinutos,
    int MaxPosposiciones = ConstantesPausa.MaxPosposiciones,
    int Version = 0);
