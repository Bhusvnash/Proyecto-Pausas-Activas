using System.Text.Json.Serialization;

namespace PausasActivas.Nucleo;

/// <summary>
/// Representa el registro final de una pausa ejecutada o perdida en el equipo (RF-ESC-11 / tabla eventos_pausa).
/// </summary>
public sealed record EventoPausa(
    [property: JsonPropertyName("evento_uuid")] string EventoUuid,
    [property: JsonPropertyName("origen")] string Origen,
    [property: JsonPropertyName("resultado")] string Resultado,
    [property: JsonPropertyName("hora_programada")] DateTime HoraProgramada,
    [property: JsonPropertyName("mostrada_en")] DateTime? MostradaEn,
    [property: JsonPropertyName("finalizada_en")] DateTime? FinalizadaEn,
    [property: JsonPropertyName("posposiciones_usadas")] int PosposicionesUsadas,
    [property: JsonPropertyName("saltos_restantes_dia")] int? SaltosRestantesDia,
    [property: JsonPropertyName("duracion_configurada_segundos")] int DuracionConfiguradaSegundos,
    [property: JsonPropertyName("version_config")] int VersionConfig,
    [property: JsonPropertyName("sin_conexion")] bool SinConexion)
{
    public const string OrigenProgramada = "programada";
    public const string OrigenForzada = "forzada";

    public const string ResultadoCumplida = "cumplida";
    public const string ResultadoSaltada = "saltada";
    public const string ResultadoPerdida = "perdida";
}
