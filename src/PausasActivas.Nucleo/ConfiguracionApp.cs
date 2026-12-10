namespace PausasActivas.Nucleo;

public sealed record ConfiguracionApp(
    IReadOnlyList<TimeOnly> HorasPausa,
    IReadOnlyList<DayOfWeek> DiasLaborables,
    int DuracionSegundos,
    int PosponerMinutos,
    int MaxPosposiciones,
    int MaxSaltosDia,
    int Version);
