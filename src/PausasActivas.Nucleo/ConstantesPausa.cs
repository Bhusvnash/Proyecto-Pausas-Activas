namespace PausasActivas.Nucleo;

public static class ConstantesPausa
{
    public const int DuracionSegundos = 5 * 60; // 300 segundos (5 minutos)
    public const int PosponerMinutos = 10;
    public const int MaxPosposiciones = 2;

    public const int MinDuracionSegundos = 5;
    public const int MaxDuracionSegundos = 3600;
    public const int MinPosponerMinutos = 1;
    public const int MaxPosponerMinutos = 60;
    public const int MinMaxPosposiciones = 0;
    public const int MaxMaxPosposiciones = 10;

    public static readonly TimeSpan Tolerancia = TimeSpan.FromSeconds(60);

    public static ConfiguracionApp PorDefecto { get; } = new(
        [
            new TimeOnly(8, 0),
            new TimeOnly(10, 0),
            new TimeOnly(12, 0),
            new TimeOnly(14, 0),
            new TimeOnly(16, 0)
        ],
        [
            DayOfWeek.Monday,
            DayOfWeek.Tuesday,
            DayOfWeek.Wednesday,
            DayOfWeek.Thursday,
            DayOfWeek.Friday
        ],
        DuracionSegundos,
        PosponerMinutos,
        MaxPosposiciones,
        Version: 0);
}
