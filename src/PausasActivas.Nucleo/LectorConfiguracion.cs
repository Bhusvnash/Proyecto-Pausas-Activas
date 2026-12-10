using System.Globalization;
using System.Text.Json;

namespace PausasActivas.Nucleo;

public sealed record ResultadoConfiguracion(ConfiguracionApp? Configuracion, string? Error);

/// <summary>
/// Valida y construye <see cref="ConfiguracionApp"/> exclusivamente desde el JSON recibido de la API (o su caché local).
/// En v2 no existen valores por defecto locales ni lectura de config.json (RF-ESC-02, RF-API-10).
/// </summary>
public static class LectorConfiguracion
{
    private static readonly HashSet<string> NombresDia = new(Enum.GetNames<DayOfWeek>(), StringComparer.OrdinalIgnoreCase);
    private static readonly string[] FormatosHora = ["HH:mm", "H:mm"];

    public static ResultadoConfiguracion LeerDesdeJson(string? json, string origen = "API")
    {
        if (string.IsNullOrWhiteSpace(json))
            return Fallo($"El JSON de {origen} está vacío.");

        try
        {
            using var documento = JsonDocument.Parse(json, new JsonDocumentOptions
            {
                CommentHandling = JsonCommentHandling.Skip,
                AllowTrailingCommas = true
            });

            return LeerDesdeElemento(documento.RootElement, origen);
        }
        catch (JsonException ex)
        {
            return Fallo($"{origen} no contiene JSON válido: {ex.Message}");
        }
    }

    public static ResultadoConfiguracion LeerDesdeElemento(JsonElement raiz, string origen = "API")
    {
        try
        {
            if (raiz.ValueKind != JsonValueKind.Object)
                return Fallo($"{origen} debe ser un objeto JSON.");

            if (!IntentarPropiedad(raiz, "horas_pausa", "horasPausa", out var horasEl))
                return Fallo("Falta la propiedad obligatoria horas_pausa.");

            if (!IntentarPropiedad(raiz, "dias_laborables", "diasLaborables", out var diasEl))
                return Fallo("Falta la propiedad obligatoria dias_laborables.");

            var duracionSegundos = LeerEnteroObligatorio(
                raiz,
                "duracion_segundos",
                "duracionSegundos",
                ConstantesPausa.MinDuracionSegundos,
                ConstantesPausa.MaxDuracionSegundos);

            var posponerMinutos = LeerEnteroObligatorio(
                raiz,
                "posponer_minutos",
                "posponerMinutos",
                ConstantesPausa.MinPosponerMinutos,
                ConstantesPausa.MaxPosponerMinutos);

            var maxPosposiciones = LeerEnteroObligatorio(
                raiz,
                "max_posposiciones",
                "maxPosposiciones",
                ConstantesPausa.MinMaxPosposiciones,
                ConstantesPausa.MaxMaxPosposiciones);

            var maxSaltosDia = LeerEnteroObligatorio(
                raiz,
                "max_saltos_dia",
                "maxSaltosDia",
                ConstantesPausa.MinMaxSaltosDia,
                ConstantesPausa.MaxMaxSaltosDia);

            var version = LeerEnteroObligatorio(
                raiz,
                "version",
                "version",
                1,
                int.MaxValue);

            var configuracion = new ConfiguracionApp(
                LeerHoras(horasEl),
                LeerDias(diasEl),
                duracionSegundos,
                posponerMinutos,
                maxPosposiciones,
                maxSaltosDia,
                version);

            return new ResultadoConfiguracion(configuracion, null);
        }
        catch (FormatoConfigException ex)
        {
            return Fallo(ex.Message);
        }
    }

    private static ResultadoConfiguracion Fallo(string causa) => new(null, causa);

    private static bool IntentarPropiedad(JsonElement raiz, string snakeCase, string camelCase, out JsonElement elemento)
    {
        if (raiz.TryGetProperty(snakeCase, out elemento) && elemento.ValueKind != JsonValueKind.Null)
            return true;

        if (!string.Equals(snakeCase, camelCase, StringComparison.Ordinal) &&
            raiz.TryGetProperty(camelCase, out elemento) &&
            elemento.ValueKind != JsonValueKind.Null)
        {
            return true;
        }

        elemento = default;
        return false;
    }

    private static int LeerEnteroObligatorio(
        JsonElement raiz,
        string snakeCase,
        string camelCase,
        int minimo,
        int maximo)
    {
        if (!IntentarPropiedad(raiz, snakeCase, camelCase, out var elemento))
            throw new FormatoConfigException($"Falta la propiedad obligatoria {snakeCase}.");

        if (elemento.ValueKind != JsonValueKind.Number || !elemento.TryGetInt32(out var valor))
            throw new FormatoConfigException($"{snakeCase} debe ser un número entero.");

        if (valor < minimo || valor > maximo)
            throw new FormatoConfigException($"{snakeCase} debe estar entre {minimo} y {maximo}.");

        return valor;
    }

    private static List<TimeOnly> LeerHoras(JsonElement elemento)
    {
        if (elemento.ValueKind != JsonValueKind.Array)
            throw new FormatoConfigException("horas_pausa debe ser una lista.");

        var horas = new List<TimeOnly>();
        var vistas = new HashSet<TimeOnly>();
        foreach (var item in elemento.EnumerateArray())
        {
            if (item.ValueKind != JsonValueKind.String)
                throw new FormatoConfigException("Cada hora de horas_pausa debe ser un texto HH:mm.");

            var texto = item.GetString() ?? "";
            if (!TimeOnly.TryParseExact(texto, FormatosHora, CultureInfo.InvariantCulture, DateTimeStyles.None, out var hora))
                throw new FormatoConfigException($"La hora \"{texto}\" no tiene formato HH:mm.");

            if (vistas.Add(hora))
                horas.Add(hora);
        }

        if (horas.Count == 0)
            throw new FormatoConfigException("horas_pausa está vacía.");

        return horas;
    }

    private static List<DayOfWeek> LeerDias(JsonElement elemento)
    {
        if (elemento.ValueKind != JsonValueKind.Array)
            throw new FormatoConfigException("dias_laborables debe ser una lista.");

        var dias = new List<DayOfWeek>();
        var vistos = new HashSet<DayOfWeek>();
        foreach (var item in elemento.EnumerateArray())
        {
            if (item.ValueKind != JsonValueKind.String)
                throw new FormatoConfigException("Cada día de dias_laborables debe ser un texto.");

            var texto = item.GetString() ?? "";
            if (!NombresDia.Contains(texto) || !Enum.TryParse(texto, ignoreCase: true, out DayOfWeek dia))
                throw new FormatoConfigException($"El día \"{texto}\" no es un DayOfWeek válido.");

            if (vistos.Add(dia))
                dias.Add(dia);
        }

        if (dias.Count == 0)
            throw new FormatoConfigException("dias_laborables está vacía.");

        return dias;
    }

    private sealed class FormatoConfigException(string mensaje) : Exception(mensaje);
}
