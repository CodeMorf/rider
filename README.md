# Rider App (/rider)

## Rutas
- /rider/auth/login/
- /rider/panel/
- /rider/webhooks/allsender.php

## Login (sin registro)
- Usa **drivers.user_id → users.password_hash**
- Requiere:
  - users.status = 'active'
  - drivers.status = 'active'

Puedes entrar con:
- Email (users.email)
- Teléfono (users.phone o drivers.phone)
- Código (drivers.code, ej: DRV-0001)

## Requisitos
- PHP 8.x
- MySQL 8.0
- /config/db.php disponible en el docroot (usa tu db() global)
- HTTPS para webhooks

## Instalación rápida
1) Sube la carpeta `rider/` al docroot.
2) (Opcional) Importa `rider/sql/install.sql` solo si vas a usar tareas demo.
3) Edita `rider/config.php`:
   - ALLSENDER_API_KEY
   - ALLSENDER_INSTANCE
   - ALLSENDER_WEBHOOK_SECRET
   - DEMO_TASKS (false por defecto)
4) En AllSender (Developers):
   - Webhook URL: https://TU-DOMINIO/rider/webhooks/allsender.php
   - Copia el whsec_... a ALLSENDER_WEBHOOK_SECRET
5) Abre: /rider/auth/login/

## Datos operativos
- Si existe `driver_jobs`, el panel lista trabajos por driver y marca entregas.
- Si existe `shipments`, intenta traer tracking_number / nombre / teléfono / dirección / COD.
- Wallet:
  - Lee `driver_wallets` y `driver_cash_log` (movimientos de hoy).
- Chat:
  - Guarda chats/mensajes en tablas allsender_*
  - Envío de mensajes usa /api/v1/send server-to-server (no expone key en frontend)

## GPS (lat/lng)
- AJAX: /rider/panel/ajax/location_ping.php
- Patch SQL: rider/sql/patch_latlng_mysql8.sql
