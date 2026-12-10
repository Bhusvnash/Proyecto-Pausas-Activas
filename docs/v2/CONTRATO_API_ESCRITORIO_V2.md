# Contrato de API REST v2 — Aplicativo de Escritorio (`PausasActivas.exe`)

**Rama:** `escritorio` · **Autenticación:** cabecera `X-Api-Key: <token_key>`  
Este documento especifica los 4 endpoints JSON que consume el aplicativo de escritorio v2 (`RF-ESC-01` a `RF-ESC-14`) para que el backend PHP (`RF-API-07`, `RF-API-08`, `RF-API-13`, `RF-API-17`) mantenga compatibilidad exacta.

---

## 1. Activación y registro del equipo (`POST /api/dispositivos/activar`)

### Petición (`X-Api-Key: <token_key>`)
```json
{
  "nombre_equipo": "DESKTOP-OFICINA01",
  "huella_dispositivo": "DESKTOP-OFICINA01-9f8e7d6c5b4a3210...",
  "ip_local": "192.168.1.45"
}
```

### Respuestas esperadas
* **`200 OK` / `201 Created`:** equipo activado. Incluye `config` vigente (o `config: null` si la empresa aún no creó horario):
  ```json
  {
    "ok": true,
    "intervalo_heartbeat_segundos": 15,
    "config": {
      "version": 1,
      "horas_pausa": ["08:00", "10:00", "12:00", "14:00", "16:00"],
      "dias_laborables": ["Monday", "Tuesday", "Wednesday", "Thursday", "Friday"],
      "duracion_segundos": 300,
      "posponer_minutos": 10,
      "max_posposiciones": 2,
      "max_saltos_dia": 1
    }
  }
  ```
* **`401` / `403` / `409` / `422`:** rechazo con motivo legible:
  ```json
  {
    "ok": false,
    "codigo": "cupo_agotado",
    "error": "Cupo de dispositivos agotado para este token."
  }
  ```

---

## 2. Heartbeat, sincronización y cola remota (`POST /api/heartbeat`)

Se envía cada `15 s` por defecto (ajustable por `intervalo_heartbeat_segundos`). No requiere puertos abiertos en el PC cliente.

### Petición (`X-Api-Key: <token_key>`)
```json
{
  "nombre_equipo": "DESKTOP-OFICINA01",
  "huella_dispositivo": "DESKTOP-OFICINA01-9f8e7d6c5b4a3210...",
  "ip_local": "192.168.1.45",
  "version_config_reportada": 1,
  "sesion_desbloqueada": true
}
```

### Respuestas esperadas
* **`200 OK`:**
  ```json
  {
    "ok": true,
    "intervalo_heartbeat_segundos": 15,
    "sin_configuracion": false,
    "config": null,
    "comando_pendiente": "pausa_forzada",
    "mensajes": [
      {
        "entrega_id": 102,
        "id": 15,
        "tipo": "notificacion",
        "titulo": "Hidratación SST",
        "texto_mensaje": "Toma agua durante tu jornada.",
        "alineacion_texto": "izquierda",
        "imagen_url": "https://servidor/uploads/1/agua.png",
        "payload_json": {
          "presentacion": { "duracionVisibleSegundos": 30, "permitirCerrar": true }
        }
      }
    ]
  }
  ```
  *(Nota: `config` solo necesita enviarse cuando `version` cambió respecto a `version_config_reportada`; `comando_pendiente` admite `"pausa_forzada"` o `null`).*
* **`403 Forbidden` (`codigo: "servicio_suspendido"`):** el `.exe` borra su caché local, detiene pausas y conserva el token cifrado para reanudar automáticamente cuando Root reactive el servicio (`RF-ESC-04`).
* **`401 Unauthorized` o `404 Not Found` (o `codigo: "dispositivo_desvinculado"` / `"token_revocado"`):** el `.exe` borra la caché y borra la activación local, volviendo a pedir el token al Administrador (`RF-ESC-01`, `P-03`).

---

## 3. Reporte de eventos de pausa (`POST /api/eventos-pausa`)

Envía uno o varios eventos acumulados (con o sin conexión) hacia la tabla `eventos_pausa` (`RF-ESC-11`, `RF-API-17`).

```json
{
  "nombre_equipo": "DESKTOP-OFICINA01",
  "huella_dispositivo": "DESKTOP-OFICINA01-9f8e7d6c5b4a3210...",
  "eventos": [
    {
      "evento_uuid": "c0a8012d-5e4b-4f91-9b0c-123456789abc",
      "origen": "programada",
      "resultado": "cumplida",
      "hora_programada": "2026-12-09T10:00:00",
      "mostrada_en": "2026-12-09T10:00:02",
      "finalizada_en": "2026-12-09T10:05:05",
      "posposiciones_usadas": 0,
      "saltos_restantes_dia": 1,
      "duracion_configurada_segundos": 300,
      "version_config": 1,
      "sin_conexion": false
    }
  ]
}
```

---

## 4. Estado de entrega y confirmación de mensajes (`POST /api/mensajes/estado`)

Informa cuándo se mostró una notificación/alarma (`"entregado"`) y cuándo el trabajador pulsó el botón de confirmación en una alarma (`"confirmado"`) (`RF-ESC-12`, `RF-ESC-13`, `RF-API-13`).

```json
{
  "huella_dispositivo": "DESKTOP-OFICINA01-9f8e7d6c5b4a3210...",
  "entrega_id": 102,
  "mensaje_id": 15,
  "estado": "confirmado"
}
```
