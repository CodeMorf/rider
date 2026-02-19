# AllSender Chat (JSON) - Rider (LogiHub)

## Qué hace
- Recibe webhooks de AllSender y guarda TODO en JSON/NDJSON dentro del módulo Rider.
- Mantiene idempotencia por `X-AllSender-Delivery-Id` (sin SQL).
- Guarda historial por conversación (instancia + remoteJid) y un `.meta.json` por hilo.
- Maneja eventos de mensajes y de status.
- Maneja ubicación: si llega location, genera link de Google Maps y guarda lat/lng.
- Asignación simple cliente→driver: si existe asignación en `pending` y el cliente escribe, notifica al driver y marca la asignación como `active`.

## Rutas
### Webhook (AllSender → LogiHub)
- URL: `https://TU_DOMINIO/rider/webhooks/allsender.php`

### Endpoints para la app (protegidos por token)
- Health: `GET /rider/panel/ajax/allsender/health.php`
- Listar hilos: `GET /rider/panel/ajax/allsender/list_threads.php?instanceName=MI_INSTANCIA&limit=200`
- Historial: `GET /rider/panel/ajax/allsender/history.php?instanceName=MI_INSTANCIA&remoteJid=1809xxxxxxx@s.whatsapp.net&limit=50`
- Asignar: `POST /rider/panel/ajax/allsender/assign.php`
- Driver take: `POST /rider/panel/ajax/allsender/driver_take.php`
- Enviar mensaje: `POST /rider/panel/ajax/allsender/send.php`

Header de auth (obligatorio):
- `X-LogiHub-Token: <internal_token>`

## Config
Archivo: `rider/config/allsender_json.php`
- `api_key` = `sk_live_...`
- `webhook_secret` = `whsec_...`
- `internal_token` = token interno para endpoints de la app
- `default_instance_name` = instancia por defecto (opcional)

## Storage
Carpeta: `rider/storage/allsender/`
- `idemp/` marca delivery_id procesados
- `inbox/` eventos raw (ndjson diario)
- `threads/<instance>/` conversaciones (`.ndjson` + `.meta.json`)
- `assignments/<instance>/` asignaciones por cliente

Permisos sugeridos:
- `chmod -R 775 rider/storage/allsender`
- owner/grupo igual que el usuario del webserver

## Payloads
### assign.php (POST JSON)
```json
{
  "instanceName": "mi-instancia",
  "clientRemoteJid": "18095551234@s.whatsapp.net",
  "clientName": "Juan",
  "driverPhone": "1809xxxxxxx",
  "driverName": "Pedro",
  "jobType": "recogida",
  "item": "1 paquete",
  "etaMinutes": 25,
  "status": "pending"
}
```

### driver_take.php (POST JSON)
```json
{
  "instanceName": "mi-instancia",
  "clientRemoteJid": "18095551234@s.whatsapp.net",
  "driverPhone": "1809xxxxxxx"
}
```

### send.php (POST JSON)
```json
{
  "instanceName": "mi-instancia",
  "remoteJid": "18095551234@s.whatsapp.net",
  "type": "text",
  "message": "Mensaje desde la app"
}
```

## Nota de compatibilidad
- Se guardó el webhook antiguo con SQL como: `rider/webhooks/allsender_sql_legacy.php`
