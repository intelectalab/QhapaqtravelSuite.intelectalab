# Rutas propias de la API (fuera del contrato)

Registro del 6 de noviembre de 2026. Son las rutas que el código expone y que no figuran en `docs/kit/api/openapi.yaml`, según `compare_contract.py` sobre el OpenAPI que genera Scramble. Cada una queda en uno de cuatro grupos, con su decisión.

| Grupo | Rutas | Decisión |
| --- | --- | --- |
| Alinear con el contrato | 0 | Ninguna. Las 109 que tenían equivalente en el contrato se movieron a su ruta el 6 de noviembre (sitio público, portales y back-office). |
| Lectura de pantalla | 74 | Se quedan. Evitan varias llamadas por pantalla; se propone sumarlas al contrato como lecturas de interfaz. |
| Editar, borrar o cambiar estado | 76 | Se quedan. Se propone sumarlas al contrato. |
| Acción propia | 27 | Se quedan mientras negocio no las retire; se propone sumarlas al contrato. |
| **Total** | **177** | |

Cómo regenerarlo: exportar el OpenAPI (`php artisan scramble:export --path=storage/openapi.generated.json`) y correr `python3 docs/kit/api/compare_contract.py backend/storage/openapi.generated.json --phase 3`; las rutas nuevas fuera del contrato deben agregarse a este registro. Cuando el registro esté vacío de rutas «Alinear», la CI puede correr con `--strict-extra`.

## Por módulo

### Seguridad y sesión · spec 00 (1)

| Ruta | Grupo | Equivalente en el contrato o motivo |
| --- | --- | --- |
| `GET /auth/invitations/{}` | Lectura de pantalla | Lectura agregada para pintar una pantalla en una sola llamada (inicio de portal, opciones de formulario, sesión, contadores, resúmenes). |

### CRM · spec 01 (16)

| Ruta | Grupo | Equivalente en el contrato o motivo |
| --- | --- | --- |
| `GET /crm/advisors` | Lectura de pantalla | Lectura agregada para pintar una pantalla en una sola llamada (inicio de portal, opciones de formulario, sesión, contadores, resúmenes). |
| `GET /crm/after-sales` | Lectura de pantalla | Lectura agregada para pintar una pantalla en una sola llamada (inicio de portal, opciones de formulario, sesión, contadores, resúmenes). |
| `GET /crm/catalogs` | Lectura de pantalla | Lectura agregada para pintar una pantalla en una sola llamada (inicio de portal, opciones de formulario, sesión, contadores, resúmenes). |
| `GET /crm/clients/form-options` | Lectura de pantalla | Lectura agregada para pintar una pantalla en una sola llamada (inicio de portal, opciones de formulario, sesión, contadores, resúmenes). |
| `GET /crm/opportunities/form-options` | Lectura de pantalla | Lectura agregada para pintar una pantalla en una sola llamada (inicio de portal, opciones de formulario, sesión, contadores, resúmenes). |
| `DELETE /crm/activities/{}` | Editar, borrar o cambiar estado | Editar, borrar o cambiar de estado un registro. Lo exige el criterio de CRUD completo de la jefatura y el contrato no siempre lo incluye. |
| `PATCH /crm/activities/{}` | Editar, borrar o cambiar estado | Editar, borrar o cambiar de estado un registro. Lo exige el criterio de CRUD completo de la jefatura y el contrato no siempre lo incluye. |
| `PATCH /crm/cases/{}` | Editar, borrar o cambiar estado | Editar, borrar o cambiar de estado un registro. Lo exige el criterio de CRUD completo de la jefatura y el contrato no siempre lo incluye. |
| `PATCH /crm/claim-book/{}` | Editar, borrar o cambiar estado | Editar, borrar o cambiar de estado un registro. Lo exige el criterio de CRUD completo de la jefatura y el contrato no siempre lo incluye. |
| `POST /crm/clients/{}/archive` | Editar, borrar o cambiar estado | Editar, borrar o cambiar de estado un registro. Lo exige el criterio de CRUD completo de la jefatura y el contrato no siempre lo incluye. |
| `PATCH /crm/surveys/{}` | Editar, borrar o cambiar estado | Editar, borrar o cambiar de estado un registro. Lo exige el criterio de CRUD completo de la jefatura y el contrato no siempre lo incluye. |
| `PATCH /crm/clients/{}/contacts/{}` | Editar, borrar o cambiar estado | Editar un contacto del cliente. El contrato tiene alta (`POST contacts`) y «hacer principal», pero no edición; lo exige el criterio de CRUD completo. |
| `DELETE /crm/clients/{}/contacts/{}` | Editar, borrar o cambiar estado | Quitar un contacto del cliente; si era el principal, el siguiente pasa a serlo. Lo exige el criterio de CRUD completo. |
| `POST /crm/clients/{}/portal-access` | Acción propia | Invitar al cliente a su portal: crea o reutiliza el usuario con rol `customer`, lo vincula por `iam_users.client_id` (spec 08 §3.15, PCL-BR-01) y le envía la invitación de `auth/invitations`. El contrato solo tiene la invitación del personal (`POST /iam/users`, `admin.users.manage`); esta va bajo el cliente con `crm.clients.manage` y respeta la cartera del asesor. Exige Idempotency-Key. |
| `POST /crm/clients/{}/portal-access/resend` | Acción propia | Reenviar la invitación al portal mientras el cliente no la acepta; equivale a `POST /iam/users/{id}/resend-invitation` con el permiso de clientes. |
| `POST /crm/clients/{}/portal-access/revoke` | Acción propia | Revocar el acceso al portal: desactiva el usuario sin borrarlo, cierra sus sesiones y vence la invitación pendiente. El estado se lee en `GET /crm/clients/{code}` (`portal_access`). |
| `POST /crm/clients/{}/anonymize` | Acción propia | Supresión de datos personales (derecho de cancelación ARCO, Ley 29733). Anonimiza al cliente, sus contactos, pasajeros, leads, suscripciones y usuario del portal. También revoca sus consentimientos, conserva reservas y comprobantes y resuelve su solicitud ARCO si se indica. GUIA-TECNICA §14 pide «supresión (`deleted_at` + anonimización)», pero el contrato no tiene la ruta. Requiere `crm.clients.manage` y no la ejecuta Ventas (ARCO-03). La clave Idempotency-Key se respeta si llega. |

### Catálogo · spec 02 (25)

| Ruta | Grupo | Equivalente en el contrato o motivo |
| --- | --- | --- |
| `PATCH /catalog/products/{}/promotions/{}` | Editar, borrar o cambiar estado | Editar una promoción (nombre, tipo, valor, canal, código, mínimo de pasajeros, vigencia). El contrato solo permite crear, pausar, activar y borrar; lo exige el criterio de CRUD completo. |
| `GET /catalog/availability` | Lectura de pantalla | Vista de disponibilidad de todos los productos en una pantalla; el contrato la da producto por producto. |
| `GET /catalog/products/{}/editor` | Lectura de pantalla | Estado completo del asistente de edición (ficha, componentes, itinerario, tarifas, temporadas, disponibilidad, contenido, políticas, canales, resumen y checklist) en una sola llamada. |
| `POST /catalog/products/preview` | Acción propia | Validación por paso del asistente PROC-014 («validación por paso», spec 02 §2): valida el payload de `POST /catalog/products` hasta el paso indicado, lo ejecuta dentro de una transacción que se revierte y devuelve el resumen y el checklist §42. No guarda nada. |
| `PATCH /catalog/products/{}/minimum-passengers` | Editar, borrar o cambiar estado | Atajo desde la tarjeta «Costo por persona según el grupo»: cambia solo el mínimo de pasajeros (1 al máximo del producto) sin reenviar la ficha completa. Exige `lock_version` y audita el valor anterior y el nuevo. |
| `GET /catalog/products/{}/overview` | Lectura de pantalla | Datos de las secciones de la ficha del producto (salidas, proveedores, relacionados, B2B, promociones, rentabilidad, personalización, versiones, historial y uso en ventas) en una sola llamada. Oculta costos, B2B e historial según el rol. |
| `PUT /catalog/products/{}/components` | Editar, borrar o cambiar estado | Atajo de la pantalla: el asistente guarda todos los componentes en un envío. Las rutas del contrato `POST /catalog/products/{id}/components` y `PATCH/DELETE …/components/{componentId}` ya existen y usan la misma lógica (`ProductSections`). Conserva los ids y audita cada cambio. |
| `PUT /catalog/products/{}/itinerary` | Editar, borrar o cambiar estado | Atajo de la pantalla para guardar días y actividades en un envío. Las rutas del contrato de días y actividades (`POST/PATCH/DELETE …/itineraries/{itId}/days[/{dayId}[/items[/{itemId}]]]`) ya existen; `{itId}` acepta el id del itinerario principal o `principal`. |
| `PUT /catalog/products/{}/seasons` | Editar, borrar o cambiar estado | Atajo de la pantalla para las temporadas asociadas (conserva las que usan sus tarifas). Las rutas del contrato `POST /catalog/products/{id}/seasons` y `DELETE …/seasons/{seasonId}` ya existen; quitar una temporada usada por una tarifa responde 422 `CAT-BR-13`. |
| `PUT /catalog/products/{}/channels` | Editar, borrar o cambiar estado | Atajo de la pantalla para elegir los canales del producto (`is_published`; los canales públicos exigen además producto ACTIVE). La ruta del contrato `PUT /catalog/products/{id}/channels/{channel}` `{published}` ya existe: publica solo con el producto activo (422 `PRD-BR-002`) y nunca despublica ERP. |
| `GET /catalog/products/form-options` | Lectura de pantalla | Lectura agregada para pintar una pantalla en una sola llamada (inicio de portal, opciones de formulario, sesión, contadores, resúmenes). |
| `GET /catalog/products/{}/translations` | Lectura de pantalla | Lectura agregada para pintar una pantalla en una sola llamada (inicio de portal, opciones de formulario, sesión, contadores, resúmenes). |
| `PATCH /catalog/departures/{}` | Editar, borrar o cambiar estado | Editar, borrar o cambiar de estado un registro. Lo exige el criterio de CRUD completo de la jefatura y el contrato no siempre lo incluye. |
| `POST /catalog/departures/{}/cancel` | Editar, borrar o cambiar estado | Editar, borrar o cambiar de estado un registro. Lo exige el criterio de CRUD completo de la jefatura y el contrato no siempre lo incluye. |
| `POST /catalog/departures/{}/close` | Editar, borrar o cambiar estado | Editar, borrar o cambiar de estado un registro. Lo exige el criterio de CRUD completo de la jefatura y el contrato no siempre lo incluye. |
| `DELETE /catalog/products/{}/translations/{}` | Editar, borrar o cambiar estado | Editar, borrar o cambiar de estado un registro. Lo exige el criterio de CRUD completo de la jefatura y el contrato no siempre lo incluye. |
| `PUT /catalog/products/{}/translations/{}` | Editar, borrar o cambiar estado | Editar, borrar o cambiar de estado un registro. Lo exige el criterio de CRUD completo de la jefatura y el contrato no siempre lo incluye. |
| `POST /catalog/seasons/{}/activate` | Editar, borrar o cambiar estado | Editar, borrar o cambiar de estado un registro. Lo exige el criterio de CRUD completo de la jefatura y el contrato no siempre lo incluye. |
| `POST /catalog/seasons/{}/deactivate` | Editar, borrar o cambiar estado | Editar, borrar o cambiar de estado un registro. Lo exige el criterio de CRUD completo de la jefatura y el contrato no siempre lo incluye. |
| `PATCH /catalog/product-types/{}` | Editar, borrar o cambiar estado | Renombrar un tipo y cambiar si requiere itinerario o componentes. El contrato solo permite crear y borrar; lo exige el criterio de CRUD completo. |
| `PATCH /catalog/categories/{}` | Editar, borrar o cambiar estado | Renombrar una categoría. Lo exige el criterio de CRUD completo. |
| `PATCH /catalog/categories/{}/subcategories/{}` | Editar, borrar o cambiar estado | Renombrar una subcategoría. Lo exige el criterio de CRUD completo. |
| `DELETE /catalog/products/{}/pax-rules` | Editar, borrar o cambiar estado | Vuelve a las reglas de pasajeros de la agencia (spec 16 §6.2). |
| `DELETE /catalog/products/{}/payment-policy` | Editar, borrar o cambiar estado | Vuelve a la política de pago de la agencia. |
| `POST /catalog/products/{}/accommodation/legs/reorder` | Editar, borrar o cambiar estado | Reordena los tramos de alojamiento `{ids[]}` (spec 16 §6.2). |
| `DELETE /catalog/products/{}/rates/{}` | Editar, borrar o cambiar estado | Quita una tarifa sin uso; 409 `CAT-RATE-IN-USE` si ya se cotizó o vendió. |

### Cotizaciones · spec 03 (3)

| Ruta | Grupo | Equivalente en el contrato o motivo |
| --- | --- | --- |
| `GET /quotes/{}/versions/{}/pdf` | Lectura de pantalla | Descarga de la propuesta de una versión. El contrato solo tiene `POST` (encola con 202 en la cola `documents`); esta lectura devuelve el PDF ya generado, o lo genera en el momento, como JSON con URL firmada o como `application/pdf` si se pide con `Accept: application/pdf`. |
| `GET /quotes/form-options` | Lectura de pantalla | Lectura agregada para pintar una pantalla en una sola llamada (inicio de portal, opciones de formulario, sesión, contadores, resúmenes). |
| `DELETE /quotes/{}` | Editar, borrar o cambiar estado | Editar, borrar o cambiar de estado un registro. Lo exige el criterio de CRUD completo de la jefatura y el contrato no siempre lo incluye. |

### Reservas · spec 04 (4)

| Ruta | Grupo | Equivalente en el contrato o motivo |
| --- | --- | --- |
| `GET /reservations/form-options` | Lectura de pantalla | Lectura agregada para pintar una pantalla en una sola llamada (inicio de portal, opciones de formulario, sesión, contadores, resúmenes). |
| `GET /reservations/{}/changes/options` | Lectura de pantalla | Lectura agregada para pintar una pantalla en una sola llamada (inicio de portal, opciones de formulario, sesión, contadores, resúmenes). |
| `PATCH /reservations/{}` | Editar, borrar o cambiar estado | Editar, borrar o cambiar de estado un registro. Lo exige el criterio de CRUD completo de la jefatura y el contrato no siempre lo incluye. |
| `GET /reservations/{}/confirm-preview` | Lectura de pantalla | Vista previa de disponibilidad por servicio antes de confirmar, con salidas alternativas y «Reprogramar» si hay bloqueo (04 §4.1). Pide `reservations.modify`. |
| `GET /reservations/{}/operation-order/preview` | Lectura de pantalla | Vista previa de la orden operativa antes de generarla: tareas por defecto y una asignación por cada tour o traslado, sin escribir nada. Pide `operations.view`, como la generación. |

### Operaciones y móvil · spec 05 (18)

| Ruta | Grupo | Equivalente en el contrato o motivo |
| --- | --- | --- |
| `GET /mobile/operator` | Lectura de pantalla | Vista previa de la app del operador desde el back-office, para elegir a quién ver; las rutas del contrato son las de la app con la sesión del propio operador. |
| `GET /mobile/passenger` | Lectura de pantalla | Vista previa de la app del pasajero desde el back-office; la ruta del contrato es la de la app con la sesión del propio pasajero. |
| `PATCH /ops/incidents/{}` | Editar, borrar o cambiar estado | Editar, borrar o cambiar de estado un registro. Lo exige el criterio de CRUD completo de la jefatura y el contrato no siempre lo incluye. |
| `PATCH /ops/orders/{}` | Editar, borrar o cambiar estado | Editar, borrar o cambiar de estado un registro. Lo exige el criterio de CRUD completo de la jefatura y el contrato no siempre lo incluye. |
| `DELETE /ops/resources/{}/{}` | Editar, borrar o cambiar estado | Editar, borrar o cambiar de estado un registro. Lo exige el criterio de CRUD completo de la jefatura y el contrato no siempre lo incluye. |
| `PATCH /ops/resources/{}/{}` | Editar, borrar o cambiar estado | Editar, borrar o cambiar de estado un registro. Lo exige el criterio de CRUD completo de la jefatura y el contrato no siempre lo incluye. |
| `DELETE /ops/rooming-lists/{}` | Editar, borrar o cambiar estado | Editar, borrar o cambiar de estado un registro. Lo exige el criterio de CRUD completo de la jefatura y el contrato no siempre lo incluye. |
| `DELETE /ops/rooming-lists/{}/rooms/{}` | Editar, borrar o cambiar estado | Editar, borrar o cambiar de estado un registro. Lo exige el criterio de CRUD completo de la jefatura y el contrato no siempre lo incluye. |
| `PUT /ops/rooming-lists/{}/rooms/{}` | Editar, borrar o cambiar estado | Editar, borrar o cambiar de estado un registro. Lo exige el criterio de CRUD completo de la jefatura y el contrato no siempre lo incluye. |
| `POST /ops/resources/{}` | Acción propia | Alta de guía, conductor o vehículo desde Operaciones; el contrato solo lista recursos y cambia su estado. |
| `GET /ops/orders/{}/evidences` | Lectura de pantalla | Lista las evidencias vigentes de la orden (servicio, incidencia, autor y fecha). El contrato solo las trae dentro de la orden 360 (`include=evidences`), que también las devuelve en `evidence_files`. |
| `GET /ops/evidences/{}/file` | Lectura de pantalla | Entrega el archivo de una evidencia (`operations.view`) sin exponer el bucket privado. Una URL temporal de S3 apunta al host interno del almacenamiento (`storage:9000` en Docker) y el navegador no la alcanza; la web la sirve a través de su propia ruta con la sesión del usuario. |
| `POST /ops/orders/{}/evidences/upload` | Acción propia | Carga directa multipart de una evidencia de la orden (`operations.assign`, imagen o PDF, hasta 10 MB). El flujo del contrato (`/ops/evidences/presign`, PUT al bucket y `/ops/orders/{}/evidences`) es para la app del operador; desde el panel el archivo pasa por una server action de Next, y el PUT a una URL prefirmada exigiría que el navegador vea el almacenamiento. Misma validación, deduplicación por SHA-256 (OPS-BR-71) y auditoría que la ruta del contrato. |
| `POST /ops/incidents/{}/evidences/upload` | Acción propia | Igual que la anterior para una incidencia (`operations.incidents`); deja la entrada «evidencia» en la bitácora de la incidencia. |
| `PUT /ops/assignments/{}/checkins` | Acción propia | Check-in por pasajero desde la ficha de la orden (origen web). El contrato solo lo prevé por la sincronización de la app móvil. |
| `GET /mobile/passenger/feedback` | Lectura de pantalla | Tipos, servicios e historial de comentarios del pasajero para la pantalla «Comentar» de la app. El contrato solo tiene el alta (`POST /mobile/passenger/feedback`); es la misma lectura que `GET /portal/passenger/feedback`, bajo el canal de la app. |
| `POST /ops/mobile-devices/{}/revoke` | Acción propia | Operaciones desactiva el teléfono de un guía o conductor (`operations.assign`, auditado). El contrato solo tiene el cierre de sesión del propio dispositivo (`DELETE /mobile/devices/{id}`); la app borra sus datos al recibir `403 DEVICE_REVOKED` (spec 05 §3.13, `revoked_at`). |

### Extranet de proveedores · spec 06 (9)

| Ruta | Grupo | Equivalente en el contrato o motivo |
| --- | --- | --- |
| `GET /supplier/calendar` | Lectura de pantalla | Lectura agregada para pintar una pantalla en una sola llamada (inicio de portal, opciones de formulario, sesión, contadores, resúmenes). |
| `GET /supplier/company` | Lectura de pantalla | Lectura agregada para pintar una pantalla en una sola llamada (inicio de portal, opciones de formulario, sesión, contadores, resúmenes). |
| `GET /supplier/home` | Lectura de pantalla | Lectura agregada para pintar una pantalla en una sola llamada (inicio de portal, opciones de formulario, sesión, contadores, resúmenes). |
| `GET /supplier/session` | Lectura de pantalla | Lectura agregada para pintar una pantalla en una sola llamada (inicio de portal, opciones de formulario, sesión, contadores, resúmenes). |
| `DELETE /supplier/company/contacts/{}` | Editar, borrar o cambiar estado | Editar, borrar o cambiar de estado un registro. Lo exige el criterio de CRUD completo de la jefatura y el contrato no siempre lo incluye. |
| `PATCH /supplier/company/contacts/{}` | Editar, borrar o cambiar estado | Editar, borrar o cambiar de estado un registro. Lo exige el criterio de CRUD completo de la jefatura y el contrato no siempre lo incluye. |
| `PATCH /supplier/rate-requests/{}` | Editar, borrar o cambiar estado | Editar, borrar o cambiar de estado un registro. Lo exige el criterio de CRUD completo de la jefatura y el contrato no siempre lo incluye. |
| `POST /supplier/company/contacts` | Acción propia | Contactos de la empresa en la extranet del proveedor; el contrato no los tiene. |

### Finanzas · spec 07 (18)

| Ruta | Grupo | Equivalente en el contrato o motivo |
| --- | --- | --- |
| `POST /finance/commissions/{}/annul` | Editar, borrar o cambiar estado | Editar, borrar o cambiar de estado un registro. Lo exige el criterio de CRUD completo de la jefatura y el contrato no siempre lo incluye. |
| `PATCH /finance/payables/{}` | Editar, borrar o cambiar estado | Editar, borrar o cambiar de estado un registro. Lo exige el criterio de CRUD completo de la jefatura y el contrato no siempre lo incluye. |
| `POST /finance/payables/{}/cancel` | Editar, borrar o cambiar estado | Editar, borrar o cambiar de estado un registro. Lo exige el criterio de CRUD completo de la jefatura y el contrato no siempre lo incluye. |
| `POST /finance/payments/{}/confirm` | Editar, borrar o cambiar estado | Editar, borrar o cambiar de estado un registro. Lo exige el criterio de CRUD completo de la jefatura y el contrato no siempre lo incluye. |
| `POST /finance/receivables/{}/cancel` | Editar, borrar o cambiar estado | Editar, borrar o cambiar de estado un registro. Lo exige el criterio de CRUD completo de la jefatura y el contrato no siempre lo incluye. |
| `POST /finance/fx-rates` | Acción propia | Registro manual del tipo de cambio del día desde Finanzas; el contrato solo lo lee. |
| `POST /finance/payables` | Acción propia | Registro de un costo adicional del proveedor sobre una reserva (FIN-BR-23). |
| `GET /finance/bank-lines/{}/candidates` | Lectura de pantalla | Pagos u obligaciones disponibles para asignar una excepción de conciliación (FIN-BR-54: asignar requiere candidato), ordenados por diferencia y referencia. |
| `GET /treasury/settings` | Acción propia | Parámetros de tesorería por agencia (spec 12 §3.9): tolerancia del arqueo, máximo por gasto, tope de declaración jurada, % de reposición, comisión de pasarela, meta y mínimo de margen, egresos fijos. |
| `PATCH /treasury/settings` | Acción propia | Guarda los parámetros de tesorería, con `lock_version` y auditoría. |
| `GET /treasury/payment-methods` | Lectura de pantalla | Catálogo de medios de cobro de la agencia (`fin_payment_methods`, spec 07 §3.9) con sus pagos y la cuenta que los recibe. Agregado el 24 nov. |
| `POST /treasury/payment-methods` | Editar, borrar o cambiar estado | Crea un medio de cobro; el código sale del nombre (`PaymentMethods::code`). Pide `admin.settings.manage`, auditado. |
| `PATCH /treasury/payment-methods/{}` | Editar, borrar o cambiar estado | Renombra, cambia si pide número de operación o lo activa y desactiva. El crédito B2B no se desactiva (FIN-PM-02) y queda al menos un medio activo (FIN-PM-03). |
| `DELETE /treasury/payment-methods/{}` | Editar, borrar o cambiar estado | Elimina un medio sin pagos (FIN-PM-04 si tiene). Auditado. |
| `GET /treasury/movements/{}/receipt` | Lectura de pantalla | Archivo del comprobante del gasto de caja chica. |
| `GET /treasury/counts/{}/pdf` | Lectura de pantalla | Acta imprimible del arqueo. |
| `POST /finance/commission-rules` | Editar, borrar o cambiar estado | Alta de una regla de comisión (criterio de CRUD completo). |
| `PATCH /finance/commission-rules/{}` | Editar, borrar o cambiar estado | Editar, cambiar vigencia o desactivar una regla de comisión, sin superposición. |

### Canales y portales · spec 08 (20)

| Ruta | Grupo | Equivalente en el contrato o motivo |
| --- | --- | --- |
| `GET /portal/passenger/reviews` | Lectura de pantalla | «Califica tu viaje» del portal del pasajero (prototipo): productos del viaje que ya se pueden calificar y las reseñas que el pasajero dejó. El contrato solo trae el alta por enlace de invitación (`POST /public/reviews/by-token`). |
| `POST /portal/passenger/reviews` | Acción propia | Alta de la reseña propia verificada desde el portal (spec 18, `source = portal`), con las reglas RVW-01 a RVW-06. |
| `GET /b2b/agency` | Lectura de pantalla | Lectura agregada para pintar una pantalla en una sola llamada (inicio de portal, opciones de formulario, sesión, contadores, resúmenes). |
| `GET /b2b/catalog/{}` | Lectura de pantalla | Lectura agregada para pintar una pantalla en una sola llamada (inicio de portal, opciones de formulario, sesión, contadores, resúmenes). |
| `GET /b2b/home` | Lectura de pantalla | Lectura agregada para pintar una pantalla en una sola llamada (inicio de portal, opciones de formulario, sesión, contadores, resúmenes). |
| `GET /channels/b2b` | Lectura de pantalla | Lectura agregada para pintar una pantalla en una sola llamada (inicio de portal, opciones de formulario, sesión, contadores, resúmenes). |
| `GET /channels/customer-portal` | Lectura de pantalla | Lectura agregada para pintar una pantalla en una sola llamada (inicio de portal, opciones de formulario, sesión, contadores, resúmenes). |
| `GET /channels/ecommerce` | Lectura de pantalla | Lectura agregada para pintar una pantalla en una sola llamada (inicio de portal, opciones de formulario, sesión, contadores, resúmenes). |
| `GET /channels/passenger-portal` | Lectura de pantalla | Lectura agregada para pintar una pantalla en una sola llamada (inicio de portal, opciones de formulario, sesión, contadores, resúmenes). |
| `GET /portal/client/profile` | Lectura de pantalla | Lectura agregada para pintar una pantalla en una sola llamada (inicio de portal, opciones de formulario, sesión, contadores, resúmenes). |
| `GET /portal/client/session` | Lectura de pantalla | Lectura agregada para pintar una pantalla en una sola llamada (inicio de portal, opciones de formulario, sesión, contadores, resúmenes). |
| `DELETE /b2b/reservations/{}/cancel-request` | Editar, borrar o cambiar estado | Editar, borrar o cambiar de estado un registro. Lo exige el criterio de CRUD completo de la jefatura y el contrato no siempre lo incluye. |
| `POST /b2b/reservations/{}/cancel-request` | Editar, borrar o cambiar estado | Editar, borrar o cambiar de estado un registro. Lo exige el criterio de CRUD completo de la jefatura y el contrato no siempre lo incluye. |
| `PUT /b2b/reservations/{}/passengers/{}` | Editar, borrar o cambiar estado | Editar, borrar o cambiar de estado un registro. Lo exige el criterio de CRUD completo de la jefatura y el contrato no siempre lo incluye. |
| `DELETE /channels/b2b/agencies/{}` | Editar, borrar o cambiar estado | Editar, borrar o cambiar de estado un registro. Lo exige el criterio de CRUD completo de la jefatura y el contrato no siempre lo incluye. |
| `PUT /channels/passenger-portal/feedback/{}/reply` | Editar, borrar o cambiar estado | Editar, borrar o cambiar de estado un registro. Lo exige el criterio de CRUD completo de la jefatura y el contrato no siempre lo incluye. |
| `POST /channels/passenger-portal/feedback/{}/status` | Editar, borrar o cambiar estado | Editar, borrar o cambiar de estado un registro. Lo exige el criterio de CRUD completo de la jefatura y el contrato no siempre lo incluye. |
| `PATCH /portal/client/profile` | Editar, borrar o cambiar estado | Editar, borrar o cambiar de estado un registro. Lo exige el criterio de CRUD completo de la jefatura y el contrato no siempre lo incluye. |
| `PUT /portal/client/profile/consents/{}` | Editar, borrar o cambiar estado | Editar, borrar o cambiar de estado un registro. Lo exige el criterio de CRUD completo de la jefatura y el contrato no siempre lo incluye. |
| `POST /portal/client/receivables/{}/payment-reports` | Acción propia | «Informar pago» del cliente (transferencia o depósito ya hecho): crea un pago `pendiente` que valida Finanzas. El contrato reserva `POST /portal/client/receivables/{id}/payments` para el pago en línea (08 §6.5); se separa siguiendo el modelo del portal B2B (`POST /b2b/receivables/{id}/payment-reports`, 08:564). Agregada el 11/11/2026. |

### Administración y reportes · spec 09 (18)

| Ruta | Grupo | Equivalente en el contrato o motivo |
| --- | --- | --- |
| `POST /billing/invoices/{}/send` | Acción propia | «Reenviar por correo» del detalle de la factura de plataforma (prototipo). Envía el resumen de la factura al correo para comprobantes y lo audita como `reenviar`. El contrato no la incluye. |
| `GET /iam/roles/{}` | Lectura de pantalla | Detalle del rol en una sola llamada: experiencia, pantallas que ve (del mapa de acceso), usuarios con el rol y los últimos 30 cambios de permisos de la auditoría. El contrato solo trae la lista de roles y la matriz. Requiere `admin.roles.manage` o `admin.users.manage` (solo lectura, G5-20). |
| `GET /settings/business-hours` | Lectura de pantalla | Horario de atención de la agencia (G7-25): días, resumen ES/EN, si está abierto ahora, próxima apertura y aviso «Carga tu horario de atención» mientras se usa el valor por defecto (lunes a viernes 08:00–19:00). También viene en `GET /settings` como `business_hours`. `admin.settings.manage`. |
| `PUT /settings/business-hours` | Editar, borrar o cambiar estado | Guarda el horario estructurado (por día: abierto, apertura y cierre) en `sys_settings` › `general.business_hours`, con `lock_version` de la sección general y auditoría con el resumen antes y después. Lo usan el sitio, los avisos «Solo en horario de atención», el chat fuera de horario y los plazos en horas hábiles. `admin.settings.manage`. |
| `GET /settings/security` | Lectura de pantalla | Verificación en dos pasos de la agencia (spec 09 §12-4): roles internos con usuarios y si piden código, si la agencia puede editarlos (la consola en «Cada agencia») y la lista de la plataforma. `admin.settings.manage`. |
| `PUT /settings/security` | Editar, borrar o cambiar estado | Guarda en `sys_settings` › `security` los roles que piden código o «No pedir código a nadie» (`mfa_off`), con `lock_version` y auditoría de cada campo. 409 `CFG-MFA-01` si la consola no deja decidir a la agencia. `admin.settings.manage`. |
| `GET /admin/api` | Lectura de pantalla | Agregado de la pantalla API y webhooks: entregas, apps OAuth, límites del plan, consumo, catálogos de permisos y eventos. Las listas del contrato (`/integrations/api-keys` y `/integrations/webhooks`) ya existen. |
| `GET /admin/branding` | Lectura de pantalla | Lectura agregada para pintar una pantalla en una sola llamada (inicio de portal, opciones de formulario, sesión, contadores, resúmenes). |
| `GET /dashboard/home` | Lectura de pantalla | Lectura agregada para pintar una pantalla en una sola llamada (inicio de portal, opciones de formulario, sesión, contadores, resúmenes). |
| `GET /health` | Lectura de pantalla | Lectura agregada para pintar una pantalla en una sola llamada (inicio de portal, opciones de formulario, sesión, contadores, resúmenes). |
| `GET /me/counts` | Lectura de pantalla | Lectura agregada para pintar una pantalla en una sola llamada (inicio de portal, opciones de formulario, sesión, contadores, resúmenes). |
| `POST /reservations/{}/services/cancel` | Acción propia | Cancela parte de los servicios de una reserva (estado «parcial», spec 04 §4 v2.5 y §4.6 por servicio): penalidad por servicio, CxC recalculadas, reembolso si lo pagado supera el nuevo total, cupos, vouchers y asignaciones de esos servicios. El contrato define la transición pero no trae la ruta. |
| `POST /reservations/{}/services/cancel/preview` | Lectura de pantalla | Vista previa de la cancelación parcial con la penalidad por servicio, el nuevo total y el reembolso. |
| `POST /me/data-exports` | Acción propia | Registra en la auditoría cada lista que se exporta a Excel o CSV (formato, filas, filtros y columnas). El archivo se arma en el navegador con las filas filtradas y ordenadas, como en ErpSaas. |
| `GET /reports/kpis` | Lectura de pantalla | Lectura agregada para pintar una pantalla en una sola llamada (inicio de portal, opciones de formulario, sesión, contadores, resúmenes). |
| `GET /reports/process-map` | Lectura de pantalla | Lectura agregada para pintar una pantalla en una sola llamada (inicio de portal, opciones de formulario, sesión, contadores, resúmenes). |
| `PUT /admin/branding` | Editar, borrar o cambiar estado | Editar, borrar o cambiar de estado un registro. Lo exige el criterio de CRUD completo de la jefatura y el contrato no siempre lo incluye. |
| `POST /admin/branding/reset` | Editar, borrar o cambiar estado | Editar, borrar o cambiar de estado un registro. Lo exige el criterio de CRUD completo de la jefatura y el contrato no siempre lo incluye. |
| `DELETE /cms/contents/{}` | Editar, borrar o cambiar estado | Editar, borrar o cambiar de estado un registro. Lo exige el criterio de CRUD completo de la jefatura y el contrato no siempre lo incluye. |
| `GET /admin/booking-rules/simulator` | Lectura de pantalla | Opciones del simulador de reglas (productos, planes, monedas y formas de pago); el contrato solo define `POST /admin/booking-rules/simulate`. |
| `POST /reports/schedules/{}/pause` | Editar, borrar o cambiar estado | Pausa un envío programado propio de reportes (CRUD completo de jobs). |
| `POST /reports/schedules/{}/resume` | Editar, borrar o cambiar estado | Reanuda un envío programado propio de reportes. |
| `POST /notifications/pax-templates/{}/test` | Acción propia | Prueba de una plantilla de mensaje al pasajero. Está en el kit, pero aquí se identifica por código en lugar de id, igual que las rutas de aprobación, mensajes al pasajero y webhooks. |

### Aprobaciones · spec 10 (1)

| Ruta | Grupo | Equivalente en el contrato o motivo |
| --- | --- | --- |
| `PATCH /approvals/{}` | Editar, borrar o cambiar estado | Editar, borrar o cambiar de estado un registro. Lo exige el criterio de CRUD completo de la jefatura y el contrato no siempre lo incluye. |
| `GET /inbox/channel-accounts` | Lectura de pantalla | Cuentas de WhatsApp y correo de la bandeja (ID del número, buzón, plazo, estado y si el secreto del webhook está configurado, sin mostrarlo). Panel «Canales e integración» de la bandeja. |
| `PUT /inbox/channel-accounts/{}` | Editar, borrar o cambiar estado | Crea o edita la cuenta de canal (`collab_channel_accounts`): ID del número o buzón, secreto del webhook cifrado, plazo de primera respuesta y estado (desconectar = `inactivo`). Audita cada campo; el secreto nunca se devuelve. |

### Plataforma SaaS y API · spec 13 (38)

| Ruta | Grupo | Equivalente en el contrato o motivo |
| --- | --- | --- |
| `GET /platform/branding` | Lectura de pantalla | Lectura agregada para pintar una pantalla en una sola llamada (inicio de portal, opciones de formulario, sesión, contadores, resúmenes). |
| `PUT /platform/settings/outgoing-mail` | Editar, borrar o cambiar estado | Correo de salida de la plataforma (SMTP) desde Configuración de la consola. Prueba la conexión antes de guardar, guarda la contraseña cifrada en `platform_settings`, nunca la devuelve y audita cada campo. Todos los correos usan el mailer `platform`, que lee esta cuenta en cada envío. |
| `POST /platform/settings/outgoing-mail/test` | Acción propia | Envía en el momento un correo de prueba con la cuenta guardada y registra el resultado. |
| `PUT /platform/settings/whatsapp-webhook` | Editar, borrar o cambiar estado | Token de verificación de la app de Meta para `GET /integrations/whatsapp/webhook`, desde Configuración de la consola. Se guarda cifrado en `platform_settings`, nunca se devuelve (solo «configurado») y se audita; `clear` lo quita. |
| `GET /platform/audit-events/export` | Acción propia | Descarga en CSV hasta 5000 eventos de la auditoría de plataforma (7, 30, 90 o 365 días, con los mismos filtros del listado) y registra la exportación. |
| `PUT /platform/settings/form-protection` | Editar, borrar o cambiar estado | Protección de formularios (Cloudflare Turnstile, spec 15 §585) desde Configuración de la consola. Prueba la clave secreta con Cloudflare, la guarda cifrada en `platform_settings`, nunca la devuelve y audita cada campo. |
| `PUT /platform/settings/mfa-policy` | Editar, borrar o cambiar estado | Política de verificación en dos pasos de las agencias (SEC-BR-08 y spec 09 §12-4) en `platform_settings` › `mfa_policy`: «No pedir código a nadie», quién decide los roles (consola o cada agencia) y la lista de roles base. Audita cada campo. |
| `GET /platform/demo-requests` | Lectura de pantalla | Lectura agregada para pintar una pantalla en una sola llamada (inicio de portal, opciones de formulario, sesión, contadores, resúmenes). |
| `GET /platform/dunning` | Lectura de pantalla | Lectura agregada para pintar una pantalla en una sola llamada (inicio de portal, opciones de formulario, sesión, contadores, resúmenes). |
| `GET /platform/features` | Lectura de pantalla | Lectura agregada para pintar una pantalla en una sola llamada (inicio de portal, opciones de formulario, sesión, contadores, resúmenes). |
| `GET /platform/home` | Lectura de pantalla | Lectura agregada para pintar una pantalla en una sola llamada (inicio de portal, opciones de formulario, sesión, contadores, resúmenes). |
| `GET /platform/invoices/{}` | Lectura de pantalla | Lectura agregada para pintar una pantalla en una sola llamada (inicio de portal, opciones de formulario, sesión, contadores, resúmenes). |
| `GET /platform/me` | Lectura de pantalla | Lectura agregada para pintar una pantalla en una sola llamada (inicio de portal, opciones de formulario, sesión, contadores, resúmenes). |
| `GET /platform/notifications` | Lectura de pantalla | Lectura agregada para pintar una pantalla en una sola llamada (inicio de portal, opciones de formulario, sesión, contadores, resúmenes). |
| `GET /platform/operations` | Lectura de pantalla | Lectura agregada para pintar una pantalla en una sola llamada (inicio de portal, opciones de formulario, sesión, contadores, resúmenes). |
| `GET /platform/search` | Lectura de pantalla | Lectura agregada para pintar una pantalla en una sola llamada (inicio de portal, opciones de formulario, sesión, contadores, resúmenes). |
| `GET /platform/settings` | Lectura de pantalla | Lectura agregada para pintar una pantalla en una sola llamada (inicio de portal, opciones de formulario, sesión, contadores, resúmenes). |
| `GET /platform/tenants/provision-options` | Lectura de pantalla | Lectura agregada para pintar una pantalla en una sola llamada (inicio de portal, opciones de formulario, sesión, contadores, resúmenes). |
| `GET /public/software/demo-requests/options` | Lectura de pantalla | Lectura agregada para pintar una pantalla en una sola llamada (inicio de portal, opciones de formulario, sesión, contadores, resúmenes). |
| `GET /public/software/overview` | Lectura de pantalla | Lectura agregada para pintar una pantalla en una sola llamada (inicio de portal, opciones de formulario, sesión, contadores, resúmenes). |
| `GET /public/software/plans` | Lectura de pantalla | Lectura agregada para pintar una pantalla en una sola llamada (inicio de portal, opciones de formulario, sesión, contadores, resúmenes). |
| `PUT /platform/branding` | Editar, borrar o cambiar estado | Editar, borrar o cambiar de estado un registro. Lo exige el criterio de CRUD completo de la jefatura y el contrato no siempre lo incluye. |
| `POST /platform/branding/reset` | Editar, borrar o cambiar estado | Editar, borrar o cambiar de estado un registro. Lo exige el criterio de CRUD completo de la jefatura y el contrato no siempre lo incluye. |
| `PUT /platform/branding/logo` | Editar, borrar o cambiar estado | Elige el logo del producto (`prototipo` o `kit`, la marca del kit 2.13) desde Personalización de la consola. Se guarda en `platform_settings` (clave `platform_logo`) y se audita. |
| `PUT /platform/branding/product` | Editar, borrar o cambiar estado | Nombre comercial del producto (por defecto RutaMatriz), razón social y nombre del asistente de la landing, desde Personalización de la consola. Se guarda en `platform_settings` (clave `product`), se audita por campo y responde CFG-BR-01 si no hay cambios. Los textos sembrados usan los marcadores `{producto}` y `{asistente}`. |
| `GET /public/software/brand` | Lectura de pantalla | Logo activo, nombre comercial, razón social, iniciales y nombre del asistente para el menú, el inicio de sesión, la landing, los metadatos y el ícono de la pestaña. Sin sesión, porque lo pintan páginas públicas. |
| `POST /channels/b2b/agencies/{}/users` | Acción propia | Invita a una persona de la agencia aliada a su portal (rol `b2b`, `iam_users.agency_id`). La spec 08 no define cómo nacen esos usuarios; replica `POST /catalog/providers/{id}/users` del contrato. |
| `PATCH /platform/demo-requests/{}` | Editar, borrar o cambiar estado | Cambia el estado de una solicitud de demo o prueba (nueva, contactada, convertida o descartada) con una nota interna; tabla propia `platform_demo_requests`. |
| `PATCH /platform/coupons/{}` | Editar, borrar o cambiar estado | Editar, borrar o cambiar de estado un registro. Lo exige el criterio de CRUD completo de la jefatura y el contrato no siempre lo incluye. |
| `POST /platform/coupons/{}/status` | Editar, borrar o cambiar estado | Editar, borrar o cambiar de estado un registro. Lo exige el criterio de CRUD completo de la jefatura y el contrato no siempre lo incluye. |
| `DELETE /platform/feature-overrides/{}` | Editar, borrar o cambiar estado | Editar, borrar o cambiar de estado un registro. Lo exige el criterio de CRUD completo de la jefatura y el contrato no siempre lo incluye. |
| `POST /platform/invoices/{}/dunning/suspend` | Editar, borrar o cambiar estado | Editar, borrar o cambiar de estado un registro. Lo exige el criterio de CRUD completo de la jefatura y el contrato no siempre lo incluye. |
| `POST /platform/jobs/{}/pause` | Editar, borrar o cambiar estado | Editar, borrar o cambiar de estado un registro. Lo exige el criterio de CRUD completo de la jefatura y el contrato no siempre lo incluye. |
| `POST /platform/jobs/{}/run` | Editar, borrar o cambiar estado | Editar, borrar o cambiar de estado un registro. Lo exige el criterio de CRUD completo de la jefatura y el contrato no siempre lo incluye. |
| `PUT /platform/plans/{}` | Editar, borrar o cambiar estado | Editar, borrar o cambiar de estado un registro. Lo exige el criterio de CRUD completo de la jefatura y el contrato no siempre lo incluye. |
| `PATCH /platform/settings/{}` | Editar, borrar o cambiar estado | Editar, borrar o cambiar de estado un registro. Lo exige el criterio de CRUD completo de la jefatura y el contrato no siempre lo incluye. |
| `PATCH /platform/tenants/{}` | Editar, borrar o cambiar estado | Editar, borrar o cambiar de estado un registro. Lo exige el criterio de CRUD completo de la jefatura y el contrato no siempre lo incluye. |
| `POST /platform/auth/logout` | Acción propia | Cierre de sesión de la consola de plataforma. El contrato usa el `/auth/logout` común, que hoy está dentro del grupo de rutas de la agencia; unificarlo exige reordenar ese grupo. |
| `POST /platform/notifications/read-all` | Acción propia | Marcar como leídos los avisos de la campana del Super Admin; el contrato no define la campana de la consola. |
| `POST /public/software/demo-requests` | Acción propia | Solicitud de demo desde la página comercial de la plataforma; usa la tabla propia `platform_demo_requests`. |
| `POST /platform/tenants/{}/change-plan/preview` | Lectura de pantalla | Vista previa del cambio de plan desde la consola (cobro, crédito, bloqueos y reglas que gana o pierde). |
| `DELETE /platform/tenants/{}/scheduled-change` | Editar, borrar o cambiar estado | Anula el cambio de plan programado de una agencia. |
| `POST /platform/invoices/{}/payment-link` | Acción propia | Envía a la agencia el enlace para registrar la tarjeta y pagar la factura. |
| `POST /platform/invoices/{}/send` | Acción propia | Reenvía la factura por correo. |
| `POST /platform/integration-errors/{}/retry` | Acción propia | Reintenta un error de integración de una agencia. |
| `POST /platform/integration-errors/{}/resolve` | Editar, borrar o cambiar estado | Marca como resuelto un error de integración. |
| `GET /platform/audit-events/{}` | Lectura de pantalla | Detalle de un evento de auditoría de la plataforma (antes y después, IP, navegador, eventos relacionados). |
| `POST /platform/plan-rules/reset-demo` | Editar, borrar o cambiar estado | Restablece la matriz plan-regla a los valores del kit. |

### Marketing y metas · spec 14 (2)

| Ruta | Grupo | Equivalente en el contrato o motivo |
| --- | --- | --- |
| `PATCH /crm/sales-targets/{}` | Editar, borrar o cambiar estado | Editar, borrar o cambiar de estado un registro. Lo exige el criterio de CRUD completo de la jefatura y el contrato no siempre lo incluye. |
| `PATCH /marketing/campaigns/{}` | Editar, borrar o cambiar estado | Editar, borrar o cambiar de estado un registro. Lo exige el criterio de CRUD completo de la jefatura y el contrato no siempre lo incluye. |

### Sitio web público · spec 15 (7)

| Ruta | Grupo | Equivalente en el contrato o motivo |
| --- | --- | --- |
| `GET /public/form-options` | Lectura de pantalla | Lectura agregada para pintar una pantalla en una sola llamada (inicio de portal, opciones de formulario, sesión, contadores, resúmenes). |
| `GET /public/captcha` | Lectura de pantalla | Clave pública de Turnstile para dibujar el widget en los formularios públicos. Se lee de la configuración de la plataforma (`null` si está apagada), así cambiarla no exige recompilar la web. |
| `GET /public/home` | Lectura de pantalla | Lectura agregada para pintar una pantalla en una sola llamada (inicio de portal, opciones de formulario, sesión, contadores, resúmenes). |
| `GET /public/me/vouchers/{}.pdf` | Lectura de pantalla | PDF del voucher desde Mi cuenta; el contrato solo lista los vouchers (`GET /public/me/vouchers`). Verifica que el voucher sea de una reserva del cliente. |
| `POST /public/auth/email/resend` | Acción propia | Reenvía el enlace de verificación del correo (SIT-BR-21) desde Mi cuenta; límite de 3 por minuto. |
| `GET /public/widget/config?product=` | Lectura de pantalla | Configuración pública del widget (producto, valores y dominios verificados) para `/widget/[code]`. El contrato no tiene equivalente. |
| `GET /public/reviews/by-token/{}?t=` | Lectura de pantalla | Carga el formulario del enlace de invitación a reseñar y marca la solicitud como abierta. Complementa `POST /public/reviews/by-token`. |

Ampliaciones de rutas del contrato (11 de noviembre, panel de reserva del sitio): `POST /public/price-quote` acepta adicionales, alojamiento, opciones, ítems quitados y `payment_mode`, y responde `quote_token`; `POST /public/carts/current/items` acepta lo mismo más `quote_token` y `source`; `GET /public/reviews` tiene un modo widget (`widget`, `sources`, `min_rating`, `count`, `layout`) que devuelve reseñas de plataformas conectadas con atribución.

### Reseñas · spec 18 (1)

| Ruta | Grupo | Equivalente en el contrato o motivo |
| --- | --- | --- |
| `PUT /channels/external-reviews/{}/reply` | Editar, borrar o cambiar estado | Editar, borrar o cambiar de estado un registro. Lo exige el criterio de CRUD completo de la jefatura y el contrato no siempre lo incluye. |

### Autoayuda · propia (15)

Agregadas el 10 de noviembre de 2026. El contrato no tiene un módulo de ayuda; lo pide la regla del proyecto «toda pantalla tiene su ayuda». Las lecturas filtran por rol, pantalla permitida y plan; las escrituras de la agencia piden `admin.settings.manage` y las de la plataforma `admin.tenant.manage`. Editar, archivar y reactivar exigen `If-Match`.

| Ruta | Grupo | Equivalente en el contrato o motivo |
| --- | --- | --- |
| `GET /help/articles` | Lectura de pantalla | Centro de ayuda: artículos que aplican al usuario, con buscador, módulos y conteos. |
| `GET /help/articles/{}` | Lectura de pantalla | Ficha del artículo con relacionados e historial. |
| `GET /help/screen` | Lectura de pantalla | Artículo de la pantalla actual (por prefijo de ruta) para el botón de ayuda de la barra superior. |
| `POST /help/articles` | Acción propia | La agencia crea un artículo propio. |
| `PUT /help/articles/{}` | Editar, borrar o cambiar estado | Edita el artículo propio o crea la versión de la agencia de uno de KipuControl. |
| `POST /help/articles/{}/archive` | Editar, borrar o cambiar estado | Archiva el artículo solo para la agencia. |
| `POST /help/articles/{}/restore` | Editar, borrar o cambiar estado | Reactiva un artículo archivado. |
| `DELETE /help/articles/{}/adaptation` | Editar, borrar o cambiar estado | Descarta la versión de la agencia y vuelve a la de KipuControl. |
| `GET /platform/help/articles` | Lectura de pantalla | Centro de ayuda de la consola con los artículos de KipuControl y cuántas agencias adaptaron cada uno. |
| `GET /platform/help/articles/{}` | Lectura de pantalla | Ficha del artículo de KipuControl. |
| `GET /platform/help/screen` | Lectura de pantalla | Ayuda de la pantalla actual de la consola. |
| `POST /platform/help/articles` | Acción propia | La plataforma crea un artículo para las agencias o para la consola. |
| `PUT /platform/help/articles/{}` | Editar, borrar o cambiar estado | Edita un artículo de KipuControl. |
| `POST /platform/help/articles/{}/archive` | Editar, borrar o cambiar estado | Archiva un artículo de KipuControl para todas las agencias que no lo adaptaron. |
| `POST /platform/help/articles/{}/restore` | Editar, borrar o cambiar estado | Reactiva un artículo de KipuControl. |

### Diseño del sitio web · propia (9)

Agregadas el 10 de noviembre de 2026. Editor del sitio público de cada agencia (Personalización → Sitio web). El contrato no tiene un recurso para personalizar el sitio; el borrador y lo publicado viven en `site_designs`, con RLS por agencia. Las rutas de administración piden `admin.settings.manage` y la funcionalidad `cms` del plan.

| Ruta | Grupo | Equivalente en el contrato o motivo |
| --- | --- | --- |
| `GET /admin/site-design` | Lectura de pantalla | Borrador, versión publicada, cambios pendientes, imágenes, versiones e historial. |
| `PUT /admin/site-design/draft` | Editar, borrar o cambiar estado | Guarda el borrador (guardado automático con `lock_version`; 409 SITE-BR-01 si otra persona lo cambió). |
| `POST /admin/site-design/publish` | Acción propia | Publica el borrador, guarda la versión y lo audita. |
| `POST /admin/site-design/discard` | Editar, borrar o cambiar estado | Vuelve el borrador a lo publicado. |
| `POST /admin/site-design/versions/{}/restore` | Editar, borrar o cambiar estado | Copia una versión publicada al borrador. |
| `GET /admin/site-design/preview` | Lectura de pantalla | Diseño del borrador ya resuelto (colores y aviso) para la vista previa. |
| `POST /admin/site-design/images` | Acción propia | Sube una imagen para la portada, un banner, el logo o el favicon (antivirus, JPG, PNG o WebP, hasta 4 MB). El favicon debe ser cuadrado y de 48 px o más (422 SITE-BR-07 al guardar el borrador). |
| `DELETE /admin/site-design/images/{}` | Editar, borrar o cambiar estado | Borra una imagen que no está en uso. |
| `GET /public/site/images/{}` | Lectura de pantalla | Sirve la imagen en el sitio público de la agencia. |

### Reseñas externas y libro de reclamaciones · propia (2)

Agregadas el 11 de noviembre de 2026, con las secciones de Reseñas externas y del Libro de reclamaciones.

| Ruta | Grupo | Equivalente en el contrato o motivo |
| --- | --- | --- |
| `PUT /channels/external-reviews/widget` | Editar, borrar o cambiar estado | Guarda la configuración del widget de reseñas para el sitio: plataformas (solo las conectadas), nota mínima, cantidad y diseño. Pide `channels.ecommerce.manage` y queda auditado. |
| `PUT /crm/claim-book/settings` | Editar, borrar o cambiar estado | Guarda el plazo de respuesta, los días de alerta antes del vencimiento y los años de conservación. No tiene GET propio: la configuración y el siguiente correlativo por sede vienen en `GET /crm/claim-book`. Pide `admin.settings.manage` y queda auditado. |

### Portal corporativo · spec 20 (2)

Agregadas el 12 de noviembre de 2026, con las cuentas corporativas y los estados de cuenta.

| Ruta | Grupo | Equivalente en el contrato o motivo |
| --- | --- | --- |
| `GET /crm/corporate-accounts/form-options` | Lectura de pantalla | Empresas del CRM sin cuenta corporativa (según la cartera), roles del portal, períodos de presupuesto y tipos de documento para los formularios. Pide `crm.corporate.manage`. |
| `GET /finance/corporate-statements/{}/pdf` | Lectura de pantalla | PDF del estado de cuenta para Finanzas (el contrato solo lo tiene en el portal). Pide `finance.corporate_statements`. |

### Vitrina, monetización y marca · spec 22 (5)

| Ruta | Grupo | Equivalente en el contrato o motivo |
| --- | --- | --- |
| `PATCH /cms/stories/{}` | Editar, borrar o cambiar estado | Editar título, ciudad, frase, relato, fotos y tour enlazado de una historia de aventura. El contrato solo crea, pide consentimiento, publica y despublica; lo exige el criterio de CRUD completo. Si la historia está publicada y el cliente no autorizó fotos, no admite fotos (VT-12). `cms.seo.manage` o `channels.cms.publish`. |
| `DELETE /cms/stories/{}` | Editar, borrar o cambiar estado | Eliminar una historia que no está publicada (borrador, esperando consentimiento o despublicada). La auditoría conserva el registro. Mismos permisos. |
| `GET /showcase/overview` | Lectura de pantalla | Resumen público para la web de Rutas Libres en una sola llamada: ciudades con número de tours, temas, cifras del mes del embudo, reglas de cupo y comisión, beneficios, planes y add-ons para la página «Para agencias». Sin datos de agencias ni viajeros. |
| `GET /public/stories` | Lectura de pantalla | Historias publicadas con consentimiento vigente para la página `/aventuras` del sitio de la agencia (spec 22 §2, `(sitio)/aventuras`). El nombre del viajero se muestra según `consent_name_mode`. |
| `GET /public/stories/{}` | Lectura de pantalla | Detalle de una historia publicada para `/aventuras/{slug}`; suma una lectura. 404 si el cliente retiró el consentimiento. |

### Decisiones · finanzas: tipo de cambio y facturación electrónica (17)

| Ruta | Grupo | Equivalente en el contrato o motivo |
| --- | --- | --- |
| `PUT /finance/fx-provider` | Editar, borrar o cambiar estado | La agencia elige en Monedas el proveedor de tipo de cambio entre los validados por la plataforma (`code: null` = solo carga manual). G4-29. |
| `GET /finance/ose` | Lectura de pantalla | Estado de la facturación electrónica de la agencia: OSE elegido, modo simulado o conectado, paso pendiente y OSE homologados. |
| `PUT /finance/ose` | Editar, borrar o cambiar estado | La agencia elige uno de los OSE homologados (`code: null` = sin OSE, modo simulado). Borra las credenciales cargadas. |
| `GET /platform/fx-providers` | Lectura de pantalla | Consola › Integraciones › Tipo de cambio: catálogo de proveedores con estado validado / por validar y credenciales enmascaradas. |
| `POST /platform/fx-providers` | Editar, borrar o cambiar estado | Alta de proveedor de tipo de cambio con claves cifradas; nace por validar. |
| `PATCH /platform/fx-providers/{code}` | Editar, borrar o cambiar estado | Edita nombre, nota o claves; cambiar claves lo devuelve a por validar. |
| `DELETE /platform/fx-providers/{code}` | Editar, borrar o cambiar estado | Retira el proveedor del catálogo. |
| `POST /platform/fx-providers/{code}/test` | Acción propia | Prueba de conexión: si pasa queda validado; auditada. |
| `GET /platform/ose-providers` | Lectura de pantalla | Consola › Integraciones › Facturación electrónica: catálogo de OSE con estado homologado y agencias que lo eligieron. |
| `POST /platform/ose-providers` | Editar, borrar o cambiar estado | Alta de OSE en el catálogo. |
| `PATCH /platform/ose-providers/{code}` | Editar, borrar o cambiar estado | Edita nombre, nota u homologación. |
| `DELETE /platform/ose-providers/{code}` | Editar, borrar o cambiar estado | Retira el OSE si ninguna agencia lo tiene elegido (`OSE-IN-USE`); borra también su clave de webhook. |
| `POST /platform/ose-providers/{code}/webhook-secret` | Acción propia | Genera o rota la clave con la que ese OSE firma `POST /integrations/fiscal/{provider}/webhook` (decisión del 16 nov: una por OSE). Devuelve la clave una sola vez; al rotar, la anterior vale 24 h. Cifrada en `platform_settings` (`fiscal_provider.providers.{CODE}`), auditada. Reemplaza a `PUT /platform/settings/fiscal-webhook` (clave única), que se retiró. |
| `GET /platform/tenants/{id}/ose` | Lectura de pantalla | Tarjeta Facturación electrónica de la ficha de la agencia. |
| `PUT /platform/tenants/{id}/ose/credentials` | Editar, borrar o cambiar estado | El Super Admin carga las credenciales cifradas de la agencia ante su OSE. |
| `DELETE /platform/tenants/{id}/ose/credentials` | Editar, borrar o cambiar estado | Quita las credenciales de la agencia. |
| `POST /platform/tenants/{id}/ose/test` | Acción propia | Prueba la conexión con el OSE de la agencia; auditada. |

### Decisiones · WhatsApp, webhooks, cifrado y push (9)

| Ruta | Grupo | Equivalente en el contrato o motivo |
| --- | --- | --- |
| `GET /platform/integrations/whatsapp` | Lectura de pantalla | Consola › Integraciones › WhatsApp: app de Meta de KipuControl (ID, secreto enmascarado, token de verificación, registro guiado, versión de la API, rotación y última prueba). Decisión «Firma de WhatsApp». |
| `PUT /platform/integrations/whatsapp` | Editar, borrar o cambiar estado | Guarda la app de Meta cifrada en `platform_settings`. Un secreto nuevo rota el anterior, que sigue validando firmas 24 horas. Auditado por campo. |
| `POST /platform/integrations/whatsapp/test` | Acción propia | «Probar»: valida el ID y el secreto con el adaptador de Meta (simulado mientras no haya conector real). Auditado. |
| `GET /inbox/whatsapp/connection` | Lectura de pantalla | Estado de «Conectar WhatsApp»: número, modo (registro guiado o app propia), WABA enmascarada, URL de aviso propia y si la app de la plataforma está lista. `admin.settings.manage`. |
| `POST /inbox/whatsapp/connection` | Editar, borrar o cambiar estado | Registro guiado: canjea el código de Meta, guarda el ID del número, la WABA cifrada con su hash y el token cifrado. Exige R-WHATSAPP-OFFICIAL. |
| `PUT /inbox/whatsapp/connection/own-app` | Editar, borrar o cambiar estado | «Usar mi propia app de Meta»: ID de app, secreto (`webhook_secret`, spec 10), token permanente e ID del número, cifrados; genera el token de verificación de su URL propia. |
| `DELETE /inbox/whatsapp/connection` | Editar, borrar o cambiar estado | Desconecta el número: estado inactivo y borra las credenciales. |
| `GET /integrations/whatsapp/webhook/{agencia}` | Webhook | Verificación de Meta para la app propia de la agencia (token de verificación de su cuenta de canal). |
| `POST /integrations/whatsapp/webhook/{agencia}` | Webhook | Avisos de la app propia de la agencia, firmados con su secreto; se reparten igual que el URL único (mensajes, estados y plantillas). |

Cambio de comportamiento en rutas del contrato: `POST /integrations/whatsapp/webhook` valida la firma con el secreto de la app de la plataforma y reparte `messages` a la bandeja, `statuses` a la entrega (campañas, recordatorios de pago, mensajes al pasajero) y `message_template_status_update` a la revisión de plantillas (agencia por hash de la WABA); un número desconocido se ignora con 202. `POST /webhooks/providers/fcm` responde 404: los acuses push se consultan a Expo con el job JOB-PUSH-1.

### Decisiones · operaciones y app móvil (7)

| Ruta | Grupo | Equivalente en el contrato o motivo |
| --- | --- | --- |
| `GET /ops/no-shows` | Lectura de pantalla | Listado paginado de no-show por pasajero (`ops_no_shows`), con filtros por reserva, origen y fechas; los anulados solo con `filter[voided]=1`. `operations.view`. Decisión G3-28. |
| `GET /ops/reservation-services/{}/no-shows` | Lectura de pantalla | No-show registrados de un servicio, con su efecto (aviso al asesor, incidencia). `operations.view`. |
| `POST /ops/reservation-services/{}/no-shows` | Acción propia | Registra a los pasajeros que no se presentaron (sin check-in, desde el día del servicio) y aplica lo que diga Configuración › Operaciones: aviso al asesor, incidencia. Sin cargo automático desde el 16 nov. `operations.assign`, auditado. |
| `PATCH /ops/no-shows/{}` | Editar, borrar o cambiar estado | Corrige la nota del registro. `operations.assign`, auditado. |
| `DELETE /ops/no-shows/{}` | Editar, borrar o cambiar estado | Anula el registro con un motivo. `operations.assign`, auditado. |
| `GET /platform/settings/mobile-app` | Lectura de pantalla | Consola › Integraciones › App móvil: versión mínima y enlace a la tienda por plataforma. Decisión G3-27. |
| `PUT /platform/settings/mobile-app` | Editar, borrar o cambiar estado | Guarda la versión mínima de iOS y Android con su enlace (obligatorio si hay versión) en `platform_settings`. Auditado por campo. |

Cambio de comportamiento en rutas del contrato: toda ruta de la API que reciba `X-App-Version` y `X-App-Platform` (las manda la app) responde `426 UPGRADE_REQUIRED` con `details.min_version` y `details.store_url` si la versión es menor a la mínima. Al finalizar un servicio (`POST /mobile/operator/actions` tipo `finish` y `POST /ops/reservation-services/{}/complete`), los pasajeros sin check-in quedan registrados como no-show. La extranet (`/supplier/session`, `/supplier/requests`) usa `catalog_providers.response_sla_hours` o, si falta, `supplier_response_hours` de la agencia (G3-34).

### Decisiones · plataforma: roles, reglas de plan, pedidos de reglas y llaves de API (3)

Agregadas el 13 de noviembre de 2026, con la tanda de decisiones del grupo plataforma.

| Ruta | Grupo | Equivalente en el contrato o motivo |
| --- | --- | --- |
| `POST /admin/booking-rules/{}/automation-requests` | Acción propia | «Pedir automatización» de una regla personalizada (G5-27): qué debe pasar, cuándo y un ejemplo. Llega a la consola en «Pedidos de reglas». Un solo pedido abierto por regla (409 `CR-05`); las reglas estándar responden 422. `admin.settings.manage`. Auditado. |
| `GET /platform/rule-requests` | Lectura de pantalla | Consola › Planes › Pedidos de reglas: pedidos de todas las agencias con su estado, conteos y el catálogo de reglas estándar para enlazar. |
| `POST /platform/rule-requests/{}/decision` | Editar, borrar o cambiar estado | Decide un pedido: `evaluar` (En evaluación), `rechazar` (motivo obligatorio) o `publicar` (enlaza una regla estándar del catálogo). Avisa en la campana al administrador de la agencia y a quien pidió; auditado en la plataforma. Acepta `lock_version`. |

Cambios de permiso sobre rutas del contrato (G5-20): `GET /iam/roles`, `GET /iam/roles/{id}`, `GET /iam/permissions`, `GET /iam/role-permissions` y `GET /iam/access-map` aceptan `admin.roles.manage` **o** `admin.users.manage` (solo lectura); las escrituras de roles siguen pidiendo `admin.roles.manage`. La pantalla `/admin/roles` también se abre con cualquiera de los dos.

Cambios de comportamiento en rutas del contrato: `POST /exports` (CRM) exige además `reports.view` (403 `CRM-EXP-02`), igual que `POST /me/data-exports` para las listas del CRM. `POST /platform/trials` aplica LND-08: una prueba cada 12 meses por agencia, RUC o dominio de correo (409 `TRIAL_ALREADY_USED` con `details.available_from`). Con la regla fuera de plan o apagada, se consultan y canjean los vales vigentes (`GET /finance/gift-cards`, `GET /finance/gift-cards/{}`, canje y anulación), se listan y anulan los links de pago (el cliente los paga hasta su vencimiento), los pases QR emitidos sirven en el check-in y el portal corporativo queda en solo lectura (los GET responden; las escrituras dan 403 `RULE_NOT_IN_PLAN`). El listado de vales y de links trae `meta.rule_enabled`.

Guard de llaves de API (API-BR-01): middleware `App\Domain\Admin\Http\Middleware\AuthenticateApiKey` y `RequireApiScope:<scope>`. Todavía no está puesto en ninguna ruta del contrato (ver dudas del informe del 13 de noviembre); la tabla de endpoints de `/admin/api` se arma sola con las rutas que lo usen.

### Integraciones de prueba: estado de las conexiones y correo de la agencia (4)

Agregadas el 17 de noviembre de 2026 con la decisión «Integraciones de prueba» (`routes/modules/integraciones-de-prueba.php`). En producción (o con `INTEGRATIONS_REQUIRE_REAL=true`) ningún adaptador `fake` entrega resultados: responde 409 `INTEGRATION_UNAVAILABLE` con el aviso de la función.

| Ruta | Grupo | Equivalente en el contrato o motivo |
| --- | --- | --- |
| `GET /integrations/readiness` | Lectura de pantalla | Estado de lo que pone la agencia (correo de salida, WhatsApp, OSE, pasarela: `conectado`, `en_proceso`, `sin_configurar`, y si se puede usar) y de lo que pone KipuControl (`features`: disponible o «Próximamente»). Lo leen el inicio («Completa tu configuración»), Integraciones y las pantallas que dependen de un proveedor. Cualquier usuario de la agencia; `can_manage` con `admin.settings.manage`. |
| `GET /settings/outgoing-mail` | Lectura de pantalla | Correo de salida propio de la agencia (proveedor, correo, remitente, si la clave está guardada y cuándo se probó). Nunca devuelve la clave. Guardado en `sys_settings` › `notifications.outgoing_mail`. `admin.settings.manage`. |
| `PUT /settings/outgoing-mail` | Editar, borrar o cambiar estado | Conecta el correo: `provider` (`gmail`, `outlook`, `zoho`, `otro`), `address`, `password` (clave de aplicación, cifrada; vacía mantiene la guardada si el correo no cambia), `from_name` y, con `otro`, `host`, `port` y `encryption`. Prueba la conexión y envía un correo de prueba antes de guardar: si falla, 422 `MAIL-TEST-FAILED` y no se guarda. Auditado sin la clave. |
| `DELETE /settings/outgoing-mail` | Editar, borrar o cambiar estado | Desconecta el correo de la agencia y borra la clave. 422 `CFG-BR-01` si no había uno conectado. Auditado. |

### Decisiones · sitio: transferencias, reseñas externas, select_date y plazos de la bandeja (16)

Agregadas el 13 de noviembre de 2026, con la tanda de decisiones del grupo sitio (`routes/modules/decisiones-sitio.php` y `routes/public/decisiones-sitio.php`).

| Ruta | Grupo | Equivalente en el contrato o motivo |
| --- | --- | --- |
| `GET /settings/transfer-validation` | Lectura de pantalla | Configuración › Pagos y transferencias (G7-24): aviso a Finanzas, cancelación automática y escalamiento en horas hábiles, guardados en `sys_settings` › `ecommerce.transfers`. `admin.settings.manage`. |
| `PUT /settings/transfer-validation` | Editar, borrar o cambiar estado | Guarda `alert_finance`, `alert_minutes` (120/240/480), `auto_cancel`, `cancel_hours` (24/48/72), `reminder_minutes` (30/60/120), `escalate_minutes` (60/120/240) y `lock_version`. Auditado por campo; 422 `CFG-BR-01` sin cambios. |
| `POST /public/orders/{}/transfer-proof` | Acción propia | «Subir constancia» desde el enlace del correo con datos bancarios (multipart `file`, foto o PDF de hasta 10 MB, antivirus). Exige `X-Order-Token`. El pedido queda «Constancia recibida» y se pausa la cancelación automática; campana y correo a Finanzas. |
| `POST /public/me/payments/{}/transfer-proof` | Acción propia | Lo mismo desde Mi cuenta del sitio, sobre un pago pendiente de la cuenta. Nombre `public.me.sitio.payments.transfer-proof` (el prefijo `public.me.` lo exige el acceso de cuentas del sitio). |
| `GET /finance/payments/{}/transfer-proof` | Lectura de pantalla | Descarga la última constancia del pago. `finance.receivables` o `finance.payments.register`. |
| `GET /reservations/{}/web-recreation` | Lectura de pantalla | Reemplaza a `web-reactivation` desde el 16 nov (ver «Tanda 16 · operaciones y sitio»). |
| `POST /reservations/{}/web-recreation` | Acción propia | Reemplaza a `web-reactivation` desde el 16 nov (ver «Tanda 16 · operaciones y sitio»). |
| `GET /channels/review-links` | Lectura de pantalla | Reseñas › Conectores: enlaces públicos de Google y TripAdvisor (G7-27), en `sys_settings` › `notifications.review_links`. `channels.ecommerce.manage` o `crm.clients.manage`. |
| `PUT /channels/review-links` | Editar, borrar o cambiar estado | Guarda o quita los enlaces (validados por formato y dominio). `channels.ecommerce.manage`. Auditado. |
| `POST /channels/review-links/test` | Acción propia | «Probar»: valida formato `https`, dominio de la plataforma y que tenga la dirección del negocio, sin llamar a internet. Auditado. |
| `GET /channels/review-invitations` | Lectura de pantalla | Pestaña «Invitaciones postviaje»: reservas terminadas (120 días), su invitación, invitados y clics por enlace (propia, Google, TripAdvisor). |
| `POST /public/reviews/by-token/{}/external-click` | Acción propia | Redirección propia del enlace «Opina también en …»: valida el token de la invitación, registra el clic en `crm_review_link_clicks` y devuelve la URL de la plataforma. La usa la ruta del sitio `/resena/{código}/{google|tripadvisor}`. |
| `GET /inbox/response-times` | Lectura de pantalla | Canales e integración: plazos de primera respuesta del chat web, formularios y portal (G8-11), en `sys_settings` › `notifications.inbox_sla`. `admin.settings.manage`. |
| `PUT /inbox/response-times` | Editar, borrar o cambiar estado | Guarda `webchat`, `form`, `portal` (15, 30, 60, 120, 240 o 480 min; por defecto 15, 120 y 240). Auditado por canal. |

Cambios de comportamiento en rutas del contrato: `POST /public/analytics/events` acepta `select_date` (solo `item_id`, `date`, `adults`, `children`, `pax`, `available`, `source`, `destination`, `type`; el resto de parámetros se descarta). `GET /channels/ecommerce` suma el paso `dates` («Eligieron fecha») al embudo, `unmet_demand` y `orders[].proof_at`. `GET /public/orders/{}` suma `proof` y `auto_cancel_at`. `GET /finance/payments` suma `rows[].proof` (con minutos hábiles y si ya se escaló). `GET /public/me/reservations/{}` suma `payments[].proof_at` y `can_upload_proof`. `GET /inbox/conversations` suma `items[].awaiting_reply`. Las conversaciones nuevas de los cinco canales calculan `first_response_due_at` en horas hábiles. Los candidatos de la conciliación bancaria muestran el pedido web del pago (`order`). Nuevo proceso `JOB-SITIO-1` (cada 15 min): escalamiento de constancias, aviso de pagos sin validar y cancelación automática.

### Tanda 16 nov · datos: vales, reglas del catálogo, cupo de IA y cifrado del asunto (0 rutas nuevas)

Sin rutas nuevas. Correcciones y ampliaciones del kit, sin tocar `docs/kit`:

- **O10 · `fin_gift_card_movements.kind` a `varchar(12)`.** Error del kit (`40_fase3.sql` l. 1193: `varchar(10)` con `'vencimiento'`, 11 letras, en su propio CHECK). Migración `2026_11_16_datos_01_tipo_de_movimiento_de_vales` (si una actualización del kit vuelve a cargar `varchar(10)`, esta migración corre después). El vencimiento automático del vale (`GiftCards::expireCard`) guarda `vencimiento` en lugar de `ajuste`. Los `ajuste` cuya nota empieza con «Vencimiento del vale» se reclasifican a `vencimiento`: única excepción al append-only (se apaga el trigger solo en la migración, cambia el tipo, no montos ni saldos) y queda auditada por movimiento (`Vale de regalo` · `reclasificar_movimiento`). Reversible. Cumple spec 19 §3.9.
- **Dudas 2 y 8 · reglas del catálogo en la base.** `BookingRuleCatalogSeeder` corre siempre desde `DatabaseSeeder` y solo agrega lo que falta en `sys_booking_rule_catalog` y `plan_rule_entitlements` (las 34 reglas de `settings.json` y las 14 de «Funciones del plan»); no pisa lo editado en la consola. `ProvisionTenant` copia el catálogo a la agencia nueva (spec 17 l. 59) y a las agencias existentes se les agregan las reglas que no tienen, sin tocar las suyas (auditado: `Reglas de reserva` · `agregar_reglas`). Reutilizable: `App\Domain\Platform\Support\BookingRuleCatalog` (`addMissing`, `fillTenant`, `fillTenants`). `PlanCatalogSeeder` toma las definiciones del mismo seeder.
- **Duda 9 · cupo de IA en `plan_limits` (ampliación v3.0).** Métrica nueva `ai_requests` (100 / 1 000 / 5 000, supuesto de spec 19 l. 352) en el CHECK de `metric` de `plan_limits` y `usage_counters` (corrige la contradicción del kit entre SC-02 y spec 13 §3.3). Migración `2026_11_16_datos_02_cupo_de_ia_en_limites_del_plan`. Se edita en Consola › Planes con los demás límites (`PlanCatalog::METRICS`); suma los add-ons que la otorguen (`EffectiveLimits`). Sale la constante `AssistantWorkflow::PLAN_QUOTA` y el parámetro `monthlyQuota` de la regla. `GET /ai/usage` suma `exhausted`, y `limit` y `remaining` pueden ser `null` (sin cupo). Se mantienen el aviso al 80 % y el 429 `AI_QUOTA_EXCEEDED` (también en el importador de productos).
- **Duda 3 · asunto y nombre de adjunto cifrados (ampliación v3.0 de la spec 10, junto al cifrado de mensajes del 12 nov).** `collab_conversations.subject` y `collab_message_attachments.file_name` pasan de `varchar(200)` a `text` (`2026_11_16_datos_03`) y se cifran con `MessageCipher::sealLabel`, que valida 200 caracteres antes de cifrar (422 `INB-LABEL-LENGTH`). Escriben cifrado WhatsApp y correo (`InboundMessages`), formulario de contacto, chat web, portal, reseñas externas, adjuntos de la bandeja y la semilla; la bandeja, el portal y la descarga muestran el texto en claro, y la búsqueda de la bandeja sigue en la web sobre lo descifrado. Datos existentes: `2026_11_16_datos_04_cifrar_asunto_y_adjuntos`, reversible (como `2026_11_13_whatsapp_02`).

### Tanda 16 · consola: Integraciones en dos grupos y clave de Payload (3)

Agregadas el 16 de noviembre de 2026, con la tanda de construcción del grupo consola (`routes/platform/tanda16-consola.php`). Duda 13 y O9 de `pendientes.md`.

| Ruta | Grupo | Equivalente en el contrato o motivo |
| --- | --- | --- |
| `GET /platform/integrations/payload` | Lectura de pantalla | Consola › Integraciones › Blog de la vitrina (Payload): URL del admin, clave de firma enmascarada (últimos 4), rotación con 24 h de gracia, aviso «Payload todavía firma con la clave anterior», último aviso firmado (fecha, evento y artículo) y rechazos `WEBHOOK_SIGNATURE` de las últimas 24 h. `admin.tenant.manage`. |
| `PUT /platform/integrations/payload` | Editar, borrar o cambiar estado | Guarda `admin_url` (https, hasta 300). 422 `CFG-BR-01` sin cambios. Auditado bajo «Blog de la vitrina (Payload)». |
| `POST /platform/integrations/payload/secret` | Acción propia | «Generar clave» / «Rotar clave»: crea la clave de firma, la devuelve **una sola vez** (`secret`) y la guarda cifrada en `platform_settings` › `payload_webhook`. Si ya había una, la anterior sigue validando 24 h. Auditado (`generar` / `rotar`). Throttle 6/min. |

Cambio de comportamiento en una ruta propia: `POST /platform/blog/webhooks/payload` (spec 24 BLG-03) valida la firma con la clave de la consola (y la anterior durante la gracia) en lugar de `PAYLOAD_WEBHOOK_SECRET`, que se quitó de `config/seguimiento.php`; también `PAYLOAD_ADMIN_URL` (la URL del admin es un campo de la consola, con `https://rutaslibres.pe/admin` como valor por defecto). Cada aviso válido se registra en `platform_settings` › `payload_webhook_activity`; cada rechazo `WEBHOOK_SIGNATURE` se cuenta en caché por 24 h. `GET /platform/blog/sync-status` lee `configured` y `admin_url` de la consola. `GET /platform/operations` suma `errors[].connection` (sección de la consola a la que enlaza el error: `whatsapp`, `correo-de-salida`, `facturacion-electronica`, etc., o `null`), resuelta por el tipo del adaptador o por el destino.

Pantallas (duda 13, la spec 13 y el prototipo no definen las secciones de Integraciones): Consola › Integraciones pasa de pestañas a menú lateral con **Monitoreo** (Tareas y colas, Salud por agencia, Errores) y **Conexiones** (WhatsApp, App móvil, Tipo de cambio, Facturación electrónica, Correo de salida, Protección de formularios, Antivirus, Blog de la vitrina). Correo de salida, Protección de formularios y Antivirus se mudan desde Consola › Configuración; también el Webhook fiscal (a Facturación electrónica) y se quita el atajo de Cobranza, para que Configuración quede con emisor, IGV y avisos como dice la spec 13 v3.0. Las URLs existentes no cambian; las nuevas son `/plataforma/integraciones/{correo-de-salida|proteccion-de-formularios|antivirus|blog-de-la-vitrina}`. Las tarjetas movidas siguen usando `GET /platform/settings` y sus rutas de guardado (`PUT /platform/settings/form-protection`, `/outgoing-mail`, `/fiscal-webhook`).

### Tanda 16 · operaciones y sitio: no-show sin cargo, recrear la reserva web, baja de WhatsApp, idioma del chat y selector de hora (2)

Agregadas el 16 de noviembre de 2026 con la tanda de construcción del grupo operaciones y sitio. Dudas 6, 7, 10, 11 y 12 de `pendientes.md`. Las dos rutas reemplazan a `GET`/`POST /reservations/{}/web-reactivation` (se quitaron) en `routes/modules/decisiones-sitio.php`.

| Ruta | Grupo | Equivalente en el contrato o motivo |
| --- | --- | --- |
| `GET /reservations/{}/web-recreation` | Lectura de pantalla | Vista previa de «Recrear la reserva» en una reserva web cancelada cuyo pago se rechazó o venció: monto informado, cupos libres por salida (solo las salidas de esta reserva), `outcome` (`confirmada` o `pendiente_disponibilidad`) y `replaced_by` si ya se recreó. `finance.payments.register`. |
| `POST /reservations/{}/web-recreation` | Acción propia | Duda 7 (spec 04: `cancelada` es terminal). La cancelada sigue cancelada; se crea una reserva nueva (`RES-` nuevo) con los mismos datos (servicios, pasajeros, viaje por tramos, snapshot web y cuotas reabiertas) y el pago que llegó (se traslada a la nueva, se revalida y se aplica). Con cupos recupera los mismos y queda confirmada (o `pendiente_proveedor`, como cualquier pago web aplicado); sin cupos queda `pendiente_disponibilidad` (spec 04 l. 217) para reprogramar o devolver desde la reserva nueva. Body `note` opcional. 201 con `reservation`, `replaces` y `status`. 409 `SIT-RECREATE-01` (no elegible o ya recreada) y `SIT-RECREATE-02` (los cupos se acabaron al confirmar). Auditado en las dos reservas (`recrear` / `reemplazar`), en el pago (`trasladar`) y en el pedido web (`recrear_reserva`); correo al cliente (`reserva.recreada`). Idempotencia opcional. Sale el modo `devolver` directo sobre la cancelada: la devolución se hace desde la reserva nueva. |

Ampliaciones del esquema (propias, sin tocar `docs/kit`):

- **`booking_reservations.replaces_reservation_id`** (`2026_11_16_operaciones_02_reserva_que_reemplaza`, índice único parcial): enlaza la reserva recreada con la cancelada. `GET /reservations/{}` suma `replaces` y `replaced_by` (código), que la ficha muestra como «Reemplaza a RES-…» / «Reemplazada por RES-…».
- **No-show sin cargo** (`2026_11_16_operaciones_01_no_show_sin_cargo`): salen `ops_no_shows.receivable_id`, `charge_pct`, `charge_amount` y `charge_currency`, y la clave `noshow_charge` de `sys_settings` › `operations`. Cumple spec 05 §12 punto 5 («sin cargo automático»).

Cambios de comportamiento en rutas existentes:

- Duda 6 · `PATCH /settings/operations` ya no acepta `noshow_charge` y `GET /settings` no lo devuelve. `POST /ops/reservation-services/{}/no-shows` devuelve `effects` sin `charge`; `GET /ops/no-shows`, `GET /ops/reservation-services/{}/no-shows` y `GET /ops/orders/{}` (`no_shows[]`) sin `charge`; `DELETE /ops/no-shows/{}` sin `charge_cancelled`. La confirmación de «Marcar como completado» en la orden lista a los pasajeros que quedarán como no-show (OPS-BR-51, solo si hay al menos un check-in).
- Duda 7 · el correo «transferencia.datos» suma «Monto de cada tour» cuando el pedido tiene dos o más reservas, con «Puedes pagar todo junto o hacer una transferencia por cada tour.». `GET /public/me/receivables` suma `by_tour` (código, título y saldo por moneda, solo con dos o más tours por pagar) y `split_hint`.
- Duda 10 · el recordatorio de pago (`POST /finance/receivables/{}/reminders` y `JOB` de recordatorios) no sale por WhatsApp si el cliente tiene `mkt_consents` de WhatsApp `revocado`: sale solo por correo, `whatsapp.note` dice «WhatsApp omitido: el cliente se dio de baja.» y la cuota registra en su historial (auditoría `Cuenta por cobrar` · `omitir_whatsapp`) «WhatsApp omitido: el cliente se dio de baja». No pide consentimiento de marketing (spec 14 MKT-BR-16).
- Duda 11 · `POST /public/chat/sessions` lee `X-Site-Locale` (`SiteLocale`, como el catálogo; la web ya lo manda) y la respuesta automática (en horario y fuera de horario, SIT-BR-24) sale en `es` o `en`, con el horario de atención en el mismo idioma.

### Tanda 16 · planes y alta: plantillas e IA por plan, seguimiento en Starter, alta solo con RUC y cupón de bienvenida (0 rutas nuevas)

Agregadas el 16 de noviembre de 2026, con el grupo planes (O3, O4, O7 y O8). Sin rutas nuevas ni migraciones.

Llaves de plan propias (extensión de la lista de la spec 13 §128), en `config/entitlements.php`, en el catálogo de `PlanCatalogSeeder` y en las bases existentes con `PlanCatalogAdditionsSeeder` (llamado desde `DatabaseSeeder`; solo agrega lo que falta). Las cuatro vienen en Starter, Professional y Enterprise:

| Llave | Rutas de la API | Pantalla | Antes |
| --- | --- | --- | --- |
| `module.site_templates` | `cms/templates`, `cms/theme` | `/canales/plantillas` | `module.cms` (solo Enterprise) |
| `module.ai_content` | `cms/ai` | `/canales/contenido-ia` | `module.cms` |
| `module.web_tracking` | `marketing/tracking` | `/canales/seguimiento` | `module.marketing_campaigns` |
| `module.web_analytics` | `analytics/web` | `/reportes/visitas` | `module.reports` |

Blog, páginas, SEO y Aventuras siguen en `module.cms`; Campañas y el resto de Reportes, en sus módulos. `GET /me/access` marca con `null` en `locked` las pantallas habilitadas que cuelgan de un prefijo bloqueado (en Starter, `/reportes/visitas` bajo `/reportes`), para que la web no las bloquee por prefijo.

Complementos (`addons`) agregados al catálogo: `marketing_pro` (S/ 39 al mes, ofrecido a Starter e incluido en Professional y Enterprise, semilla `addonCatalogV28.json`), `ai_content` (mensual, IA Básico S/ 59 o IA Pro S/ 149 según el plan de IA), `ai_images` (mensual S/ 49 o paquete), `premium_template` (pago único S/ 290) y **`ai_credit_pack`** (propio: pago único de los paquetes de créditos). Los precios de la plataforma se facturan sin IGV y la factura FQ01 lo suma (18 %).

Cambios de comportamiento en rutas del contrato:
- `POST /cms/templates/{}/purchase` (TPL-04) y `POST /cms/ai/packs/{}/purchase` cobran en la factura de la plataforma y responden `billing` (`invoice`, `total`, `charge`). Premium y paquetes: un ítem `billing_mode = unico` en `subscription_items` por complemento (`premium_template` o `ai_credit_pack`); cada compra suma 1 a `quantity`, se guarda en `meta.purchases` y emite su propia factura `addon` (la base del kit permite un solo ítem abierto por complemento y exige `ends_at` nulo en los de pago único). IA Básico, IA Pro y 30 imágenes al mes: ítem mensual (`ai_content` o `ai_images`) con `meta.pack`, prorrateado al contratar como los demás complementos y facturado en cada renovación. Sin suscripción vigente, 422 `SUBSCRIPTION_REQUIRED`. La renovación y el MRR solo cuentan los ítems mensuales.
- `GET /cms/ai/credits` y todo pedido de IA asignan los créditos del mes al primer uso del mes (`asignacion_plan`: Starter 0, Professional 50, Enterprise 100, más el plan de IA contratado) y vencen los créditos mensuales sin usar del mes anterior (`vencimiento`, nota «Créditos mensuales sin usar de …», IA-06). La spec 23 lo pone en un job del día 1 (`GrantMonthlyAiCredits`); se hace al primer uso para no depender del programador (mismo resultado, una sola vez por mes). Los paquetes de pago único no vencen todavía a los 12 meses (`ExpireAiPacks` sigue pendiente).
- 429 `AI_CREDITS_EXHAUSTED` suma `details.offer` (planes y paquetes del tipo, con precio) y `details.manage_path`; el mensaje dice desde cuánto cuesta (+ IGV).
- `POST /billing/addons/{}` responde 422 `ADDON_MANAGED_ELSEWHERE` para `ai_content`, `ai_images`, `ai_credit_pack` y `premium_template` (se contratan en Contenido con IA o en Plantillas); `GET /billing/subscription` no los lista en `addon_catalog` y solo muestra ítems mensuales en `addons`.
- `POST /billing/subscription/preview-change` suma `warnings` al bajar de plan (avisos que no bloquean): plantilla activa con plan mínimo mayor, créditos de IA incluidos que bajan y, al pasar a Starter sin Marketing Pro, etiquetas de seguimiento que piden el complemento y Visitas de 30 días sin exportación (`DowngradeValidator::warnings`).
- Alta de la landing solo con RUC (O7). **Desviación de la spec 25** (LND-04 «Boleta: DNI…», §13.3 serie B001) y de `landing.js` del prototipo 2.13 (l. 355 y 376): `POST /public/signups` ya no pide `doc_type` (si llega, solo acepta `factura`) y la suscripción queda siempre con `billing_doc_type = Factura`. `PATCH /billing/subscription` responde 422 `SUB-BR-09` a `doc_type = Boleta` con cualquier RUC y guarda siempre `Factura`; la factura puede ir a otro RUC (10, 15, 17 o 20). El alta muestra «¿No tienes RUC?» con la guía de SUNAT y «Escríbenos» (registra el lead con `POST /public/sales-leads`). Las agencias siguen emitiendo boleta a sus propios clientes (spec 07).
- Cupón KIPUTURISMO2026 (O8, extiende `coupons.json` del kit): 10 %, 1 ciclo, Starter y Professional, sin tope, vence el 31/12/2026, nota «Bienvenida de la landing (spec 25 §5.1)»; lo crea `PlanCatalogAdditionsSeeder` solo si falta. Un cupón vencido responde «El cupón KIPUTURISMO2026 venció el 31/12/2026.» en `POST /public/coupons/validate`, el pago del alta, la conversión de la prueba y `POST /billing/coupon`.

### Tanda 16 · precios: IGV incluido, monedas de cobro y niños en tours con edad mínima (0 rutas nuevas)

Agregadas el 16 de noviembre de 2026, con el grupo precios (O5, duda 4 y O6). Sin rutas nuevas ni migraciones.

- O5 · **Desviación de la spec 03** (fórmula PRC y `quoteTotals` del prototipo, que suman el IGV encima y no redondean) cuando `currency.price_with_tax` está encendido; responde a la spec 03 §12.2 y la spec 04 §12.6. Un solo servicio (`Admin\Support\PriceTax`) para sitio, cotización y reserva directa: encendido, la tarifa es precio final y el IGV se desglosa desde adentro (Humantay 2 adultos Directo: S/ 280.00 = 237.29 + 42.71); apagado, se suma encima (S/ 330.40). Sin valor guardado vale encendido (semilla `settings.json`).
  - `POST /quotes/pricing/preview` y la versión guardada: `net_total` = valor de venta sin IGV y `grand_total` = tarifa − descuento cuando está encendido; el margen (`margin_pct`, `profit_total`) se mide sobre el neto sin IGV (H-11). La vista previa suma `totals.tax_included`; `GET /quotes/{}` (versiones) y `GET /public/quotes/{token}` suman `totals.tax_included`, deducido de los totales guardados (las cotizaciones ya enviadas conservan los suyos). La propuesta en PDF dice «IGV incluido (18 %)».
  - `POST /reservations/availability-check` suma `subtotal` (tarifa) y `tax` (`pct`, `included`, `taxable`, `tax`, `total`); `total` ya incluye el IGV sumado cuando está apagado y la reserva directa guarda ese total. Usa el IGV de la agencia (sin la regla de cliente no domiciliado de la cotización).
  - `POST /public/price-quote` y `POST /public/quote` suman `tax`; apagado, el IGV va como ajuste `tax` («IGV (18 %)») antes de calcular adelanto y saldo, y `list_total` no se muestra.
  - Redondeo de la agencia (`currency.rounding`, `round_mode`): ahora también en cotización y reserva directa, solo al precio por persona que sale de la tarifa (como SIT-BR-02 del sitio); nunca a un precio manual ni al total.
- Duda 4 · (b) toda conversión a una moneda de cobro suma `fxMarginPct` de R-MULTICURRENCY (`FxTable::display`, conversión de tarifas sin precio propio, totales del carrito y del pedido en otra moneda). (c) **Reemplaza lo decidido el 12 nov**: con R-MULTICURRENCY encendida, `POST /public/price-quote` y el carrito cobran en la moneda elegida si es de cobro, con el precio propio de la tarifa si existe (ajuste «Cobrar en varias monedas») o convertido con TC + margen; si la elegida no es de cobro (EUR), en USD. La respuesta suma `converted`. Con la regla apagada se cobra en la moneda de la tarifa (el motor no cotiza fuera de la base sin la regla). Yape y Plin cobran siempre en soles: el checkout y la página del pedido marcan `methods[].available = false` con `note` cuando la moneda no es PEN, y el pago del checkout, el del pedido y `POST /public/me/receivables/{}/pay` responden 422 `SIT-BR-11` a Yape o Plin fuera de soles (interpretación: se paga en soles eligiendo esa moneda; el pago no se convierte). **Desviación del prototipo** (`booking-engine.js` convierte sin margen hacia una moneda de cobro): el caso canónico PRD-011 pasa de S/ 19,324.98 a S/ 19,708.48 (USD 5,167.11 → 5,167.91) con el margen de 2 % de la semilla; `tests/Datasets/prd011.php` se actualizó, la copia del kit (`docs/kit/tests/pest/Datasets/prd011.php`, `docs/kit/tests/e2e/support/expected.ts`) no se tocó.
- O6 · niños en tours con edad mínima (TB-04 de la spec 21). Las rutas del sitio con extras (`price-quote`, `quote`, carrito) aceptan `tour_children` ({tour: niños con la edad mínima o más}); la ficha pública suma `trip.legs[].tours[].children_rule` (`all`, `ask` o `none`: si la edad mínima supera la edad máxima de niño, no se pregunta y ningún niño va). Los menores no pagan, no ocupan cupo ni salen en la orden (`booking_trip_items.children` y el servicio guardan solo los aptos) y el motor avisa «No puede ir a *tour*: edad mínima *N* años». El checkout (paso pasajeros) valida con las fechas de nacimiento y pide ajustar el tour (422 `SIT-BR-14`). La venta en ruta cuenta los niños aptos con las fechas de nacimiento (o la edad) de la reserva, sin preguntar. Vuelo y bus siguen como `tren_entrada`, pero el servicio se llama según `catalog_transport_options.mode` («Vuelo Lima → Arequipa», «Bus…», «Tren…») y el portal y la app del pasajero reciben `mode` en cada servicio para el ícono. La etiqueta general pasa a «Pasajes y entradas» (calendario de operaciones, apps, portal, proveedores y grupo de Rentabilidad).

### Tanda 16 · cotización: confirmación al aplicar un borrador de IA (0 rutas nuevas)

Agregado el 16 de noviembre de 2026 (O11 de `pendientes.md`). **Interpretación registrada de la spec 19 l. 324** («no cambia el estado»): se lee como «la IA nunca envía, aprueba ni confirma sola» (SC-03 l. 177) y se sigue la spec 03 (l. 197 «Crear nueva versión», QTE-BR-18).

- `POST /ai/requests/{}/apply` acepta `confirm` y `void_approval` (booleanos). Cotización en `borrador`: se anota la versión vigente, sin confirmación (como antes). En `enviada`, `vista`, `negociacion`, `rechazada` o `vencida`: sin `confirm` responde 409 `AI_APPLY_CONFIRM` con `details.impact` («Esto crea la v3 en borrador y la v2 queda reemplazada. El cliente sigue viendo la v2 hasta que envíes la v3»); con `confirm` crea la versión nueva y la cotización pasa a `borrador`. En `aprobada` o con aprobación interna pendiente: además pide `void_approval` («Se anulará la aprobación del cliente del [fecha]» o «…la aprobación interna pendiente del [fecha]»). En `convertida`: 409 `QTE-BR-18`. La auditoría del pedido anota lo confirmado.
- `GET /ai/requests/{}` y la lista de `GET /ai/usage` suman `apply_impact` (`level` `warning` o `danger`, versiones, mensaje y aviso) en los borradores listos para aplicar a una cotización; la pantalla del asistente muestra el aviso ámbar o rojo y pide el segundo clic.
- `GET /public/quotes/{token}`: mientras la versión nueva está en borrador, el enlace del cliente muestra la última versión reemplazada (la que se envió) con `status = actualizando` y la nota «Tu asesor está preparando una versión actualizada»; antes respondía 404 «todavía no está disponible». No registra la apertura ni permite aprobar esa versión.

### Tanda 16 · llaves de API: las 35 rutas del contrato aceptan la llave (1 ruta nueva)

Agregado el 16 de noviembre de 2026 (G6-02, punto 1 de las dudas de la tanda de construcción). Cumple spec 13 API-BR-01 («autentica al tenant, no a un usuario») y el esquema `tenantApiKey` del contrato.

- Las 35 operaciones con `tenantApiKey` en `security` aceptan `Authorization: Bearer qts_live_…`/`qts_test_…` además de la sesión. El mapa operación → scope es explícito en `Admin\Support\ApiKeyRoutes::ROUTES` (nombre de ruta → `x-scopes`) y se cuelga en `bootstrap/app.php` junto a `ContractMiddleware`. Si el Bearer no es una llave, la ruta sigue con la sesión como antes. Sin el scope: 403 `API_KEY_SCOPE` con `required_permissions = [scope]`; llave inválida, revocada o vencida: 401 `API_KEY_INVALID`; IP fuera de la lista: 403 `API_KEY_IP`; límite por minuto del plan: 429 con `Retry-After` y `X-RateLimit-*` (todas las respuestas con llave llevan `X-RateLimit-*`). **Ampliación:** cualquier otra ruta con sesión responde 401 `API_KEY_ROUTE` a una llave.
- La llave actúa como la agencia: permisos = scopes (`ApiKeyRoutes::PERMISSIONS`), sin rol y sin cartera (ve toda la agencia dentro de sus scopes). Las escrituras se auditan con `actor_type = api_client`, `actor_id` = id de la llave y autor «Llave *nombre* (KEY-…)» en `actor_role`; la auditoría y los historiales (reserva, cotización, CRM) muestran ese autor. `created_by`/`updated_by` guardan el id de la llave; el autor de una versión de cotización (`quote_versions.author_id`, FK a usuarios) es su responsable. La idempotencia se ata a la llave.
- Responsable de lo que se crea: (1) el `owner_id` que mande el sistema, si es un asesor activo (si no, 422); (2) sin `owner_id`, el lead queda en la cola sin asignar (spec 01 PROC-004); (3) clientes, cotizaciones y reservas quedan con el responsable de la llave. **Ampliación propia:** columnas `integration_api_keys.owner_mode` (`fixed` | `round_robin`, por defecto `round_robin`), `owner_id` y `owner_cursor` (migración `2026_11_16_llaves_01_responsable_de_la_llave`); el reparto por turno rota entre los asesores activos de rol ventas (si no hay, entre todos los asesores) y, si el asesor fijo deja de estar activo, pasa al reparto por turno. `POST /quotes` acepta `owner_id` (solo lo usa la llave; la sesión sigue creando a nombre de quien cotiza).
- `POST /integrations/api-keys` acepta `owner_mode` y `owner_id` (obligatorio con `fixed`). Nueva `PATCH /integrations/api-keys/{code}/owner` (`tanda16.llaves.owner.update`, `admin.api.manage`, auditada `cambiar_responsable`). `GET /admin/api` suma `owner_modes`, `advisors` y, por llave, `owner_mode`, `owner_id` y `owner_name`; los scopes de la pantalla suman `crm:read`, `operations:read` y `webhooks:manage` del contrato.

### Tanda del informe del 18 de noviembre · seguimiento de campañas y OAuth (5 rutas nuevas)

Agregado el 18 de noviembre de 2026 («Tanda siguiente del informe» de pendientes).

- `GET /public/campaigns/open/{token}` (ampliación, spec 14 tabla de destinatarios): píxel 1x1 de apertura para las campañas que salen por el SMTP de la agencia. Token firmado con agencia y destinatario; registra solo la primera apertura en `mkt_campaign_recipients.opened_at`, por el mismo camino que el webhook (`DeliveryReceipts::track`). Siempre responde la imagen, aunque el token no valga. El contrato solo define la apertura por webhook.
- `GET /public/campaigns/click/{token}` (ampliación, spec 14): registra el primer clic (`clicked_at`, que también cuenta como apertura) y redirige 302 solo al enlace n.º N del cuerpo guardado de la campaña. La URL de destino no viaja en la petición (sin open redirect); firma o índice inválidos → 404.
- `GET /oauth/authorize` (spec 13 §3.14, `securitySchemes.oauth2` del contrato): alimenta la página de consentimiento de Next en `/oauth/authorize` (app, permisos). Exige sesión, `admin.api.manage` y OAuth en el plan.
- `POST /oauth/authorize` (spec 13 §3.14): aprueba o rechaza (`approve`) y devuelve `redirect_to` con `code` y `state`, o `error=access_denied`. Solo PKCE S256, URL de retorno exacta y permisos dentro de los de la app; auditado `autorizar` / `rechazar`.
- `POST /oauth/token` (spec 13 §3.14, `tokenUrl` del contrato): canje del código (Authorization Code + PKCE, un solo uso, 10 min) y renovación (`kco_` 1 h, `kcr_` 30 días, rotación). Errores en formato RFC 6749. Next reenvía `/oauth/token` del dominio público a esta ruta.

Cambios sin ruta nueva en rutas del contrato: `POST /ops/checkin/scan` acepta `service_id` opcional (422 `PASS_OTHER_SERVICE`); `POST /reservations/{id}/travel-docs/{passengerId}/{type}/files` ya no lleva el middleware `permission:` porque el contrato la abre al portal del cliente (el controlador limita al cliente o pasajero a su viaje y exige `operations.travel_docs` al personal); la venta del marketplace pide `client_id`; la API con llave responde 429 `QUOTA_EXCEEDED` al 100 % del plan (SUB-BR-04).

### Tanda del 24 de noviembre · conversión de reservas OTA (1 ruta nueva)

- `POST /channels/ota/bookings/{id}/convert` (Acción propia, spec 19 §4 «Reserva OTA» `recibida → confirmada|rechazada`, SC-09 y SC-10): convierte a mano una reserva recibida que no se pudo convertir sola (por ejemplo, sin datos del cliente). Cuerpo opcional `client_id` (código o id de un cliente de la cartera). Pide `channels.ota.manage` y `reservations.create`, regla R-OTA-CHANNEL e Idempotency-Key. Crea la reserva confirmada en canal B2B por el neto de la OTA, toma el cupo con el mismo bloqueo de la reserva directa (descontando los bloqueos vigentes) y deja la comisión en el snapshot; sin cupo pasa a `rechazada` y responde 200 con ese estado y el motivo en `error`. Una reserva ya confirmada devuelve la misma reserva (idempotente por `ota_booking_ref`); otro estado → 409 `OTA_BOOKING_LOCKED`.

Cambios sin ruta nueva en rutas del contrato: `POST /webhooks/ota/{ota}` ahora convierte la reserva al recibirla (responde `confirmada`, `rechazada`, `error` o `recibida` si falta el cliente) y acepta `booking.customer` (nombre, correo, teléfono, país, tipo y número de documento); la cancelación de la OTA cancela la reserva vinculada con su política. `GET /channels/ota/bookings` suma `sale_amount`, `payout_amount`, `commission_amount`, `customer` y `convertible`, y `GET /channels/ota/connections` suma `clients` (cartera del usuario).

### Asistente de ventas en panel lateral · spec 19 §2 (1 ruta nueva)

Agregado el 24 de noviembre de 2026. Spec 19 §2 l. 40 («Panel lateral "Asistente" en cotización, lead e inbox»).

- `GET /ai/context?source_type=quote|lead|conversation&source_code=…` (`crecimiento-b.ai.context`, `ai.assistant.use`): lo que el asistente verá del registro (`source` con título, `facts` para la pantalla), el cupo del mes (`usage`), los tipos de pedido y los últimos 5 pedidos del usuario sobre ese registro. Respeta la cartera y el alcance de siempre (cotización por policy `view`, lead por `Portfolio`, conversación por el alcance de la bandeja): fuera de alcance o de otra agencia, 404. Sin parámetros, 422.
- Sin ruta nueva: `POST /ai/requests` con `source_type`/`source_code` ahora envía al proveedor `context.record` con datos reales y reducidos (SC-04): cotización → título, fechas, destinos y servicios de la versión vigente; lead → interés, destino, fecha, producto y notas; conversación → asunto, canal y los últimos 6 mensajes del cliente y la agencia (sin notas internas). Textos libres pasan por el filtro de PII y además se quitan correos y teléfonos. `input_ref` guarda solo referencias (códigos de producto o ids de mensaje), no el texto. El adaptador simulado usa el destino del registro (o el que aparezca en los mensajes) cuando el pedido no lo nombra.

### Ofertas de aéreo y hotel en la cotización · spec 19 SC-16 (2 rutas nuevas)

Agregado el 24 de noviembre de 2026. Spec 19 §2 l. 51 (pestaña «Aéreo y hotel»), §4 (máquina de la oferta externa: `cotizada → retenida → emitida`) y SC-16.

- `GET /quotes/{}/external-offers` (`crecimiento-a.quotes.external-offers.index`, `quotes.external_offers`): ofertas de la cotización (sin las quitadas) con `can_hold`/`can_remove`, `external_total`, `rule_enabled` (R-GDS-OFFERS) y `available`/`unavailable_message` (proveedor real o simulación permitida). Marca `vencida` las que pasaron su `offer_expires_at`. Respeta la cartera (SEC-BR-09); otra agencia, 404. Con la regla apagada responde igual (consulta de lo ya cotizado, como los vales en la decisión O2).
- `POST /quotes/{}/external-offers/{offerId}/hold` (`crecimiento-a.quotes.external-offers.hold`, `quotes.external_offers`): transición «Retener» de la máquina de estados (`cotizada → retenida`), por el contrato `TravelInventory::hold`, que devuelve el nuevo vencimiento. Permitida en borrador, enviada, vista, negociación y aprobada; repetirla sobre una retenida no hace nada. Errores: 403 `RULE_NOT_IN_PLAN`, 409 `OFFER_NOT_HOLDABLE`, 422 `OFFER_EXPIRED` u `OFFER_HOLD_FAILED`. Auditada `retener_oferta`.
- Sin ruta nueva: `POST /quotes/{}/external-offers/search` responde 409 `INTEGRATION_UNAVAILABLE` sin proveedor real en producción; buscar, añadir y retener piden R-GDS-OFFERS (403 con `required_permissions`), quitar no. `DELETE /quotes/{}/external-offers/{offerId}` también se permite con la cotización aprobada (máquina: `* → cancelada`) y libera la retención en el proveedor. `GET /quotes/{}/conversion-preview` suma el chequeo `external_offers` y el total con las ofertas. `POST /quotes/{}/convert` (SC-16): oferta vencida, con error o en otra moneda → 422 (`OFFER_EXPIRED`, `OFFER_ISSUE_FAILED`, `CURRENCY_MISMATCH`) sin crear nada; las cotizadas y retenidas se emiten por `TravelInventory::issue` (clave = Idempotency-Key + id de la oferta), pasan a `emitida` con `pnr` y `reservation_id`, y entran como servicios `confirmado` (código = PNR) sumados a `total_amount` y a las CxC. Si el proveedor rechaza una, se anulan las ya emitidas (`TravelInventory::void`), responde 422 `OFFER_ISSUE_FAILED` y se audita `emitir_oferta_fallida` fuera de la transacción. `GET /quotes/{}` suma `can.external_offers`.

### Pasarelas reales de cada agencia · INT-02, ECO-BR-13/16, VT-10 (7 rutas nuevas)

Agregado el 25 de noviembre de 2026. Conectores Izipay, Culqi, Niubiz y Mercado Pago (spec 08 §5.2, spec 13 §INT-02, spec 22 VT-10). Ninguna figura en el contrato: el contrato solo tiene la sesión del pedido web (`POST /public/orders/{code}/payment-session` ya existía) y el webhook.

- `POST /finance/gateways/{id}/test` (Acción propia, `finance.gateways.manage`, 10/min): «Probar conexión». Llama al chequeo de salud de la pasarela con las credenciales del vault (Culqi `GET /v2/charges`, Mercado Pago `GET /users/me`, Izipay `Charge/SDKTest`, Niubiz token de seguridad) y guarda `checked_at`, `check_status` y `check_message` en `fin_gateway_accounts`. Auditada `probar_conexion`. Otra pasarela sin conector → 422 `VT-GATEWAY-TEST`; credenciales incompletas → 422 `VT-10`.
- `GET /public/payment-gateway` (Lectura de pantalla, sitio público): pasarela activa de la agencia (`provider`, `label`, `mode`, `embedded`) y los dominios que la CSP debe permitir en las páginas de pago. Nunca devuelve llaves.
- `GET /portal/client/payment-gateway` (Lectura de pantalla, portal del cliente): lo mismo para el portal; lo usan la página de pagos y la CSP.
- `POST /public/me/receivables/{}/payment-session` (Acción propia, Mi cuenta del sitio, 10/min): abre la sesión de pago de una cuota (monto pendiente menos lo que está por validar). El pasajero no puede (403 `PORTAL_CUSTOMER_ONLY`); cuota cubierta → 409 `SIT-BR-20`.
- `POST /portal/client/receivables/{}/payment-session` (Acción propia, portal del cliente): igual que la anterior desde el portal.
- `POST /public/pay/{token}/payment-session` (Acción propia, link de pago): abre la sesión con el monto del link; exige que el link esté activo y acepte tarjeta.
- `POST /public/gift-cards/payment-session` (Acción propia, tarjeta de regalo): abre la sesión con el monto y la moneda del vale; el código del vale (`VALE-…`) viaja firmado en la sesión y la compra lo reutiliza.

Cambios sin ruta nueva en rutas del contrato:

- `POST /webhooks/payments/{gateway}` acepta `gateway` = `izipay`, `culqi`, `mercadopago` o `niubiz` con `?agencia={subdominio}&cuenta={id de la cuenta}`. Verifica el aviso con las credenciales de esa cuenta: Izipay por `kr-hash` (HMAC-SHA-256 con la contraseña), Mercado Pago por `x-signature` (manifiesto `id:…;request-id:…;ts:…;` con la clave secreta, ventana de 10 minutos) y luego consulta el pago, Culqi consultando el cargo con la llave secreta (Culqi no firma sus webhooks). Firma inválida → 401 `WEBHOOK_SIGNATURE_INVALID`; aviso que no es de un pago → 200 `ignorado`; pasarela sin respuesta → 503 para que reintente. Es idempotente por agencia y evento (ECO-BR-13). Niubiz confirma en línea y responde `ignorado`. La pasarela `sandbox` sigue igual (solo desarrollo y pruebas).
- `POST /public/checkout/orders` con pasarela real: `method=tarjeta` crea el pedido sin cobrar (no acepta `card_token`) y el cobro se hace después con la sesión. `GET /public/checkout/...` y `GET /public/orders/{code}` suman `gateway`.
- `POST /public/orders/{code}/payments`, `POST /public/me/receivables/{}/payments`, `POST /portal/client/receivables/{}/payments`, `POST /public/pay/{token}/checkout` y `POST /public/gift-cards` aceptan `session_id`; con pasarela real es obligatorio y de un solo uso (409 `PAYMENT_SESSION_USED`). `card_token` admite el formato de cada pasarela (hasta 20 000 caracteres).
- `POST /finance/gateways` y `PATCH /finance/gateways/{id}` aceptan los cuatro proveedores con sus campos de credenciales; al editar se conservan las que no se reescriben, se valida el prefijo de las llaves según el modo (422 `VT-GATEWAY-MODE`) y se prueba la conexión al guardarlas. `GET /finance/gateways` suma `connectors`, `active_connector` y por cuenta `connector`, `credentials_set` (solo nombres), `webhook_url` y `check`.

### Landing de KipuControl: blog, comentarios, boletín y popups · spec 25 LND-11 a LND-14 (26 rutas nuevas)

Agregado el 25 de noviembre de 2026. La spec 25 pone el blog, los comentarios, los suscriptores y los popups en colecciones de Payload; mientras no haya Payload viven en tablas propias de plataforma (`platform_blog_posts.site`, `platform_blog_comments`, `platform_blog_votes`, `platform_newsletter_subscribers`, `platform_landing_popups`). El contrato no trae estas rutas: `POST /public/newsletter` y sus hermanas son del sitio de cada agencia (spec 15, `widgetKey`), no de kipucontrol.com. Ninguna exige permiso nuevo; las de consola usan `platform.user:verified,admin.tenant.manage`.

Públicas (`/public/landing/*`, sin sesión):
- `GET blog` y `GET blog/{slug}` (Lectura de pantalla): lista con filtro por sitio, categoría, búsqueda y orden, destacado y más leídos; artículo con preguntas, comentarios aprobados en un nivel y relacionados. El correo de quien comenta nunca sale.
- `GET popups?page=` (Lectura de pantalla): popups activos de una página. `suscribirse` no es página válida (LND-13).
- `POST blog/{slug}/read` (Acción propia, 30/min): suma una lectura por visitante y día.
- `POST blog/{slug}/rating` (Acción propia, 20/min): «¿Te sirvió?», un voto por visitante (hash diario).
- `POST blog/{slug}/comments` (Acción propia, 10/min y 3 por hora por IP, 429 `LND-11`): campo trampa `website`, 2 enlaces o más → `spam`, primer comentario del correo → `pendiente`, respuesta solo a un comentario principal (422 `LND-12`).
- `POST comments/{id}/useful` (Acción propia, 30/min): «Útil» una vez por visitante.
- `POST newsletter` (Acción propia, 5/min): alta con doble confirmación; reenvía como mucho cada 10 minutos.
- `POST newsletter/confirm/{token}` (Acción propia): confirma; un correo de baja → 409 `NEWSLETTER_UNSUBSCRIBED`.
- `POST newsletter/unsubscribe` (Acción propia): baja en un clic con el token del correo; auditada.
- `POST popups/{code}/events` (Acción propia, 60/min): cuenta una vista o una conversión.

Consola (`/platform/landing/*`):
- `GET comments`, `GET popups`, `GET subscribers`, `GET posts` (Lectura de pantalla).
- `POST comments/{id}/moderate`, `POST comments/{id}/reply`, `DELETE comments/{id}` (Editar, borrar o cambiar estado): moderación con transiciones de la spec 25 §4, respuesta como «Equipo KipuControl» (aprueba el comentario si estaba pendiente) y borrado solo de lo no publicado.
- `POST popups`, `PATCH popups/{code}`, `POST popups/{code}/status`, `DELETE popups/{code}` (Editar, borrar o cambiar estado): `borrador → activo ↔ pausado`; un popup activo no se borra (409 `LND-13`).
- `POST posts`, `PATCH posts/{id}`, `POST posts/{id}/status`, `DELETE posts/{id}` (Editar, borrar o cambiar estado): artículos del blog de KipuControl; publicar exige categoría y 300 palabras (422 `LND-17`); solo se borra un borrador que nunca se publicó.

Cambio en una ruta existente: `GET /showcase/posts` y `GET /showcase/posts/{slug}` (blog de Rutas Libres) ahora filtran `site = 'rutaslibres'`.

### Tanda sin proveedor, parte 2 · devoluciones, cobro de suscripciones y buzón IMAP (9 rutas nuevas)

Agregado el 1 de diciembre de 2026.

Back-office:
- `POST /finance/payments/{code}/gateway-refund` (Acción propia, `finance.payments.register`): devuelve un reembolso pendiente a la tarjeta por la pasarela del cobro elegido (`source`). 422 `FIN-REFUND-SOURCE`, `FIN-REFUND-AMOUNT`, `FIN-REFUND-FULL` (Niubiz solo anula completo); 409 `FIN-REFUND` y `FIN-REFUND-GATEWAY`.
- `GET /settings/incoming-mail` (Lectura de pantalla) y `PUT`, `DELETE /settings/incoming-mail` (Editar, borrar o cambiar estado), `admin.settings.manage`: lectura del buzón de la agencia por IMAP para la bandeja (spec 10 l. 400). 422 `INB-IMAP-01` a `INB-IMAP-03`.
- `POST /settings/incoming-mail/sync` (Acción propia): revisa el buzón al momento. 422 `INB-IMAP-04` si está apagado.

Consola (`/platform/*`, `admin.tenant.manage`):
- `GET /settings/subscription-gateway` (Lectura de pantalla), `PUT /settings/subscription-gateway` (Editar) y `POST /settings/subscription-gateway/test` (Acción propia): pasarela con la que KipuControl cobra las facturas de las agencias. 422 `CFG-GATEWAY-RECURRING` (Niubiz), `VT-GATEWAY-MODE`, `VT-10`, `CFG-GATEWAY-TEST`.

Cambios sin ruta nueva:
- `POST /billing/payment-methods/setup-intent` devuelve `card_session` (sesión de la pasarela) cuando el cobro de suscripciones está encendido; con el cobro apagado en producción responde 409 `BILLING_GATEWAY_OFF`. `PUT /billing/payment-methods/default` acepta entonces `session`, `token` (lo que devuelve la pasarela) y `holder`.
- Los cobros con tarjeta (`/public/orders/{}/payments`, `/public/me/receivables/{}/payments`, `/portal/client/receivables/{}/payments`, `/public/pay/{token}/checkout`, `/public/gift-cards`) responden 409 `PAYMENT_3DS_REQUIRED` cuando Culqi pide 3-D Secure; el reintento con la misma sesión envía `card_token` como JSON con `source`, `authentication_3DS` y `device`.
- `GET /finance/payments` suma `rows[].gateway_refund` y `rows[].gateway_refund_ref`; `GET /finance/profitability` suma `gateway_fees_pen` (filas y KPI); `GET /finance/reservations/{}/settlement` suma `statement.gateway_fees`; `GET /billing/subscription` suma `card_gateway` y `payment_method.gateway`.

### Blog de Rutas Libres en Payload (sin rutas nuevas)

Agregado el 1 de diciembre de 2026.

- Payload vive en su propia app, `vitrina-cms/` (Next 16.4.5 + Payload 3.94.2), con su contenedor y su base `rutaslibres_cms` (rol `payload_role`, esquema `payload`). La spec 24 (l. 8 y §13.1) lo pone dentro de la app de la vitrina. Aquí la vitrina es parte de `web/`, y meter Payload ahí mezclaría el CMS con el back-office. El panel queda en su propio dominio y el sitio público lo sigue pintando `web/`, que lee el contenido por la API REST de Payload.
- El kit fija Payload 3.92.1 y Next 15.4.11. `npm audit` marcaba 1 vulnerabilidad crítica y 5 altas en esas versiones, así que se subió a Payload 3.94.2, Next 16.4.5 y sharp 0.35.6, más `overrides` de `happy-dom` 21.0.4 y del `esbuild` de `@esbuild-kit/core-utils`. El esquema de la base no cambió.
- No se instalaron la colección `pages` ni el global `seo-defaults` del ejemplo del kit: las páginas legales y el SEO del sitio ya los maneja KipuControl.
- El aviso `syncKipu` usa el cuerpo que espera `BlogSync`: `event` (`published`, `unpublished`, `updated`, `slug_changed`, `deleted`) y `post.{id, slug, title, …}`. No usa el `post.published` ni el `payloadId` del ejemplo.
- Cambio en una ruta existente: `GET /showcase/posts` y `GET /showcase/posts/{slug}` suman `source` (`payload` o `nativo`). `PATCH /platform/showcase/posts/{id}` responde 409 `POST_IN_PAYLOAD` si el artículo viene de Payload.

### Roles y usuarios de la consola (9 rutas nuevas)

Agregado el 1 de diciembre de 2026.

La spec 13 nombra `role=super_admin` (l. 38) pero la tabla `platform_users` del kit no tiene esa columna. Se agregó `platform_users.role` (`super_admin` o `contenidos`), el estado `invitado`, `mfa_secret` opcional hasta el primer ingreso y la tabla `platform_user_invitations` (solo el hash del enlace).

Públicas (`throttle:login`):
- `GET /platform/auth/invitations/{token}` y `POST /platform/auth/invitations/{token}/accept` (Acción propia): ver y aceptar la invitación a la consola. 409 `INVITATION_USED`, `INVITATION_EXPIRED` o `INVITATION_REVOKED`.

Sesión pendiente de código (`platform.user:pending`, `ability:mfa:verify`):
- `POST /platform/me/mfa/enroll` y `POST /platform/me/mfa/confirm` (Acción propia): configurar la verificación en dos pasos en el primer ingreso. 409 `MFA_ALREADY_ENROLLED`.

Consola (`admin.tenant.manage`):
- `GET /platform/console-users` (Lectura de pantalla).
- `POST /platform/console-users`, `PATCH /platform/console-users/{id}`, `POST {id}/deactivate`, `POST {id}/reactivate` (Editar, borrar o cambiar estado): 409 `EMAIL_TAKEN`, `EMAIL_IN_AGENCY`, `SELF_CHANGE`, `LAST_SUPER_ADMIN`.
- `POST {id}/resend-invitation` y `POST {id}/reset-mfa` (Acción propia).

Cambios sin ruta nueva:
- Permiso de plataforma nuevo `platform.blog.manage`. Lo tienen los dos roles; `admin.tenant.manage` y `admin.audit.view` solo el Super Admin.
- `GET /platform/blog/sync-status`, `/platform/landing/posts*` y `/platform/landing/comments*` piden `platform.blog.manage` en lugar de `admin.tenant.manage`.
- `EnsurePlatformUser` niega por defecto: una ruta de la consola sin permiso propio exige `admin.tenant.manage`. Antes unas 60 rutas (facturas, cupones, configuración, personalización, tareas) solo pedían ser usuario de plataforma. Quedan abiertas a cualquier usuario de la consola `me`, `help/screen` y las notificaciones; estas vuelven vacías para quien no es Super Admin.
- `GET /platform/me` suma `role`, `role_label`, `permissions` y `console_access`; `home` depende del rol. El ingreso devuelve `mfa_enrolled`.


### Carrusel de fotos por producto (5 rutas nuevas)

Agregado el 1 de diciembre de 2026.

La spec 15 (l. 179) define la galería `catalog_product_media` con `storage_key`; el back-office solo guardaba enlaces. Ahora también se suben archivos y cada foto tiene la casilla «Visible en el sitio». Columnas nuevas: `is_visible` (por defecto verdadero), `file_disk`, `file_path`, `file_name`, `mime` y `size_bytes`. Una foto subida guarda `storage_path = upload:{uuid}`, que la web convierte en `/sitio/{agencia}/foto/{uuid}`. El sitio, las tarjetas, los destinos y el portal B2B solo leen las fotos visibles. Decisión de la usuaria (1 de diciembre de 2026): el carrusel aparece desde la primera foto visible. No se exige el mínimo de 3 que la spec 15 pide para publicar.

| Ruta | Grupo | Equivalente en el contrato o motivo |
| --- | --- | --- |
| `GET /catalog/carousels` | Lectura de pantalla | Módulo Catálogo › Carruseles: productos con fotos totales y visibles, portada y subdominio del sitio. |
| `GET /catalog/carousels/{code}` | Lectura de pantalla | Carrusel de un producto para el panel del módulo y la sección «Carrusel» de la ficha. |
| `GET /catalog/products/{id}/media/{key}/file` | Lectura de pantalla | Sirve la foto subida en el back-office, también si está oculta. |
| `GET /public/site/product-photos/{key}` | Lectura de pantalla | Sirve la foto subida en el sitio público; si está oculta, responde 404. |
| `GET /b2b/catalog-photos/{key}` | Lectura de pantalla | Sirve la foto visible en el portal de agencias aliadas. |

Cambios sin ruta nueva: `POST /catalog/products/{id}/media` acepta `file` (multipart, JPG, PNG o WebP de hasta 5 MB, revisado por el antivirus) en lugar de `url`, y también `is_visible`. `PATCH .../media/{mediaId}` acepta `is_visible`. En `PUT /catalog/products/{code}/content`, `media.*.url` admite `upload:{uuid}` solo si esa foto ya existe en el producto.

### Respaldos y papelera de la agencia · diseño 2026-12-08 (6 rutas nuevas)

Agregado el 8 de diciembre de 2026. Diseño `Documentación/Diseños/2026-12-08-respaldos-design.md` §7.2. El contrato no trae papelera. Todas exigen `admin.backups.manage`; restaurar exige además el permiso de editar el módulo del registro (`TrashCatalog`).

| Ruta | Grupo | Equivalente en el contrato o motivo |
| --- | --- | --- |
| `GET /admin/trash` | Lectura de pantalla | Papelera de la agencia: registros con `deleted_at` de las 22 tablas del catálogo, con filtros `filter[module]`, `filter[user]`, `filter[from]` y `filter[to]`, quién lo borró y si el usuario puede restaurarlo. |
| `POST /admin/trash/{table}/{id}/restore` | Editar, borrar o cambiar estado | Restaurar un registro: quita `deleted_at`, sube `lock_version` donde exista y audita `restaurar`. Responde 409 `TRASH_CONFLICT` si choca con un registro vigente y 409 `TRASH_PARENT_DELETED` si el registro del que depende sigue borrado. Exige Idempotency-Key. |
| `GET /admin/backups` | Lectura de pantalla | Pestaña Copias de Administración › Respaldos: historial de respaldos (estado, quién lo pidió o «Automático», tamaño, registros y vencimiento), programación y resumen (último listo, próximo programado, uno en curso). |
| `POST /admin/backups` | Acción propia | Pide un respaldo descargable (ZIP con `datos.xlsx`, los archivos de la agencia y `LEEME.txt`). Responde 202 y lo arma el job `BuildTenantBackup` en la cola `reports`. Una sola copia en curso por agencia: 409 `BACKUP_IN_PROGRESS`. Audita `respaldo_solicitado`. Exige Idempotency-Key. GUIA-TECNICA §17 pide la «exportación de datos del tenant», sin ruta en el contrato. |
| `GET /admin/backups/{code}/download` | Lectura de pantalla | Descarga el ZIP mientras no venza (7 días); vencido responde 410 `BACKUP_EXPIRED` y el de otra agencia 404. Audita `respaldo_descargado` (SEC-BR-23). |
| `PUT /admin/backups/schedule` | Editar, borrar o cambiar estado | Programación del respaldo automático en `sys_settings` (sección nueva `backups`): desactivada, semanal (día y hora) o mensual (día 1 a 28 y hora). La dispara JOB-40 cada 15 minutos; JOB-41 vence los archivos cada día. |

### Respaldos de la plataforma · diseño 2026-12-08 (13 rutas nuevas)

Agregado el 8 de diciembre de 2026. Diseño `Documentación/Diseños/2026-12-08-respaldos-design.md` §7.3 y §7.4. GUIA-TECNICA §17 pide copias diarias, PITR, destino externo y pruebas de restauración; el contrato no trae rutas para ellas. Todas son de la consola y exigen `admin.tenant.manage`.

| Ruta | Grupo | Equivalente en el contrato o motivo |
| --- | --- | --- |
| `GET /platform/backups/destination` | Lectura de pantalla | Pestaña Destino de la consola › Respaldos: tipo (ninguno, SFTP o S3), datos sin secretos (solo «configurada» y pista ••••1234), última prueba de conexión, retención y si hay claves de cifrado (solo la pública). |
| `PUT /platform/backups/destination` | Editar, borrar o cambiar estado | Destino externo de las copias. Guarda las claves cifradas en `platform_settings` (`backups`), nunca las devuelve, audita `destino_respaldo_cambiado` sin secretos y reescribe la configuración de pgBackRest (`backups:sync-config`). El tipo de prueba se rechaza en producción. |
| `POST /platform/backups/destination/test` | Acción propia | Escribe y borra `kipu-prueba-{uuid}` en el destino y guarda el resultado (`verified_at` solo si salió bien). |
| `POST /platform/backups/keys` | Acción propia | Genera el par de claves `age` en el servidor: guarda solo la pública y devuelve la privada una sola vez (`Cache-Control: no-store`, sin Idempotency-Key para que no quede en caché). Si ya hay claves exige `confirm_replace`. Audita `claves_respaldo_generadas` con la pública. |
| `PUT /platform/backups/retention` | Editar, borrar o cambiar estado | Retención de las copias diarias (servidor y destino) y de las completas continuas, con límites, auditada campo por campo. |
| `GET /platform/backups` | Lectura de pantalla | Pestañas Estado y Copias de la consola › Respaldos: copias diarias y previas a una actualización (fecha, tamaño, dónde está: servidor, externo o ambos, si está cifrada, tablas y filas) y resumen (última copia, última correcta, si hay una en curso y el destino). |
| `POST /platform/backups/run` | Acción propia | «Respaldar ahora»: encola `backups:daily --manual` en la cola `backups` (job `RunDailyBackup`, 1 h de límite). 409 `BACKUP_IN_PROGRESS` si ya hay una en curso. Audita `respaldar_ahora`. Exige Idempotency-Key. |
| `GET /platform/backups/extractions` | Lectura de pantalla | «Extraer una agencia»: extracciones hechas (agencia, copia de origen, motivo, estado, vencimiento a 7 días) y las copias diarias que siguen en el servidor para elegir. |
| `POST /platform/backups/{id}/extract` | Acción propia | Extrae una agencia desde una copia diaria: restaura la copia en una base temporal `kipu_restore_*`, arma el ZIP de la agencia con el formato del respaldo de agencia, borra la base y deja el ZIP 7 días. Exige motivo (auditado como `extraer_agencia`) y, si la copia está cifrada, la clave privada (422 `BACKUP_KEY_REQUIRED`; viaja en un job cifrado y no se guarda). Exige Idempotency-Key. |
| `GET /platform/backups/extractions/{id}/download` | Lectura de pantalla | Descarga el ZIP de una extracción mientras no venza (410 `BACKUP_EXPIRED` si venció). Audita `descargar_extraccion`. |
| `GET /platform/backups/{id}/download` | Lectura de pantalla | Descarga la copia diaria completa (cifrada si hay clave pública). Exige `reason` de 10 a 300 caracteres y audita `descargar_copia_plataforma` (crítica). |
| `GET /platform/backups/restore-tests` | Lectura de pantalla | Pestaña Pruebas: pruebas de restauración (manuales y la automática del día 1), duración, tablas y filas comparadas, tablas con RLS y diferencias. |
| `POST /platform/backups/restore-tests` | Acción propia | Prueba de restauración manual de una copia (por defecto la última correcta): la restaura en una base temporal, compara el conteo de filas por tabla con el registrado al respaldar y que las tablas con RLS la conserven, y borra la base. Si la copia está cifrada pide la clave privada. Audita `probar_restauracion`. Exige Idempotency-Key. |

### Chatbot Kipu de la landing · spec 25 LND-15, LND-16 y LND-20 (5 rutas nuevas)

Agregado el 11 de diciembre de 2026. La spec 25 y F3-LND-08 piden el widget `KipuChat` y solo nombran `POST /public/sales-leads` para el lead, que ya existía y se reutiliza con `source = chatbot`, `transcript` y el campo nuevo `chat_session` (enlaza el lead a la conversación, usa la transcripción guardada en el servidor y dispara `ChatHandoff`). El contrato no trae una ruta para conversar ni para configurar el chatbot. La IA es OpenAI con la clave de la consola (driver `landing_chat`, `fake` en pruebas). Sin clave, o con el simulador en producción, el chatbot no se ofrece.

La colección `chat-sessions` de Payload vive en la tabla de plataforma `platform_landing_chat_sessions` (sin RLS, solo `platform_role`): hash del identificador de conversación del navegador, hash diario del visitante, página, mensajes, preguntas, paso a persona, código del lead y consumo de OpenAI (tokens y costo en USD). `PurgeChatSessions` (PLT-LND-2, diario 00:50) borra las de más días que la retención configurada (90 por defecto).

| Ruta | Grupo | Equivalente en el contrato o motivo |
| --- | --- | --- |
| `GET /public/landing/chat` | Lectura de pantalla | Configuración pública del widget: `available` (falso si está apagado o sin IA), bienvenida, límites y paso a persona (`open_now` de lunes a viernes de 9:00 a 19:00 de Lima y el WhatsApp de ventas solo dentro de ese horario). 60/min. |
| `POST /public/landing/chat` | Acción propia | Recibe `session` (UUID del navegador), `text` y `page`. Arma la conversación con lo guardado en el servidor, responde con los planes de `GET /public/plans`, los artículos y las preguntas frecuentes publicadas (LND-15), oculta números de tarjeta antes de enviar y de guardar, y registra tokens y costo. Devuelve `answer`, `intent` (`informacion`, `precios`, `demo`, `ventas`, `persona`, `fuera_de_tema`), `handoff` y `remaining`. 20/min por la ruta y el límite por hora por IP de la consola (429 `LND-15`); más preguntas que el máximo por conversación o un mensaje de más de 600 caracteres → 422 `LND-15`; apagado o sin IA → 409 `LANDING_CHAT_UNAVAILABLE`. Campo trampa `website`. |
| `POST /public/landing/chat/handoff` | Acción propia | Paso a persona (LND-16): marca la conversación y encola `ChatHandoff` una sola vez, que envía el resumen por el correo de la plataforma al correo comercial configurado o a los Super Admin activos. 10/min; conversación desconocida → 404. |
| `GET /platform/landing/chat` | Lectura de pantalla | Consola › Marketing de la vitrina › Chatbot Kipu: estado, si la IA está lista, bienvenida, límites, WhatsApp, correo comercial, retención, horario y `usage` del mes (conversaciones, preguntas, pasos a persona, leads, tokens y costo). También lo lee Integraciones › Inteligencia artificial. `admin.tenant.manage`. |
| `PUT /platform/landing/chat` | Editar, borrar o cambiar estado | Enciende o apaga a Kipu (apagado por defecto) y guarda bienvenida, preguntas por conversación (4 a 40, 12 por defecto), preguntas por hora por IP (10 a 300, 40 por defecto), WhatsApp, correo comercial y días de retención (30 a 365, 90 por defecto). Encenderlo sin la clave de OpenAI → 422 `CFG-CHAT-01`. Audita cada campo como «Chatbot de la landing». `admin.tenant.manage`. |

Diferencias con la spec: `ChatHandoff` avisa por correo y no por WhatsApp, porque la plataforma no tiene un número de WhatsApp propio que envíe mensajes (el conector de mensajería envía en nombre de cada agencia). El visitante, dentro del horario, abre `wa.me` con el resumen. Los textos legales de la landing están solo en `web/` (provisionales): Kipu enlaza a esas páginas pero no los lee.

### Blog editable desde la consola y desde cada agencia (sin rutas nuevas)

Agregado el 11 de diciembre de 2026. Decisión del equipo: los artículos se escriben en KipuControl, no en Payload. La spec 24 §11 y la spec 25 ponen el blog de Rutas Libres y el de la landing en colecciones de Payload. Aquí el editor principal es la consola (Consola › Blog, pestañas KipuControl y Rutas Libres), y cada agencia escribe los suyos en Canales › Blog. El código de `vitrina-cms/` y la ruta `POST /platform/blog/webhooks/payload` se conservan apagados; si algún día se enciende Payload, un artículo editado en la consola deja de estar enlazado a Payload.

- Se quitaron las pantallas que solo mostraban el estado de sincronización con Payload: Consola › Integraciones › Blog de la vitrina, Marketing de la vitrina › Blog en Payload y › Artículos del blog, y la pestaña Blog SEO de Consola › Vitrina. `GET|PUT /platform/integrations/payload` y `POST /platform/integrations/payload/secret` siguen existiendo sin pantalla.
- Cambio en una ruta existente: `PATCH /platform/showcase/posts/{id}` ya no responde 409 `POST_IN_PAYLOAD`. Si el artículo venía de Payload, guardar lo toma la consola: `payload_id` y `synced_at` quedan en `null` y `source` pasa a `nativo`.
- Cambio de permiso: `GET|POST /platform/showcase/posts` y `PATCH /platform/showcase/posts/{id}` exigen `platform.blog.manage` (antes `admin.tenant.manage`), igual que las del blog de la landing, para que el rol Contenidos edite los dos blogs. Los nombres de ruta no cambian. Los artículos de Rutas Libres se archivan; no tienen ruta para borrarlos.
- Cambio en una ruta existente: `GET /cms/contents` acepta `filter[type]` (uno de los tipos del CMS) y devuelve solo ese tipo. Canales › Blog lo usa con `Artículo` y Canales › CMS deja de mostrar los artículos. El cuerpo admite hasta 50 000 caracteres (antes 20 000).
- Formato del cuerpo: el editor guarda el mismo texto con marcas que ya leían los blogs públicos (`##`, `###`, listas, `> Título: texto`, tablas, `---`, `**negrita**`, `_cursiva_`, `[texto](url)`), así que los artículos existentes no se migran.

### Portada e imágenes en los artículos del blog (4 rutas nuevas)

Agregado el 11 de diciembre de 2026. Extiende el blog editable: cada artículo puede tener una portada y llevar imágenes dentro del texto. Una imagen dentro del cuerpo se guarda como una línea sola `![descripción](imagen:<uuid>)`; los blogs públicos la muestran y el conteo de palabras la ignora (también ignora los símbolos de formato, en el backend con `ArticleText`).

| Ruta | Tipo | Qué hace |
|---|---|---|
| `POST /platform/blog/images` | Acción propia | Sube una imagen JPG, PNG o WebP de hasta 5 MB para un blog de la plataforma (`site`: `kipucontrol` o `rutaslibres`). Pasa por el antivirus de adjuntos; responde 201 con `id`, `width` y `height`. Error 422 `BLOG-IMG-01`. Audita en la consola. `platform.blog.manage`. |
| `GET /public/blog/images/{id}` | Lectura pública | Devuelve el archivo de una imagen de los blogs de la plataforma, con caché inmutable. |
| `POST /cms/images` | Acción propia | Sube una imagen a la galería del sitio de la agencia (la misma de Administración › Personalización) para usarla como portada o dentro de un artículo. `channels.cms.publish` o `channels.cms.edit`. |
| `GET /cms/images/{id}` | Lectura de pantalla | Devuelve una imagen de la galería de la agencia para el editor del blog. `channels.cms.publish` o `channels.cms.edit`. |

Cambios en rutas existentes: `POST|PATCH /platform/landing/posts` y `POST|PATCH /platform/showcase/posts` aceptan `cover_image_id` y `cover_alt`; la portada tiene que ser una imagen del mismo blog (422 `BLOG-IMG-02`). `POST|PATCH /cms/contents` aceptan los mismos campos; la portada tiene que ser una imagen de la galería de la agencia (422 `CMS-BR-07`). Las lecturas públicas del blog devuelven `cover` (`id` y `alt`) o `cover_image_id` y `cover_alt`. `DELETE /admin/site-design/images/{id}` responde 422 `SITE-BR-05` si la imagen es portada o está dentro de un artículo. Columnas nuevas: `cover_image_id` y `cover_alt` en `platform_blog_posts` y `cms_contents`; tabla nueva `platform_blog_images`.

### Tanda del 11 de diciembre, grupo F: WhatsApp, billeteras y dudas del 24 nov

Agregado el 11 de diciembre de 2026.

| Ruta | Tipo | Qué hace |
|---|---|---|
| `POST /inbox/whatsapp-templates/team` | Acción propia | Agrega en borrador las plantillas de avisos al equipo que falten (`servicio_asignado`, `servicio_reasignado`, `servicio_liberado`, `incidencia_critica`) en la cuenta de WhatsApp conectada; responde 201 con `added` y el resumen de plantillas. Audita «Plantilla WhatsApp». `inbox.whatsapp.manage`. |
| `GET /platform/settings/quota-brake` | Lectura de pantalla | Consola › Configuración › Freno de avisos al 100 % del plan: avisos que se pueden exceptuar del freno (seguridad, invitaciones, ARCO, incidencias críticas), su estado y si es el valor recomendado. `admin.tenant.manage`. |
| `PUT /platform/settings/quota-brake` | Editar, borrar o cambiar estado | Guarda `exempt[]` (claves de la lista). Sin cambios → 422 `CFG-BR-01`. Audita un evento por aviso como «Freno de avisos al 100 %». `admin.tenant.manage`. |

Cambios en rutas existentes: `PATCH /inbox/whatsapp-templates/{id}` acepta `action: enviar` (solo borradores; otro estado → 409 `WA-STATUS`). `POST /public/pay/{token}/checkout` acepta `phone` (9 dígitos) y `otp` (6 dígitos) para cobrar Yape por la pasarela de la agencia; `GET /public/pay/{token}` devuelve en cada medio `flow` (`tarjeta`, `codigo`, `externo`) y `hint`. `PATCH /settings/operations` acepta `b2b_agreement_email` y `quote_offers_in_documents` (apagados por defecto). `GET /public/quotes/{token}` devuelve `external_offers` (vacío si la agencia no lo activa). `POST /public/me/arco-requests` ya no responde 403 `PORTAL_CUSTOMER_ONLY` al pasajero: abre el caso sobre sus propios datos y el perfil del pasajero lista solo sus solicitudes.

### Tanda del 11 de diciembre, grupo C: robots.txt configurable y alta con Google (8 rutas nuevas)

Agregado el 11 de diciembre de 2026. Decisión 14 de la tanda (rastreadores de entrenamiento de IA) y alta con Google de la spec 25 (paso 1 «con Google Workspace», F3-LND-02).

| Ruta | Tipo | Qué hace |
|---|---|---|
| `GET /public/landing/robots` | Lectura de pantalla | Lo lee `web/src/app/robots.ts`: `allow_ai_training` (falso por defecto) y las listas de rastreadores de entrenamiento y de asistentes que responden. 60/min. |
| `GET /platform/landing/crawlers` | Lectura de pantalla | Consola › Marketing de la vitrina › Buscadores e IA. `admin.tenant.manage`. |
| `PUT /platform/landing/crawlers` | Editar, borrar o cambiar estado | Guarda `allow_ai_training`. Sin cambios → 422 `CFG-BR-01`. Audita «Rastreadores de la landing». `admin.tenant.manage`. |
| `GET /platform/integrations/google-signup` | Lectura de pantalla | Consola › Integraciones › Alta con Google: estado, ID de cliente, pista del secreto (nunca el secreto), URI de redirección y origen que se registran en Google Cloud, y último uso. `admin.tenant.manage`. |
| `PUT /platform/integrations/google-signup` | Editar, borrar o cambiar estado | Guarda `enabled`, `client_id` (`*.apps.googleusercontent.com`) y `client_secret` (cifrado; vacío lo conserva). Encender sin ID o sin secreto → 422 `CFG-GOOGLE-01`. Audita cada campo como «Alta con Google». `admin.tenant.manage`. |
| `GET /public/landing/google` | Lectura de pantalla | `available`: verdadero solo con la conexión encendida y las dos claves. Sin eso el botón no se muestra. 60/min. |
| `POST /public/landing/google/start` | Acción propia | Recibe `plan` y `cycle`, guarda `state` y `nonce` 10 minutos y devuelve la `url` de Google (`openid email profile`). Sin claves → 409 `GOOGLE_SIGNUP_UNAVAILABLE`. 10/min. |
| `POST /public/landing/google/callback` | Acción propia | La llama `web/src/app/(software)/software/alta-con-google/route.ts` con `code` y `state`. Canjea el código con el adaptador `GoogleIdentity` (real `GoogleOAuthIdentity`, falso `FakeGoogleIdentity` fuera de producción), exige correo verificado y devuelve un `ticket` de 30 minutos con `plan` y `cycle`. Estado vencido o reusado → 422 `GOOGLE_SIGNUP_EXPIRED`; correo sin verificar → 422 `GOOGLE_EMAIL_UNVERIFIED`; Google rechaza → 422 `GOOGLE_SIGNUP_FAILED`. 10/min. |
| `GET /public/landing/google/tickets/{ticket}` | Lectura de pantalla | Nombre y correo del ticket para rellenar el formulario. Vencido → 404. 30/min. |

Cambio en una ruta existente: `POST /public/signups` acepta `google_ticket`. Si viene, el correo debe ser el del ticket (si no, 422 `GOOGLE_SIGNUP_EXPIRED` en `email`), el alta guarda `email_verified_via = google` y la auditoría «Alta landing» lo dice. El ticket se borra al crear la cuenta. La contraseña se sigue pidiendo porque el inicio de sesión es con correo y contraseña.

#### Grupo C, segunda parte: vista previa e idiomas del blog de la consola (5 rutas nuevas)

Sobre el blog que se edita en la consola (KipuControl y Rutas Libres, `platform_blog_posts`). Payload sigue apagado. Tabla nueva `platform_blog_post_translations` (migración `2026_12_11_tanda_c_01_traducciones_del_blog`): una fila por artículo e idioma (`en`, `pt`), el español sigue en `platform_blog_posts`. `{site}` es `kipucontrol` o `rutas-libres`.

| Ruta | Tipo | Qué hace |
|---|---|---|
| `POST /platform/blog/{site}/posts/{id}/preview` | Acción propia | Firma (HMAC con la clave de la app) un enlace de vista previa de 30 minutos para el artículo en cualquier estado. 201 con `token`, `expires_at`, `minutes`, `locales`. Audita `vista_previa`. `platform.blog.manage`, 30/min. |
| `GET /public/blog-preview/{token}` | Lectura de pantalla | El artículo guardado (borrador incluido) para `/software/vista-previa/{token}`, con `?lang=en|pt`. `Cache-Control: no-store` y `X-Robots-Tag: noindex, nofollow`. Firma alterada → 404; vencido → 422 `BLOG-PREVIEW-01`. 60/min. |
| `GET /platform/blog/{site}/posts/{id}/translations` | Lectura de pantalla | Las dos traducciones (traducida o no, título, resumen, texto, palabras, fecha) y el título y palabras del original. |
| `PUT /platform/blog/{site}/posts/{id}/translations/{locale}` | Editar | `title` 10–200, `excerpt` 20–320, `body` opcional (vacío = se muestra el texto en español). Idioma distinto de `en`/`pt` → 422 `BLOG-LANG-01`; sin cambios → 422 `CFG-BR-01`. Audita `traducir` o `editar_traduccion`. |
| `DELETE /platform/blog/{site}/posts/{id}/translations/{locale}` | Eliminar | Quita la traducción. Audita `quitar_traduccion`. |

Cambios en rutas existentes: `GET /public/landing/blog/{slug}` y `GET /showcase/posts/{slug}` aceptan `?lang=en|pt` y devuelven `locale` y `locales` (un idioma sin traducir cae al español). `GET /public/landing/blog` y `GET /showcase/posts` suman `locales` a cada artículo, que la web usa para `hreflang` y para los `xhtml:link` del mapa del sitio.

### Tanda 11 dic · E2: tiempo real y rooming en PDF

Agregado el 11 de diciembre de 2026 (grupo E2). Rutas en `backend/routes/modules/tanda-11dic-e2.php`.

| Ruta | Tipo | Qué hace |
|---|---|---|
| `POST /broadcasting/auth` | Acción propia | Firma la suscripción de Reverb (protocolo Pusher) al canal `private-tenant.{tenant}.user.{user}`. Solo el canal propio del usuario; otro canal → 403 `SEC-BR-12`; `socket_id` mal formado → 422. 60/min. |
| `GET /me/realtime` | Lectura de pantalla | Dice si el tiempo real está encendido (broadcaster `reverb` con clave), el canal del usuario y el evento `notification.created` que refresca la campana. |

Cambio en una ruta existente: `GET /ops/rooming-lists/{id}/document` acepta `?format=pdf` y devuelve la rooming list en PDF con el membrete de la agencia. Audita «Rooming list» con la acción `descargar_pdf`. Sin el parámetro sigue devolviendo el JSON de vista previa.

### Tanda 11 dic · E1: editar claves de API y compras durante la prueba

Agregado el 11 de diciembre de 2026 (grupo E1). Rutas en `backend/routes/modules/tanda-11dic-e1.php` y `backend/routes/platform/tanda-11dic-e1.php`. El contrato trae crear y revocar claves, pero no editarlas; tampoco un ajuste de consola para las compras de pago único de una agencia en prueba.

| Ruta | Tipo | Qué hace |
|---|---|---|
| `PATCH /integrations/api-keys/{code}` | Editar | `name` (3–120), `scopes` (de `ApiDirectory::SCOPES`, al menos uno) e `ips` (máximo 10, IP o CIDR). Exige `admin.api.manage`. Clave revocada o vencida → 422 `API-BR-01`. El token no cambia. Audita «Clave de API» con la acción `editar`. |
| `PATCH /platform/trial-purchases` | Editar | `mode` `cobrar` (por defecto) o `bloquear`. Con `bloquear`, una agencia en prueba que compra una plantilla premium o un paquete de créditos recibe 422 `TRIAL_PURCHASE_BLOCKED`. `GET /platform/trials` devuelve `trial_purchases`. Audita «Facturación» (`compras_en_prueba`). |

Cambios sin ruta nueva:
- PLN-BR-02: `subscriptions.price_locked_until`, `locked_price_month` y `locked_price_year`. Al cambiar el precio de un plan (`PUT`/`PATCH /platform/plans/{code}`), las suscripciones vivas de ese plan conservan el precio anterior 30 días, la agencia recibe el aviso por correo y queda auditado `cambio_condiciones`. `PlatformInvoicer::issue` usa el precio guardado mientras el periodo empiece dentro del plazo.
- Ajustes de agencia nuevos en `PATCH /settings/{section}`: `operations.rest_gap_mode` (`avisar` por defecto, `bloquear`), `policies.converted_status` (`confirmada` por defecto, `pendiente_proveedor`) y `currency.foreign_zero_tax` (`true` por defecto).
- `crm_cases.subject` pasa a `text` y las hojas del libro de reclamaciones guardan `subject`, `description`, `detail`, `request` y `consumer` cifrados (`kc1:`); las rutas devuelven el texto legible.

### Catálogo: orden del carrusel, relacionados y personalización · spec 15 (3 rutas nuevas)

Agregado el 11 de diciembre de 2026 (tanda B, `routes/modules/tanda-11dic-B.php`). El contrato trae `GET`, `POST` y `DELETE` para relacionados y grupos de personalización, pero no una ruta para editarlos; tampoco una para ordenar las fotos de un golpe. Las tres exigen `catalog.products.update`, aceptan `lock_version` (o `If-Match`) y quedan en la auditoría del producto.

| Ruta | Grupo | Equivalente en el contrato o motivo |
| --- | --- | --- |
| `POST /catalog/products/{id}/media/reorder` | Editar, borrar o cambiar estado | Recibe `ids` con todas las fotos del producto en el nuevo orden (cada una una sola vez) y guarda `sort_order`. Arrastrar y soltar en la ficha y en Catálogo › Carruseles. La portada sigue primero. Falta o sobra una foto → 422. |
| `PATCH /catalog/products/{id}/related/{relId}` | Editar, borrar o cambiar estado | Cambia `relation` (Complementario, Alternativo, Upgrade, Cross-sell, Upsell). `relId` es el id de la relación o el código del producto relacionado, igual que el `DELETE` del contrato. |
| `PATCH /catalog/products/{id}/config-groups/{groupId}` | Editar, borrar o cambiar estado | Renombra el grupo y reemplaza sus opciones (2 a 20, `label` y `price_delta`), con la misma validación que el `POST` del contrato. Nombre repetido → 422 `CAT-BR-30`. |

Cambios sin ruta nueva:
- `POST /catalog/products/{id}/media` acepta `wizard` (booleano). Una foto subida desde el asistente de producto queda con `wizard_pending_at` hasta que el paso Contenido se guarda. `catalog:purge-wizard-photos` (cada hora) borra las que siguen pendientes después de 24 horas (decisión 7).
- `PATCH /settings/catalog` (sección nueva `catalog`): `site_min_photos` de 0 a 10, 0 por defecto (decisión 6). Con un mínimo mayor que 0, publicar el canal E-commerce o CMS de un producto activo con menos fotos visibles responde 422 `CAT-BR-29` con `minimum` y `visible`. No afecta a cotizaciones, reservas ni otros canales.
- `GET /catalog/carousels`, `GET /catalog/carousels/{code}` y `GET /catalog/products/form-options` suman `photo_rule` (`recommended` = 3, `minimum`). Cada fila de carrusel suma `for_site`.
- `POST /ai/requests`, `POST /catalog/imports` y `POST /cms/ai/jobs` (textos) ya no llaman a OpenAI dentro de la petición: responden con el pedido en `pending` o `en_cola` y el trabajo `RunAiTask` corre en la cola `ai`. La pantalla consulta el estado con los `GET` que ya existían.
- `GET /catalog/imports/{code}` suma `checks` (etiquetas) y, por producto, `place` y `checks`. `confidence` ya no viene del modelo: es la suma de reglas (nombre 30 %, destino del catálogo 20 %, duración dicha 15 %, precio 25 %, moneda dicha 10 %). La fuente muestra el nombre original del archivo (`source_name`).
- `GET /cms/ai/jobs/{code}` suma `unverified`: cifras de la propuesta que no están en la ficha.

### Sitio web: páginas de fábrica, logo en documentos, secciones libres y SVG · spec 23 (3 rutas nuevas)

Agregado el 11 de diciembre de 2026 (tanda A2, `routes/platform/tanda-11dic-a2.php` y `routes/modules/tanda-11dic-a2.php`). El contrato no trae ajustes para el menú de fábrica de los sitios ni para el uso del logo fuera del sitio.

| Ruta | Grupo | Equivalente en el contrato o motivo |
| --- | --- | --- |
| `GET /platform/settings/site-defaults` | Lectura de pantalla | Páginas visibles de fábrica en sitios nuevos (`nav_visible`, `factory`, `pages`, `updated_at`). Exige `admin.tenant.manage` en la consola. |
| `PUT /platform/settings/site-defaults` | Editar | Recibe `nav_visible` (al menos una página del menú). Sin cambios → 422 `CFG-BR-01`. Audita «Sitios nuevos de las agencias». Se copia a `sys_settings.site_defaults` en el alta; los sitios existentes no cambian (decisión 2). |
| `PUT /admin/site-design/logo-usage` | Editar | `use_in_documents` (booleano, encendido de fábrica, sección `site_logo`). Exige `admin.settings.manage`; audita «Sitio web» › «Logo en documentos y portales» (decisión 4). |

Cambios sin ruta nueva:
- `PUT /admin/site-design/draft` ya no rechaza secciones libres incompletas: guarda y devuelve `issues` (campo → mensaje). `GET /admin/site-design` suma `issues`, `collections` (categorías del catálogo) y `logo_usage`.
- `POST /admin/site-design/publish` responde 422 `SITE-BR-08` con `details.issues` si una sección libre visible está incompleta.
- Secciones libres nuevas: `servicios`, `colecciones` (`category`), `horarios_hoy`, `prensa`, `clientes`, `casos`; los elementos suman `href` (https) e `image_id`. `GET /public/home` suma `kinds`, `collections` y `today`.
- `POST /admin/site-design/images` acepta SVG saneado (sin scripts, eventos, `foreignObject` ni enlaces externos); `GET /public/site/images/{id}` lo sirve con CSP `default-src 'none'; sandbox`, responde 404 para imágenes borradas que no usa la versión publicada y cachea 1 hora (antes 1 día, inmutable).
- Membrete de PDF (`AgencyLetterhead`, `ReportBranding`) y sesiones de los portales de clientes, agencias aliadas y proveedores suman `logo`.
- Tarea `JOB-WEB-6` (`PurgeSiteImages`, diaria 03:20, cola `low`): borra archivo y fila de las imágenes quitadas de la galería hace más de 30 días, salvo las de la versión publicada.

### Consola, seguridad, respaldos y correo de la plataforma · specs 00, 19, 22, 23 (13 rutas nuevas)

Agregado el 11 de diciembre de 2026 (tanda D, `routes/platform/tanda-11dic-D.php` y `routes/modules/tanda-11dic-D.php`). El contrato no trae ajustes de remitente, bloqueo configurable, paquete ARCO de acceso, vista de la papelera ni paquetes de pedidos del asistente.

| Ruta | Grupo | Equivalente en el contrato o motivo |
| --- | --- | --- |
| `GET /platform/settings/mail-sender` | Lectura de pantalla | Nombre del remitente cuando el correo de una agencia sale por la plataforma (`mode`, `modes` con ejemplo, `updated_at`). Exige `admin.tenant.manage`. |
| `PUT /platform/settings/mail-sender` | Editar | `mode`: `agencia_via` (de fábrica, «Agencia vía KipuControl») o `plataforma`. Sin cambios → 422 `CFG-BR-01`. Audita «Nombre del remitente» (decisión 1). |
| `GET /platform/settings/login-lockout` | Lectura de pantalla | Bloqueo por intentos fallidos de la plataforma (`attempts`, `minutes`, `notify`, `limits`). Sin valor guardado rigen `LOGIN_LOCKOUT_*` del `.env`. |
| `PUT /platform/settings/login-lockout` | Editar | `attempts` 3–20, `minutes` 5–1440, `notify` (aviso por correo, encendido de fábrica). Audita cada campo (decisión 12). |
| `GET /platform/ai/request-packs` | Lectura de pantalla | Paquete extra de pedidos del asistente por plan (`requests`, `price`, `active`, `monthly_quota`). Apagados de fábrica. También para el rol Facturación. |
| `PUT /platform/ai/request-packs/{plan}` | Editar | `requests` 10–10000, `price`, `active`. Audita «Paquete de pedidos del asistente». |
| `GET /platform/backups/legacy` | Lectura de pantalla | Volcados `.sql.gz` heredados de `/var/backups/kipucontrol`, solo lectura (nombre, tamaño, fecha, ruta en el servidor). |
| `GET /settings/security/lockout` | Lectura de pantalla | Bloqueo efectivo de la agencia: valores de la plataforma, los propios y los límites. Exige `admin.settings.manage`. |
| `PUT /settings/security/lockout` | Editar | `attempts` y `minutes` (vacío = el de la plataforma); solo endurecen: 422 `CFG-LOCK-01`/`CFG-LOCK-02`. Audita en «Configuración». |
| `GET /admin/trash/{table}/{id}` | Lectura de pantalla | Vista de solo lectura del registro borrado (campos sin secretos ni ids, padres resueltos). Exige `admin.backups.manage`. |
| `GET /crm/clients/{code}/data-exports` | Lectura de pantalla | Paquetes ARCO de acceso del cliente (estado, tamaño, vence). Vence los disponibles pasados los 7 días. |
| `POST /crm/clients/{code}/data-exports` | Acción propia | Arma en la cola (`BuildClientDataExport`, cola `reports`) el ZIP con `datos.json`, `resumen.pdf`, `LEEME.txt` y documentos. `case` opcional (solicitud ARCO del cliente, si no 422 `ARCO-04`); uno a la vez (409 `ARCO-06`); asesores con cartera propia → 403 `ARCO-03`. 202. Audita «Datos del cliente». |
| `GET /crm/data-exports/{id}/download` | Acción propia | URL firmada de 5 minutos; vencido o sin archivo → 410 `ARCO-07`. Audita la descarga. |
| `POST /ai/request-packs/purchase` | Acción propia | Compra el paquete activo del plan (`admin.billing.manage`, `Idempotency-Key`). Lo suma a la suscripción (`ai_request_pack`) y amplía el cupo del mes. Sin paquete a la venta → 422 `AI_PACK_INACTIVE`. |

Cambios sin ruta nueva:
- Roles de consola `soporte` y `facturacion` (`config/access.php` › `platform_roles` y `platform_grants`). Un 403 de la consola lista en `required_permissions` el permiso de Super Admin y los alternativos que darían acceso a esa ruta.
- `POST /ai/requests` y `POST /catalog/imports` con el cupo agotado: 429 `AI_QUOTA_EXCEEDED` ofrece el paquete en `details.offer` solo si está a la venta. `GET /ai/usage` suma `extra` y `pack_offer`.
- Tarea `JOB-IA-3` (`ExpireAiPacks`, diaria 00:15, cola `low`): vence lo que queda de un paquete de créditos de contenido de pago único a los 12 meses (spec 23 IA-06).
- `php artisan cifrado:revisar` también revisa los adjuntos cifrados de mensajes (`--sin-archivos` para omitirlos; `--recifrar` los vuelve a cifrar con la clave actual).

### Tanda del 12 de diciembre, grupo G1: dudas resueltas con ajustes (6 rutas nuevas)

Agregado el 12 de diciembre de 2026.

| Ruta | Tipo | Qué hace |
|---|---|---|
| `GET /platform/landing/comment-notice` | Lectura de pantalla | Consola › Blog › Comentarios › «Aviso por correo»: a quién llega el correo de comentarios pendientes (`moderadores` por defecto, `super_admin` o `nadie`) y cada cuánto como mucho (30 min por defecto). `platform.blog.manage`. |
| `PUT /platform/landing/comment-notice` | Editar, borrar o cambiar estado | Guarda `recipients` y `minutes` (15, 30, 60, 180 o 720). Sin cambios → 422 `CFG-BR-01`. Audita «Aviso de comentarios del blog». `platform.blog.manage`. |
| `GET /platform/landing/newsletter-settings` | Lectura de pantalla | Consola › Boletín › «Próximo boletín»: nota del mes, artículos por boletín (6 por defecto, hasta 10) y el último envío. `admin.tenant.manage`. |
| `PUT /platform/landing/newsletter-settings` | Editar, borrar o cambiar estado | Guarda `note` (hasta 1000 caracteres, se borra al enviarse) y `max_posts`. Sin cambios → 422 `CFG-BR-01`. Audita «Boletín de KipuControl». `admin.tenant.manage`. |
| `GET /platform/showcase/billing-policy` | Lectura de pantalla | Consola › Vitrina › «Cobro»: qué pasa con las reservas por asistente sin marcar al cierre del mes (`cobrar` por defecto o `esperar`). `admin.tenant.manage`. |
| `PUT /platform/showcase/billing-policy` | Editar, borrar o cambiar estado | Guarda `unmarked`. Sin cambios → 422 `CFG-BR-01`. Audita «Cobro de la vitrina». `admin.tenant.manage`. |

Cambios en rutas existentes: `PUT /settings/incoming-mail` acepta `first_days` (1, 2, 3, 7, 14 o 30; 2 por defecto) y `GET` lo devuelve. `PATCH /settings/operations` acepta `portal_doc_notify` y `portal_doc_replace`; `PATCH /settings/currency`, `cancel_note_total_reason`, `cancel_note_partial_reason` y `cancel_note_unaccepted`; `PATCH /settings/catalog`, `dynamic_rule_names_b2b`. `PATCH /treasury/settings` acepta `refund_fee_mode`. La subida de un documento de viaje desde el portal responde 409 `DOC-PORTAL-APPROVED` si ya estaba aprobado y la agencia no permite reemplazarlo; cancelar una reserva responde 409 `FIN-BR-41` si la agencia pide esperar al OSE. Las ofertas de aéreo y hotel de una cotización vencida responden 422 `QUOTE_NOT_EDITABLE` al agregar o retener.

### Tanda del 12 de diciembre, grupo G3: recorrido del producto (5 rutas nuevas)

Agregado el 12 de diciembre de 2026. Alimentan la sección libre `mapa_rutas` del sitio (spec 23 §13.4).

| Ruta | Tipo | Qué hace |
|---|---|---|
| `GET /catalog/products/{code}/route-stops` | Lectura de pantalla | Ficha del producto › Operación › Recorrido: paradas en orden (nombre, latitud y longitud opcionales) y el máximo (30). `catalog.products.view`. |
| `POST /catalog/products/{code}/route-stops` | Crear | Agrega una parada al final. Más de 30 → 422 `CAT-RT-01`; producto archivado → 409. Sube `lock_version` del producto y audita «Producto» `modificar`. `catalog.products.update`. |
| `PATCH /catalog/products/{code}/route-stops/{stop}` | Editar, borrar o cambiar estado | Cambia nombre y coordenadas (las dos o ninguna). `catalog.products.update`. |
| `DELETE /catalog/products/{code}/route-stops/{stop}` | Editar, borrar o cambiar estado | Quita la parada y renumera. `catalog.products.update`. |
| `POST /catalog/products/{code}/route-stops/reorder` | Editar, borrar o cambiar estado | Recibe `ids` con todas las paradas en el nuevo orden; lista incompleta → 422 `CAT-RT-02`. `catalog.products.update`. |

Cambios en rutas existentes: `GET /public/home` (sitio público) devuelve `routes` (productos publicados con dos paradas o más) y el estudio de diseño, `routes` para elegir el producto de la sección. `PATCH /platform/settings/oauth` (nueva sección de `PATCH /platform/settings/{section}`) guarda `code_minutes`, `access_minutes` y `refresh_days`. `PATCH /settings/operations` acepta `qr_requires_in_progress`; con él encendido, `POST /ops/checkin/scan` responde 409 `OPS-BR-50` si el servicio no está en curso. `scan` y `manifest` responden 403 `RULE_NOT_IN_PLAN` si la agencia apagó R-QR-CHECKIN y el plan la incluye. La verificación de dominios del widget acepta el TXT también en `_kipucontrol.<dominio>`.

### Tanda del 12 de diciembre, grupo G2: blog de la agencia con categorías e idiomas, idioma del cliente (11 rutas nuevas)

Agregado el 12 de diciembre de 2026. Reusan el modelo del blog de la consola: tabla de traducciones aparte (`cms_content_translations`) y categorías propias de cada agencia (`cms_categories`, con RLS).

| Ruta | Tipo | Qué hace |
|---|---|---|
| `GET /cms/categories` | Lectura de pantalla | Canales › Blog › Categorías: categorías activas y archivadas con sus artículos y publicados. `channels.cms.publish`. |
| `POST /cms/categories` | Crear | `name`, `name_en`, `slug` (se arma del nombre si viene vacío), `description`, `sort_order`. Dirección repetida → 409 `CMS-CAT-01`; sin letras ni números → 422 `CMS-CAT-04`. Audita «Categoría del blog» `crear`. `channels.cms.publish`. |
| `PATCH /cms/categories/{id}` | Editar, borrar o cambiar estado | Mismos campos y `lock_version` (otra versión → 409 `VERSION_CONFLICT`). Sin cambios → 422 `CFG-BR-01`. Audita `editar`. |
| `DELETE /cms/categories/{id}` | Editar, borrar o cambiar estado | Archiva: deja de verse como filtro y no se elige en artículos nuevos; los artículos la conservan. Ya archivada → 409 `CMS-CAT-02`. Audita `archivar`. |
| `POST /cms/categories/{id}/restore` | Editar, borrar o cambiar estado | Restaura una categoría archivada (no archivada → 409 `CMS-CAT-03`). Audita `restaurar`. |
| `GET /cms/contents/{code}/translations` | Lectura de pantalla | Tarjeta «Idiomas del artículo»: el español como idioma principal y cada idioma del sitio (hoy inglés) con su traducción. `channels.cms.publish`. |
| `PUT /cms/contents/{code}/translations/{locale}` | Editar, borrar o cambiar estado | Guarda `title`, `seo_title`, `seo_description` y `body` de la traducción. Idioma que no es del sitio → 422 `CMS-LANG-01`. Audita «Contenido CMS» `traducir` o `editar_traduccion`. |
| `DELETE /cms/contents/{code}/translations/{locale}` | Editar, borrar o cambiar estado | Quita la traducción; la dirección con `?lang` vuelve a mostrar el español. Audita `quitar_traduccion`. |
| `GET /portal/client/locale` | Lectura de pantalla | Portal del pasajero: idioma con el que se muestra (`locale`), el elegido por el cliente (`preferred`) y los disponibles. Solo experiencia de portal (`portal.*`). |
| `PUT /portal/client/locale` | Editar, borrar o cambiar estado | Selector ES/EN del portal: guarda `crm_clients.preferred_locale`, que también decide el idioma de sus correos. Sin cambios → 422 `CFG-BR-01`. 20 por minuto. Audita «Cliente» `cambiar_idioma`. |
| `GET /public/post-categories` | Lectura de pantalla | Sitio público: categorías activas con artículos publicados (nombre en el idioma del visitante), para los filtros del blog. |

Cambios sin ruta nueva:
- `GET /public/posts` acepta `?category=<slug>`; cada artículo trae `category` (`slug`, `name`), `locale` (idioma del texto servido) y `locales` (idiomas publicados). `GET /public/posts/{slug}` aplica la traducción del idioma del visitante y prioriza los relacionados de la misma categoría. El mapa del sitio anuncia en hreflang solo los idiomas traducidos de cada artículo.
- `POST /cms/contents` y `PATCH /cms/contents/{code}` aceptan `category_id` (categoría archivada → 422 `CMS-CAT-05`); `GET /cms/contents` devuelve `category_id`, `category`, `translations`, y en el resumen `categories` y `locales`.
- `PATCH /settings/general` acepta `client_locale` (`es` por defecto, `en` o `pais`); `GET /settings` lo ofrece en `options.client_locales`. Decide el idioma del portal del pasajero y de los correos al cliente cuando el cliente no eligió uno (`crm_clients.preferred_locale`, que se llena al comprar en el sitio o con el selector del portal). Los correos internos siguen en español.

### Tanda del 13 de diciembre, grupo H4: liquidaciones del marketplace (4 rutas nuevas)

Agregado el 13 de diciembre de 2026. Cierran el marketplace B2B de la spec 19 (SC-11 y la máquina de estados «Venta marketplace»: `confirmada → liquidada`, cierre mensual). Nueva tabla de plataforma `platform_marketplace_settlements` (sin `tenant_id`, sin privilegios para `app_role`) y columna `platform_marketplace_orders.settlement_id`.

| Ruta | Tipo | Qué hace |
|---|---|---|
| `GET /marketplace/settlements` | Lectura de pantalla | Canales › Marketplace B2B › Ventas y liquidaciones: liquidaciones donde la agencia vende o revende, con sus ventas, su reserva en la agencia, el saldo de las cuentas por cobrar (vendedor) o por pagar (revendedor) y, solo al vendedor, la tarifa de plataforma y su estado. Trae el periodo vigente y la fecha del próximo cierre. `channels.marketplace.manage`. |
| `GET /platform/marketplace/settlements` | Lectura de pantalla | Consola › Marketplace: todas las liquidaciones con vendedor, revendedor, tarifa, estado de la tarifa y factura; ventas confirmadas por liquidar y agencias con publicaciones. `admin.tenant.manage`. |
| `GET /platform/marketplace/settings` | Lectura de pantalla | Ajustes de la plataforma: `fee_pct` (1 %), `period` (`mensual`), `min_fee` (S/ 0) y `fee_invoice` (`suscripcion`), con valores de fábrica y opciones. `admin.tenant.manage`. |
| `PUT /platform/marketplace/settings` | Editar, borrar o cambiar estado | Guarda los cuatro ajustes. Sin cambios → 422 `CFG-BR-01`. Audita «Marketplace» `actualizar` por cada ajuste. La tarifa nueva se aplica a las alianzas que se soliciten desde entonces; las vigentes conservan la suya. `admin.tenant.manage`. |

Cambios en rutas existentes:
- `POST /marketplace/listings`, `POST /marketplace/partnerships`, `POST /marketplace/orders`, `PATCH /marketplace/listings/{id}` con `status=publicado` y `POST /marketplace/partnerships/{id}/decide` cuando activa la alianza responden 409 `MKT-OPT-IN` si la agencia no activó el canal «Marketplace entre agencias» en Configuración › Canales (apagado por defecto). Apagarlo pausa sus publicaciones (`PATCH /settings/channels` devuelve el aviso en `meta.warnings`). La venta queda rechazada si la agencia que vende salió del marketplace.
- `POST /marketplace/partnerships` guarda `platform_fee_pct` con la tarifa vigente de la consola.
- `GET /marketplace/listings` devuelve `joined`, `default_commission_pct` y `platform_fee_pct`; `GET /marketplace/orders` y la venta devuelven `settlement` (código de la liquidación).
- `PATCH /settings/catalog` acepta `marketplace_commission_pct` (0 a 40, 15 por defecto: comisión sugerida al publicar) y `marketplace_credit_days` (0 a 90, 15 por defecto: plazo de las ventas a crédito).
- La venta ya no reparte la cuenta por cobrar del vendedor en anticipo y saldo: crea una sola de tipo `b2b` por el neto, con el vencimiento de la alianza (prepago: 7 días antes del viaje; crédito: el viaje más los días de crédito del vendedor). La reserva espejo del revendedor lleva como proveedor a la agencia que vende (se crea en su catálogo por RUC, tipo `Operador`) y genera su cuenta por pagar con el mismo monto y vencimiento.

### Tanda del 13 de diciembre, grupo H2: escáner QR sin conexión (1 ruta nueva)

Agregado el 13 de diciembre de 2026. Spec 05 PROC-058 (modo sin conexión de la app del operador) y spec 19 SC-14 (escáner).

| Ruta | Tipo | Qué hace |
|---|---|---|
| `GET /mobile/operator/scan-manifest` | Lectura de pantalla | App del operador: pases de los servicios del día del guía o conductor (huella SHA-256 del token, pasajero, estado, hora de ingreso y deslinde), `valid_until` al cierre del día y `enabled` según el ajuste `qr_offline` de la agencia (apagado: lista vacía). Nunca devuelve el token. R-QR-CHECKIN apagada → 403 `RULE_NOT_IN_PLAN`. `operations.view` y `operations.checkin`, solo experiencia móvil. 30 por minuto. |

Cambios en rutas existentes: `POST /mobile/operator/sync` y `POST /mobile/operator/actions` aceptan el tipo `checkin_scan` (`payload.token`): marca el pase como usado con la hora del teléfono, registra el check-in de la asignación y audita «Check-in» con la marca `offline`. Pase ya usado → `conflict_resolved` `MOB-BR-06` conservando la hora más temprana (audita `checkin_duplicado`); pase desconocido, de otro servicio, anulado, de otro día, sin deslinde, sin servicio en curso (si la agencia lo exige) o con R-QR-CHECKIN apagada → `rejected` con su código. En `ops_sync_actions` se guarda la huella del token, no el token. `PATCH /settings/operations` acepta `qr_offline` (encendido por defecto). Rutas con llave de API: la cuota mensual se cuenta en Redis por día (agencia y llave) y responde también `X-Quota-Reset`; `GET /admin/api` devuelve `calls_today`.

### Tanda del 13 de diciembre, grupo H3: métricas de campañas, automatizaciones y carritos (5 rutas nuevas)

Agregado el 13 de diciembre de 2026. Spec 14 (MKT-BR-10 atribución last-touch, detalle de campaña con embudo y conversiones) y spec 19 (recuperación: «recuperados»). Tablas nuevas `mkt_tracking_events` (aperturas, clics, entregas, rebotes y quejas por mensaje) y `mkt_email_blocks` (direcciones bloqueadas); columnas de entrega y seguimiento en `mkt_automation_enrollments` y `mkt_recovery_attempts`; sección `marketing` en `sys_settings`.

| Ruta | Tipo | Qué hace |
|---|---|---|
| `GET /marketing/measurement` | Lectura de pantalla | Marketing › Campañas › Medición: `attribution_days` (30), `own_tracking` (`correo_agencia`), `automated_opens` (`separar`), `soft_bounce_limit` (3) y `cart_abandoned_minutes` (60), con valores de fábrica, opciones, `lock_version` y direcciones bloqueadas. `marketing.campaigns.manage`. |
| `PUT /marketing/measurement` | Editar, borrar o cambiar estado | Guarda los ajustes (rangos 1–90, 1–10, 15–1440). Sin cambios → 422 `CFG-BR-01`; versión vieja → 409 `VERSION_CONFLICT`. Audita «Configuración» `marketing.<ajuste>` `actualizar`. `marketing.campaigns.manage`. |
| `DELETE /marketing/email-blocks/{id}` | Editar, borrar o cambiar estado | Desbloquea una dirección (204). Audita «Correo bloqueado» `desbloquear`. 404 si no está bloqueada. `marketing.campaigns.manage`. |
| `GET /public/messages/open/{token}` | Pública | Píxel de apertura de automatizaciones (`a.`) y recuperación (`r.`), token HMAC con la agencia y el mensaje. Siempre responde el GIF; las aperturas automáticas (Apple Mail, filtros) se anotan aparte. |
| `GET /public/messages/click/{token}` | Pública | Clic firmado: anota el clic y redirige solo a un enlace guardado del mensaje (http/https). Token o índice inválido → 404. |

Cambios en rutas existentes:
- `POST /webhooks/providers/ses` acepta además el formato de Amazon SNS (`SubscriptionConfirmation` y `Notification` con el evento de SES dentro). La firma se valida con la interfaz `SnsMessageVerifier` (hoy la implementación `fake`, HMAC con el secreto `ses` de la consola; `SES_EVENTS_VERIFIER=aws` cuando se conecte la cuenta real). Procesa entrega, rebote definitivo (bloquea la dirección), rebote temporal (bloquea al llegar al límite), queja (bloquea y revoca el consentimiento de email, audita «Consentimiento» `baja_email`), rechazo, y apertura/clic del proveedor solo con `own_tracking=nunca`. Idempotente por `MessageId` de SNS. El formato simplificado anterior sigue igual.
- `GET /marketing/campaigns/{code}` devuelve `totals` (enviados, entregados, fallidos, rebotes, quejas, bajas, respuestas, aperturas y clics únicos/totales/automáticos, clics por enlace y tasas) y `attribution` completa: `reservations`, `leads`, `promo_uses`, `revenue` (texto decimal en soles), `items[].total_pen` (texto) y `lead_items`. Atribución last-touch con ventana configurable.
- `GET /marketing/campaigns` devuelve `kpis.revenue` como texto decimal, `kpis.leads` y `kpis.window_days`.
- `GET /marketing/automations` devuelve `metrics` por automatización (enviados, suprimidos, entregados, abiertos, clics, rebotes, reservas e ingreso atribuidos o respuestas de encuesta, tasas) y `summary`.
- `GET /marketing/recovery-flows` devuelve `funnels` (carritos y cotizaciones: abandonados, identificados, contactados, abiertos, clics, recuperados e ingreso en soles), `steps` por flujo e intento, y `recovered_amount` en soles con el tipo de cambio de cada reserva.
- Los envíos de automatizaciones y recuperación guardan dirección, id del proveedor y estado de entrega por mensaje; una dirección bloqueada no recibe envíos comerciales (`ContactBook` la deja sin email).

### Fase 1, grupo S: salidas compartidas (9 rutas nuevas)

Agregado el 12 de diciembre de 2026. Incidencia 18 de la Actualización 2.0: un tour o traslado de modalidad Compartido reúne varias reservas en una salida con un vehículo, un guía y una lista de pasajeros. Los servicios privados no cambian.

| Ruta | Tipo | Qué hace |
|---|---|---|
| `GET /ops/shared-departures` | Lectura de pantalla | Operaciones › Salidas compartidas: salidas de los últimos 30 días y futuras (sin canceladas) con producto, fecha, hora, idioma, pasajeros, aforo, mínimo, reservas, recursos y estado de recursos; `kpis` (hoy, sin recursos, sobre el aforo, bajo el mínimo, pasajeros) y `can`. `shared_cost` solo con `finance.profitability`. `operations.view`. |
| `GET /ops/shared-departures/{code}` | Lectura de pantalla | Detalle: miembros (reserva, servicio, orden, pax, estado y `cost_share` con `finance.profitability`), lista única de pasajeros con su reserva y check-in, salidas destino para mover, opciones de recursos e idiomas. 404 si no existe o es de otra agencia. `operations.view`. |
| `PATCH /ops/shared-departures/{code}` | Editar, borrar o cambiar estado | Edita estado (`abierta` o `cerrada`), `min_pax` (1–200), idioma, punto de encuentro, `shared_cost` y moneda, notas. Audita «Salida compartida» `editar`, `cerrar` o `reabrir` por campo. Salida en curso, completada o cancelada → 409 `OPS-BR-29`. `operations.assign`. |
| `POST /ops/shared-departures/{code}/validate` | Acción propia | Vista previa de la asignación de recursos a toda la salida: `blocks`, `warnings`, `ready`, `offers` (dividir y hasta 3 vehículos con asientos suficientes) y `context`. `operations.assign`. |
| `PUT /ops/shared-departures/{code}/resources` | Editar, borrar o cambiar estado | Asigna guía, conductor y vehículo una vez a la salida y los copia a sus asignaciones. Choque de horario → 409 `OPS-BR-21`; aforo, idioma o pasajeros por guía son avisos (422 `OPS-BR-28` sin `ack_warnings`). Audita «Salida compartida» `asignar` y avisa una vez a cada recurso. `operations.assign`. |
| `POST /ops/shared-departures/{code}/release` | Editar, borrar o cambiar estado | Libera los recursos de la salida y de sus asignaciones. Audita `liberar`. `operations.assign`. |
| `POST /ops/shared-departures/{code}/confirm` | Editar, borrar o cambiar estado | Registra la confirmación de los recursos para todas las asignaciones asignadas; devuelve cuántas. Audita `confirmar_recurso`. `operations.assign`. |
| `POST /ops/shared-departures/{code}/split` | Acción propia | Divide la salida: las asignaciones elegidas pasan a una salida nueva del mismo producto, fecha y hora, sin recursos (201 con el código nuevo). Elegirlas todas → 422 `OPS-BR-30`. Audita `dividir`. `operations.assign`. |
| `PUT /ops/assignments/{assignment}/shared-departure` | Editar, borrar o cambiar estado | Mueve una asignación a otra salida viva del mismo producto, fecha y tipo (`departure`), o la deja como servicio privado (`departure: null`, ya no se vuelve a unir sola). Destino con aforo lleno, otra hora u otro idioma → 422 `OPS-BR-28` sin `ack_warnings`. Audita `mover` o `desenganchar`. `operations.assign`. |

Cambios en rutas existentes: `GET /ops/orders/{code}` y `GET /ops/assignments` devuelven `shared_departure` (código y pasajeros) por asignación; `POST /ops/assignments/{id}/validate`, `PUT /ops/assignments/{id}/resources` y `POST /ops/assignments/{id}/release` sobre una asignación de salida compartida actúan sobre toda la salida. `GET /mobile/operator/bootstrap` y el detalle del servicio devuelven `departure` (código, pasajeros, aforo, punto de encuentro y reservas de la salida) y el punto de encuentro de la salida; finalizar exige un check-in y una evidencia en toda la salida. `GET /finance/profitability/reservations` suma a cada reserva su parte del costo compartido (`shared_cost_pen`). `PATCH /settings/operations` acepta `shared_auto_join` y `shared_split_language` (encendidos por defecto) y `shared_cutoff_hours` (0–240, 48 por defecto).

### Fase 2, grupo D: hoja de ruta y documentos en el idioma del pasajero (3 rutas nuevas)

Agregado el 12 de diciembre de 2026. Incidencias 19 y 20 de la Actualización 2.0.

| Ruta | Tipo | Qué hace |
|---|---|---|
| `GET /ops/shared-departures/{code}/route-sheet` | Documento | Hoja de ruta de la salida compartida (PDF con `Accept: application/pdf`; si no, datos del documento con URL temporal): cabecera operativa y lista de recojo agrupada por hotel y ordenada por hora. Audita «Hoja de ruta» `generar` cuando se crea una versión nueva. 404 si no existe o es de otra agencia. `operations.view`. |
| `GET /ops/assignments/{assignment}/route-sheet` | Documento | Hoja de ruta de un servicio privado; si la asignación pertenece a una salida compartida, devuelve la de la salida. `operations.view`. |
| `PUT /ops/assignments/{assignment}/pickup` | Editar, borrar o cambiar estado | Fija `pickup_point` (hasta 200), `pickup_address` (hasta 200) y `pickup_time` (`HH:MM`) de la reserva en esa asignación; vacíos vuelven a la regla automática (sitio, hotel de esa noche, punto de encuentro). Asignación completada o cancelada → 409 `ASSIGNMENT_STATE`. Audita «Asignación» `editar_recojo`. `operations.assign`. |

Cambios en rutas existentes: `GET /ops/orders/{code}` y `GET /ops/assignments` devuelven `pickup` (punto, dirección y hora fijados por operaciones) por asignación; `GET /ops/shared-departures/{code}` devuelve `pickup` por miembro con el recojo resuelto y su origen; `GET /mobile/operator/bootstrap` y el detalle del servicio devuelven las reservas de la salida en el orden de recojo con su `pickup`. `GET /documents/{id}/download` acepta hojas de ruta (`operations.view`). Los PDF de voucher e itinerario (staff, portales, B2B y tienda) salen en el idioma del cliente cuando el ajuste `docs_client_locale` de `PATCH /settings/operations` está encendido (por defecto); el nombre del archivo lleva `-en` o «itinerary» en inglés.

### Fase 2, grupo C: lead ligero, actividades ya ocurridas y primera respuesta (3 rutas nuevas)

Agregado el 12 de diciembre de 2026. Incidencias 26, 27 y 33 de la Actualización 2.0. Sección `crm_leads` en `sys_settings`; columna `crm_activities.kind` (`programada` o `registrada`); valor `sin_clasificar` en canal, fuente e interés del lead; trabajo programado `JOB-LEAD-1` cada 5 minutos.

| Ruta | Tipo | Qué hace |
|---|---|---|
| `GET /crm/lead-settings` | Lectura de pantalla | CRM › Leads › Ajustes: `capture_mode` (`minimo`), `sla_enabled` (sí), `dispatch_minutes` (60), `response_minutes` (120), `escalate` (sí) y `channel_minutes` por canal, con valores de fábrica, opciones, límites (5–2880), `lock_version` y `can.manage`. `crm.leads.view`. |
| `PUT /crm/lead-settings` | Editar, borrar o cambiar estado | Guarda los ajustes. Canal que no existe → 422 `CRM-BR-01`; sin cambios → 422 `CFG-BR-01`; versión vieja → 409 `VERSION_CONFLICT`. Audita «Configuración» `crm_leads.<ajuste>` `actualizar`. `crm.records.reassign`. |
| `GET /crm/lead-response-times` | Lectura de pantalla | Mediana de la primera respuesta (asignación → primer contacto) y del despacho (registro → asignación) en 7, 30 o 90 días (`days`, 30 por defecto), por asesor y por canal; sin duplicados. Un asesor sin `crm.records.reassign` ve solo lo suyo. `crm.leads.view`. |

Cambios en rutas existentes:
- `POST /crm/leads` y `PATCH /crm/leads/{code}`: canal, fuente e interés son opcionales con `capture_mode=minimo` (por defecto) y se guardan como `sin_clasificar`; con `completo` vuelven a ser obligatorios (CRM-BR-01). La spec 01 pedía los cuatro campos; la incidencia 26 lo cambia y el ajuste permite volver a la regla anterior.
- `POST /crm/leads/{code}/qualify` acepta `channel`, `source` e `interest`; calificar (también con `POST /crm/leads/{code}/status` a `calificado`) un lead sin clasificar → 409 `LEAD_UNCLASSIFIED` con `missing`. Fusionar completa la clasificación desde el lead absorbido.
- `GET /crm/leads` y `GET /crm/leads/{code}` devuelven `unclassified` (campos que faltan) y `response_clock` (etapa `despacho` o `respuesta`, inicio, vencimiento, minutos del plazo, `late`, `escalated`; `null` si ya hubo contacto o el lead está cerrado).
- `POST /crm/activities` acepta `kind=registrada` para una actividad que ya pasó: `type`, `result` (obligatorio), `occurred_at` o `ago_minutes` (hasta 30 días atrás; futuro → 422 `OCCURRED_IN_FUTURE`, más antiguo → 422 `OCCURRED_TOO_OLD`) y la relación. Nace completada, sin recordatorio, audita «Actividad» `registrar` y, si es llamada, WhatsApp, correo o reunión sobre un lead, fija su primer contacto y lo pasa a contactado. `kind=programada` (por defecto) acepta `previous_code` para encadenar el seguimiento. Las actividades devuelven `kind`.

### Fase 2, grupo Q: cadencia de seguimiento de la cotización enviada (6 rutas nuevas)

Agregado el 12 de diciembre de 2026. Incidencia 35 de la Actualización 2.0. Tablas `quote_follow_ups` y `quote_follow_up_steps` (RLS estricto); sección `quote_follow_up` en `sys_settings`; trabajo programado `JOB-COT-1` cada 30 minutos. Enviar o reenviar una cotización (`POST /quotes/{code}/send`) programa la cadencia; la recuperación de Crecimiento ya no toma cotizaciones que tienen cadencia propia.

| Ruta | Tipo | Qué hace |
|---|---|---|
| `GET /quotes/{code}/follow-up` | Lectura de pantalla | Estado de la cadencia (`activa`, `pausada`, `detenida`, `completada`, `sin_iniciar`, `apagada`), situación (`no_vista` o `vista`), pasos hechos con su actividad y recordatorio, plan de los que faltan y motivo de corte. `quotes.view`. |
| `POST /quotes/{code}/follow-up/pause` | Editar, borrar o cambiar estado | Pausa la cadencia con nota opcional (≤ 300). Si no está activa → 409 `QTE-FU-01`. Audita «Cotización» `seguimiento_pausado`. `quotes.send`. |
| `POST /quotes/{code}/follow-up/resume` | Editar, borrar o cambiar estado | Reanuda una cadencia pausada (409 `QTE-FU-01` si no lo está). Audita `seguimiento_reanudado`. `quotes.send`. |
| `POST /quotes/{code}/follow-up/stop` | Editar, borrar o cambiar estado | Corta la cadencia con motivo «asesor» y nota opcional. Audita `seguimiento_detenido`. `quotes.send`. |
| `GET /settings/quote-follow-up` | Lectura de pantalla | Ajustes con valores de fábrica (`enabled` sí, `first_days` 2, `repeat_days` 3, `max_steps` 2, `client_reminders` no, `unseen_channel` `otro`, `seen_channel` `mismo`, textos), límites, variables, si el correo sale por la plataforma y si WhatsApp está listo. `admin.settings.manage`. |
| `PUT /settings/quote-follow-up` | Editar, borrar o cambiar estado | Guarda los ajustes. Sin cambios → 422 `CFG-BR-01`; versión vieja → 409 `STALE_VERSION`; el propósito (servicio) no se acepta del cliente. Audita «Configuración» `quote_follow_up.<ajuste>`. `admin.settings.manage`. |

### Fase 3, grupo P: plugin de WordPress del widget (5 rutas nuevas)

Agregado el 15 de diciembre de 2026. Incidencia 30 de la Actualización 2.0. Columnas nuevas `channel_widget_config.plugin_key_*` (huella SHA-256 de la clave de conexión) y `channel_widget_domains.verify_method`, `plugin_version`, `plugin_seen_at`; funciones `app_resolve_wordpress_key(char)` y `app_widget_domain_owner(varchar)` (security definer, dueñas `platform_role`). Adaptador `SiteProbe` (`http` lee el token del sitio con IP pública fijada, sin redirecciones y con 8 s de espera; `fake` en pruebas, `SITE_PROBE`). El plugin vive en `integrations/wordpress/rutamatriz/` y su ZIP reproducible en `backend/resources/integraciones/wordpress/`.

| Ruta | Tipo | Qué hace |
|---|---|---|
| `POST /channels/widget/wordpress/key` | Acción propia | Genera o regenera la clave de conexión del plugin (`wpk1.<API en base64url>.<secreto de 40>`); la devuelve completa una sola vez en `code` y guarda solo su huella y los últimos 4 caracteres. La anterior deja de servir al instante. Audita «Widget web» `crear_clave` o `regenerar_clave`. Sin widget configurado → 409 `WEB-BR-01`. `channels.ecommerce.manage`. |
| `DELETE /channels/widget/wordpress/key` | Editar, borrar o cambiar estado | Revoca la clave. Sin clave activa → 409 `WEB-BR-05`. Audita `revocar_clave`. Los dominios ya verificados siguen. `channels.ecommerce.manage`. |
| `GET /channels/widget/wordpress/plugin` | Documento | Descarga `rutamatriz-<versión>.zip`. Sin paquete en el servidor → 404. `channels.ecommerce.manage` o `admin.api.manage`. |
| `POST /public/wordpress/connect` | Acción propia | La llama el plugin con `Authorization: Bearer <clave>`, `site_url` y `plugin_version`. Registra el dominio (`cms` WordPress, pendiente, token TXT) o actualiza su último contacto, y responde la configuración del widget: nombre del producto, agencia, clave pública, scripts, host, valores predeterminados, productos publicados, categorías, estado y token del dominio y última versión del plugin. Clave inválida o revocada, o agencia suspendida → 401 `WP_KEY_INVALID`; plan sin e-commerce → 403 `FEATURE_NOT_IN_PLAN`; IP, localhost o URL inválida → 422 `WP_SITE_URL_INVALID`; dominio verificado por otra agencia → 409 `WP_DOMAIN_TAKEN`. 30/min. |
| `POST /public/wordpress/verify` | Acción propia | Lee `<site_url>/?rest_route=/rutamatriz/v1/verificacion` y, si el token coincide, deja el dominio verificado con `verify_method = plugin` (audita «Dominio del widget» `verificar` con origen `plugin`). Si no responde o publica otro token, sigue pendiente y `message` dice por qué. Sitio no conectado → 409 `WP_NOT_CONNECTED`. 10/min. |

Cambios en rutas existentes: `GET /channels/widget` devuelve `wordpress` (paquete, clave activa con su pista y autor, sitios con el plugin, versión, último contacto y si está desactualizado) y cada dominio trae `verify_method`, `plugin_version` y `plugin_seen_at`. La verificación por TXT guarda `verify_method = dns`. Los cargadores `kipucontrol.js` y `kipucontrol-widget.js` guardan en `sessionStorage` (`kc_attribution`) los utm, el clic y la procedencia externa de la visita y los usan si la página del widget no los trae.

### Fase 3, grupo W: suscripciones de webhooks para Zapier y Make (5 rutas nuevas)

Agregado el 15 de diciembre de 2026. Incidencias 31 y 32 de la Actualización 2.0. Columnas nuevas `integration_webhooks.origin` (`panel`, `api`, `zapier`, `make`), `api_key_id` y `oauth_client_id`. Eventos nuevos `lead.assigned`, `lead.qualified`, `lead.converted`, `lead.discarded`, `opportunity.stage_changed`, `opportunity.won` y `opportunity.lost`; `lead.created` sale por cualquier vía (panel, API, sitio, widget, contacto) con el origen completo. `reservation.cancelled`, `payment.applied` y `voucher.issued` ya llegan al outbox. Las cabeceras de firma no cambian. Una suscripción deja de recibir eventos cuando su llave se revoca o vence, o cuando su app OAuth o su token dejan de valer; revocar la llave la deshabilita y no se puede reanudar. Todas aceptan llave de API (`qts_live_`/`qts_test_`) o token OAuth. Las definiciones de Zapier y Make viven en `integrations/zapier/` e `integrations/make/`.

| Ruta | Tipo | Qué hace |
|---|---|---|
| `GET /integrations/connection` | Lectura de pantalla | Prueba de la conexión: agencia, nombre del producto, versión de la API, credencial (tipo, código, nombre, entorno, alcances) y eventos. Cualquier llave válida. |
| `GET /integrations/hook-subscriptions/samples` | Lectura de pantalla | Hasta 3 muestras del evento pedido (`?event=`): entregas reales si las hay, si no armadas con registros de la agencia y `sample: true`. Evento inválido → 422. `admin.api.manage`, alcance `webhooks:manage`. |
| `POST /integrations/hook-subscriptions` | Acción propia | Suscripción REST hook: `target_url` (https), `event`, `platform` (`api`, `zapier`, `make`) y `label` (≤ 80). Crea el webhook ligado a la llave o la app OAuth y devuelve `id`, `event`, `target_url`, `platform` y `secret`. Cuenta para el límite de webhooks del plan. Audita «Webhook» `suscribir`. `admin.api.manage`, alcance `webhooks:manage`. |
| `DELETE /integrations/hook-subscriptions/{code}` | Editar, borrar o cambiar estado | Baja de la suscripción; si ya se dio de baja no hace nada. Un webhook creado en el panel → 404. Audita `eliminar`. `admin.api.manage`, alcance `webhooks:manage`. |
| `GET /crm/client-lookup` | Lectura de pantalla | Busca clientes por `email` y/o `document` (con `doc_type` opcional), hasta 5. Sin ninguno → 422. `crm.clients.manage` o `finance.receivables`, alcance `crm:read`. |

Cambios en rutas existentes: `GET /admin/api` devuelve `events` con grupo y cuándo sale cada uno, y cada webhook trae `origin` y `origin_label`. Con llave también se puede llamar `GET /crm/catalogs` (`crm:read`) y `POST /crm/activities` (`crm:write`, que ahora incluye `crm.activities.manage`); una actividad creada con llave queda a nombre del dueño del registro ligado. Crear un lead con `duplicate_resolution` y sin coincidencias ya no da 500.
