namespace PausasActivas.Nucleo;

public static class ConstantesPausa
{
    public const int MinDuracionSegundos = 5;
    public const int MaxDuracionSegundos = 3600;
    public const int MinPosponerMinutos = 1;
    public const int MaxPosponerMinutos = 60;
    public const int MinMaxPosposiciones = 0;
    public const int MaxMaxPosposiciones = 10;
    public const int MinMaxSaltosDia = 0;
    public const int MaxMaxSaltosDia = 255;

    public const int IntervaloHeartbeatSegundosPorDefecto = 15;
    public static readonly TimeSpan Tolerancia = TimeSpan.FromSeconds(60);
}
