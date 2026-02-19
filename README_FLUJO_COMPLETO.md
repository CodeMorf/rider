# Rider - Flujo completo (rutas + sucursal + última ubicación)

## Fuente de verdad: rutas
- Nuevo: `routes` + `route_items`
- Legacy (si existe en otra base): `route_shipments`

Este módulo prioriza `routes.type` cuando existe para decidir si una tarea es **pickup** o **delivery**.
Si la ruta es `pickup/linehaul/return`, la tarea se mantiene como pickup aunque exista `picked_at`.

## Última ubicación y sucursal del driver
El endpoint `/rider/panel/ajax/me.php` ahora retorna:

- `branch`: sucursal del driver (prioriza `drivers.primary_branch_id`, fallback a `driver_branches`)
- `last_location`: última ubicación (prioriza `drivers.last_*`, fallback a `driver_locations`)

La UI muestra en el header:
- `Sucursal: {branch.name}`
- `Última ubicación: {timeAgo}`

## Compatibilidad
- No requiere cambios SQL.
- Si `routes` no existe, vuelve al comportamiento anterior por heurística.
- Si `current_route_id` no existe, ignora la lógica de rutas.

## Opcional: vista para panel admin/hub (solo si quieres)
Archivo: `_sql/v_driver_status.sql`
