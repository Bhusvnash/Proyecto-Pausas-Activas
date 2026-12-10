using System.Text.Json;

namespace PausasActivas.Nucleo;

/// <summary>
/// Modelo normalizado de una Notificación (RF-ESC-12) o Alarma (RF-ESC-13) recibida en el heartbeat.
/// </summary>
public sealed record MensajeRemoto(
    long? EntregaId,
    int MensajeId,
    string Tipo,
    string Titulo,
    string Texto,
    string Alineacion,
    string? ImagenUrl,
    int DuracionVisibleSegundos,
    bool PermitirCerrar,
    string TextoBotonConfirmar)
{
    public const string TipoNotificacion = "notificacion";
    public const string TipoAlarma = "alarma";

    public bool EsAlarma => string.Equals(Tipo, TipoAlarma, StringComparison.OrdinalIgnoreCase);

    public static MensajeRemoto? IntentarLeer(JsonElement el)
    {
        if (el.ValueKind != JsonValueKind.Object)
            return null;

        long? entregaId = LeerLong(el, "entrega_id") ?? LeerLong(el, "entregaId");
        var mensajeId = LeerInt(el, "mensaje_id") ?? LeerInt(el, "mensajeId") ?? LeerInt(el, "id") ?? 0;

        // Si viene un payload_json o payload anidado (según tabla notificaciones_alertas / API), extraer detalles de presentación
        JsonElement payload = el;
        if (el.TryGetProperty("payload_json", out var pj) || el.TryGetProperty("payload", out pj))
        {
            if (pj.ValueKind == JsonValueKind.Object)
            {
                payload = pj;
            }
            else if (pj.ValueKind == JsonValueKind.String)
            {
                try
                {
                    using var doc = JsonDocument.Parse(pj.GetString() ?? "{}");
                    payload = doc.RootElement.Clone();
                }
                catch (JsonException)
                {
                    payload = el;
                }
            }
        }

        var tipo = (LeerString(el, "tipo") ?? LeerString(payload, "tipo") ?? TipoNotificacion).Trim().ToLowerInvariant();
        if (tipo != TipoAlarma)
            tipo = TipoNotificacion;

        var titulo = LeerString(el, "titulo") ?? LeerString(payload, "titulo") ?? "";
        var texto = LeerString(el, "texto_mensaje") ?? LeerString(el, "texto") ?? "";
        var alineacion = LeerString(el, "alineacion_texto") ?? "izquierda";

        if (payload.TryGetProperty("contenido", out var contenido) && contenido.ValueKind == JsonValueKind.Object)
        {
            if (string.IsNullOrWhiteSpace(texto))
                texto = LeerString(contenido, "texto") ?? "";
            alineacion = LeerString(contenido, "alineacion") ?? alineacion;
        }

        if (string.IsNullOrWhiteSpace(titulo) && string.IsNullOrWhiteSpace(texto))
            return null;

        string? imagenUrl = LeerString(el, "imagen_url") ?? LeerString(el, "imagenUrl");
        if (payload.TryGetProperty("imagen", out var imgEl) && imgEl.ValueKind == JsonValueKind.Object)
        {
            var incluir = !imgEl.TryGetProperty("incluir", out var incEl) || incEl.ValueKind != JsonValueKind.False;
            if (incluir)
            {
                imagenUrl ??= LeerString(imgEl, "url");
            }
            else
            {
                imagenUrl = null;
            }
        }

        var duracionVisible = 30;
        var permitirCerrar = true;
        if (payload.TryGetProperty("presentacion", out var presEl) && presEl.ValueKind == JsonValueKind.Object)
        {
            duracionVisible = Math.Clamp(LeerInt(presEl, "duracionVisibleSegundos") ?? 30, 5, 3600);
            if (presEl.TryGetProperty("permitirCerrar", out var pcEl) && (pcEl.ValueKind == JsonValueKind.True || pcEl.ValueKind == JsonValueKind.False))
                permitirCerrar = pcEl.GetBoolean();
            else if (presEl.TryGetProperty("permitirCerrarAntes", out var pcaEl) && (pcaEl.ValueKind == JsonValueKind.True || pcaEl.ValueKind == JsonValueKind.False))
                permitirCerrar = pcaEl.GetBoolean();
        }

        var textoBotonConfirmar = "Entendido";
        if (payload.TryGetProperty("comportamientoAlarma", out var alarmaEl) && alarmaEl.ValueKind == JsonValueKind.Object)
        {
            var btn = LeerString(alarmaEl, "textoBotonConfirmar");
            if (!string.IsNullOrWhiteSpace(btn))
                textoBotonConfirmar = btn.Trim();
        }

        return new MensajeRemoto(
            EntregaId: entregaId,
            MensajeId: mensajeId,
            Tipo: tipo,
            Titulo: titulo.Trim(),
            Texto: texto.Trim(),
            Alineacion: string.Equals(alineacion, "centro", StringComparison.OrdinalIgnoreCase) ? "centro" : "izquierda",
            ImagenUrl: string.IsNullOrWhiteSpace(imagenUrl) ? null : imagenUrl.Trim(),
            DuracionVisibleSegundos: duracionVisible,
            PermitirCerrar: permitirCerrar,
            TextoBotonConfirmar: textoBotonConfirmar);
    }

    private static string? LeerString(JsonElement el, string prop) =>
        el.TryGetProperty(prop, out var v) && v.ValueKind == JsonValueKind.String ? v.GetString() : null;

    private static int? LeerInt(JsonElement el, string prop) =>
        el.TryGetProperty(prop, out var v) && v.ValueKind == JsonValueKind.Number && v.TryGetInt32(out var n) ? n : null;

    private static long? LeerLong(JsonElement el, string prop) =>
        el.TryGetProperty(prop, out var v) && v.ValueKind == JsonValueKind.Number && v.TryGetInt64(out var n) ? n : null;
}
