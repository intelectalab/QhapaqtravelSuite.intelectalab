# Rutas propias de la API (fuera del contrato)

Registro cerrado el 15 de diciembre de 2026 (incidencia 10 de la Actualización 2.0). Las 552 rutas que el código exponía fuera de `docs/kit/api/openapi.yaml` se sumaron al contrato: cada especificación tiene al final de su §6 la sección «6.R Rutas propias incorporadas al contrato», con el permiso que exige el middleware de la ruta y la descripción que tenía este registro. El historial de este archivo queda en git.

Desde ahora una ruta nueva se documenta directamente en la §6 de su especificación y se regenera el contrato con `docs/kit/api/build_openapi.py`. La CI compara el contrato con `--strict-extra`: falla si el código expone una ruta que el contrato no tiene.

## Pendientes de llevar a la especificación

Rutas nuevas de la fase 4 que, al cerrar el registro, todavía no tenían fila en la §6. Las documenta el grupo que las creó (sus secciones siguen abajo); al hacerlo, se borran de esta tabla.

Ninguna: todas las rutas de la fase 4 ya tienen fila en la §6 de su especificación.

### Fase 4, grupo O: viáticos, marca blanca B2B, especialidades, rooming en Excel y cruces de horario (24 rutas nuevas)

Agregado el 15 de diciembre de 2026. Incidencias 21 a 25 de la Actualización 2.0. Tablas `ops_guide_specialties`, `ops_cash_advances`, `ops_cash_advance_expenses` y `ops_rooming_sends`; columnas `ops_guides.specialties`, `catalog_services.guide_specialties`, `quote_items.service_time`, `arrival_time`/`departure_time` en `quote_quotes` y `booking_reservations`, `schedule_ack` en `quote_versions` y `booking_reservations`, marca en `channel_b2b_agencies`. Ajustes de operaciones `schedule_warnings`, `schedule_default_min`, `cash_advance_cap_pct`, `cash_advance_in_profit` y `b2b_white_label`. Todas documentadas en la §6 de las specs 03, 04, 05, 06 y 08.

| Ruta | Tipo | Qué hace |
|---|---|---|
| `GET /ops/guide-specialties` | Lectura de pantalla | Especialidades de la agencia con cuántos guías y servicios las usan. `operations.view`. |
| `POST /ops/guide-specialties` | Crear | Alta con nombre único. `operations.assign`, auditado. |
| `PATCH /ops/guide-specialties/{id}` | Editar, borrar o cambiar estado | Edita nombre y descripción. `operations.assign`, auditado. |
| `DELETE /ops/guide-specialties/{id}` | Editar, borrar o cambiar estado | Archiva y la quita de guías y servicios. `operations.assign`, auditado. |
| `GET /ops/cash-advances` | Lectura de pantalla | Operaciones › Viáticos de guías: filas, métricas, pendiente por guía y `can`. `operations.view` o `finance.treasury`. |
| `GET /ops/cash-advances/options` | Lectura de pantalla | Opciones del formulario de entrega y de gastos. |
| `GET /ops/cash-advances/{id}` | Lectura de pantalla | Detalle con gastos y movimientos de caja. |
| `POST /ops/cash-advances` | Crear | Entrega de efectivo al guía (`guide_advance`); avisos → 422 `OPS-BR-100`. `finance.treasury`, auditado. |
| `PATCH /ops/cash-advances/{id}` | Editar, borrar o cambiar estado | Propósito, nota, costo previsto y fecha. `operations.assign` o `finance.treasury`. |
| `POST /ops/cash-advances/{id}/expenses` | Crear | Gasto con comprobante opcional (evidencia de la orden). |
| `DELETE /ops/cash-advance-expenses/{expense}` | Editar, borrar o cambiar estado | Retira un gasto con motivo. |
| `POST /ops/cash-advances/{id}/settle` | Acción propia | Cierra la rendición con vuelto o reembolso en Tesorería. `finance.treasury`. |
| `POST /ops/cash-advances/{id}/void` | Editar, borrar o cambiar estado | Anula un viático sin gastos y su egreso. `finance.treasury`. |
| `GET /ops/rooming-lists/{id}/export` | Descarga | Excel de la rooming list para el hotel, nombres en tres campos. Auditado. |
| `GET /ops/rooming-export` | Descarga | Excel de las listas con ingreso en una fecha. |
| `GET /supplier/rooming-lists/{id}/export` | Descarga | El hotel descarga su rooming list en Excel desde la extranet. |
| `GET /reservations/{code}/schedule` | Lectura de pantalla | Avisos de horario de la reserva y horas de vuelo. |
| `PUT /reservations/{code}/flight-times` | Editar, borrar o cambiar estado | Horas de llegada y regreso del vuelo. Auditado. |
| `POST /reservations/{code}/schedule/ack` | Acción propia | Marca avisos de horario como revisados. Auditado. |
| `POST /quotes/{code}/schedule/ack` | Acción propia | Igual para la versión vigente de la cotización. |
| `GET /b2b/brand` | Lectura de pantalla | Marca blanca de la agencia aliada. |
| `POST /b2b/brand` | Editar, borrar o cambiar estado | Guarda nombre, color, contactos y logo. Auditado. |
| `GET /b2b/white-label/vouchers/{code}/pdf` | Descarga | Voucher con la marca de la agencia aliada; ajuste apagado → 403 `B2B-BR-40`. |
| `GET /b2b/white-label/reservations/{code}/itinerary.pdf` | Descarga | Itinerario con la marca de la agencia aliada. |

### Fase 4, grupo IA: cotización armada por el asistente y asistente de ayuda (3 rutas nuevas)

| Ruta | Tipo | Qué hace |
|---|---|---|
| `POST /ai/requests/{id}/quote/preview` | Acción propia | Con `client_code`, `travel_from` (hoy o después), `pax` (1 a 99), `currency` (`PEN`, `USD`) y opcionales `title` y `opportunity_code`, devuelve `lines` (servicios del borrador con tarifa: cada día del itinerario cae en `travel_from` + día − 1; un servicio repetido en días seguidos cuenta una vez), `skipped` (sin tarifa para esa fecha, con el motivo) y `pricing` (la misma salida de `POST /quotes/pricing/preview`). No escribe. `ai.assistant.use` y `quotes.create`. Documentada también en la spec 19 §6. |
| `POST /ai/requests/{id}/quote` | Crear | Crea la cotización en `borrador` con `QuoteBuilder::create` (mismos montos que el armado manual), las notas del borrador y los servicios sin tarifa anotados. El pedido pasa a `applied` y su salida guarda `quote_code`. Solo itinerario o borrador de cotización `completed` y sin cotización de origen (si no, 409 `SC-03`); sin ningún servicio con tarifa, 422 `AI-QTE-01` con `details.skipped`. Audita `crear_cotizacion` en «Pedido IA». 201. |
| `POST /help/assistant` | Acción propia | Pregunta al asistente de ayuda: `question` (3 a 500) y `path` opcional. Responde `answered`, `answer`, `sources` (resúmenes de los artículos citados), `message`, `support_path` y `remaining_today`. Recupera con `HelpLibrary::search` y `find` (mismo filtro por rol, pantalla y plan que el centro de ayuda). Regla `R-AI-HELP` apagada → 403 `RULE_NOT_IN_PLAN` con `required_permissions: [admin.settings.manage]`; tope diario por persona → 429 `AI_HELP_DAILY_LIMIT`; cupo mensual de tipo `ayuda` agotado → 429 `AI_CREDITS_EXHAUSTED`; fallo del proveedor → 502 `AI_HELP_FAILED`. 30/min. Cualquier usuario del back-office. |

Cambios en rutas existentes: `GET /help/screen` suma `assistant` (`enabled` y, si está encendido, `daily_limit`, `remaining_today` y `balance`, este vacío cuando el plan no limita). `GET /ai/requests/{id}` y la lista de `GET /ai/usage` suman `quote_code` y `can_build_quote`. El editor de límites del plan en la consola acepta la métrica `ai_help_month`.

### Fase 4, grupo C: edición en línea del lead, vistas guardadas, intención y automatizaciones configurables (8 rutas nuevas)

Agregado el 15 de diciembre de 2026. Incidencias 28, 29, 36 y 37 de la Actualización 2.0. Tablas `crm_saved_views` y `crm_saved_view_defaults`; columna en uso `mkt_automations.delay_minutes` con CHECK `ck_mkt_automations_purpose_by_key`; sección `mkt_automations` en `sys_settings`; ajuste `intent_weights` en la sección `crm_leads`.

| Ruta | Tipo | Qué hace |
|---|---|---|
| `PATCH /crm/leads/{code}/inline` | Editar, borrar o cambiar estado | Un campo por vez: `field` (`owner_id`, `status`, `travel_date`, `pax`) y `value`, con `If-Match` o `lock_version` (sin versión → 428 `LOCK_REQUIRED`). Usa el mismo flujo que asignar, cambiar estado y editar, con sus reglas y auditoría. Si el lead cambió → 409 `LEAD_FIELD_CHANGED` con `details.current` (`value`, `label`), `changed_by` y `lock_version`. Devuelve la ficha y `meta.moved_activities`. Ventas fuera de su cartera → 403 `SCOPE_OWNERSHIP`. `crm.leads.view` y `crm.leads.manage`. |
| `GET /crm/saved-views` | Lectura de pantalla | `list` (`leads`, `opportunities`, `activities`): vistas de fábrica (`fabrica:<clave>`), del equipo y propias, `default` de quien consulta y `can.share`. `crm.leads.view`. |
| `POST /crm/saved-views` | Crear | `list`, `name` (2 a 60), `scope` (`private`, `team`), `query`, `hidden_columns`, `make_default`. Nombre repetido o de fábrica → 409 `CRM-VIEW-NAME`; más de 30 propias → 422 `CRM-VIEW-LIMIT`; compartir sin `crm.records.reassign` → 403 `CRM-VIEW-SHARE`. Audita «Vista guardada» `crear`. 201. |
| `PATCH /crm/saved-views/{id}` | Editar, borrar o cambiar estado | Cambia nombre, alcance, filtros o columnas con `lock_version` (409 `VERSION_CONFLICT`). Pasar de equipo a privada quita la vista como predeterminada del resto. Audita `editar`. |
| `DELETE /crm/saved-views/{id}` | Editar, borrar o cambiar estado | Elimina la vista y su uso como predeterminada. Privada de otra persona → 404. Audita `eliminar`. 204. |
| `PUT /crm/saved-views/default` | Editar, borrar o cambiar estado | `list` y `key` (vacío vuelve a la lista completa); vista que no ve → 422 `CRM-VIEW`. Audita `predeterminar`. |
| `GET /marketing/automation-settings` | Lectura de pantalla | Ventana horaria: `quiet_hours` (sí), `send_from` (08:00), `send_until` (21:00), valores de fábrica, `window` (`open_now`, `next_opening`), zona horaria, `lock_version` y `can.manage`. `marketing.campaigns.manage`. |
| `PUT /marketing/automation-settings` | Editar, borrar o cambiar estado | Guarda la ventana. Inicio igual al fin → 422 `MKT-AUT-WINDOW`; sin cambios → 422 `CFG-BR-01`; versión vieja → 409 `VERSION_CONFLICT`. Audita «Configuración» `mkt_automations.<ajuste>`. |

Cambios en rutas existentes:
- `GET /crm/leads` y `GET /crm/leads/{code}` suman `quality` (completitud, 0 a 70, el cálculo del antiguo puntaje inicial) e `intent` (`score`, `level` alta/media/baja y `signals`). `score` mantiene su sentido (BANT o puntaje inicial). La intención se calcula al leer, con los pesos de `GET /crm/lead-settings` `intent_weights` (fábrica: viaje 30, grupo 20, ya es cliente 20, ticket del destino 15, fuente 15; 0 a 50 cada uno), que `PUT /crm/lead-settings` acepta.
- `GET /crm/opportunities` suma `owner_id` en cada fila.
- `PUT /marketing/automations/{code}` acepta `wait` (entero en la unidad del tipo; fuera de los límites → 422 `VALIDATION_ERROR`) y `delay` pasa a opcional. Cada automatización devuelve `wait` y su propósito sale del tipo (pre-viaje y encuesta son de servicio y siguen respetando las bajas, MKT-BR-16). `GET /marketing/automations` suma `window`. `POST /marketing/automations/{code}/run` fuera de la ventana → 409 `MKT-AUT-WINDOW`, y el trabajo programado `RunAutomations` no envía fuera de ella.
