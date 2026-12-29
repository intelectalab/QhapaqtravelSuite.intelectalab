# Índice de endpoints — KipuControl API v2.10.0

> Generado por `build_openapi.py` desde la §6 de las 25 especificaciones. No editar a mano.

## Resumen

- **Operaciones únicas (método + ruta):** 1856 (de 1895 filas expandidas en las §6; 39 repeticiones deduplicadas).
- **Paths:** 1523 · **Esquemas de tabla (§3):** 192 (de 192 tablas detectadas).
- **Por método:** GET 707 · POST 788 · PUT 124 · PATCH 132 · DELETE 105
- **Idempotency-Key:** 216 obligatorias · 3 recomendadas · 10 webhooks (idempotentes por id de evento del proveedor, sin header).
- **If-Match (lock_version):** 253
- **Autenticación:** customer 17 · platform 237 · public 170 · sanctum 1420 · verify-token 1 · webhook 11
- **Listados con parámetros estándar** (`filter`, `sort`, `include`, `page[size]`, `page[cursor]`): 170
- **Aceptan API key / OAuth del tenant (scopes):** 35

| Fase | Operaciones | GET | POST | PUT | PATCH | DELETE |
|---|---:|---:|---:|---:|---:|---:|
| Fase 0 · Fundaciones | 142 | 52 | 57 | 12 | 9 | 12 |
| Fase 1 · MVP | 585 | 210 | 251 | 31 | 52 | 41 |
| Fase 2 · Canales y campo | 514 | 225 | 217 | 26 | 22 | 24 |
| Fase 3 · SaaS y crecimiento | 615 | 220 | 263 | 55 | 49 | 28 |
| **Total** | **1856** | **707** | **788** | **124** | **132** | **105** |

| Módulo (tag) | F0 | F1 | F2 | F3 | Total |
|---|---:|---:|---:|---:|---:|
| Núcleo | 42 | 0 | 0 | 0 | 42 |
| CRM | 0 | 83 | 0 | 0 | 83 |
| Catálogo | 0 | 171 | 0 | 0 | 171 |
| Cotizaciones | 0 | 37 | 0 | 0 | 37 |
| Reservas | 0 | 44 | 6 | 0 | 50 |
| Operaciones y móvil | 0 | 113 | 28 | 0 | 141 |
| Extranet de proveedores | 0 | 0 | 43 | 0 | 43 |
| Finanzas | 0 | 69 | 23 | 0 | 92 |
| Canales y portales | 0 | 29 | 102 | 0 | 131 |
| Administración y reportes | 100 | 9 | 0 | 4 | 113 |
| Aprobaciones e inbox | 0 | 0 | 50 | 0 | 50 |
| Cupos y documentos de viaje | 0 | 0 | 31 | 0 | 31 |
| Tesorería y reclamaciones | 0 | 20 | 30 | 0 | 50 |
| Plataforma SaaS y API | 0 | 0 | 0 | 245 | 245 |
| Marketing y metas | 0 | 0 | 0 | 57 | 57 |
| Sitio web público | 0 | 0 | 113 | 4 | 117 |
| Motor de reservas | 0 | 10 | 22 | 0 | 32 |
| Reglas, comunicaciones y monedas | 0 | 0 | 66 | 11 | 77 |
| Reseñas propias | 0 | 0 | 0 | 16 | 16 |
| Crecimiento comercial | 0 | 0 | 0 | 79 | 79 |
| Portal corporativo | 0 | 0 | 0 | 46 | 46 |
| Viajes por tramos | 0 | 0 | 0 | 15 | 15 |
| Vitrina, monetización y marca | 0 | 0 | 0 | 53 | 53 |
| Plantillas web y contenido con IA | 0 | 0 | 0 | 41 | 41 |
| Seguimiento, conversiones y visitas | 0 | 0 | 0 | 35 | 35 |
| Landing de KipuControl | 0 | 0 | 0 | 9 | 9 |

Leyenda: 🔑 `Idempotency-Key` obligatoria · (🔑) recomendada · 🪝 webhook idempotente por id de evento · 🔒 `If-Match` · 🌐 pública (`/public` con clave de widget o sin auth) · 🧩 acepta API key/OAuth con scope.

## Fase 0 · Fundaciones

### Núcleo (42)

| Método | Ruta | Permiso | Spec | Marcas |
|---|---|---|---|---|
| POST | `/api/v1/access-requests` | autenticado back-office | 00 §6 |  |
| GET | `/api/v1/auth/invitations/{token}` | Público | 00 §6.R | 🌐 |
| POST | `/api/v1/auth/invitations/{token}/accept` | público \| público (token) | 00 §6, 09 §6.2 | 🔑 🌐 |
| POST | `/api/v1/auth/login` | público | 00 §6 | 🌐 |
| POST | `/api/v1/auth/logout` | autenticado | 00 §6 |  |
| POST | `/api/v1/auth/mfa/verify` | token mfa:verify | 00 §6 |  |
| POST | `/api/v1/auth/password/forgot` | público | 00 §6 | 🌐 |
| POST | `/api/v1/auth/password/reset` | público | 00 §6 | 🌐 |
| GET | `/api/v1/documents/{id}/download` | autenticado (mismo permiso y alcance que el registro de origen del documento) | 00 §6 |  |
| GET | `/api/v1/help/articles` | autenticado | 00 §6.R |  |
| POST | `/api/v1/help/articles` | admin.settings.manage | 00 §6.R |  |
| GET | `/api/v1/help/articles/{slug}` | autenticado | 00 §6.R |  |
| PUT | `/api/v1/help/articles/{slug}` | admin.settings.manage | 00 §6.R |  |
| DELETE | `/api/v1/help/articles/{slug}/adaptation` | admin.settings.manage | 00 §6.R |  |
| POST | `/api/v1/help/articles/{slug}/archive` | admin.settings.manage | 00 §6.R |  |
| POST | `/api/v1/help/articles/{slug}/restore` | admin.settings.manage | 00 §6.R |  |
| GET | `/api/v1/help/first-steps` | autenticado back-office | 00 §6 |  |
| POST | `/api/v1/help/first-steps/dismiss` | autenticado back-office | 00 §6 |  |
| GET | `/api/v1/help/insights` | admin.settings.manage | 00 §6 |  |
| POST | `/api/v1/help/insights/searches/resolve` | admin.settings.manage | 00 §6 |  |
| GET | `/api/v1/help/screen` | autenticado | 00 §6.R |  |
| POST | `/api/v1/help/signals` | autenticado back-office | 00 §6 |  |
| GET | `/api/v1/me` | autenticado | 00 §6 |  |
| GET | `/api/v1/me/access` | autenticado | 00 §6 |  |
| GET | `/api/v1/me/counts` | autenticado | 00 §6.R |  |
| POST | `/api/v1/me/data-exports` | autenticado | 00 §6.R |  |
| DELETE | `/api/v1/me/mfa` | autenticado | 00 §6 |  |
| POST | `/api/v1/me/mfa/confirm` | autenticado | 00 §6 |  |
| POST | `/api/v1/me/mfa/enroll` | autenticado | 00 §6 |  |
| GET | `/api/v1/me/notifications` | autenticado | 00 §6 |  |
| POST | `/api/v1/me/notifications/read-all` | autenticado | 00 §6 |  |
| GET | `/api/v1/me/permissions` | autenticado | 00 §6 |  |
| PATCH | `/api/v1/me/preferences` | autenticado | 00 §6.R |  |
| GET | `/api/v1/me/realtime` | autenticado | 00 §6.R |  |
| DELETE | `/api/v1/me/support-session` | autenticado | 00 §6 |  |
| GET | `/api/v1/me/tenant` | autenticado back-office | 00 §6 |  |
| GET | `/api/v1/platform/auth/invitations/{token}` | Público | 00 §6.R |  |
| POST | `/api/v1/platform/auth/invitations/{token}/accept` | Público | 00 §6.R |  |
| POST | `/api/v1/platform/auth/login` | público | 00 §6 | 🌐 |
| POST | `/api/v1/platform/auth/logout` | autenticado | 00 §6.R |  |
| POST | `/api/v1/platform/auth/mfa/verify` | token mfa:verify (guard platform) | 00 §6 |  |
| GET | `/api/v1/search` | autenticado back-office | 00 §6 |  |

### Administración y reportes (100)

| Método | Ruta | Permiso | Spec | Marcas |
|---|---|---|---|---|
| GET | `/api/v1/audit-events` | admin.audit.view \| admin.roles.manage | 09 §6.3, 09 §6.7 |  |
| POST | `/api/v1/audit-events/exports` | admin.audit.view | 09 §6.7 | 🔑 |
| GET | `/api/v1/audit-events/{id}` | admin.audit.view | 09 §6.7 |  |
| GET | `/api/v1/iam/access-map` | admin.roles.manage | 09 §6.3 |  |
| GET | `/api/v1/iam/access-requests` | admin.users.manage | 09 §6.2 |  |
| POST | `/api/v1/iam/access-requests/{id}/grant` | admin.users.manage | 09 §6.2 |  |
| POST | `/api/v1/iam/access-requests/{id}/reject` | admin.users.manage | 09 §6.2 |  |
| GET | `/api/v1/iam/permissions` | admin.roles.manage | 09 §6.3 |  |
| GET | `/api/v1/iam/role-permissions` | admin.roles.manage | 09 §6.3 |  |
| GET | `/api/v1/iam/roles` | admin.roles.manage | 09 §6.3 |  |
| POST | `/api/v1/iam/roles` | admin.roles.manage | 09 §6.3 |  |
| GET | `/api/v1/iam/roles/{id}` | admin.roles.manage o admin.users.manage | 09 §6.R |  |
| PATCH | `/api/v1/iam/roles/{id}` | admin.roles.manage | 09 §6.3 |  |
| DELETE | `/api/v1/iam/roles/{id}` | admin.roles.manage | 09 §6.3 |  |
| POST | `/api/v1/iam/roles/{id}/permissions/bulk` | admin.roles.manage | 09 §6.3 |  |
| PUT | `/api/v1/iam/roles/{id}/permissions/{permission}` | admin.roles.manage | 09 §6.3 |  |
| DELETE | `/api/v1/iam/roles/{id}/permissions/{permission}` | admin.roles.manage | 09 §6.3 |  |
| GET | `/api/v1/iam/sedes` | admin.users.manage | 09 §6.2 |  |
| POST | `/api/v1/iam/sedes` | admin.users.manage | 09 §6.2 |  |
| PATCH | `/api/v1/iam/sedes/{id}` | admin.users.manage | 09 §6.2 | 🔒 |
| DELETE | `/api/v1/iam/sedes/{id}` | admin.users.manage | 09 §6.2 |  |
| POST | `/api/v1/iam/sedes/{id}/activate` | admin.users.manage | 09 §6.2 |  |
| POST | `/api/v1/iam/sedes/{id}/deactivate` | admin.users.manage | 09 §6.2 |  |
| GET | `/api/v1/iam/users` | admin.users.manage | 09 §6.2 |  |
| POST | `/api/v1/iam/users` | admin.users.manage | 09 §6.2 | 🔑 |
| GET | `/api/v1/iam/users/{id}` | admin.users.manage | 09 §6.2 |  |
| PATCH | `/api/v1/iam/users/{id}` | admin.users.manage | 09 §6.2 | 🔒 |
| POST | `/api/v1/iam/users/{id}/activate` | admin.users.manage | 09 §6.2 |  |
| POST | `/api/v1/iam/users/{id}/change-email` | admin.users.manage | 09 §6.2 |  |
| POST | `/api/v1/iam/users/{id}/deactivate` | admin.users.manage | 09 §6.2 |  |
| POST | `/api/v1/iam/users/{id}/resend-invitation` | admin.users.manage | 09 §6.2 |  |
| POST | `/api/v1/iam/users/{id}/reset-mfa` | admin.users.manage | 09 §6.2 |  |
| GET | `/api/v1/integration-errors` | admin.settings.manage \| SA o dueño con reports.export | 09 §6.6 |  |
| POST | `/api/v1/integration-errors/{id}/resolve` | admin.settings.manage \| SA o dueño con reports.export | 09 §6.6 |  |
| POST | `/api/v1/integration-errors/{id}/retry` | admin.settings.manage \| SA o dueño con reports.export | 09 §6.6 |  |
| GET | `/api/v1/integrations` | admin.settings.manage \| SA | 09 §6.6 |  |
| PATCH | `/api/v1/integrations/{id}/config` | admin.settings.manage \| SA | 09 §6.6 |  |
| POST | `/api/v1/integrations/{id}/test` | admin.settings.manage \| SA | 09 §6.6 |  |
| GET | `/api/v1/jobs` | admin.settings.manage \| SA | 09 §6.6 |  |
| DELETE | `/api/v1/jobs/{id}` | admin.settings.manage \| SA o dueño con reports.export | 09 §6.6 |  |
| POST | `/api/v1/jobs/{id}/pause` | admin.settings.manage \| SA | 09 §6.6 |  |
| POST | `/api/v1/jobs/{id}/resume` | admin.settings.manage \| SA | 09 §6.6 |  |
| POST | `/api/v1/jobs/{id}/run` | admin.settings.manage \| SA | 09 §6.6 | 🔑 |
| GET | `/api/v1/notifications/messages` | admin.settings.manage | 09 §6.5 |  |
| POST | `/api/v1/notifications/messages/retry-failed` | admin.settings.manage | 09 §6.5 |  |
| POST | `/api/v1/notifications/messages/{id}/fallback` | admin.settings.manage | 09 §6.5 |  |
| POST | `/api/v1/notifications/messages/{id}/retry` | admin.settings.manage | 09 §6.5 |  |
| GET | `/api/v1/notifications/rules` | admin.settings.manage | 09 §6.5 |  |
| PATCH | `/api/v1/notifications/rules/{event}` | admin.settings.manage | 09 §6.5 |  |
| POST | `/api/v1/notifications/rules/{event}/test` | admin.settings.manage | 09 §6.5 |  |
| GET | `/api/v1/notifications/templates/{event}/{channel}` | admin.settings.manage | 09 §6.5 |  |
| PUT | `/api/v1/notifications/templates/{event}/{channel}` | admin.settings.manage | 09 §6.5 |  |
| DELETE | `/api/v1/notifications/templates/{event}/{channel}` | admin.settings.manage | 09 §6.5 |  |
| POST | `/api/v1/notifications/templates/{event}/{channel}/test` | admin.settings.manage | 09 §6.5 |  |
| GET | `/api/v1/platform/audit-events` | admin.audit.view (guard platform) | 09 §6.1 |  |
| GET | `/api/v1/platform/audit-events/export` | autenticado | 09 §6.R |  |
| GET | `/api/v1/platform/audit-events/{id}` | autenticado | 09 §6.R |  |
| GET | `/api/v1/platform/plans` | admin.tenant.manage | 09 §6.1 |  |
| GET | `/api/v1/platform/tenants` | admin.tenant.manage | 09 §6.1 |  |
| POST | `/api/v1/platform/tenants` | admin.tenant.manage | 09 §6.1 | 🔑 |
| GET | `/api/v1/platform/tenants/health` | admin.tenant.manage | 09 §6.1 |  |
| GET | `/api/v1/platform/tenants/provision-options` | autenticado | 09 §6.R |  |
| POST | `/api/v1/platform/tenants/validate-step` | admin.tenant.manage | 09 §6.1 |  |
| GET | `/api/v1/platform/tenants/{id}` | admin.tenant.manage | 09 §6.1 |  |
| PATCH | `/api/v1/platform/tenants/{id}` | autenticado | 09 §6.R | 🔒 |
| POST | `/api/v1/platform/tenants/{id}/admins/{code}/change-email` | admin.tenant.manage | 09 §6.1 |  |
| POST | `/api/v1/platform/tenants/{id}/change-plan` | admin.tenant.manage | 09 §6.1 | 🔒 |
| POST | `/api/v1/platform/tenants/{id}/change-plan/preview` | autenticado | 09 §6.R |  |
| GET | `/api/v1/platform/tenants/{id}/ose` | autenticado | 09 §6.R |  |
| PUT | `/api/v1/platform/tenants/{id}/ose/credentials` | autenticado | 09 §6.R |  |
| DELETE | `/api/v1/platform/tenants/{id}/ose/credentials` | autenticado | 09 §6.R |  |
| POST | `/api/v1/platform/tenants/{id}/ose/test` | autenticado | 09 §6.R |  |
| POST | `/api/v1/platform/tenants/{id}/reactivate` | admin.tenant.manage \| super_admin | 09 §6.1, 13 §6 | 🔒 |
| DELETE | `/api/v1/platform/tenants/{id}/scheduled-change` | autenticado | 09 §6.R |  |
| POST | `/api/v1/platform/tenants/{id}/support-session` | admin.tenant.manage | 09 §6.1 |  |
| POST | `/api/v1/platform/tenants/{id}/suspend` | admin.tenant.manage \| super_admin | 09 §6.1, 13 §6 | 🔒 |
| GET | `/api/v1/settings` | admin.settings.manage (lectura parcial pública para el resto vía /me/tenant) | 09 §6.4 |  |
| GET | `/api/v1/settings/business-hours` | admin.settings.manage | 09 §6.R |  |
| PUT | `/api/v1/settings/business-hours` | admin.settings.manage | 09 §6.R | 🔒 |
| GET | `/api/v1/settings/fx-rates` | admin.settings.manage, finance.treasury | 09 §6.4 |  |
| GET | `/api/v1/settings/incoming-mail` | admin.settings.manage | 09 §6.R |  |
| PUT | `/api/v1/settings/incoming-mail` | admin.settings.manage | 09 §6.R |  |
| DELETE | `/api/v1/settings/incoming-mail` | admin.settings.manage | 09 §6.R |  |
| POST | `/api/v1/settings/incoming-mail/sync` | admin.settings.manage | 09 §6.R |  |
| GET | `/api/v1/settings/outgoing-mail` | admin.settings.manage | 09 §6.R |  |
| PUT | `/api/v1/settings/outgoing-mail` | admin.settings.manage | 09 §6.R |  |
| DELETE | `/api/v1/settings/outgoing-mail` | admin.settings.manage | 09 §6.R |  |
| PUT | `/api/v1/settings/outgoing-mail/use` | admin.settings.manage | 09 §6.R |  |
| GET | `/api/v1/settings/quote-follow-up` | admin.settings.manage | 09 §6.R |  |
| PUT | `/api/v1/settings/quote-follow-up` | admin.settings.manage | 09 §6.R |  |
| GET | `/api/v1/settings/security` | admin.settings.manage | 09 §6.R |  |
| PUT | `/api/v1/settings/security` | admin.settings.manage | 09 §6.R | 🔒 |
| GET | `/api/v1/settings/security/lockout` | admin.settings.manage | 09 §6.R |  |
| PUT | `/api/v1/settings/security/lockout` | admin.settings.manage | 09 §6.R |  |
| GET | `/api/v1/settings/sequences` | admin.settings.manage | 09 §6.4 |  |
| POST | `/api/v1/settings/sequences` | admin.settings.manage | 09 §6.4 |  |
| PATCH | `/api/v1/settings/sequences` | admin.settings.manage | 09 §6.4 |  |
| GET | `/api/v1/settings/transfer-validation` | admin.settings.manage | 09 §6.R |  |
| PUT | `/api/v1/settings/transfer-validation` | admin.settings.manage | 09 §6.R | 🔒 |
| PATCH | `/api/v1/settings/{section}` | admin.settings.manage | 09 §6.4 | 🔒 |

## Fase 1 · MVP

### CRM (83)

| Método | Ruta | Permiso | Spec | Marcas |
|---|---|---|---|---|
| GET | `/api/v1/crm/activities` | crm.activities.manage + own | 01 §6.3 |  |
| POST | `/api/v1/crm/activities` | crm.activities.manage | 01 §6.3 |  |
| GET | `/api/v1/crm/activities/related-options` | crm.activities.manage | 01 §6.3 |  |
| GET | `/api/v1/crm/activities/{code}` | crm.activities.manage + own | 01 §6.3 |  |
| PATCH | `/api/v1/crm/activities/{code}` | crm.activities.manage | 01 §6.R |  |
| DELETE | `/api/v1/crm/activities/{code}` | crm.activities.manage | 01 §6.R |  |
| POST | `/api/v1/crm/activities/{code}/complete` | crm.activities.manage + own | 01 §6.3 | 🔑 |
| POST | `/api/v1/crm/activities/{code}/reassign` | crm.records.reassign | 01 §6.3 |  |
| POST | `/api/v1/crm/activities/{code}/reschedule` | crm.activities.manage + own | 01 §6.3 |  |
| GET | `/api/v1/crm/advisors` | crm.leads.view | 01 §6.R |  |
| GET | `/api/v1/crm/after-sales` | crm.clients.manage | 01 §6.R |  |
| GET | `/api/v1/crm/after-sales/trips` | crm.clients.manage + own | 01 §6.5 |  |
| GET | `/api/v1/crm/cases` | crm.clients.manage + own | 01 §6.5 |  |
| POST | `/api/v1/crm/cases` | crm.clients.manage | 01 §6.5 | 🔑 |
| GET | `/api/v1/crm/cases/{code}` | crm.clients.manage + own | 01 §6.5 |  |
| PATCH | `/api/v1/crm/cases/{code}` | crm.clients.manage | 01 §6.R | 🔒 |
| POST | `/api/v1/crm/cases/{code}/close` | crm.clients.manage | 01 §6.5 | 🔒 |
| POST | `/api/v1/crm/cases/{code}/follow-ups` | crm.clients.manage | 01 §6.5 |  |
| POST | `/api/v1/crm/cases/{code}/resolve` | crm.clients.manage | 01 §6.5 | 🔒 |
| POST | `/api/v1/crm/cases/{code}/start` | crm.clients.manage + CRM-BR-44 | 01 §6.5 | 🔒 |
| GET | `/api/v1/crm/catalogs` | crm.leads.view | 01 §6.R |  |
| GET | `/api/v1/crm/client-lookup` | crm.clients.manage o finance.receivables | 01 §6.R |  |
| GET | `/api/v1/crm/clients` | crm.clients.manage \| finance.receivables (+ own) | 01 §6.4 | 🧩 `crm:read` |
| POST | `/api/v1/crm/clients` | crm.clients.manage | 01 §6.4 | 🧩 `crm:write` |
| GET | `/api/v1/crm/clients/duplicates` | crm.clients.manage | 01 §6.4 |  |
| GET | `/api/v1/crm/clients/form-options` | crm.clients.manage o finance.receivables | 01 §6.R |  |
| GET | `/api/v1/crm/clients/{code}` | crm.clients.manage \| finance.receivables + own | 01 §6.4 | 🧩 `crm:read` |
| PATCH | `/api/v1/crm/clients/{code}` | crm.clients.manage + own | 01 §6.4 | 🧩 `crm:write` |
| POST | `/api/v1/crm/clients/{code}/anonymize` | crm.clients.manage | 01 §6.R | 🔑 |
| POST | `/api/v1/crm/clients/{code}/archive` | (crm.clients.manage o finance.receivables) y crm.clients.manage | 01 §6.R |  |
| POST | `/api/v1/crm/clients/{code}/communications` | crm.clients.manage | 01 §6.4 | 🔑 |
| POST | `/api/v1/crm/clients/{code}/contacts` | crm.clients.manage + own | 01 §6.4 |  |
| PATCH | `/api/v1/crm/clients/{code}/contacts/{contact}` | (crm.clients.manage o finance.receivables) y crm.clients.manage | 01 §6.R |  |
| DELETE | `/api/v1/crm/clients/{code}/contacts/{contact}` | (crm.clients.manage o finance.receivables) y crm.clients.manage | 01 §6.R |  |
| POST | `/api/v1/crm/clients/{code}/contacts/{contact}/make-primary` | crm.clients.manage | 01 §6.4 |  |
| GET | `/api/v1/crm/clients/{code}/data-exports` | crm.clients.manage | 01 §6.R |  |
| POST | `/api/v1/crm/clients/{code}/data-exports` | crm.clients.manage | 01 §6.R |  |
| GET | `/api/v1/crm/clients/{code}/invoices/{id}/preview` | crm.clients.manage \| finance.receivables + own | 01 §6.4 |  |
| POST | `/api/v1/crm/clients/{code}/portal-access` | crm.clients.manage | 01 §6.R | 🔑 |
| POST | `/api/v1/crm/clients/{code}/portal-access/resend` | crm.clients.manage | 01 §6.R |  |
| POST | `/api/v1/crm/clients/{code}/portal-access/revoke` | crm.clients.manage | 01 §6.R |  |
| POST | `/api/v1/crm/clients/{code}/reassign` | crm.records.reassign | 01 §6.4 |  |
| GET | `/api/v1/crm/clients/{code}/rebuy-proposal` | crm.opportunities.manage + own | 01 §6.5 |  |
| GET | `/api/v1/crm/clients/{code}/vouchers/{id}/preview` | crm.clients.manage \| finance.receivables + own | 01 §6.4 |  |
| GET | `/api/v1/crm/clients/{code}/{tab}` | crm.clients.manage \| finance.receivables + own | 01 §6.4 |  |
| GET | `/api/v1/crm/data-exports/{id}/download` | crm.clients.manage | 01 §6.R |  |
| GET | `/api/v1/crm/lead-response-times` | crm.leads.view | 01 §6.R |  |
| GET | `/api/v1/crm/lead-settings` | crm.leads.view | 01 §6.R | 🔒 |
| PUT | `/api/v1/crm/lead-settings` | crm.leads.view y crm.records.reassign | 01 §6.R |  |
| GET | `/api/v1/crm/leads` | crm.leads.view | 01 §6.1 | 🧩 `crm:read` |
| POST | `/api/v1/crm/leads` | crm.leads.manage | 01 §6.1 | (🔑) 🧩 `crm:write` |
| GET | `/api/v1/crm/leads/duplicates` | crm.leads.manage | 01 §6.1 |  |
| GET | `/api/v1/crm/leads/{code}` | crm.leads.view + own (o sin asignar) | 01 §6.1 | 🧩 `crm:read` |
| PATCH | `/api/v1/crm/leads/{code}` | crm.leads.manage + propietario | 01 §6.1 | 🔒 🧩 `crm:write` |
| POST | `/api/v1/crm/leads/{code}/assign` | crm.records.reassign | 01 §6.1 | 🔒 |
| POST | `/api/v1/crm/leads/{code}/convert` | crm.leads.manage + crm.opportunities.manage + propietario | 01 §6.1 | 🔑 |
| POST | `/api/v1/crm/leads/{code}/discard` | crm.leads.manage | 01 §6.1 | 🔒 |
| PATCH | `/api/v1/crm/leads/{code}/inline` | crm.leads.manage + propietario | 01 §6.1 | 🔒 |
| POST | `/api/v1/crm/leads/{code}/mark-duplicate` | crm.leads.manage | 01 §6.1 | 🔒 |
| POST | `/api/v1/crm/leads/{code}/merge` | crm.leads.manage | 01 §6.1 |  |
| POST | `/api/v1/crm/leads/{code}/qualify` | crm.leads.manage | 01 §6.1 | 🔒 |
| POST | `/api/v1/crm/leads/{code}/reopen` | crm.leads.manage | 01 §6.1 | 🔒 |
| POST | `/api/v1/crm/leads/{code}/status` | crm.leads.manage + propietario | 01 §6.1 | 🔒 |
| POST | `/api/v1/crm/leads/{code}/take` | crm.leads.manage | 01 §6.1 |  |
| GET | `/api/v1/crm/loyalty/segments` | crm.clients.manage + own | 01 §6.5 |  |
| GET | `/api/v1/crm/opportunities` | crm.opportunities.manage + own | 01 §6.2 | 🧩 `crm:read` |
| POST | `/api/v1/crm/opportunities` | crm.opportunities.manage | 01 §6.2 | (🔑) |
| GET | `/api/v1/crm/opportunities/form-options` | crm.opportunities.manage | 01 §6.R |  |
| GET | `/api/v1/crm/opportunities/{code}` | crm.opportunities.manage + own | 01 §6.2 | 🧩 `crm:read` |
| PATCH | `/api/v1/crm/opportunities/{code}` | crm.opportunities.manage + own | 01 §6.2 | 🔒 |
| POST | `/api/v1/crm/opportunities/{code}/reassign` | crm.records.reassign | 01 §6.2 | 🔒 |
| POST | `/api/v1/crm/opportunities/{code}/stage` | crm.opportunities.manage + own | 01 §6.2 | 🔒 |
| GET | `/api/v1/crm/pipeline-stages` | crm.opportunities.manage | 01 §6.2 |  |
| GET | `/api/v1/crm/saved-views` | crm.leads.view | 01 §6.7 |  |
| POST | `/api/v1/crm/saved-views` | crm.leads.view | 01 §6.7 |  |
| PUT | `/api/v1/crm/saved-views/default` | crm.leads.view | 01 §6.7 |  |
| PATCH | `/api/v1/crm/saved-views/{id}` | crm.leads.view + autora (o crm.records.reassign si es del equipo) | 01 §6.7 | 🔒 |
| DELETE | `/api/v1/crm/saved-views/{id}` | crm.leads.view + autora (o crm.records.reassign si es del equipo) | 01 §6.7 | 🔒 |
| GET | `/api/v1/crm/surveys` | crm.clients.manage | 01 §6.5 |  |
| POST | `/api/v1/crm/surveys` | crm.clients.manage | 01 §6.5 | 🔑 |
| PATCH | `/api/v1/crm/surveys/{code}` | crm.clients.manage | 01 §6.R |  |
| GET | `/api/v1/dashboard/sales` | rol con crm.leads.view y alcance own | 01 §6.6 |  |
| POST | `/api/v1/exports` | según recurso (reports.export no es requerido hoy en CRM, ver §12) | 01 §6.6 |  |

### Catálogo (171)

| Método | Ruta | Permiso | Spec | Marcas |
|---|---|---|---|---|
| GET | `/api/v1/catalog/availability` | catalog.allotments.manage o catalog.products.view_profitability | 02 §6.R |  |
| GET | `/api/v1/catalog/carousels` | catalog.products.view | 02 §6.R |  |
| GET | `/api/v1/catalog/carousels/{id}` | catalog.products.view | 02 §6.R |  |
| GET | `/api/v1/catalog/categories` | catalog.products.view | 02 §6.5 |  |
| POST | `/api/v1/catalog/categories` | catalog.products.update | 02 §6.5 |  |
| PATCH | `/api/v1/catalog/categories/{id}` | catalog.products.view y catalog.products.update | 02 §6.R |  |
| DELETE | `/api/v1/catalog/categories/{id}` | catalog.products.update | 02 §6.5 |  |
| POST | `/api/v1/catalog/categories/{id}/subcategories` | catalog.products.update | 02 §6.5 |  |
| PATCH | `/api/v1/catalog/categories/{id}/subcategories/{subId}` | catalog.products.view y catalog.products.update | 02 §6.R |  |
| DELETE | `/api/v1/catalog/categories/{id}/subcategories/{subId}` | catalog.products.update | 02 §6.5 |  |
| GET | `/api/v1/catalog/departures` | catalog.products.view | 02 §6.3 | 🧩 `availability:read` |
| POST | `/api/v1/catalog/departures` | catalog.products.manage_availability | 02 §6.3 | 🔑 |
| GET | `/api/v1/catalog/departures/{ref}` | catalog.products.view | 02 §6.3 |  |
| PATCH | `/api/v1/catalog/departures/{ref}` | catalog.products.view y catalog.products.manage_availability | 02 §6.R | 🔒 |
| POST | `/api/v1/catalog/departures/{ref}/cancel` | catalog.products.view y catalog.products.manage_availability | 02 §6.R |  |
| POST | `/api/v1/catalog/departures/{ref}/close` | catalog.products.view y catalog.products.manage_availability | 02 §6.R |  |
| POST | `/api/v1/catalog/departures/{ref}/confirm-seats` | catalog.products.manage_availability | 02 §6.3 | 🔑 🔒 |
| GET | `/api/v1/catalog/destinations` | catalog.products.view | 02 §6.5 |  |
| POST | `/api/v1/catalog/destinations` | catalog.products.update | 02 §6.5 |  |
| GET | `/api/v1/catalog/destinations/{id}` | catalog.products.view | 02 §6.5 |  |
| PATCH | `/api/v1/catalog/destinations/{id}` | catalog.products.update | 02 §6.5 |  |
| DELETE | `/api/v1/catalog/destinations/{id}` | catalog.products.update | 02 §6.5 |  |
| GET | `/api/v1/catalog/holds` | catalog.products.view | 02 §6.3 |  |
| POST | `/api/v1/catalog/holds` | catalog.products.manage_availability | 02 §6.3 | 🔑 🔒 |
| POST | `/api/v1/catalog/holds/expire` | catalog.products.manage_availability | 02 §6.3 |  |
| POST | `/api/v1/catalog/holds/{id}/confirm` | catalog.products.manage_availability | 02 §6.3 | 🔒 |
| POST | `/api/v1/catalog/holds/{id}/consume` | catalog.products.manage_availability | 02 §6.3 | 🔒 |
| POST | `/api/v1/catalog/holds/{id}/release` | catalog.products.manage_availability | 02 §6.3 | 🔒 |
| GET | `/api/v1/catalog/price-rules` | catalog.products.view_profitability ∨ catalog.products.manage_rates | 02 §6.4 |  |
| POST | `/api/v1/catalog/price-rules` | catalog.products.manage_rates | 02 §6.4 |  |
| PATCH | `/api/v1/catalog/price-rules/{id}` | (catalog.products.manage_rates o catalog.products.view_profitability) y catalog.products.manage_rates | 02 §6.R |  |
| DELETE | `/api/v1/catalog/price-rules/{id}` | (catalog.products.manage_rates o catalog.products.view_profitability) y catalog.products.manage_rates | 02 §6.R |  |
| POST | `/api/v1/catalog/price-rules/{id}/activate` | catalog.products.manage_rates | 02 §6.4 |  |
| POST | `/api/v1/catalog/price-rules/{id}/deactivate` | catalog.products.manage_rates | 02 §6.4 |  |
| POST | `/api/v1/catalog/pricing/simulate` | catalog.products.view_profitability ∨ catalog.products.manage_rates | 02 §6.4 |  |
| GET | `/api/v1/catalog/product-types` | catalog.products.view | 02 §6.5 |  |
| POST | `/api/v1/catalog/product-types` | catalog.products.update | 02 §6.5 |  |
| PATCH | `/api/v1/catalog/product-types/{id}` | catalog.products.view y catalog.products.update | 02 §6.R |  |
| DELETE | `/api/v1/catalog/product-types/{id}` | catalog.products.update | 02 §6.5 |  |
| GET | `/api/v1/catalog/products` | catalog.products.view | 02 §6.1 | 🧩 `catalog:read` |
| POST | `/api/v1/catalog/products` | catalog.products.create | 02 §6.1 | 🔑 |
| GET | `/api/v1/catalog/products/export` | catalog.products.view (+ ver §12 export) | 02 §6.1 |  |
| GET | `/api/v1/catalog/products/form-options` | catalog.products.view | 02 §6.R |  |
| GET | `/api/v1/catalog/products/kpis` | catalog.products.view | 02 §6.1 |  |
| POST | `/api/v1/catalog/products/preview` | catalog.products.view y (catalog.products.create o catalog.products.update) | 02 §6.R |  |
| GET | `/api/v1/catalog/products/{id}` | catalog.products.view | 02 §6.1 | 🧩 `catalog:read` |
| PATCH | `/api/v1/catalog/products/{id}` | catalog.products.update | 02 §6.1 | 🔒 |
| DELETE | `/api/v1/catalog/products/{id}` | catalog.products.activate | 02 §6.1 | 🔒 |
| POST | `/api/v1/catalog/products/{id}/activate` | catalog.products.activate | 02 §6.1 | 🔒 |
| GET | `/api/v1/catalog/products/{id}/activation-checklist` | catalog.products.view | 02 §6.1 |  |
| POST | `/api/v1/catalog/products/{id}/approve` | catalog.products.activate | 02 §6.1 | 🔒 |
| POST | `/api/v1/catalog/products/{id}/archive` | catalog.products.activate | 02 §6.1 | 🔒 |
| GET | `/api/v1/catalog/products/{id}/audit` | catalog.products.update ∨ catalog.products.view_profitability ∨ admin.audit.view | 02 §6.1 |  |
| GET | `/api/v1/catalog/products/{id}/availability` | catalog.products.view | 02 §6.2, 16 §6.2 | 🧩 `availability:read` |
| PUT | `/api/v1/catalog/products/{id}/availability` | catalog.products.manage_availability | 02 §6.2 |  |
| GET | `/api/v1/catalog/products/{id}/b2b-rates` | net-visible | 02 §6.2 |  |
| POST | `/api/v1/catalog/products/{id}/b2b-rates` | catalog.products.update | 02 §6.2 |  |
| PATCH | `/api/v1/catalog/products/{id}/b2b-rates/{agencyId}` | catalog.products.update | 02 §6.2 |  |
| DELETE | `/api/v1/catalog/products/{id}/b2b-rates/{agencyId}` | catalog.products.update \| channels.b2b.manage \| catalog.products.manage_b2b | 02 §6.2, 08 §6.1 |  |
| GET | `/api/v1/catalog/products/{id}/channels` | catalog.products.view | 02 §6.2 |  |
| PUT | `/api/v1/catalog/products/{id}/channels` | catalog.products.view y catalog.products.update | 02 §6.R |  |
| PUT | `/api/v1/catalog/products/{id}/channels/{channel}` | catalog.products.publish | 02 §6.2 |  |
| GET | `/api/v1/catalog/products/{id}/components` | catalog.products.view | 02 §6.2 |  |
| POST | `/api/v1/catalog/products/{id}/components` | catalog.products.update | 02 §6.2 |  |
| PUT | `/api/v1/catalog/products/{id}/components` | catalog.products.view y catalog.products.update | 02 §6.R |  |
| POST | `/api/v1/catalog/products/{id}/components/reorder` | catalog.products.update | 02 §6.2 |  |
| PATCH | `/api/v1/catalog/products/{id}/components/{componentId}` | catalog.products.update | 02 §6.2 |  |
| DELETE | `/api/v1/catalog/products/{id}/components/{componentId}` | catalog.products.update | 02 §6.2 |  |
| GET | `/api/v1/catalog/products/{id}/config-groups` | catalog.products.view | 02 §6.2 |  |
| POST | `/api/v1/catalog/products/{id}/config-groups` | catalog.products.update | 02 §6.2 |  |
| PATCH | `/api/v1/catalog/products/{id}/config-groups/{groupId}` | catalog.products.update | 02 §6.R |  |
| DELETE | `/api/v1/catalog/products/{id}/config-groups/{groupId}` | catalog.products.update | 02 §6.2 |  |
| GET | `/api/v1/catalog/products/{id}/content` | catalog.products.view | 02 §6.2 |  |
| PUT | `/api/v1/catalog/products/{id}/content` | catalog.products.update | 02 §6.2 |  |
| POST | `/api/v1/catalog/products/{id}/deactivate` | catalog.products.activate | 02 §6.1 | 🔒 |
| GET | `/api/v1/catalog/products/{id}/departures` | catalog.products.view | 02 §6.2 |  |
| POST | `/api/v1/catalog/products/{id}/departures` | catalog.products.manage_availability | 02 §6.2 |  |
| PATCH | `/api/v1/catalog/products/{id}/departures/{departureId}` | catalog.products.manage_availability | 02 §6.2 | 🔒 |
| POST | `/api/v1/catalog/products/{id}/duplicate` | catalog.products.create | 02 §6.1 | 🔑 |
| GET | `/api/v1/catalog/products/{id}/editor` | catalog.products.view | 02 §6.R |  |
| POST | `/api/v1/catalog/products/{id}/faqs` | catalog.products.update | 02 §6.2 |  |
| DELETE | `/api/v1/catalog/products/{id}/faqs/{faqId}` | catalog.products.update | 02 §6.2 |  |
| GET | `/api/v1/catalog/products/{id}/inclusions` | catalog.products.view | 02 §6.2 |  |
| POST | `/api/v1/catalog/products/{id}/inclusions` | catalog.products.update | 02 §6.2 |  |
| DELETE | `/api/v1/catalog/products/{id}/inclusions/{incId}` | catalog.products.update | 02 §6.2 |  |
| GET | `/api/v1/catalog/products/{id}/itineraries` | catalog.products.view | 02 §6.2 |  |
| POST | `/api/v1/catalog/products/{id}/itineraries/{itId}/days` | catalog.products.update | 02 §6.2 |  |
| PATCH | `/api/v1/catalog/products/{id}/itineraries/{itId}/days/{dayId}` | catalog.products.update | 02 §6.2 |  |
| DELETE | `/api/v1/catalog/products/{id}/itineraries/{itId}/days/{dayId}` | catalog.products.update | 02 §6.2 |  |
| POST | `/api/v1/catalog/products/{id}/itineraries/{itId}/days/{dayId}/items` | catalog.products.update | 02 §6.2 |  |
| PATCH | `/api/v1/catalog/products/{id}/itineraries/{itId}/days/{dayId}/items/{itemId}` | catalog.products.update | 02 §6.2 |  |
| DELETE | `/api/v1/catalog/products/{id}/itineraries/{itId}/days/{dayId}/items/{itemId}` | catalog.products.update | 02 §6.2 |  |
| PUT | `/api/v1/catalog/products/{id}/itinerary` | catalog.products.view y catalog.products.update | 02 §6.R |  |
| PUT | `/api/v1/catalog/products/{id}/main-provider` | catalog.products.update | 02 §6.2 |  |
| PUT | `/api/v1/catalog/products/{id}/markup` | catalog.products.manage_rates | 02 §6.2 |  |
| POST | `/api/v1/catalog/products/{id}/media` | catalog.products.update | 02 §6.2 |  |
| POST | `/api/v1/catalog/products/{id}/media/reorder` | catalog.products.update | 02 §6.R |  |
| PATCH | `/api/v1/catalog/products/{id}/media/{mediaId}` | catalog.products.update | 02 §6.2 |  |
| DELETE | `/api/v1/catalog/products/{id}/media/{mediaId}` | catalog.products.update | 02 §6.2 |  |
| GET | `/api/v1/catalog/products/{id}/media/{mediaId}/file` | catalog.products.view | 02 §6.R |  |
| PATCH | `/api/v1/catalog/products/{id}/minimum-passengers` | catalog.products.view y catalog.products.update | 02 §6.R | 🔒 |
| GET | `/api/v1/catalog/products/{id}/overview` | catalog.products.view | 02 §6.R |  |
| GET | `/api/v1/catalog/products/{id}/policies` | catalog.products.view | 02 §6.2 |  |
| PUT | `/api/v1/catalog/products/{id}/policies` | catalog.products.update | 02 §6.2 |  |
| POST | `/api/v1/catalog/products/{id}/price-quote` | catalog.products.view | 02 §6.2 |  |
| GET | `/api/v1/catalog/products/{id}/profitability` | catalog.products.view_profitability | 02 §6.2 |  |
| GET | `/api/v1/catalog/products/{id}/promotions` | catalog.products.view | 02 §6.2 |  |
| POST | `/api/v1/catalog/products/{id}/promotions` | catalog.products.update \| channels.ecommerce.manage \| catalog.products.manage_promotions | 02 §6.2, 08 §6.3 |  |
| PATCH | `/api/v1/catalog/products/{id}/promotions/{promoId}` | channels.ecommerce.manage o catalog.products.update | 02 §6.R |  |
| DELETE | `/api/v1/catalog/products/{id}/promotions/{promoId}` | catalog.products.update | 02 §6.2 |  |
| POST | `/api/v1/catalog/products/{id}/promotions/{promoId}/activate` | catalog.products.update | 02 §6.2 |  |
| POST | `/api/v1/catalog/products/{id}/promotions/{promoId}/pause` | catalog.products.update | 02 §6.2 |  |
| GET | `/api/v1/catalog/products/{id}/providers` | catalog.products.view + ver costos | 02 §6.2 |  |
| GET | `/api/v1/catalog/products/{id}/rates` | catalog.products.view | 02 §6.2 |  |
| POST | `/api/v1/catalog/products/{id}/rates` | catalog.products.manage_rates | 02 §6.2 |  |
| GET | `/api/v1/catalog/products/{id}/rates/resolve` | catalog.products.view | 02 §6.2 |  |
| DELETE | `/api/v1/catalog/products/{id}/rates/{rateId}` | catalog.products.view y catalog.products.manage_rates | 02 §6.R | 🔒 |
| POST | `/api/v1/catalog/products/{id}/rates/{rateId}/activate` | catalog.products.manage_rates | 02 §6.2 |  |
| POST | `/api/v1/catalog/products/{id}/rates/{rateId}/deactivate` | catalog.products.manage_rates | 02 §6.2 |  |
| PATCH | `/api/v1/catalog/products/{id}/rates/{rateId}/price` | catalog.products.manage_rates | 02 §6.2 |  |
| GET | `/api/v1/catalog/products/{id}/related` | catalog.products.view | 02 §6.2 |  |
| POST | `/api/v1/catalog/products/{id}/related` | catalog.products.update | 02 §6.2 |  |
| PATCH | `/api/v1/catalog/products/{id}/related/{relId}` | catalog.products.update | 02 §6.R |  |
| DELETE | `/api/v1/catalog/products/{id}/related/{relId}` | catalog.products.update | 02 §6.2 |  |
| POST | `/api/v1/catalog/products/{id}/requirements` | catalog.products.update | 02 §6.2 |  |
| DELETE | `/api/v1/catalog/products/{id}/requirements/{reqId}` | catalog.products.update | 02 §6.2 |  |
| POST | `/api/v1/catalog/products/{id}/return-to-draft` | catalog.products.activate | 02 §6.1 | 🔒 |
| GET | `/api/v1/catalog/products/{id}/route-stops` | catalog.products.view | 02 §6.R |  |
| POST | `/api/v1/catalog/products/{id}/route-stops` | catalog.products.view y catalog.products.update | 02 §6.R | 🔒 |
| POST | `/api/v1/catalog/products/{id}/route-stops/reorder` | catalog.products.view y catalog.products.update | 02 §6.R |  |
| PATCH | `/api/v1/catalog/products/{id}/route-stops/{stop}` | catalog.products.view y catalog.products.update | 02 §6.R |  |
| DELETE | `/api/v1/catalog/products/{id}/route-stops/{stop}` | catalog.products.view y catalog.products.update | 02 §6.R |  |
| GET | `/api/v1/catalog/products/{id}/seasons` | catalog.products.view | 02 §6.2 |  |
| POST | `/api/v1/catalog/products/{id}/seasons` | catalog.products.manage_rates | 02 §6.2 |  |
| PUT | `/api/v1/catalog/products/{id}/seasons` | catalog.products.view y catalog.products.update | 02 §6.R |  |
| DELETE | `/api/v1/catalog/products/{id}/seasons/{seasonId}` | catalog.products.manage_rates | 02 §6.2 |  |
| POST | `/api/v1/catalog/products/{id}/sheet` | catalog.products.view | 02 §6.1 | 🔑 |
| POST | `/api/v1/catalog/products/{id}/submit-review` | catalog.products.update | 02 §6.1 | 🔒 |
| POST | `/api/v1/catalog/products/{id}/suspend` | catalog.products.activate | 02 §6.1 | 🔒 |
| GET | `/api/v1/catalog/products/{id}/translations` | catalog.products.view | 02 §6.R |  |
| PUT | `/api/v1/catalog/products/{id}/translations/{locale}` | catalog.products.view y catalog.products.update | 02 §6.R |  |
| DELETE | `/api/v1/catalog/products/{id}/translations/{locale}` | catalog.products.view y catalog.products.update | 02 §6.R |  |
| GET | `/api/v1/catalog/products/{id}/usage` | catalog.products.view | 02 §6.1 |  |
| GET | `/api/v1/catalog/products/{id}/versions` | catalog.products.update ∨ catalog.products.view_profitability | 02 §6.2 |  |
| POST | `/api/v1/catalog/products/{id}/versions` | catalog.products.update | 02 §6.2 |  |
| GET | `/api/v1/catalog/products/{id}/versions/compare` | catalog.products.update ∨ catalog.products.view_profitability | 02 §6.2 |  |
| GET | `/api/v1/catalog/products/{id}/versions/{versionId}` | catalog.products.update ∨ catalog.products.view_profitability | 02 §6.2 |  |
| GET | `/api/v1/catalog/providers` | catalog.providers.manage ∨ finance.payables ∨ catalog.products.update | 02 §6.5 |  |
| POST | `/api/v1/catalog/providers` | catalog.providers.manage | 02 §6.5 |  |
| GET | `/api/v1/catalog/providers/{id}` | catalog.providers.manage ∨ finance.payables ∨ catalog.products.update | 02 §6.5 |  |
| PATCH | `/api/v1/catalog/providers/{id}` | catalog.providers.manage | 02 §6.5 |  |
| POST | `/api/v1/catalog/providers/{id}/activate` | catalog.providers.manage | 02 §6.5 |  |
| POST | `/api/v1/catalog/providers/{id}/contacts` | catalog.providers.manage | 02 §6.5 |  |
| DELETE | `/api/v1/catalog/providers/{id}/contacts/{contactId}` | catalog.providers.manage | 02 §6.5 |  |
| POST | `/api/v1/catalog/providers/{id}/deactivate` | catalog.providers.manage | 02 §6.5 |  |
| POST | `/api/v1/catalog/providers/{id}/rating` | catalog.providers.manage | 02 §6.5 |  |
| POST | `/api/v1/catalog/providers/{id}/renew-contract` | catalog.providers.manage | 02 §6.5 |  |
| GET | `/api/v1/catalog/rates` | catalog.products.view | 02 §6.4 |  |
| GET | `/api/v1/catalog/seasons` | catalog.products.view | 02 §6.4 |  |
| POST | `/api/v1/catalog/seasons` | catalog.products.manage_rates | 02 §6.4 |  |
| GET | `/api/v1/catalog/seasons/resolve` | catalog.products.view | 02 §6.4 |  |
| PATCH | `/api/v1/catalog/seasons/{id}` | catalog.products.manage_rates | 02 §6.4 |  |
| DELETE | `/api/v1/catalog/seasons/{id}` | catalog.products.manage_rates | 02 §6.4 |  |
| POST | `/api/v1/catalog/seasons/{id}/activate` | catalog.products.view y catalog.products.manage_rates | 02 §6.R |  |
| POST | `/api/v1/catalog/seasons/{id}/deactivate` | catalog.products.view y catalog.products.manage_rates | 02 §6.R |  |
| GET | `/api/v1/catalog/services` | catalog.products.view | 02 §6.5 |  |
| POST | `/api/v1/catalog/services` | catalog.providers.manage | 02 §6.5 |  |
| GET | `/api/v1/catalog/services/{id}` | catalog.products.view | 02 §6.5 |  |
| PATCH | `/api/v1/catalog/services/{id}` | catalog.providers.manage | 02 §6.5 |  |
| POST | `/api/v1/catalog/services/{id}/activate` | catalog.providers.manage | 02 §6.5 |  |
| POST | `/api/v1/catalog/services/{id}/deactivate` | catalog.providers.manage | 02 §6.5 |  |

### Cotizaciones (37)

| Método | Ruta | Permiso | Spec | Marcas |
|---|---|---|---|---|
| GET | `/api/v1/catalog/products/quoteable` | quotes.create | 03 §6 |  |
| GET | `/api/v1/catalog/products/{id}/rate-suggestion` | quotes.create | 03 §6 |  |
| GET | `/api/v1/public/quotes/{token}` | público (token) | 03 §6 | 🌐 |
| POST | `/api/v1/public/quotes/{token}/approve` | público (token) + login cliente | 03 §6 | 🔑 🌐 |
| POST | `/api/v1/public/quotes/{token}/reject` | público (token) + login cliente | 03 §6 | 🔑 🌐 |
| GET | `/api/v1/quotes` | quotes.view | 03 §6 | 🧩 `quotes:read` |
| POST | `/api/v1/quotes` | quotes.create | 03 §6 | (🔑) 🧩 `quotes:write` |
| GET | `/api/v1/quotes/form-options` | quotes.view y quotes.create | 03 §6.R |  |
| GET | `/api/v1/quotes/kpis` | quotes.view | 03 §6 |  |
| POST | `/api/v1/quotes/pricing/preview` | quotes.create | 03 §6 |  |
| GET | `/api/v1/quotes/{id}` | quotes.view | 03 §6 | 🧩 `quotes:read` |
| DELETE | `/api/v1/quotes/{id}` | quotes.view y quotes.create | 03 §6.R | 🔒 |
| GET | `/api/v1/quotes/{id}/activity` | quotes.view | 03 §6 |  |
| POST | `/api/v1/quotes/{id}/approve` | reservations.create | 03 §6 | 🔑 🔒 |
| GET | `/api/v1/quotes/{id}/conversion-preview` | reservations.create | 03 §6, 04 §6 |  |
| POST | `/api/v1/quotes/{id}/convert` | reservations.create | 03 §6, 04 §6 | 🔑 🔒 |
| POST | `/api/v1/quotes/{id}/duplicate` | quotes.create | 03 §6 | 🔑 |
| GET | `/api/v1/quotes/{id}/follow-up` | quotes.view | 03 §6.R |  |
| POST | `/api/v1/quotes/{id}/follow-up/pause` | quotes.send | 03 §6.R |  |
| POST | `/api/v1/quotes/{id}/follow-up/resume` | quotes.send | 03 §6.R |  |
| POST | `/api/v1/quotes/{id}/follow-up/stop` | quotes.send | 03 §6.R |  |
| POST | `/api/v1/quotes/{id}/internal-approval-requests` | quotes.create o quotes.send (+ dueño) | 03 §6 |  |
| POST | `/api/v1/quotes/{id}/negotiations` | quotes.send | 03 §6 |  |
| POST | `/api/v1/quotes/{id}/reassign` | quotes.reassign (nuevo) | 03 §6 | 🔒 |
| POST | `/api/v1/quotes/{id}/reject` | quotes.send | 03 §6 | 🔒 |
| POST | `/api/v1/quotes/{id}/schedule/ack` | quotes.create | 03 §6.9 |  |
| POST | `/api/v1/quotes/{id}/send` | quotes.send | 03 §6 | 🔑 🔒 |
| POST | `/api/v1/quotes/{id}/token` | quotes.send | 03 §6 |  |
| GET | `/api/v1/quotes/{id}/versions` | quotes.view | 03 §6 |  |
| POST | `/api/v1/quotes/{id}/versions` | quotes.create | 03 §6 | 🔒 🧩 `quotes:write` |
| GET | `/api/v1/quotes/{id}/versions/compare` | quotes.view | 03 §6 |  |
| GET | `/api/v1/quotes/{id}/versions/{v}` | quotes.view | 03 §6 |  |
| PUT | `/api/v1/quotes/{id}/versions/{v}` | quotes.create | 03 §6 | 🔒 |
| POST | `/api/v1/quotes/{id}/versions/{v}/internal-approval` | quotes.approve_internal (+ quotes.discount_override si > 10 %) \| quotes.approve_internal | 03 §6, 09 §6.7 | 🔒 |
| GET | `/api/v1/quotes/{id}/versions/{v}/pdf` | quotes.view | 03 §6.R |  |
| POST | `/api/v1/quotes/{id}/versions/{v}/pdf` | quotes.view | 03 §6 |  |
| POST | `/api/v1/quotes/{id}/views` | quotes.send | 03 §6 |  |

### Reservas (44)

| Método | Ruta | Permiso | Spec | Marcas |
|---|---|---|---|---|
| GET | `/api/v1/reservations` | reservations.view | 04 §6 | 🧩 `reservations:read` |
| POST | `/api/v1/reservations` | reservations.create | 04 §6 | 🔑 🧩 `reservations:write` |
| POST | `/api/v1/reservations/availability-check` | reservations.create | 04 §6 |  |
| GET | `/api/v1/reservations/form-options` | reservations.view y reservations.create | 04 §6.R |  |
| GET | `/api/v1/reservations/kpis` | reservations.view | 04 §6 |  |
| GET | `/api/v1/reservations/occupancy` | reservations.view | 04 §6 |  |
| GET | `/api/v1/reservations/{id}` | reservations.view | 04 §6 | 🧩 `reservations:read` |
| PATCH | `/api/v1/reservations/{id}` | reservations.view y reservations.modify | 04 §6.R | 🔒 |
| POST | `/api/v1/reservations/{id}/cancel` | reservations.cancel | 04 §6 | 🔑 🔒 |
| POST | `/api/v1/reservations/{id}/cancel-requests` | reservations.create (dueño) | 04 §6 |  |
| POST | `/api/v1/reservations/{id}/cancel-requests/{rid}/reject` | reservations.cancel | 04 §6 |  |
| POST | `/api/v1/reservations/{id}/cancellation/preview` | reservations.cancel | 04 §6 |  |
| POST | `/api/v1/reservations/{id}/changes` | reservations.modify | 04 §6 | 🔒 |
| GET | `/api/v1/reservations/{id}/changes/options` | reservations.view y reservations.modify | 04 §6.R |  |
| POST | `/api/v1/reservations/{id}/changes/preview` | reservations.modify | 04 §6 |  |
| POST | `/api/v1/reservations/{id}/changes/{cid}/approve` | quotes.approve_internal (propuesto reservations.approve_changes) | 04 §6 | 🔒 |
| POST | `/api/v1/reservations/{id}/changes/{cid}/reject` | quotes.approve_internal (propuesto reservations.approve_changes) | 04 §6 | 🔒 |
| POST | `/api/v1/reservations/{id}/complete` | reservations.modify | 04 §6 | 🔒 |
| POST | `/api/v1/reservations/{id}/confirm` | reservations.modify | 04 §6 | 🔒 |
| GET | `/api/v1/reservations/{id}/confirm-preview` | reservations.modify | 04 §6.R |  |
| GET | `/api/v1/reservations/{id}/documents/confirmation` | reservations.view | 04 §6 |  |
| PUT | `/api/v1/reservations/{id}/flight-times` | reservations.modify | 04 §6 |  |
| GET | `/api/v1/reservations/{id}/history` | reservations.view | 04 §6 |  |
| POST | `/api/v1/reservations/{id}/operation-order` | operations.view | 04 §6 | 🔑 |
| GET | `/api/v1/reservations/{id}/operation-order/preview` | operations.view | 04 §6.R |  |
| POST | `/api/v1/reservations/{id}/passengers` | reservations.modify | 04 §6 | 🔒 |
| PUT | `/api/v1/reservations/{id}/passengers/{pid}` | reservations.modify | 04 §6 | 🔒 |
| PATCH | `/api/v1/reservations/{id}/passengers/{pid}` | reservations.modify | 04 §6 | 🔒 |
| DELETE | `/api/v1/reservations/{id}/passengers/{pid}` | reservations.modify | 04 §6 | 🔒 |
| POST | `/api/v1/reservations/{id}/reassign` | reservations.reassign (propuesto) | 04 §6 | 🔒 |
| POST | `/api/v1/reservations/{id}/receivables/generate` | finance.receivables | 04 §6 | 🔑 |
| POST | `/api/v1/reservations/{id}/reschedule` | reservations.modify | 04 §6 | 🔑 🔒 |
| POST | `/api/v1/reservations/{id}/reschedule/preview` | reservations.modify | 04 §6 |  |
| GET | `/api/v1/reservations/{id}/schedule` | reservations.view | 04 §6 |  |
| POST | `/api/v1/reservations/{id}/schedule/ack` | reservations.modify | 04 §6 |  |
| POST | `/api/v1/reservations/{id}/services/cancel` | reservations.view y reservations.cancel | 04 §6.R | 🔑 |
| POST | `/api/v1/reservations/{id}/services/cancel/preview` | reservations.view y reservations.cancel | 04 §6.R |  |
| POST | `/api/v1/reservations/{id}/services/request-pending` | reservations.modify | 04 §6 |  |
| POST | `/api/v1/reservations/{id}/services/{sid}/confirm` | reservations.modify | 04 §6 |  |
| POST | `/api/v1/reservations/{id}/services/{sid}/reject` | reservations.modify | 04 §6 |  |
| POST | `/api/v1/reservations/{id}/services/{sid}/request` | reservations.modify | 04 §6 |  |
| POST | `/api/v1/reservations/{id}/start-operation` | reservations.modify | 04 §6 | 🔒 |
| GET | `/api/v1/reservations/{id}/web-recreation` | finance.payments.register | 04 §6.R |  |
| POST | `/api/v1/reservations/{id}/web-recreation` | finance.payments.register | 04 §6.R | 🔑 |

### Operaciones y móvil (113)

| Método | Ruta | Permiso | Spec | Marcas |
|---|---|---|---|---|
| GET | `/api/v1/ops/assignments` | operations.view | 05 §6.3 |  |
| PUT | `/api/v1/ops/assignments/{assignment}/checkins` | operations.view y operations.assign | 05 §6.R |  |
| POST | `/api/v1/ops/assignments/{assignment}/confirm` | operations.assign | 05 §6.3 | 🔒 |
| PUT | `/api/v1/ops/assignments/{assignment}/pickup` | operations.view y operations.assign | 05 §6.R |  |
| POST | `/api/v1/ops/assignments/{assignment}/release` | operations.assign | 05 §6.3 | 🔒 |
| PUT | `/api/v1/ops/assignments/{assignment}/resources` | operations.assign | 05 §6.3 | 🔒 |
| GET | `/api/v1/ops/assignments/{assignment}/route-sheet` | operations.view | 05 §6.R |  |
| PUT | `/api/v1/ops/assignments/{assignment}/shared-departure` | operations.view y operations.assign | 05 §6.R |  |
| POST | `/api/v1/ops/assignments/{assignment}/validate` | operations.assign | 05 §6.3 |  |
| GET | `/api/v1/ops/calendar` | operations.view | 05 §6.3 |  |
| DELETE | `/api/v1/ops/cash-advance-expenses/{expense}` | operations.assign o finance.treasury | 05 §6.10 |  |
| GET | `/api/v1/ops/cash-advances` | operations.view o finance.treasury | 05 §6.10 |  |
| POST | `/api/v1/ops/cash-advances` | finance.treasury | 05 §6.10 |  |
| GET | `/api/v1/ops/cash-advances/options` | operations.view o finance.treasury | 05 §6.10 |  |
| GET | `/api/v1/ops/cash-advances/{id}` | operations.view o finance.treasury | 05 §6.10 |  |
| PATCH | `/api/v1/ops/cash-advances/{id}` | operations.assign o finance.treasury | 05 §6.10 | 🔒 |
| POST | `/api/v1/ops/cash-advances/{id}/expenses` | operations.assign o finance.treasury | 05 §6.10 |  |
| POST | `/api/v1/ops/cash-advances/{id}/settle` | finance.treasury | 05 §6.10 |  |
| POST | `/api/v1/ops/cash-advances/{id}/void` | finance.treasury | 05 §6.10 |  |
| POST | `/api/v1/ops/evidences/presign` | operations.assign \| operations.incidents \| rol guide/driver | 05 §6.6 |  |
| DELETE | `/api/v1/ops/evidences/{evidence}` | operations.assign | 05 §6.6 |  |
| GET | `/api/v1/ops/evidences/{evidence}/file` | operations.view | 05 §6.R |  |
| GET | `/api/v1/ops/guide-specialties` | operations.view | 05 §6.10 |  |
| POST | `/api/v1/ops/guide-specialties` | operations.view y operations.assign | 05 §6.10 |  |
| PATCH | `/api/v1/ops/guide-specialties/{id}` | operations.view y operations.assign | 05 §6.10 |  |
| DELETE | `/api/v1/ops/guide-specialties/{id}` | operations.view y operations.assign | 05 §6.10 |  |
| GET | `/api/v1/ops/incidents` | operations.view | 05 §6.6 |  |
| POST | `/api/v1/ops/incidents` | operations.incidents | 05 §6.6 | 🔑 |
| GET | `/api/v1/ops/incidents/{id}` | operations.view | 05 §6.6 |  |
| PATCH | `/api/v1/ops/incidents/{id}` | operations.view y operations.incidents | 05 §6.R | 🔒 |
| PATCH | `/api/v1/ops/incidents/{id}/assignee` | operations.incidents | 05 §6.6 | 🔒 |
| PATCH | `/api/v1/ops/incidents/{id}/classification` | operations.incidents | 05 §6.6 | 🔒 |
| POST | `/api/v1/ops/incidents/{id}/close` | operations.incidents | 05 §6.6 | 🔒 |
| POST | `/api/v1/ops/incidents/{id}/comments` | operations.incidents | 05 §6.6 |  |
| POST | `/api/v1/ops/incidents/{id}/evidences` | operations.incidents | 05 §6.6 |  |
| POST | `/api/v1/ops/incidents/{id}/evidences/upload` | operations.view y operations.incidents | 05 §6.R |  |
| POST | `/api/v1/ops/incidents/{id}/reopen` | operations.incidents | 05 §6.6 | 🔒 |
| POST | `/api/v1/ops/incidents/{id}/resolve` | operations.incidents | 05 §6.6 | 🔒 |
| POST | `/api/v1/ops/incidents/{id}/take` | operations.incidents | 05 §6.6 | 🔒 |
| POST | `/api/v1/ops/mobile-devices/{id}/revoke` | operations.assign | 05 §6.R |  |
| GET | `/api/v1/ops/no-shows` | operations.view | 05 §6.R |  |
| PATCH | `/api/v1/ops/no-shows/{id}` | operations.view y operations.assign | 05 §6.R |  |
| DELETE | `/api/v1/ops/no-shows/{id}` | operations.view y operations.assign | 05 §6.R |  |
| PATCH | `/api/v1/ops/order-tasks/{id}` | operations.assign | 05 §6.1 |  |
| DELETE | `/api/v1/ops/order-tasks/{id}` | operations.assign | 05 §6.1 |  |
| GET | `/api/v1/ops/orders` | operations.view | 05 §6.1 | 🧩 `operations:read` |
| POST | `/api/v1/ops/orders` | operations.assign | 05 §6.1 | 🔑 |
| GET | `/api/v1/ops/orders/candidates` | operations.assign | 05 §6.1 |  |
| GET | `/api/v1/ops/orders/kpis` | operations.view | 05 §6.1 |  |
| GET | `/api/v1/ops/orders/{id}` | operations.view | 05 §6.1, 05 §6.9 | 🧩 `operations:read` |
| PATCH | `/api/v1/ops/orders/{id}` | operations.view y operations.assign | 05 §6.R | 🔒 |
| POST | `/api/v1/ops/orders/{id}/assignments` | operations.assign | 05 §6.3 |  |
| POST | `/api/v1/ops/orders/{id}/close` | operations.close | 05 §6.1 | 🔑 🔒 |
| GET | `/api/v1/ops/orders/{id}/close-checks` | operations.view | 05 §6.1 |  |
| POST | `/api/v1/ops/orders/{id}/confirm` | operations.assign | 05 §6.1 | 🔒 |
| PATCH | `/api/v1/ops/orders/{id}/coordinator` | operations.assign | 05 §6.1 | 🔒 |
| GET | `/api/v1/ops/orders/{id}/cost-summary` | operations.view | 05 §6.1 |  |
| GET | `/api/v1/ops/orders/{id}/evidences` | operations.view | 05 §6.R |  |
| POST | `/api/v1/ops/orders/{id}/evidences` | operations.assign | 05 §6.6 | 🔑 |
| POST | `/api/v1/ops/orders/{id}/evidences/upload` | operations.view y operations.assign | 05 §6.R |  |
| POST | `/api/v1/ops/orders/{id}/mark-assigned` | operations.assign | 05 §6.1 | 🔒 |
| POST | `/api/v1/ops/orders/{id}/start` | operations.assign | 05 §6.1 | 🔒 |
| POST | `/api/v1/ops/orders/{id}/tasks` | operations.assign | 05 §6.1 |  |
| POST | `/api/v1/ops/orders/{id}/to-assignment` | operations.assign | 05 §6.1 | 🔒 |
| POST | `/api/v1/ops/reservation-services/{id}/complete` | operations.assign | 05 §6.2 | 🔒 |
| GET | `/api/v1/ops/reservation-services/{id}/no-shows` | operations.view | 05 §6.R |  |
| POST | `/api/v1/ops/reservation-services/{id}/no-shows` | operations.view y operations.assign | 05 §6.R |  |
| POST | `/api/v1/ops/reservation-services/{id}/supplier-confirmation` | operations.assign | 05 §6.2 | 🔒 |
| POST | `/api/v1/ops/reservation-services/{id}/supplier-rejection` | operations.assign | 05 §6.2 | 🔒 |
| POST | `/api/v1/ops/reservation-services/{id}/supplier-request` | operations.assign | 05 §6.2 | 🔑 |
| GET | `/api/v1/ops/resources` | operations.view | 05 §6.3 |  |
| GET | `/api/v1/ops/resources/availability` | operations.view | 05 §6.3 |  |
| GET | `/api/v1/ops/resources/document-alerts` | operations.view | 05 §6.3 |  |
| POST | `/api/v1/ops/resources/{type}` | operations.view y operations.assign | 05 §6.R |  |
| PATCH | `/api/v1/ops/resources/{type}/{id}` | operations.view y operations.assign | 05 §6.R |  |
| DELETE | `/api/v1/ops/resources/{type}/{id}` | operations.view y operations.assign | 05 §6.R |  |
| GET | `/api/v1/ops/resources/{type}/{id}/agenda` | operations.view | 05 §6.3 |  |
| PATCH | `/api/v1/ops/resources/{type}/{id}/status` | operations.assign | 05 §6.3 |  |
| GET | `/api/v1/ops/rooming-export` | operations.view | 05 §6.10 |  |
| GET | `/api/v1/ops/rooming-lists` | operations.view | 05 §6.4 |  |
| POST | `/api/v1/ops/rooming-lists` | reservations.modify | 05 §6.4 |  |
| GET | `/api/v1/ops/rooming-lists/{id}` | operations.view | 05 §6.4 |  |
| DELETE | `/api/v1/ops/rooming-lists/{id}` | operations.view y reservations.modify | 05 §6.R | 🔒 |
| POST | `/api/v1/ops/rooming-lists/{id}/confirm` | reservations.modify | 05 §6.4 | 🔒 |
| GET | `/api/v1/ops/rooming-lists/{id}/document` | operations.view | 05 §6.4 |  |
| GET | `/api/v1/ops/rooming-lists/{id}/export` | operations.view | 05 §6.10 |  |
| POST | `/api/v1/ops/rooming-lists/{id}/rooms` | reservations.modify | 05 §6.4 | 🔒 |
| PUT | `/api/v1/ops/rooming-lists/{id}/rooms/{room}` | operations.view y reservations.modify | 05 §6.R |  |
| DELETE | `/api/v1/ops/rooming-lists/{id}/rooms/{room}` | operations.view y reservations.modify | 05 §6.R |  |
| POST | `/api/v1/ops/rooming-lists/{id}/send` | reservations.modify | 05 §6.4 | 🔑 🔒 |
| POST | `/api/v1/ops/rooming-lists/{id}/validate` | reservations.modify | 05 §6.4 |  |
| PUT | `/api/v1/ops/rooming-rooms/{id}` | reservations.modify | 05 §6.4 | 🔒 |
| DELETE | `/api/v1/ops/rooming-rooms/{id}` | reservations.modify | 05 §6.4 | 🔒 |
| GET | `/api/v1/ops/shared-departures` | operations.view | 05 §6.R |  |
| GET | `/api/v1/ops/shared-departures/{code}` | operations.view | 05 §6.R |  |
| PATCH | `/api/v1/ops/shared-departures/{code}` | operations.view y operations.assign | 05 §6.R |  |
| POST | `/api/v1/ops/shared-departures/{code}/confirm` | operations.view y operations.assign | 05 §6.R |  |
| POST | `/api/v1/ops/shared-departures/{code}/release` | operations.view y operations.assign | 05 §6.R |  |
| PUT | `/api/v1/ops/shared-departures/{code}/resources` | operations.view y operations.assign | 05 §6.R |  |
| GET | `/api/v1/ops/shared-departures/{code}/route-sheet` | operations.view | 05 §6.R |  |
| POST | `/api/v1/ops/shared-departures/{code}/split` | operations.view y operations.assign | 05 §6.R |  |
| POST | `/api/v1/ops/shared-departures/{code}/validate` | operations.view y operations.assign | 05 §6.R |  |
| GET | `/api/v1/ops/supplier-requests` | operations.view | 05 §6.2 |  |
| GET | `/api/v1/ops/vouchers` | operations.view | 05 §6.5 | 🧩 `operations:read` |
| POST | `/api/v1/ops/vouchers` | operations.vouchers | 05 §6.5 | 🔑 |
| POST | `/api/v1/ops/vouchers/check` | operations.vouchers | 05 §6.5 |  |
| GET | `/api/v1/ops/vouchers/pending-issue` | operations.view | 05 §6.5 |  |
| GET | `/api/v1/ops/vouchers/{id}` | operations.view | 05 §6.5 | 🧩 `operations:read` |
| GET | `/api/v1/ops/vouchers/{id}/pdf` | operations.view | 05 §6.5 |  |
| POST | `/api/v1/ops/vouchers/{id}/redeem` | operations.vouchers | 05 §6.5 | 🔑 🔒 |
| POST | `/api/v1/ops/vouchers/{id}/resend` | operations.vouchers | 05 §6.5 | 🔑 |
| POST | `/api/v1/ops/vouchers/{id}/versions` | operations.vouchers | 05 §6.5 | 🔑 🔒 |
| POST | `/api/v1/ops/vouchers/{id}/void` | operations.vouchers | 05 §6.5 | 🔑 🔒 |

### Finanzas (69)

| Método | Ruta | Permiso | Spec | Marcas |
|---|---|---|---|---|
| GET | `/api/v1/finance/bank-accounts` | finance.payables o finance.payments.register | 07 §6.3 |  |
| GET | `/api/v1/finance/commission-rules` | finance.commissions | 07 §6.4 |  |
| POST | `/api/v1/finance/commission-rules` | finance.commissions y finance.payments.register | 07 §6.R |  |
| PATCH | `/api/v1/finance/commission-rules/{id}` | finance.commissions y finance.payments.register | 07 §6.R |  |
| GET | `/api/v1/finance/commissions` | finance.commissions | 07 §6.4 |  |
| POST | `/api/v1/finance/commissions/calculate` | finance.commissions + finance.payments.register | 07 §6.4 | 🔑 |
| GET | `/api/v1/finance/commissions/summary` | finance.commissions | 07 §6.4 |  |
| GET | `/api/v1/finance/commissions/{code}` | finance.commissions | 07 §6.4 |  |
| POST | `/api/v1/finance/commissions/{code}/annul` | finance.commissions | 07 §6.R | 🔑 |
| POST | `/api/v1/finance/commissions/{code}/approve` | finance.commissions | 07 §6.4 | 🔒 |
| POST | `/api/v1/finance/commissions/{code}/pay` | finance.commissions + finance.payments.register | 07 §6.4 | 🔑 🔒 |
| POST | `/api/v1/finance/commissions/{code}/recalculate` | finance.commissions + finance.payments.register | 07 §6.4 | 🔒 |
| POST | `/api/v1/finance/costs` | finance.payables + finance.payments.register | 07 §6.3 | 🔑 |
| POST | `/api/v1/finance/costs/preview` | finance.payables | 07 §6.3 |  |
| GET | `/api/v1/finance/dashboards/accounting` | finance.invoicing | 07 §6.8 |  |
| GET | `/api/v1/finance/dashboards/finance` | finance.receivables + rol finance | 07 §6.8 |  |
| PUT | `/api/v1/finance/fx-provider` | admin.settings.manage | 07 §6.R |  |
| GET | `/api/v1/finance/ose` | finance.invoicing o admin.settings.manage | 07 §6.R |  |
| PUT | `/api/v1/finance/ose` | admin.settings.manage | 07 §6.R |  |
| POST | `/api/v1/finance/ota-settlement-lines/{id}/resolve` | (finance.payments.register o finance.profitability) y finance.payments.register | 07 §6.R |  |
| GET | `/api/v1/finance/ota-settlements` | finance.payments.register o finance.profitability | 07 §6.R |  |
| POST | `/api/v1/finance/ota-settlements` | (finance.payments.register o finance.profitability) y finance.payments.register | 07 §6.R |  |
| GET | `/api/v1/finance/ota-settlements/differences` | finance.payments.register o finance.profitability | 07 §6.R |  |
| GET | `/api/v1/finance/ota-settlements/overview` | finance.payments.register o finance.profitability | 07 §6.R |  |
| GET | `/api/v1/finance/ota-settlements/{code}` | finance.payments.register o finance.profitability | 07 §6.R |  |
| PATCH | `/api/v1/finance/ota-settlements/{code}` | (finance.payments.register o finance.profitability) y finance.payments.register | 07 §6.R |  |
| DELETE | `/api/v1/finance/ota-settlements/{code}` | (finance.payments.register o finance.profitability) y finance.payments.register | 07 §6.R |  |
| GET | `/api/v1/finance/ota-settlements/{code}/lines` | finance.payments.register o finance.profitability | 07 §6.R |  |
| POST | `/api/v1/finance/ota-settlements/{code}/rematch` | (finance.payments.register o finance.profitability) y finance.payments.register | 07 §6.R |  |
| GET | `/api/v1/finance/payables` | finance.payables | 07 §6.3 |  |
| POST | `/api/v1/finance/payables` | finance.payables | 07 §6.R | 🔑 |
| GET | `/api/v1/finance/payables/by-provider` | finance.payables | 07 §6.3 |  |
| GET | `/api/v1/finance/payables/summary` | finance.payables | 07 §6.3 |  |
| GET | `/api/v1/finance/payables/{code}` | finance.payables | 07 §6.3 |  |
| PATCH | `/api/v1/finance/payables/{code}` | finance.payables | 07 §6.R | 🔒 |
| POST | `/api/v1/finance/payables/{code}/approve` | finance.payables | 07 §6.3 | 🔒 |
| POST | `/api/v1/finance/payables/{code}/cancel` | finance.payables | 07 §6.R | 🔑 |
| POST | `/api/v1/finance/payables/{code}/payouts` | finance.payables + finance.payments.register | 07 §6.3 | 🔑 🔒 |
| POST | `/api/v1/finance/payables/{code}/schedule` | finance.payables + finance.payments.register | 07 §6.3 | 🔒 |
| GET | `/api/v1/finance/payments` | finance.receivables o finance.payments.register | 07 §6.2 | 🧩 `payments:read` |
| POST | `/api/v1/finance/payments` | finance.payments.register | 04 §6, 07 §6.2 | 🔑 🔒 |
| GET | `/api/v1/finance/payments/{code}` | finance.receivables o finance.payments.register | 07 §6.2 | 🧩 `payments:read` |
| POST | `/api/v1/finance/payments/{code}/apply` | finance.payments.register | 07 §6.2 | 🔑 🔒 |
| POST | `/api/v1/finance/payments/{code}/confirm` | (finance.receivables o finance.payments.register) y finance.payments.register | 07 §6.R | 🔑 |
| POST | `/api/v1/finance/payments/{code}/gateway-refund` | (finance.receivables o finance.payments.register) y finance.payments.register | 07 §6.R |  |
| POST | `/api/v1/finance/payments/{code}/reject` | finance.payments.register | 07 §6.2 | 🔒 |
| POST | `/api/v1/finance/payments/{code}/retry` | finance.payments.register | 07 §6.2 | 🔒 |
| POST | `/api/v1/finance/payments/{code}/revert` | finance.payments.revert | 07 §6.2 | 🔑 🔒 |
| GET | `/api/v1/finance/payments/{code}/transfer-proof` | finance.receivables o finance.payments.register | 07 §6.R |  |
| POST | `/api/v1/finance/payments/{code}/validate` | finance.payments.register | 07 §6.2 | 🔑 🔒 |
| GET | `/api/v1/finance/period-closes/{period}` | finance.invoicing | 07 §6.8 |  |
| PUT | `/api/v1/finance/period-closes/{period}/checks/{check}` | finance.invoicing | 07 §6.8 | 🔒 |
| DELETE | `/api/v1/finance/period-closes/{period}/checks/{check}` | finance.invoicing | 07 §6.8 | 🔒 |
| POST | `/api/v1/finance/period-closes/{period}/close` | finance.invoicing | 07 §6.8 | 🔑 |
| GET | `/api/v1/finance/profitability` | finance.profitability | 07 §6.5 |  |
| GET | `/api/v1/finance/profitability/reservations` | finance.profitability | 07 §6.5 |  |
| GET | `/api/v1/finance/receivables` | finance.receivables | 07 §6.1 | 🧩 `payments:read` |
| POST | `/api/v1/finance/receivables/advances` | finance.payments.register | 07 §6.1 | 🔑 🔒 |
| GET | `/api/v1/finance/receivables/summary` | finance.receivables | 07 §6.1 |  |
| GET | `/api/v1/finance/receivables/{code}` | finance.receivables | 07 §6.1 | 🧩 `payments:read` |
| POST | `/api/v1/finance/receivables/{code}/cancel` | finance.receivables y finance.payments.register | 07 §6.R | 🔑 |
| POST | `/api/v1/finance/receivables/{code}/reminders` | finance.payments.register | 07 §6.1 | 🔑 |
| GET | `/api/v1/finance/reservations/{code}/account` | finance.receivables | 07 §6.1 |  |
| POST | `/api/v1/finance/reservations/{code}/account-statement` | finance.payments.register | 07 §6.5 | 🔑 |
| GET | `/api/v1/finance/reservations/{code}/settlement` | finance.profitability | 07 §6.5 |  |
| POST | `/api/v1/finance/reservations/{code}/settlement` | finance.profitability + finance.payments.register | 07 §6.5 | 🔑 🔒 |
| GET | `/api/v1/finance/third-party-bookings` | finance.payables | 07 §6.R |  |
| POST | `/api/v1/finance/third-party-bookings/reconcile` | finance.payables | 07 §6.R |  |
| POST | `/api/v1/finance/third-party-bookings/{id}/accept-provider-amount` | finance.payables | 07 §6.R |  |

### Canales y portales (29)

| Método | Ruta | Permiso | Spec | Marcas |
|---|---|---|---|---|
| GET | `/api/v1/channels/portal-preview/clients` | channels.b2b.manage \| channels.cms.publish \| crm.clients.manage | 08 §6.5 |  |
| GET | `/api/v1/channels/portal-preview/clients/{clientId}/{portalPath}` | channels.b2b.manage \| channels.cms.publish \| crm.clients.manage | 08 §6.5 |  |
| GET | `/api/v1/portal/client/documents` | customer | 08 §6.5 |  |
| GET | `/api/v1/portal/client/home` | customer | 08 §6.5 |  |
| GET | `/api/v1/portal/client/locale` | autenticado | 08 §6.R |  |
| PUT | `/api/v1/portal/client/locale` | autenticado | 08 §6.R |  |
| GET | `/api/v1/portal/client/notifications` | customer | 08 §6.5 |  |
| GET | `/api/v1/portal/client/payment-gateway` | autenticado | 08 §6.R |  |
| GET | `/api/v1/portal/client/payments` | customer | 08 §6.5 |  |
| GET | `/api/v1/portal/client/profile` | autenticado | 08 §6.R |  |
| PATCH | `/api/v1/portal/client/profile` | autenticado | 08 §6.R |  |
| PUT | `/api/v1/portal/client/profile/consents/{channel}` | autenticado | 08 §6.R | 🔒 |
| GET | `/api/v1/portal/client/quotes` | customer | 08 §6.5 |  |
| GET | `/api/v1/portal/client/quotes/{code}` | customer | 08 §6.5 |  |
| POST | `/api/v1/portal/client/quotes/{code}/approve` | customer | 08 §6.5 | 🔑 🔒 |
| GET | `/api/v1/portal/client/quotes/{code}/pdf` | customer | 08 §6.5 |  |
| POST | `/api/v1/portal/client/quotes/{code}/reject` | customer | 08 §6.5 | 🔒 |
| POST | `/api/v1/portal/client/quotes/{code}/update-request` | customer | 08 §6.5 |  |
| POST | `/api/v1/portal/client/quotes/{code}/view` | customer | 08 §6.5 |  |
| GET | `/api/v1/portal/client/receivables` | customer | 08 §6.5 |  |
| POST | `/api/v1/portal/client/receivables/{code}/payment-reports` | autenticado | 08 §6.R | 🔑 |
| POST | `/api/v1/portal/client/receivables/{code}/payment-session` | autenticado | 08 §6.R |  |
| POST | `/api/v1/portal/client/receivables/{code}/payments` | customer | 08 §6.5 | 🔑 |
| GET | `/api/v1/portal/client/reservations` | customer | 08 §6.5 |  |
| GET | `/api/v1/portal/client/reservations/{code}` | customer | 08 §6.5 |  |
| GET | `/api/v1/portal/client/reservations/{code}/itinerary.pdf` | customer | 08 §6.5 |  |
| GET | `/api/v1/portal/client/session` | autenticado | 08 §6.R |  |
| GET | `/api/v1/portal/client/tickets` | customer | 08 §6.5 |  |
| POST | `/api/v1/portal/client/tickets` | customer | 08 §6.5 |  |

### Administración y reportes (9)

| Método | Ruta | Permiso | Spec | Marcas |
|---|---|---|---|---|
| GET | `/api/v1/dashboard/executive` | TA/MG (reports.view) | 09 §6.7 |  |
| GET | `/api/v1/dashboard/home` | autenticado | 09 §6.R |  |
| GET | `/api/v1/dashboard/manager` | quotes.approve_internal \| approvals.view | 09 §6.7 |  |
| GET | `/api/v1/reports/exports` | reports.export | 09 §6.7 |  |
| POST | `/api/v1/reports/exports` | reports.export (o admin.audit.view para auditoría) | 09 §6.7 | 🔑 |
| GET | `/api/v1/reports/exports/{id}/download` | reports.export | 09 §6.7 |  |
| GET | `/api/v1/reports/kpis` | reports.view | 09 §6.R |  |
| GET | `/api/v1/reports/process-map` | reports.view | 09 §6.R |  |
| GET | `/api/v1/reports/{report}` | reports.view + pestaña permitida | 09 §6.7 |  |

### Tesorería y reclamaciones (20)

| Método | Ruta | Permiso | Spec | Marcas |
|---|---|---|---|---|
| GET | `/api/v1/crm/claim-book` | crm.claims.manage | 12 §6 |  |
| POST | `/api/v1/crm/claim-book` | crm.claims.manage (presencial) | 12 §6 | 🔑 |
| POST | `/api/v1/crm/claim-book/deadline-alerts` | crm.claims.manage | 12 §6.R |  |
| POST | `/api/v1/crm/claim-book/exports` | crm.claims.manage (+ reports.export) | 12 §6 |  |
| GET | `/api/v1/crm/claim-book/reports` | crm.claims.manage (+ reports.export) | 12 §6 |  |
| GET | `/api/v1/crm/claim-book/settings` | ver crm.claims.manage | 12 §6 |  |
| PUT | `/api/v1/crm/claim-book/settings` | editar admin.settings.manage | 12 §6 |  |
| GET | `/api/v1/crm/claim-book/{id}` | crm.claims.manage / consumidor dueño | 12 §6 |  |
| PATCH | `/api/v1/crm/claim-book/{id}` | crm.claims.manage | 12 §6.R |  |
| GET | `/api/v1/crm/claim-book/{id}/audit` | crm.claims.manage | 12 §6.R |  |
| GET | `/api/v1/crm/claim-book/{id}/certificate` | crm.claims.manage / dueño | 12 §6 |  |
| POST | `/api/v1/crm/claim-book/{id}/close` | crm.claims.manage | 12 §6 | 🔒 |
| PATCH | `/api/v1/crm/claim-book/{id}/links` | crm.claims.manage | 12 §6 |  |
| POST | `/api/v1/crm/claim-book/{id}/notes` | crm.claims.manage | 12 §6.R |  |
| POST | `/api/v1/crm/claim-book/{id}/response` | crm.claims.manage | 12 §6 | 🔑 |
| POST | `/api/v1/crm/claim-book/{id}/response/resend` | crm.claims.manage | 12 §6 |  |
| POST | `/api/v1/crm/claim-book/{id}/review` | crm.claims.manage | 12 §6 | 🔒 |
| GET | `/api/v1/portal/claim-book` | sesión cliente/pasajero | 12 §6 |  |
| POST | `/api/v1/portal/claim-book` | sesión cliente/pasajero | 12 §6 | 🔑 |
| POST | `/api/v1/public/claim-book` | público (rate limit 5/min por IP + captcha) | 12 §6 | 🔑 🌐 |

### Motor de reservas (10)

| Método | Ruta | Permiso | Spec | Marcas |
|---|---|---|---|---|
| GET | `/api/v1/catalog/products/{id}/availability-ranges` | catalog.products.view | 16 §6.2 |  |
| POST | `/api/v1/catalog/products/{id}/availability-ranges` | catalog.products.manage_availability | 16 §6.2 |  |
| POST | `/api/v1/catalog/products/{id}/availability-ranges/close-dates` | catalog.products.manage_availability | 16 §6.2 |  |
| PATCH | `/api/v1/catalog/products/{id}/availability-ranges/{rangeId}` | catalog.products.manage_availability | 16 §6.2 | 🔒 |
| DELETE | `/api/v1/catalog/products/{id}/availability-ranges/{rangeId}` | catalog.products.manage_availability | 16 §6.2 | 🔒 |
| PUT | `/api/v1/catalog/products/{id}/operation` | catalog.products.manage_availability | 16 §6.2 |  |
| GET | `/api/v1/catalog/products/{id}/pax-rules` | catalog.products.view | 16 §6.2 |  |
| PUT | `/api/v1/catalog/products/{id}/pax-rules` | catalog.products.update | 16 §6.2 |  |
| DELETE | `/api/v1/catalog/products/{id}/pax-rules` | catalog.products.view y catalog.products.update | 16 §6.R |  |
| POST | `/api/v1/catalog/products/{id}/pax-rules/simulate` | catalog.products.view | 16 §6.2 |  |

## Fase 2 · Canales y campo

### Reservas (6)

| Método | Ruta | Permiso | Spec | Marcas |
|---|---|---|---|---|
| POST | `/api/v1/pax-feedback/{code}/incident` | operations.incidents | 04 §6 | 🔑 |
| POST | `/api/v1/pax-feedback/{code}/read` | inbox.manage | 04 §6 |  |
| POST | `/api/v1/pax-feedback/{code}/reply` | inbox.manage | 04 §6 | 🔑 |
| GET | `/api/v1/reservations/{id}/pax-feedback` | reservations.view | 04 §6 |  |
| GET | `/api/v1/reservations/{id}/pax-messages` | reservations.view | 04 §6 |  |
| GET | `/api/v1/reservations/{id}/web-snapshot` | reservations.view | 04 §6 |  |

### Operaciones y móvil (28)

| Método | Ruta | Permiso | Spec | Marcas |
|---|---|---|---|---|
| POST | `/api/v1/mobile/devices` | autenticado | 05 §6.7 |  |
| DELETE | `/api/v1/mobile/devices/{id}` | autenticado | 05 §6.7 |  |
| GET | `/api/v1/mobile/operator` | operations.assign | 05 §6.R |  |
| POST | `/api/v1/mobile/operator/actions` | operations.view + vínculo recurso + AssignmentPolicy | 05 §6.7 |  |
| GET | `/api/v1/mobile/operator/assignments/{id}` | operations.view + vínculo recurso + AssignmentPolicy \| guía/conductor | 05 §6.7, 05 §6.9, 05 §6.10 |  |
| GET | `/api/v1/mobile/operator/bootstrap` | operations.view + vínculo recurso | 05 §6.7 |  |
| GET | `/api/v1/mobile/operator/incidents` | operations.view + vínculo recurso + AssignmentPolicy | 05 §6.7 |  |
| POST | `/api/v1/mobile/operator/incidents` | operations.incidents + vínculo | 05 §6.7 | 🔑 |
| GET | `/api/v1/mobile/operator/me` | operations.view + vínculo recurso | 05 §6.7 |  |
| GET | `/api/v1/mobile/operator/scan-manifest` | operations.view y operations.checkin | 05 §6.R |  |
| POST | `/api/v1/mobile/operator/sync` | operations.view + vínculo recurso + AssignmentPolicy | 05 §6.7 |  |
| GET | `/api/v1/mobile/operator/today` | operations.view | 05 §6.R |  |
| GET | `/api/v1/mobile/passenger` | operations.assign | 05 §6.R |  |
| GET | `/api/v1/mobile/passenger/alerts` | reservations.view + vínculo | 05 §6.8 |  |
| POST | `/api/v1/mobile/passenger/alerts/{id}/read` | reservations.view + vínculo | 05 §6.8 |  |
| GET | `/api/v1/mobile/passenger/documents` | reservations.view + vínculo | 05 §6.8 |  |
| GET | `/api/v1/mobile/passenger/documents/{id}/download` | reservations.view + vínculo | 05 §6.8 |  |
| GET | `/api/v1/mobile/passenger/feedback` | autenticado | 05 §6.R |  |
| POST | `/api/v1/mobile/passenger/feedback` | passenger | 05 §6.9 | 🔑 |
| GET | `/api/v1/mobile/passenger/itinerary` | reservations.view + vínculo | 05 §6.8 |  |
| GET | `/api/v1/mobile/passenger/messages` | reservations.view + vínculo \| passenger | 05 §6.8, 05 §6.9 |  |
| POST | `/api/v1/mobile/passenger/messages` | reservations.view + vínculo | 05 §6.8 |  |
| POST | `/api/v1/mobile/passenger/messages/{id}/read` | passenger | 05 §6.9 |  |
| GET | `/api/v1/mobile/passenger/support` | reservations.view + vínculo | 05 §6.8 |  |
| GET | `/api/v1/mobile/passenger/trip` | reservations.view + vínculo | 05 §6.8 |  |
| GET | `/api/v1/mobile/passenger/vouchers` | reservations.view + vínculo | 05 §6.8 |  |
| GET | `/api/v1/mobile/passenger/vouchers/{id}` | reservations.view + vínculo | 05 §6.8 |  |
| POST | `/api/v1/ops/rooming/prefill` | reservations.modify | 05 §6.9 | 🔑 |

### Extranet de proveedores (43)

| Método | Ruta | Permiso | Spec | Marcas |
|---|---|---|---|---|
| POST | `/api/v1/catalog/providers/{id}/users` | catalog.providers.manage + admin.users.manage | 06 §6 |  |
| GET | `/api/v1/catalog/rate-requests` | catalog.providers.manage | 06 §6 |  |
| POST | `/api/v1/catalog/rate-requests/{id}/approve` | catalog.products.manage_rates | 06 §6 |  |
| POST | `/api/v1/catalog/rate-requests/{id}/reject` | catalog.products.manage_rates | 06 §6 |  |
| POST | `/api/v1/finance/supplier-invoices/{id}/observe` | finance.payables | 06 §6 |  |
| POST | `/api/v1/finance/supplier-invoices/{id}/reject` | finance.payables | 06 §6 |  |
| POST | `/api/v1/finance/supplier-invoices/{id}/validate` | finance.payables | 06 §6 |  |
| GET | `/api/v1/ops/supplier-responses` | operations.view | 06 §6 |  |
| POST | `/api/v1/ops/supplier-responses/{id}/accept` | operations.assign | 06 §6 |  |
| POST | `/api/v1/ops/supplier-responses/{id}/reject` | operations.assign | 06 §6 |  |
| GET | `/api/v1/supplier/calendar` | supplier.portal.view | 06 §6.R |  |
| GET | `/api/v1/supplier/company` | supplier.portal.view | 06 §6.R |  |
| POST | `/api/v1/supplier/company/contacts` | supplier.users.manage | 06 §6.R |  |
| PATCH | `/api/v1/supplier/company/contacts/{id}` | supplier.users.manage | 06 §6.R |  |
| DELETE | `/api/v1/supplier/company/contacts/{id}` | supplier.users.manage | 06 §6.R |  |
| GET | `/api/v1/supplier/contract` | supplier.portal.view | 06 §6 |  |
| GET | `/api/v1/supplier/dashboard` | supplier.portal.view | 06 §6 |  |
| GET | `/api/v1/supplier/home` | supplier.portal.view | 06 §6.R |  |
| GET | `/api/v1/supplier/incidents` | supplier.portal.view | 06 §6 |  |
| POST | `/api/v1/supplier/incidents` | supplier.incidents.report | 06 §6 | 🔑 |
| GET | `/api/v1/supplier/incidents/{id}` | supplier.portal.view | 06 §6 |  |
| POST | `/api/v1/supplier/incidents/{id}/comments` | supplier.incidents.report | 06 §6 |  |
| GET | `/api/v1/supplier/me` | supplier.portal.view | 06 §6 |  |
| GET | `/api/v1/supplier/payables` | supplier.payables.view | 06 §6 |  |
| POST | `/api/v1/supplier/payables/{id}/invoices` | supplier.invoices.upload | 06 §6 | 🔑 |
| GET | `/api/v1/supplier/rate-requests` | supplier.portal.view | 06 §6 |  |
| POST | `/api/v1/supplier/rate-requests` | supplier.rates.request | 06 §6 | 🔑 |
| PATCH | `/api/v1/supplier/rate-requests/{code}` | supplier.rates.request | 06 §6.R |  |
| POST | `/api/v1/supplier/rate-requests/{code}/withdraw` | supplier.rates.request | 06 §6 |  |
| GET | `/api/v1/supplier/rates` | supplier.portal.view | 06 §6 |  |
| GET | `/api/v1/supplier/requests` | supplier.portal.view | 06 §6 |  |
| GET | `/api/v1/supplier/requests/{serviceId}` | supplier.portal.view | 06 §6 |  |
| POST | `/api/v1/supplier/requests/{serviceId}/alternative` | supplier.requests.respond | 06 §6 | 🔑 |
| POST | `/api/v1/supplier/requests/{serviceId}/confirm` | supplier.requests.respond | 06 §6 | 🔑 🔒 |
| POST | `/api/v1/supplier/requests/{serviceId}/reject` | supplier.requests.respond | 06 §6 | 🔑 🔒 |
| GET | `/api/v1/supplier/rooming-lists` | supplier.portal.view | 06 §6 |  |
| POST | `/api/v1/supplier/rooming-lists/{id}/acknowledge` | supplier.rooming.manage | 06 §6 | 🔑 |
| POST | `/api/v1/supplier/rooming-lists/{id}/confirm` | supplier.rooming.manage | 06 §6 | 🔑 🔒 |
| GET | `/api/v1/supplier/rooming-lists/{id}/export` | supplier.portal.view | 06 §6.9 |  |
| POST | `/api/v1/supplier/rooming-rooms/{id}/observations` | supplier.rooming.manage | 06 §6 | 🔑 |
| GET | `/api/v1/supplier/session` | supplier.portal.view | 06 §6.R |  |
| GET | `/api/v1/supplier/vouchers` | supplier.portal.view | 06 §6 |  |
| POST | `/api/v1/supplier/vouchers/redeem` | supplier.vouchers.redeem | 06 §6 | 🔑 🔒 |

### Finanzas (23)

| Método | Ruta | Permiso | Spec | Marcas |
|---|---|---|---|---|
| GET | `/api/v1/finance/bank-lines` | finance.payments.register | 07 §6.7 |  |
| GET | `/api/v1/finance/bank-lines/{code}/candidates` | (finance.payments.register o finance.profitability) y finance.payments.register | 07 §6.R |  |
| POST | `/api/v1/finance/bank-lines/{code}/confirm` | finance.payments.register | 07 §6.7 | 🔒 |
| POST | `/api/v1/finance/bank-lines/{code}/reject` | finance.payments.register | 07 §6.7 | 🔒 |
| POST | `/api/v1/finance/bank-lines/{code}/resolve` | finance.payments.register | 07 §6.7 | 🔒 |
| POST | `/api/v1/finance/bank-statements` | finance.payments.register | 07 §6.7 | 🔑 |
| GET | `/api/v1/finance/invoices` | finance.invoicing | 07 §6.6 | 🧩 `invoices:read` |
| POST | `/api/v1/finance/invoices` | finance.invoicing | 07 §6.6 | 🔑 |
| GET | `/api/v1/finance/invoices/summary` | finance.invoicing | 07 §6.6 |  |
| POST | `/api/v1/finance/invoices/validate` | finance.invoicing | 07 §6.6 |  |
| GET | `/api/v1/finance/invoices/{number}` | finance.invoicing | 07 §6.6 | 🧩 `invoices:read` |
| GET | `/api/v1/finance/invoices/{number}/cdr` | finance.invoicing (+ portal cliente para los suyos) | 07 §6.6 |  |
| POST | `/api/v1/finance/invoices/{number}/deliver` | finance.invoicing | 07 §6.6 | 🔑 |
| GET | `/api/v1/finance/invoices/{number}/pdf` | finance.invoicing (+ portal cliente para los suyos) | 07 §6.6 |  |
| POST | `/api/v1/finance/invoices/{number}/resend` | finance.invoicing | 07 §6.6 | 🔑 🔒 |
| POST | `/api/v1/finance/invoices/{number}/status-check` | finance.invoicing | 07 §6.6 |  |
| POST | `/api/v1/finance/invoices/{number}/void` | finance.invoicing | 07 §6.6 | 🔑 |
| GET | `/api/v1/finance/invoices/{number}/xml` | finance.invoicing (+ portal cliente para los suyos) | 07 §6.6 |  |
| GET | `/api/v1/finance/receivables/{code}/invoice-draft` | finance.invoicing | 07 §6.6 |  |
| GET | `/api/v1/finance/reconciliation/closures` | finance.payments.register | 07 §6.7 |  |
| POST | `/api/v1/finance/reconciliation/closures` | finance.payments.register | 07 §6.7 | 🔑 |
| POST | `/api/v1/finance/reconciliation/matching` | finance.payments.register | 07 §6.7 | 🔑 |
| POST | `/api/v1/integrations/fiscal/{provider}/webhook` | Firma del proveedor | 07 §6.6 | 🪝 |

### Canales y portales (102)

| Método | Ruta | Permiso | Spec | Marcas |
|---|---|---|---|---|
| GET | `/api/v1/b2b/agency` | autenticado | 08 §6.R |  |
| POST | `/api/v1/b2b/auth/login` | público | 08 §6.2 | 🌐 |
| POST | `/api/v1/b2b/auth/logout` | rol b2b | 08 §6.2 |  |
| GET | `/api/v1/b2b/brand` | rol b2b | 08 §6.9 |  |
| POST | `/api/v1/b2b/brand` | reservations.create | 08 §6.9 |  |
| GET | `/api/v1/b2b/catalog` | rol b2b | 08 §6.2 |  |
| GET | `/api/v1/b2b/catalog-photos/{key}` | catalog.products.view | 08 §6.R |  |
| GET | `/api/v1/b2b/catalog/{code}` | catalog.products.view | 08 §6.R |  |
| GET | `/api/v1/b2b/catalog/{code}/departures` | rol b2b | 08 §6.2 |  |
| GET | `/api/v1/b2b/home` | autenticado | 08 §6.R |  |
| GET | `/api/v1/b2b/me` | rol b2b | 08 §6.2 |  |
| POST | `/api/v1/b2b/receivables/{id}/payment-reports` | rol b2b | 08 §6.2 | 🔑 |
| GET | `/api/v1/b2b/reservations` | rol b2b | 08 §6.2 |  |
| POST | `/api/v1/b2b/reservations` | rol b2b | 08 §6.2 | 🔑 |
| POST | `/api/v1/b2b/reservations/quote-price` | rol b2b | 08 §6.2 |  |
| GET | `/api/v1/b2b/reservations/{code}` | rol b2b | 08 §6.2 |  |
| POST | `/api/v1/b2b/reservations/{code}/cancel-request` | reservations.create | 08 §6.R |  |
| DELETE | `/api/v1/b2b/reservations/{code}/cancel-request` | reservations.create | 08 §6.R |  |
| PUT | `/api/v1/b2b/reservations/{code}/passengers/{seq}` | reservations.create | 08 §6.R |  |
| POST | `/api/v1/b2b/settlement-requests` | rol b2b | 08 §6.2 | 🔑 |
| GET | `/api/v1/b2b/statement` | rol b2b | 08 §6.2 |  |
| GET | `/api/v1/b2b/vouchers/{code}/pdf` | rol b2b | 08 §6.2 |  |
| GET | `/api/v1/b2b/white-label/reservations/{code}/itinerary.pdf` | reservations.view | 08 §6.9 |  |
| GET | `/api/v1/b2b/white-label/vouchers/{code}/pdf` | reservations.view | 08 §6.9 |  |
| PUT | `/api/v1/catalog/products/{id}/b2b-rates/{agencyId}` | channels.b2b.manage \| catalog.products.manage_b2b | 08 §6.1 |  |
| POST | `/api/v1/catalog/promotions/{id}/activate` | channels.ecommerce.manage \| catalog.products.manage_promotions | 08 §6.3 |  |
| POST | `/api/v1/catalog/promotions/{id}/deactivate` | channels.ecommerce.manage \| catalog.products.manage_promotions | 08 §6.3 |  |
| GET | `/api/v1/channels/b2b` | channels.b2b.manage | 08 §6.R |  |
| GET | `/api/v1/channels/b2b/agencies` | channels.b2b.manage | 08 §6.1 |  |
| POST | `/api/v1/channels/b2b/agencies` | channels.b2b.manage | 08 §6.1 |  |
| GET | `/api/v1/channels/b2b/agencies/{id}` | channels.b2b.manage | 08 §6.1 |  |
| PATCH | `/api/v1/channels/b2b/agencies/{id}` | channels.b2b.manage | 08 §6.1 | 🔒 |
| DELETE | `/api/v1/channels/b2b/agencies/{id}` | channels.b2b.manage | 08 §6.R | 🔒 |
| POST | `/api/v1/channels/b2b/agencies/{id}/block` | channels.b2b.manage | 08 §6.1 | 🔒 |
| GET | `/api/v1/channels/b2b/agencies/{id}/credit-movements` | channels.b2b.manage | 08 §6.1 |  |
| POST | `/api/v1/channels/b2b/agencies/{id}/impersonation` | channels.b2b.manage | 08 §6.1 |  |
| POST | `/api/v1/channels/b2b/agencies/{id}/unblock` | channels.b2b.manage | 08 §6.1 | 🔒 |
| POST | `/api/v1/channels/b2b/agencies/{id}/users` | channels.b2b.manage y admin.users.manage | 08 §6.R |  |
| GET | `/api/v1/channels/b2b/price-lists` | channels.b2b.manage | 08 §6.1 |  |
| GET | `/api/v1/channels/b2b/product-rates` | channels.b2b.manage | 08 §6.1 |  |
| GET | `/api/v1/channels/b2b/settlement-requests` | channels.b2b.manage \| finance.commissions | 08 §6.1 |  |
| GET | `/api/v1/channels/b2b/summary` | channels.b2b.manage | 08 §6.1 |  |
| GET | `/api/v1/channels/customer-portal` | channels.b2b.manage o channels.cms.publish o crm.clients.manage | 08 §6.R |  |
| GET | `/api/v1/channels/ecommerce` | channels.ecommerce.manage | 08 §6.R |  |
| GET | `/api/v1/channels/ecommerce/orders` | channels.ecommerce.manage | 08 §6.3 |  |
| GET | `/api/v1/channels/ecommerce/orders/{code}` | channels.ecommerce.manage | 08 §6.3 |  |
| POST | `/api/v1/channels/ecommerce/orders/{code}/cancel` | channels.ecommerce.manage | 08 §6.3 | 🔒 |
| POST | `/api/v1/channels/ecommerce/orders/{code}/payment-link` | channels.ecommerce.manage | 08 §6.3 | 🔑 |
| GET | `/api/v1/channels/ecommerce/products` | channels.ecommerce.manage | 08 §6.3 |  |
| POST | `/api/v1/channels/ecommerce/products/{id}/publish` | channels.ecommerce.manage | 08 §6.3 |  |
| POST | `/api/v1/channels/ecommerce/products/{id}/unpublish` | channels.ecommerce.manage | 08 §6.3 |  |
| GET | `/api/v1/channels/ecommerce/promotions` | channels.ecommerce.manage | 08 §6.3 |  |
| GET | `/api/v1/channels/ecommerce/summary` | channels.ecommerce.manage | 08 §6.3 |  |
| GET | `/api/v1/channels/passenger-portal` | channels.b2b.manage o channels.cms.publish o operations.assign | 08 §6.R |  |
| PUT | `/api/v1/channels/passenger-portal/feedback/{code}/reply` | channels.b2b.manage o channels.cms.publish o operations.assign | 08 §6.R |  |
| POST | `/api/v1/channels/passenger-portal/feedback/{code}/status` | channels.b2b.manage o channels.cms.publish o operations.assign | 08 §6.R |  |
| POST | `/api/v1/channels/passenger-portal/preview` | channels.b2b.manage o channels.cms.publish o operations.assign | 08 §6.R |  |
| GET | `/api/v1/channels/review-invitations` | channels.ecommerce.manage o crm.clients.manage | 08 §6.R |  |
| GET | `/api/v1/channels/review-links` | channels.ecommerce.manage o crm.clients.manage | 08 §6.R |  |
| PUT | `/api/v1/channels/review-links` | (channels.ecommerce.manage o crm.clients.manage) y channels.ecommerce.manage | 08 §6.R |  |
| POST | `/api/v1/channels/review-links/test` | (channels.ecommerce.manage o crm.clients.manage) y channels.ecommerce.manage | 08 §6.R |  |
| GET | `/api/v1/cms/contents` | channels.cms.publish (+ channels.cms.edit propuesto) | 08 §6.4 |  |
| POST | `/api/v1/cms/contents` | channels.cms.publish (+ channels.cms.edit propuesto) | 08 §6.4 |  |
| GET | `/api/v1/cms/contents/{id}` | channels.cms.publish (+ channels.cms.edit propuesto) | 08 §6.4 |  |
| PATCH | `/api/v1/cms/contents/{id}` | channels.cms.publish (+ channels.cms.edit propuesto) (publicado → publish) | 08 §6.4 | 🔒 |
| DELETE | `/api/v1/cms/contents/{id}` | (channels.cms.publish o channels.cms.edit) y channels.cms.publish | 08 §6.R | 🔒 |
| POST | `/api/v1/cms/contents/{id}/approve` | channels.cms.publish | 08 §6.4 | 🔒 |
| POST | `/api/v1/cms/contents/{id}/preview` | channels.cms.publish | 08 §6.4 |  |
| POST | `/api/v1/cms/contents/{id}/publish` | channels.cms.publish | 08 §6.4 | 🔒 |
| POST | `/api/v1/cms/contents/{id}/return` | channels.cms.publish | 08 §6.4 | 🔒 |
| POST | `/api/v1/cms/contents/{id}/submit` | channels.cms.publish (+ channels.cms.edit propuesto) (publicado → publish) | 08 §6.4 | 🔒 |
| GET | `/api/v1/cms/contents/{id}/translations` | channels.cms.publish | 08 §6.R |  |
| PUT | `/api/v1/cms/contents/{id}/translations/{locale}` | channels.cms.publish | 08 §6.R |  |
| DELETE | `/api/v1/cms/contents/{id}/translations/{locale}` | channels.cms.publish | 08 §6.R |  |
| POST | `/api/v1/cms/contents/{id}/unpublish` | channels.cms.publish | 08 §6.4 | 🔒 |
| PUT | `/api/v1/portal/client/reservations/{code}/companions` | customer \| cliente dueño | 08 §6.7, 15 §6.6 | 🔒 |
| GET | `/api/v1/portal/client/reservations/{code}/web-summary` | customer | 08 §6.7 |  |
| GET | `/api/v1/portal/passenger/activities` | passenger | 08 §6.6 |  |
| GET | `/api/v1/portal/passenger/alerts` | passenger | 08 §6.6 |  |
| POST | `/api/v1/portal/passenger/alerts/{incidentId}/ack` | passenger | 08 §6.6 |  |
| POST | `/api/v1/portal/passenger/auth/link` | público | 08 §6.6 | 🌐 |
| POST | `/api/v1/portal/passenger/auth/verify` | público | 08 §6.6 | 🌐 |
| GET | `/api/v1/portal/passenger/companions` | passenger | 08 §6.7 | 🔒 |
| PUT | `/api/v1/portal/passenger/companions` | passenger | 08 §6.7 | 🔒 |
| GET | `/api/v1/portal/passenger/contacts` | passenger | 08 §6.6 |  |
| GET | `/api/v1/portal/passenger/documents` | passenger | 08 §6.6 |  |
| GET | `/api/v1/portal/passenger/feedback` | passenger | 08 §6.7 |  |
| POST | `/api/v1/portal/passenger/feedback` | passenger | 08 §6.7 | 🔑 |
| GET | `/api/v1/portal/passenger/hotels` | passenger | 08 §6.6 |  |
| GET | `/api/v1/portal/passenger/itinerary` | passenger | 08 §6.6 |  |
| GET | `/api/v1/portal/passenger/messages` | passenger | 08 §6.7 |  |
| POST | `/api/v1/portal/passenger/messages` | passenger | 08 §6.6 |  |
| POST | `/api/v1/portal/passenger/messages/read-all` | passenger | 08 §6.7 |  |
| POST | `/api/v1/portal/passenger/messages/{id}/read` | passenger | 08 §6.7 |  |
| GET | `/api/v1/portal/passenger/reviews` | autenticado | 08 §6.R |  |
| POST | `/api/v1/portal/passenger/reviews` | autenticado | 08 §6.R |  |
| GET | `/api/v1/portal/passenger/transport` | passenger | 08 §6.6 |  |
| GET | `/api/v1/portal/passenger/trip` | passenger | 08 §6.6 |  |
| GET | `/api/v1/portal/passenger/vouchers` | passenger | 08 §6.6 |  |
| GET | `/api/v1/portal/passenger/vouchers/{code}` | passenger | 08 §6.6 |  |
| GET | `/api/v1/public/cms/contents/{slug}` | público | 08 §6.4 | 🌐 |
| GET | `/api/v1/public/cms/placements/{placement}` | portal | 08 §6.4 | 🌐 |

### Aprobaciones e inbox (50)

| Método | Ruta | Permiso | Spec | Marcas |
|---|---|---|---|---|
| GET | `/api/v1/approval-rules` | approvals.view | 10 §6 | 🔒 |
| POST | `/api/v1/approval-rules` | admin.settings.manage | 10 §6 | 🔒 |
| POST | `/api/v1/approval-rules/reset` | admin.settings.manage | 10 §6 |  |
| PATCH | `/api/v1/approval-rules/{id}` | admin.settings.manage | 10 §6 | 🔒 |
| DELETE | `/api/v1/approval-rules/{id}` | admin.settings.manage | 10 §6 | 🔒 |
| GET | `/api/v1/approvals` | approvals.view | 10 §6 |  |
| POST | `/api/v1/approvals` | approvals.view | 10 §6 | 🔑 |
| GET | `/api/v1/approvals/cancel-preview/{reservation}` | reservations.cancel o regla N | 10 §6 |  |
| GET | `/api/v1/approvals/counters` | approvals.view | 10 §6 |  |
| GET | `/api/v1/approvals/{code}` | approvals.view + visibilidad | 10 §6 |  |
| PATCH | `/api/v1/approvals/{code}` | approvals.view | 10 §6.R | 🔒 |
| POST | `/api/v1/approvals/{code}/approve` | Regla del nivel | 10 §6 | 🔑 🔒 |
| POST | `/api/v1/approvals/{code}/delegate` | Regla del nivel | 10 §6 | 🔒 |
| POST | `/api/v1/approvals/{code}/info-requests` | Regla del nivel | 10 §6 | 🔒 |
| POST | `/api/v1/approvals/{code}/info-requests/{id}/answer` | Solicitante / Manager | 10 §6 |  |
| POST | `/api/v1/approvals/{code}/reject` | Regla del nivel | 10 §6 | 🔑 🔒 |
| POST | `/api/v1/approvals/{code}/resubmit` | Solicitante / finance.payables / finance.commissions | 10 §6 | 🔑 |
| POST | `/api/v1/approvals/{code}/withdraw` | Solicitante | 10 §6 | 🔒 |
| POST | `/api/v1/inbox/attachments` | inbox.manage | 10 §6 |  |
| GET | `/api/v1/inbox/channel-accounts` | admin.settings.manage | 10 §6.R |  |
| PUT | `/api/v1/inbox/channel-accounts/{channel}` | admin.settings.manage | 10 §6.R |  |
| GET | `/api/v1/inbox/conversations` | inbox.view | 10 §6 |  |
| GET | `/api/v1/inbox/conversations/{code}` | inbox.view + Policy | 10 §6 |  |
| PATCH | `/api/v1/inbox/conversations/{code}` | inbox.manage | 10 §6 | 🔒 |
| POST | `/api/v1/inbox/conversations/{code}/activities` | crm.activities.manage | 10 §6 |  |
| POST | `/api/v1/inbox/conversations/{code}/assign` | inbox.manage (Ventas solo me) | 10 §6 | 🔒 |
| GET | `/api/v1/inbox/conversations/{code}/attachments/{attachment}` | inbox.view | 10 §6.R |  |
| GET | `/api/v1/inbox/conversations/{code}/audit` | inbox.view | 10 §6.R |  |
| POST | `/api/v1/inbox/conversations/{code}/lead` | crm.leads.manage | 10 §6 | 🔑 |
| POST | `/api/v1/inbox/conversations/{code}/link` | inbox.manage + crm.clients.manage | 10 §6 |  |
| GET | `/api/v1/inbox/conversations/{code}/link-options` | inbox.view y inbox.manage | 10 §6.R |  |
| POST | `/api/v1/inbox/conversations/{code}/messages` | inbox.manage | 10 §6 | 🔑 |
| POST | `/api/v1/inbox/conversations/{code}/notes` | inbox.manage | 10 §6 |  |
| POST | `/api/v1/inbox/conversations/{code}/reopen` | inbox.manage | 10 §6 | 🔒 |
| POST | `/api/v1/inbox/conversations/{code}/resolve` | inbox.manage | 10 §6 | 🔒 |
| POST | `/api/v1/inbox/conversations/{code}/unlink` | inbox.view y inbox.manage | 10 §6.R |  |
| GET | `/api/v1/inbox/response-times` | admin.settings.manage | 10 §6.R |  |
| PUT | `/api/v1/inbox/response-times` | admin.settings.manage | 10 §6.R |  |
| GET | `/api/v1/inbox/templates` | lectura inbox.view; escritura admin.settings.manage | 10 §6 |  |
| POST | `/api/v1/inbox/templates` | lectura inbox.view; escritura admin.settings.manage | 10 §6 |  |
| PATCH | `/api/v1/inbox/templates/{id}` | lectura inbox.view; escritura admin.settings.manage | 10 §6 |  |
| GET | `/api/v1/inbox/whatsapp/connection` | admin.settings.manage | 10 §6.R |  |
| POST | `/api/v1/inbox/whatsapp/connection` | admin.settings.manage | 10 §6.R |  |
| DELETE | `/api/v1/inbox/whatsapp/connection` | admin.settings.manage | 10 §6.R |  |
| PUT | `/api/v1/inbox/whatsapp/connection/own-app` | admin.settings.manage | 10 §6.R |  |
| POST | `/api/v1/integrations/email/inbound` | token de canal | 10 §6 | 🪝 |
| GET | `/api/v1/integrations/whatsapp/webhook` | Verify token | 10 §6 | 🌐 |
| POST | `/api/v1/integrations/whatsapp/webhook` | Firma HMAC | 10 §6 | 🪝 |
| GET | `/api/v1/integrations/whatsapp/webhook/{agency}` | Público | 10 §6.R |  |
| POST | `/api/v1/integrations/whatsapp/webhook/{agency}` | Público | 10 §6.R | 🪝 |

### Cupos y documentos de viaje (31)

| Método | Ruta | Permiso | Spec | Marcas |
|---|---|---|---|---|
| GET | `/api/v1/catalog/allotments` | catalog.allotments.manage \| catalog.products.view_profitability | 11 §6 |  |
| POST | `/api/v1/catalog/allotments` | catalog.allotments.manage | 11 §6 | 🔑 |
| GET | `/api/v1/catalog/allotments/grid` | catalog.allotments.manage \| catalog.products.view_profitability | 11 §6 |  |
| POST | `/api/v1/catalog/allotments/jobs/release` | catalog.allotments.manage | 11 §6 |  |
| GET | `/api/v1/catalog/allotments/pickup` | catalog.allotments.manage \| catalog.products.view_profitability | 11 §6 |  |
| GET | `/api/v1/catalog/allotments/{id}` | catalog.allotments.manage \| catalog.products.view_profitability | 11 §6 |  |
| PATCH | `/api/v1/catalog/allotments/{id}` | catalog.allotments.manage | 11 §6 | 🔒 |
| DELETE | `/api/v1/catalog/allotments/{id}` | (catalog.allotments.manage o catalog.products.view_profitability) y catalog.allotments.manage | 11 §6.R | 🔒 |
| GET | `/api/v1/catalog/allotments/{id}/charges` | catalog.allotments.manage \| catalog.products.view_profitability | 11 §6 |  |
| GET | `/api/v1/catalog/allotments/{id}/days/{date}` | catalog.allotments.manage \| catalog.products.view_profitability | 11 §6 |  |
| POST | `/api/v1/catalog/allotments/{id}/days/{date}/release` | catalog.allotments.manage | 11 §6 | 🔒 |
| PUT | `/api/v1/catalog/allotments/{id}/days/{date}/retention` | catalog.allotments.manage | 11 §6 | 🔒 |
| DELETE | `/api/v1/catalog/allotments/{id}/days/{date}/retention` | catalog.allotments.manage | 11 §6 | 🔒 |
| POST | `/api/v1/catalog/allotments/{id}/release` | catalog.allotments.manage | 11 §6 | 🔑 🔒 |
| GET | `/api/v1/catalog/allotments/{id}/requests` | catalog.allotments.manage \| catalog.products.view_profitability | 11 §6 |  |
| POST | `/api/v1/catalog/allotments/{id}/requests` | catalog.allotments.manage | 11 §6 | 🔑 |
| POST | `/api/v1/catalog/allotments/{id}/requests/{rid}/respond` | catalog.allotments.manage | 11 §6 | 🔒 |
| GET | `/api/v1/ops/travel-docs` | operations.travel_docs \| reservations.create (owner=me forzado) | 11 §6 |  |
| POST | `/api/v1/ops/travel-docs/jobs/reminders` | operations.travel_docs | 11 §6 |  |
| GET | `/api/v1/ops/travel-docs/passengers` | operations.travel_docs \| reservations.create (owner=me forzado) | 11 §6 |  |
| GET | `/api/v1/reservations/{id}/travel-docs` | operations.travel_docs \| reservations.create (owner=me forzado) + Policy ownership | 11 §6 |  |
| GET | `/api/v1/reservations/{id}/travel-docs/gate` | operations.view | 11 §6 |  |
| POST | `/api/v1/reservations/{id}/travel-docs/requests` | operations.travel_docs \| asesor dueño | 11 §6 | 🔑 |
| PUT | `/api/v1/reservations/{id}/travel-docs/{passengerId}/emergency-contact` | operations.travel_docs | 11 §6 |  |
| PUT | `/api/v1/reservations/{id}/travel-docs/{passengerId}/special-attention` | operations.travel_docs | 11 §6 |  |
| GET | `/api/v1/reservations/{id}/travel-docs/{passengerId}/{type}/file` | operations.travel_docs o reservations.create | 11 §6.R |  |
| POST | `/api/v1/reservations/{id}/travel-docs/{passengerId}/{type}/files` | operations.travel_docs (portal cliente: token de portal) | 11 §6 | 🔑 |
| POST | `/api/v1/reservations/{id}/travel-docs/{passengerId}/{type}/observe` | operations.travel_docs | 11 §6 | 🔒 |
| POST | `/api/v1/reservations/{id}/travel-docs/{passengerId}/{type}/validate` | operations.travel_docs | 11 §6 | 🔒 |
| GET | `/api/v1/settings/travel-docs` | lectura | 11 §6 |  |
| PUT | `/api/v1/settings/travel-docs` | operations.travel_docs | 11 §6 |  |

### Tesorería y reclamaciones (30)

| Método | Ruta | Permiso | Spec | Marcas |
|---|---|---|---|---|
| GET | `/api/v1/treasury/accounts` | finance.treasury | 12 §6 |  |
| POST | `/api/v1/treasury/accounts` | admin.settings.manage | 12 §6 | 🔒 |
| PATCH | `/api/v1/treasury/accounts/{id}` | admin.settings.manage | 12 §6 | 🔒 |
| GET | `/api/v1/treasury/accounts/{id}/movements` | finance.treasury | 12 §6 |  |
| GET | `/api/v1/treasury/cash-flow` | finance.treasury | 12 §6 |  |
| POST | `/api/v1/treasury/counts/{id}/approve` | finance.profitability + approvals.view | 12 §6 | 🔒 |
| GET | `/api/v1/treasury/counts/{id}/pdf` | finance.treasury | 12 §6.R |  |
| POST | `/api/v1/treasury/counts/{id}/validate` | finance.invoicing | 12 §6 |  |
| GET | `/api/v1/treasury/fx/revaluation-preview` | finance.treasury | 12 §6 |  |
| POST | `/api/v1/treasury/fx/revaluations` | finance.invoicing | 12 §6 |  |
| POST | `/api/v1/treasury/gateway/{account}/settlements` | finance.payments.register | 12 §6 | 🔑 |
| GET | `/api/v1/treasury/movements` | finance.treasury | 12 §6 |  |
| POST | `/api/v1/treasury/movements` | finance.payments.register | 12 §6 | 🔑 |
| GET | `/api/v1/treasury/movements/{code}/receipt` | finance.treasury | 12 §6.R |  |
| POST | `/api/v1/treasury/movements/{code}/void` | finance.payments.register | 12 §6 |  |
| GET | `/api/v1/treasury/payment-methods` | finance.treasury | 12 §6.R |  |
| POST | `/api/v1/treasury/payment-methods` | finance.treasury y admin.settings.manage | 12 §6.R |  |
| PATCH | `/api/v1/treasury/payment-methods/{code}` | finance.treasury y admin.settings.manage | 12 §6.R |  |
| DELETE | `/api/v1/treasury/payment-methods/{code}` | finance.treasury y admin.settings.manage | 12 §6.R |  |
| POST | `/api/v1/treasury/petty-cash/{account}/counts` | finance.payments.register | 12 §6 |  |
| POST | `/api/v1/treasury/petty-cash/{account}/expenses` | finance.payments.register | 12 §6 | 🔑 |
| POST | `/api/v1/treasury/petty-cash/{account}/replenishments` | finance.payments.register | 12 §6 |  |
| POST | `/api/v1/treasury/petty-cash/{account}/sessions` | finance.payments.register | 12 §6 |  |
| POST | `/api/v1/treasury/replenishments/{id}/approve` | finance.profitability + approvals.view | 12 §6 | 🔒 |
| POST | `/api/v1/treasury/replenishments/{id}/pay` | finance.payments.register | 12 §6 | 🔑 |
| POST | `/api/v1/treasury/replenishments/{id}/reject` | finance.profitability + approvals.view | 12 §6 | 🔒 |
| GET | `/api/v1/treasury/settings` | finance.treasury | 12 §6.R |  |
| PATCH | `/api/v1/treasury/settings` | finance.treasury y admin.settings.manage | 12 §6.R | 🔒 |
| POST | `/api/v1/treasury/sync` | finance.treasury | 12 §6 |  |
| POST | `/api/v1/treasury/transfers` | finance.payments.register | 12 §6 | 🔑 |

### Sitio web público (113)

| Método | Ruta | Permiso | Spec | Marcas |
|---|---|---|---|---|
| POST | `/api/v1/public/analytics/events` | público (con consentimiento) | 15 §6.4 | 🌐 |
| POST | `/api/v1/public/auth/email/resend` | autenticado | 15 §6.R | 🌐 |
| POST | `/api/v1/public/auth/email/verify` | público / token | 15 §6.5 | 🌐 |
| POST | `/api/v1/public/auth/login` | público / token | 15 §6.5 | 🌐 |
| POST | `/api/v1/public/auth/logout` | público / token | 15 §6.5 |  |
| POST | `/api/v1/public/auth/password/forgot` | público / token | 15 §6.5 | 🌐 |
| POST | `/api/v1/public/auth/register` | público / token | 15 §6.5 | 🌐 |
| POST | `/api/v1/public/availability` | público | 15 §6.2 | 🌐 |
| GET | `/api/v1/public/blog-preview/{token}` | Público | 15 §6.R | 🌐 |
| GET | `/api/v1/public/blog/images/{id}` | Público | 15 §6.R | 🌐 |
| GET | `/api/v1/public/booking-rules` | público | 15 §6.6 | 🌐 |
| GET | `/api/v1/public/campaigns/click/{token}` | Público | 15 §6.R | 🌐 |
| GET | `/api/v1/public/campaigns/open/{token}` | Público | 15 §6.R | 🌐 |
| GET | `/api/v1/public/captcha` | Público | 15 §6.R | 🌐 |
| POST | `/api/v1/public/carts` | público \| X-KipuControl-Key + Origin verificado | 15 §6.2, 17 §6 | 🔑 🌐 |
| GET | `/api/v1/public/carts/current` | token carrito | 15 §6.2 | 🌐 |
| POST | `/api/v1/public/carts/current/items` | token carrito | 15 §6.2, 15 §6.6 | 🔑 🌐 |
| PATCH | `/api/v1/public/carts/current/items/{line}` | token carrito | 15 §6.2 | 🌐 |
| DELETE | `/api/v1/public/carts/current/items/{line}` | token carrito | 15 §6.2 | 🌐 |
| POST | `/api/v1/public/carts/current/items/{line}/hold` | token carrito | 15 §6.2 | 🌐 |
| PATCH | `/api/v1/public/carts/current/items/{line}/removed-lines` | token carrito | 15 §6.6 | 🔒 🌐 |
| PUT | `/api/v1/public/carts/current/preferences` | token carrito | 15 §6.2 | 🌐 |
| PUT | `/api/v1/public/carts/current/promo` | token carrito | 15 §6.2 | 🌐 |
| DELETE | `/api/v1/public/carts/current/promo` | token carrito | 15 §6.2 | 🌐 |
| POST | `/api/v1/public/chat/sessions` | token de sesión de chat | 15 §6.4 | 🌐 |
| GET | `/api/v1/public/chat/sessions/{id}` | Público | 15 §6.R | 🌐 |
| POST | `/api/v1/public/chat/sessions/{id}/messages` | token de sesión de chat | 15 §6.4 | 🌐 |
| POST | `/api/v1/public/checkout/orders` | token carrito | 15 §6.3, 15 §6.6 | 🔑 🔒 🌐 |
| POST | `/api/v1/public/checkout/validate` | token carrito | 15 §6.3 | 🌐 |
| POST | `/api/v1/public/claims` | público | 15 §6.4 | 🔑 🌐 |
| POST | `/api/v1/public/contact` | público + captcha \| rate limit | 10 §6, 15 §6.4 | 🔑 🌐 |
| GET | `/api/v1/public/currencies` | público | 15 §6.6 | 🌐 |
| GET | `/api/v1/public/departures/guaranteed` | público | 15 §6.1 | 🌐 |
| GET | `/api/v1/public/destinations` | público | 15 §6.1 | 🌐 |
| GET | `/api/v1/public/destinations/{slug}` | público | 15 §6.1 | 🌐 |
| GET | `/api/v1/public/form-options` | Público | 15 §6.R | 🌐 |
| GET | `/api/v1/public/home` | Público | 15 §6.R | 🌐 |
| GET | `/api/v1/public/landing/blog` | Público | 15 §6.R | 🌐 |
| GET | `/api/v1/public/landing/blog/{slug}` | Público | 15 §6.R | 🌐 |
| POST | `/api/v1/public/landing/blog/{slug}/comments` | Público | 15 §6.R | 🌐 |
| POST | `/api/v1/public/landing/blog/{slug}/rating` | Público | 15 §6.R | 🌐 |
| POST | `/api/v1/public/landing/blog/{slug}/read` | Público | 15 §6.R | 🌐 |
| GET | `/api/v1/public/landing/chat` | Público | 15 §6.R | 🌐 |
| POST | `/api/v1/public/landing/chat` | Público | 15 §6.R | 🌐 |
| POST | `/api/v1/public/landing/chat/handoff` | Público | 15 §6.R | 🌐 |
| POST | `/api/v1/public/landing/comments/{id}/useful` | Público | 15 §6.R | 🌐 |
| GET | `/api/v1/public/landing/google` | Público | 15 §6.R | 🌐 |
| POST | `/api/v1/public/landing/google/callback` | Público | 15 §6.R | 🌐 |
| POST | `/api/v1/public/landing/google/start` | Público | 15 §6.R | 🌐 |
| GET | `/api/v1/public/landing/google/tickets/{ticket}` | Público | 15 §6.R | 🌐 |
| POST | `/api/v1/public/landing/newsletter` | Público | 15 §6.R | 🌐 |
| POST | `/api/v1/public/landing/newsletter/confirm/{token}` | Público | 15 §6.R | 🌐 |
| POST | `/api/v1/public/landing/newsletter/unsubscribe` | Público | 15 §6.R | 🌐 |
| GET | `/api/v1/public/landing/popups` | Público | 15 §6.R | 🌐 |
| POST | `/api/v1/public/landing/popups/{code}/events` | Público | 15 §6.R | 🌐 |
| GET | `/api/v1/public/landing/robots` | Público | 15 §6.R | 🌐 |
| POST | `/api/v1/public/leads` | público + captcha invisible | 15 §6.4 | 🔑 🌐 |
| GET | `/api/v1/public/me` | customer | 15 §6.5 | 🔒 |
| PATCH | `/api/v1/public/me` | customer | 15 §6.5 | 🔒 |
| POST | `/api/v1/public/me/arco-requests` | customer | 15 §6.5 | 🔑 |
| POST | `/api/v1/public/me/payments/{code}/transfer-proof` | autenticado | 15 §6.R |  |
| GET | `/api/v1/public/me/receivables` | customer | 15 §6.5 |  |
| POST | `/api/v1/public/me/receivables/{id}/payment-session` | autenticado | 15 §6.R |  |
| POST | `/api/v1/public/me/receivables/{id}/payments` | customer | 15 §6.5 | 🔑 |
| GET | `/api/v1/public/me/reservations` | customer (reservations.view, solo su client_id) | 15 §6.5 |  |
| GET | `/api/v1/public/me/reservations/{code}` | customer (reservations.view, solo su client_id) | 15 §6.5 |  |
| GET | `/api/v1/public/me/vouchers` | customer | 15 §6.5 |  |
| GET | `/api/v1/public/me/vouchers/{code}.pdf` | autenticado | 15 §6.R |  |
| GET | `/api/v1/public/me/wishlist` | customer | 15 §6.5 |  |
| PUT | `/api/v1/public/me/wishlist/{product}` | customer | 15 §6.5 |  |
| DELETE | `/api/v1/public/me/wishlist/{product}` | customer | 15 §6.5 |  |
| GET | `/api/v1/public/messages/click/{token}` | Público | 15 §6.R |  |
| GET | `/api/v1/public/messages/open/{token}` | Público | 15 §6.R |  |
| POST | `/api/v1/public/newsletter` | público | 15 §6.4 | 🔑 🌐 |
| GET | `/api/v1/public/newsletter/confirm/{token}` | público | 15 §6.4 | 🌐 |
| POST | `/api/v1/public/newsletter/unsubscribe` | público | 15 §6.4 | 🔑 🌐 |
| GET | `/api/v1/public/offers` | público | 15 §6.1 | 🌐 |
| POST | `/api/v1/public/orders/lookup` | público | 15 §6.3 | 🌐 |
| GET | `/api/v1/public/orders/{code}` | token del pedido o cliente dueño | 15 §6.3 | 🌐 |
| POST | `/api/v1/public/orders/{code}/payment-session` | token del pedido | 15 §6.3 | 🔑 🌐 |
| POST | `/api/v1/public/orders/{code}/payments` | token del pedido | 15 §6.3 | 🔑 🌐 |
| POST | `/api/v1/public/orders/{code}/transfer-proof` | Público | 15 §6.R | 🌐 |
| GET | `/api/v1/public/orders/{code}/vouchers/{id}.pdf` | token del pedido o cliente dueño | 15 §6.3 | 🌐 |
| GET | `/api/v1/public/pages/{slug}` | público | 15 §6.1 | 🌐 |
| GET | `/api/v1/public/payment-gateway` | Público | 15 §6.R | 🌐 |
| GET | `/api/v1/public/post-categories` | Público | 15 §6.R | 🌐 |
| GET | `/api/v1/public/posts` | público | 15 §6.1 | 🌐 |
| GET | `/api/v1/public/posts/{slug}` | público | 15 §6.1 | 🌐 |
| POST | `/api/v1/public/price-quote` | público | 15 §6.2 | 🌐 |
| GET | `/api/v1/public/products` | público \| X-KipuControl-Key + Origin verificado | 15 §6.1, 17 §6 | 🌐 |
| GET | `/api/v1/public/products/{slug}` | público \| X-KipuControl-Key + Origin verificado | 15 §6.1, 17 §6 | 🌐 |
| GET | `/api/v1/public/products/{slug}/availability` | público \| pública \| X-KipuControl-Key + Origin verificado | 15 §6.6, 16 §6.1, 17 §6 | 🌐 |
| GET | `/api/v1/public/products/{slug}/calendar` | público | 15 §6.1 | 🌐 |
| GET | `/api/v1/public/products/{slug}/departures` | público | 15 §6.1 | 🌐 |
| POST | `/api/v1/public/quote` | público \| pública \| X-KipuControl-Key + Origin verificado | 15 §6.6, 16 §6.1, 17 §6 | 🌐 |
| GET | `/api/v1/public/site` | público | 15 §6.1 | 🌐 |
| GET | `/api/v1/public/site-host` | Público | 15 §6.R | 🌐 |
| GET | `/api/v1/public/site/images/{id}` | Público | 15 §6.R | 🌐 |
| GET | `/api/v1/public/site/product-photos/{key}` | Público | 15 §6.R | 🌐 |
| GET | `/api/v1/public/software/brand` | Público | 15 §6.R | 🌐 |
| POST | `/api/v1/public/software/demo-requests` | Público | 15 §6.R | 🌐 |
| GET | `/api/v1/public/software/demo-requests/options` | Público | 15 §6.R | 🌐 |
| GET | `/api/v1/public/software/legal` | Público | 15 §6.R | 🌐 |
| GET | `/api/v1/public/software/legal/{document}` | Público | 15 §6.R | 🌐 |
| GET | `/api/v1/public/software/overview` | Público | 15 §6.R | 🌐 |
| GET | `/api/v1/public/software/plans` | Público | 15 §6.R | 🌐 |
| GET | `/api/v1/public/software/site-content` | Público | 15 §6.R | 🌐 |
| GET | `/api/v1/public/stories` | Público | 15 §6.R | 🌐 |
| GET | `/api/v1/public/stories/{slug}` | Público | 15 §6.R | 🌐 |
| GET | `/api/v1/public/widget/config` | Público | 15 §6.R | 🌐 |
| POST | `/api/v1/public/wordpress/connect` | Público | 15 §6.R | 🌐 |
| POST | `/api/v1/public/wordpress/verify` | Público | 15 §6.R | 🌐 |
| POST | `/api/v1/webhooks/payments/{gateway}` | firma HMAC del proveedor \| firma del proveedor \| firma de la pasarela | 08 §6.3, 13 §6, 15 §6.3 | 🪝 |

### Motor de reservas (22)

| Método | Ruta | Permiso | Spec | Marcas |
|---|---|---|---|---|
| PUT | `/api/v1/catalog/products/{id}/accommodation` | catalog.products.manage_rates | 16 §6.2 |  |
| POST | `/api/v1/catalog/products/{id}/accommodation/legs` | catalog.products.manage_rates | 16 §6.2 |  |
| POST | `/api/v1/catalog/products/{id}/accommodation/legs/reorder` | catalog.products.manage_rates | 16 §6.2 |  |
| PATCH | `/api/v1/catalog/products/{id}/accommodation/legs/{legId}` | catalog.products.manage_rates | 16 §6.2 |  |
| DELETE | `/api/v1/catalog/products/{id}/accommodation/legs/{legId}` | catalog.products.manage_rates | 16 §6.2 |  |
| POST | `/api/v1/catalog/products/{id}/accommodation/legs/{legId}/hotels` | catalog.products.manage_rates | 16 §6.2 |  |
| PATCH | `/api/v1/catalog/products/{id}/accommodation/legs/{legId}/hotels/{hotelId}` | catalog.products.manage_rates | 16 §6.2 |  |
| DELETE | `/api/v1/catalog/products/{id}/accommodation/legs/{legId}/hotels/{hotelId}` | catalog.products.manage_rates | 16 §6.2 |  |
| GET | `/api/v1/catalog/products/{id}/addons` | catalog.products.view | 16 §6.2 |  |
| POST | `/api/v1/catalog/products/{id}/addons` | catalog.products.manage_rates | 16 §6.2 |  |
| PATCH | `/api/v1/catalog/products/{id}/addons/{addonId}` | catalog.products.manage_rates | 16 §6.2 |  |
| DELETE | `/api/v1/catalog/products/{id}/addons/{addonId}` | catalog.products.manage_rates | 16 §6.2 |  |
| GET | `/api/v1/catalog/products/{id}/booking-config` | catalog.products.view | 16 §6.2 |  |
| GET | `/api/v1/catalog/products/{id}/payment-policy` | catalog.products.view | 16 §6.2 |  |
| PUT | `/api/v1/catalog/products/{id}/payment-policy` | catalog.products.manage_rates | 16 §6.2 |  |
| DELETE | `/api/v1/catalog/products/{id}/payment-policy` | catalog.products.view y catalog.products.manage_rates | 16 §6.R |  |
| GET | `/api/v1/catalog/products/{id}/pickup` | catalog.products.view | 16 §6.2 |  |
| PUT | `/api/v1/catalog/products/{id}/pickup` | catalog.products.update ∨ catalog.products.manage_availability | 16 §6.2 |  |
| GET | `/api/v1/catalog/products/{id}/rule-overrides` | catalog.products.view | 16 §6.2 |  |
| PUT | `/api/v1/catalog/products/{id}/rule-overrides/{code}` | catalog.products.update \| admin.settings.manage | 16 §6.2, 17 §6 | 🔒 |
| DELETE | `/api/v1/catalog/products/{id}/rule-overrides/{code}` | catalog.products.update \| admin.settings.manage | 16 §6.2, 17 §6 | 🔒 |
| POST | `/api/v1/public/bookings` | pública | 16 §6.1 | 🔑 🌐 |

### Reglas, comunicaciones y monedas (66)

| Método | Ruta | Permiso | Spec | Marcas |
|---|---|---|---|---|
| GET | `/api/v1/admin/api` | admin.api.manage | 17 §6.R |  |
| GET | `/api/v1/admin/backups` | admin.backups.manage | 17 §6.R |  |
| POST | `/api/v1/admin/backups` | admin.backups.manage | 17 §6.R | 🔑 |
| PUT | `/api/v1/admin/backups/schedule` | admin.backups.manage | 17 §6.R |  |
| GET | `/api/v1/admin/backups/{code}/download` | admin.backups.manage | 17 §6.R |  |
| GET | `/api/v1/admin/booking-rules` | admin.settings.manage | 16 §6.2, 17 §6 |  |
| POST | `/api/v1/admin/booking-rules` | admin.settings.manage | 17 §6 | 🔑 |
| POST | `/api/v1/admin/booking-rules/apply-template` | admin.settings.manage | 17 §6 | 🔑 |
| GET | `/api/v1/admin/booking-rules/audit` | admin.settings.manage | 17 §6 |  |
| POST | `/api/v1/admin/booking-rules/reset` | admin.settings.manage | 17 §6 | 🔑 |
| POST | `/api/v1/admin/booking-rules/simulate` | admin.settings.manage | 17 §6 |  |
| GET | `/api/v1/admin/booking-rules/simulator` | admin.settings.manage | 17 §6.R |  |
| PATCH | `/api/v1/admin/booking-rules/{code}` | admin.settings.manage | 16 §6.2, 17 §6 | 🔒 |
| DELETE | `/api/v1/admin/booking-rules/{code}` | admin.settings.manage | 17 §6 | 🔒 |
| POST | `/api/v1/admin/booking-rules/{code}/automation-requests` | admin.settings.manage | 17 §6.R |  |
| GET | `/api/v1/admin/branding` | admin.settings.manage | 17 §6.R |  |
| PUT | `/api/v1/admin/branding` | admin.settings.manage | 17 §6.R |  |
| POST | `/api/v1/admin/branding/reset` | admin.settings.manage | 17 §6.R |  |
| GET | `/api/v1/admin/site-design` | admin.settings.manage | 17 §6.R |  |
| POST | `/api/v1/admin/site-design/discard` | admin.settings.manage | 17 §6.R |  |
| PUT | `/api/v1/admin/site-design/draft` | admin.settings.manage | 17 §6.R | 🔒 |
| POST | `/api/v1/admin/site-design/images` | admin.settings.manage | 17 §6.R |  |
| DELETE | `/api/v1/admin/site-design/images/{id}` | admin.settings.manage | 17 §6.R |  |
| PUT | `/api/v1/admin/site-design/logo-usage` | admin.settings.manage | 17 §6.R |  |
| GET | `/api/v1/admin/site-design/preview` | admin.settings.manage | 17 §6.R |  |
| POST | `/api/v1/admin/site-design/publish` | admin.settings.manage | 17 §6.R |  |
| POST | `/api/v1/admin/site-design/versions/{version}/restore` | admin.settings.manage | 17 §6.R |  |
| GET | `/api/v1/admin/trash` | admin.backups.manage | 17 §6.R |  |
| GET | `/api/v1/admin/trash/{table}/{id}` | admin.backups.manage | 17 §6.R |  |
| POST | `/api/v1/admin/trash/{table}/{id}/restore` | admin.backups.manage | 17 §6.R | 🔑 🔒 |
| GET | `/api/v1/catalog/products/{id}/rule-overrides/{code}` | admin.settings.manage | 17 §6 | 🔒 |
| GET | `/api/v1/channels/widget` | channels.ecommerce.manage | 17 §6 | 🔒 |
| PUT | `/api/v1/channels/widget` | channels.ecommerce.manage | 17 §6 | 🔒 |
| GET | `/api/v1/channels/widget/domains` | channels.ecommerce.manage | 17 §6 |  |
| POST | `/api/v1/channels/widget/domains` | channels.ecommerce.manage | 17 §6 |  |
| DELETE | `/api/v1/channels/widget/domains/{id}` | channels.ecommerce.manage | 17 §6 |  |
| POST | `/api/v1/channels/widget/domains/{id}/verify` | channels.ecommerce.manage | 17 §6 |  |
| POST | `/api/v1/channels/widget/rotate-key` | admin.api.manage | 17 §6 | 🔑 |
| POST | `/api/v1/channels/widget/wordpress/key` | (channels.ecommerce.manage o admin.api.manage) y channels.ecommerce.manage | 17 §6.R |  |
| DELETE | `/api/v1/channels/widget/wordpress/key` | (channels.ecommerce.manage o admin.api.manage) y channels.ecommerce.manage | 17 §6.R |  |
| GET | `/api/v1/channels/widget/wordpress/plugin` | channels.ecommerce.manage o admin.api.manage | 17 §6.R |  |
| GET | `/api/v1/finance/currencies` | admin.settings.manage (rate: + finance.treasury) | 17 §6 | 🔒 |
| GET | `/api/v1/finance/currencies/convert` | admin.settings.manage | 17 §6 |  |
| POST | `/api/v1/finance/currencies/refresh` | admin.settings.manage \| finance.treasury | 17 §6 |  |
| PATCH | `/api/v1/finance/currencies/{code}` | admin.settings.manage (rate: + finance.treasury) | 17 §6 | 🔒 |
| GET | `/api/v1/finance/currencies/{code}/rates` | admin.settings.manage (rate: + finance.treasury) | 17 §6 |  |
| GET | `/api/v1/finance/fx-providers` | admin.settings.manage \| finance.treasury | 17 §6 |  |
| POST | `/api/v1/finance/fx-providers/{code}/test` | admin.settings.manage | 17 §6 |  |
| GET | `/api/v1/finance/fx-rates` | admin.settings.manage \| finance.treasury | 17 §6 |  |
| POST | `/api/v1/finance/fx-rates` | (admin.settings.manage o finance.treasury o finance.receivables) y (admin.settings.manage o finance.treasury) | 17 §6.R |  |
| PATCH | `/api/v1/finance/fx-settings` | admin.settings.manage | 17 §6 | 🔒 |
| GET | `/api/v1/notifications/pax-messages` | admin.settings.manage \| operations.assign | 17 §6 |  |
| POST | `/api/v1/notifications/pax-messages/reschedule` | admin.settings.manage \| operations.assign | 17 §6 |  |
| POST | `/api/v1/notifications/pax-messages/{id}/cancel` | admin.settings.manage \| operations.assign | 17 §6 | 🔑 |
| POST | `/api/v1/notifications/pax-messages/{id}/retry` | admin.settings.manage \| operations.assign | 17 §6 | 🔑 |
| POST | `/api/v1/notifications/pax-messages/{id}/send-now` | admin.settings.manage \| operations.assign | 17 §6 | 🔑 |
| GET | `/api/v1/notifications/pax-templates` | admin.settings.manage (GET también operations.assign) | 17 §6 | 🔒 |
| POST | `/api/v1/notifications/pax-templates` | admin.settings.manage (GET también operations.assign) | 17 §6 | 🔒 |
| PATCH | `/api/v1/notifications/pax-templates/{id}` | admin.settings.manage (GET también operations.assign) | 17 §6 | 🔒 |
| DELETE | `/api/v1/notifications/pax-templates/{id}` | admin.settings.manage (GET también operations.assign) | 17 §6 | 🔒 |
| POST | `/api/v1/notifications/pax-templates/{id}/duplicate` | admin.settings.manage | 17 §6.R |  |
| POST | `/api/v1/notifications/pax-templates/{id}/preview` | admin.settings.manage \| operations.assign | 17 §6 |  |
| POST | `/api/v1/notifications/pax-templates/{id}/test` | admin.settings.manage | 17 §6 | 🔑 |
| POST | `/api/v1/public/widget-handoffs` | X-KipuControl-Key + Origin verificado | 17 §6 | 🔑 🌐 |
| POST | `/api/v1/reservations/{id}/pax-messages` | admin.settings.manage \| operations.assign | 17 §6 | 🔑 |
| POST | `/api/v1/webhooks/providers/{provider}` | firma del proveedor | 17 §6 | 🪝 |

## Fase 3 · SaaS y crecimiento

### Administración y reportes (4)

| Método | Ruta | Permiso | Spec | Marcas |
|---|---|---|---|---|
| POST | `/api/v1/reports/schedules` | reports.export | 09 §6.7 |  |
| PATCH | `/api/v1/reports/schedules/{id}` | admin.settings.manage o reports.export | 09 §6.R |  |
| POST | `/api/v1/reports/schedules/{id}/pause` | admin.settings.manage o reports.export | 09 §6.R |  |
| POST | `/api/v1/reports/schedules/{id}/resume` | admin.settings.manage o reports.export | 09 §6.R |  |

### Plataforma SaaS y API (245)

| Método | Ruta | Permiso | Spec | Marcas |
|---|---|---|---|---|
| POST | `/api/v1/billing/addons/{code}` | admin.billing.manage | 13 §6 | 🔑 |
| PATCH | `/api/v1/billing/addons/{code}` | admin.billing.manage | 13 §6 | 🔑 |
| DELETE | `/api/v1/billing/addons/{code}` | admin.billing.manage | 13 §6 | 🔑 |
| POST | `/api/v1/billing/coupon` | admin.billing.manage | 13 §6 |  |
| GET | `/api/v1/billing/entitlements` | autenticado | 13 §6 |  |
| GET | `/api/v1/billing/invoices` | admin.billing.manage | 13 §6 |  |
| GET | `/api/v1/billing/invoices/{number}` | admin.billing.manage | 13 §6 |  |
| POST | `/api/v1/billing/invoices/{number}/pay` | admin.billing.manage | 13 §6 | 🔑 |
| GET | `/api/v1/billing/invoices/{number}/pdf` | admin.billing.manage | 13 §6 |  |
| POST | `/api/v1/billing/invoices/{number}/send` | admin.billing.manage | 13 §6.R |  |
| PUT | `/api/v1/billing/payment-methods/default` | admin.billing.manage | 13 §6 | 🔑 |
| POST | `/api/v1/billing/payment-methods/setup-intent` | admin.billing.manage | 13 §6 |  |
| GET | `/api/v1/billing/plan-rules` | admin.billing.manage | 13 §6 |  |
| GET | `/api/v1/billing/subscription` | admin.billing.manage | 13 §6 |  |
| PATCH | `/api/v1/billing/subscription` | admin.billing.manage | 13 §6 | 🔒 |
| POST | `/api/v1/billing/subscription/cancel` | admin.billing.manage | 13 §6 | 🔒 |
| POST | `/api/v1/billing/subscription/change` | admin.billing.manage | 13 §6 | 🔑 🔒 |
| POST | `/api/v1/billing/subscription/preview-change` | admin.billing.manage | 13 §6 |  |
| POST | `/api/v1/billing/subscription/resume` | admin.billing.manage | 13 §6 | 🔒 |
| DELETE | `/api/v1/billing/subscription/scheduled-change` | admin.billing.manage | 13 §6 | 🔒 |
| GET | `/api/v1/billing/usage` | admin.billing.manage | 13 §6 |  |
| POST | `/api/v1/broadcasting/auth` | autenticado | 13 §6.R |  |
| GET | `/api/v1/docs/openapi.json` | público | 13 §6 | 🌐 |
| GET | `/api/v1/health` | Público | 13 §6.R | 🌐 |
| GET | `/api/v1/integrations/api-keys` | admin.api.manage | 13 §6 |  |
| POST | `/api/v1/integrations/api-keys` | admin.api.manage | 13 §6 |  |
| PATCH | `/api/v1/integrations/api-keys/{code}` | admin.api.manage | 13 §6.R |  |
| DELETE | `/api/v1/integrations/api-keys/{code}` | admin.api.manage | 13 §6 |  |
| PATCH | `/api/v1/integrations/api-keys/{code}/owner` | admin.api.manage | 13 §6.R |  |
| GET | `/api/v1/integrations/connection` | autenticado | 13 §6.R |  |
| POST | `/api/v1/integrations/hook-subscriptions` | admin.api.manage | 13 §6.R |  |
| GET | `/api/v1/integrations/hook-subscriptions/samples` | admin.api.manage | 13 §6.R |  |
| DELETE | `/api/v1/integrations/hook-subscriptions/{code}` | admin.api.manage | 13 §6.R |  |
| GET | `/api/v1/integrations/oauth-apps` | admin.api.manage + feature oauth_apps | 13 §6 |  |
| POST | `/api/v1/integrations/oauth-apps` | admin.api.manage + feature oauth_apps | 13 §6 |  |
| DELETE | `/api/v1/integrations/oauth-apps/{id}` | admin.api.manage + feature oauth_apps | 13 §6 |  |
| POST | `/api/v1/integrations/oauth-apps/{id}/secret` | admin.api.manage + feature oauth_apps | 13 §6 |  |
| GET | `/api/v1/integrations/readiness` | autenticado | 13 §6.R |  |
| GET | `/api/v1/integrations/webhook-deliveries` | admin.api.manage | 13 §6 |  |
| GET | `/api/v1/integrations/webhook-deliveries/{code}` | admin.api.manage | 13 §6.R |  |
| POST | `/api/v1/integrations/webhook-deliveries/{code}/redeliver` | admin.api.manage | 13 §6 | 🔑 |
| GET | `/api/v1/integrations/webhooks` | admin.api.manage o scope webhooks:manage | 13 §6 | 🧩 `webhooks:manage` |
| POST | `/api/v1/integrations/webhooks` | admin.api.manage o scope webhooks:manage | 13 §6 | 🧩 `webhooks:manage` |
| PATCH | `/api/v1/integrations/webhooks/{id}` | admin.api.manage | 13 §6 | 🧩 `webhooks:manage` |
| DELETE | `/api/v1/integrations/webhooks/{id}` | admin.api.manage | 13 §6 | 🧩 `webhooks:manage` |
| POST | `/api/v1/integrations/webhooks/{id}/ping` | admin.api.manage | 13 §6 |  |
| POST | `/api/v1/integrations/webhooks/{id}/rotate-secret` | admin.api.manage | 13 §6 |  |
| GET | `/api/v1/oauth/authorize` | admin.api.manage | 13 §6.R |  |
| POST | `/api/v1/oauth/authorize` | admin.api.manage | 13 §6.R |  |
| POST | `/api/v1/oauth/token` | Público | 13 §6.R | 🌐 |
| POST | `/api/v1/ota/civitatis/octo/availability` | Público | 13 §6.R | 🌐 |
| POST | `/api/v1/ota/civitatis/octo/bookings` | Público | 13 §6.R | 🌐 |
| GET | `/api/v1/ota/civitatis/octo/bookings/{uuid}` | Público | 13 §6.R | 🌐 |
| DELETE | `/api/v1/ota/civitatis/octo/bookings/{uuid}` | Público | 13 §6.R | 🌐 |
| POST | `/api/v1/ota/civitatis/octo/bookings/{uuid}/cancel` | Público | 13 §6.R | 🌐 |
| POST | `/api/v1/ota/civitatis/octo/bookings/{uuid}/confirm` | Público | 13 §6.R | 🌐 |
| GET | `/api/v1/ota/civitatis/octo/health` | Público | 13 §6.R | 🌐 |
| GET | `/api/v1/ota/civitatis/octo/products` | Público | 13 §6.R | 🌐 |
| GET | `/api/v1/ota/civitatis/octo/products/{id}` | Público | 13 §6.R | 🌐 |
| POST | `/api/v1/ota/getyourguide/1/book` | Público | 13 §6.R | 🌐 |
| POST | `/api/v1/ota/getyourguide/1/cancel-booking` | Público | 13 §6.R | 🌐 |
| POST | `/api/v1/ota/getyourguide/1/cancel-reservation` | Público | 13 §6.R | 🌐 |
| GET | `/api/v1/ota/getyourguide/1/get-availabilities` | Público | 13 §6.R | 🌐 |
| POST | `/api/v1/ota/getyourguide/1/notify` | Público | 13 §6.R | 🌐 |
| POST | `/api/v1/ota/getyourguide/1/reserve` | Público | 13 §6.R | 🌐 |
| GET | `/api/v1/ota/getyourguide/1/suppliers/{supplierId}/products` | Público | 13 §6.R | 🌐 |
| POST | `/api/v1/ota/viator/booking` | Público | 13 §6.R | 🌐 |
| POST | `/api/v1/ota/viator/booking-amendment` | Público | 13 §6.R | 🌐 |
| POST | `/api/v1/ota/viator/booking-cancellation` | Público | 13 §6.R | 🌐 |
| POST | `/api/v1/ota/viator/tourlist` | Público | 13 §6.R | 🌐 |
| POST | `/api/v1/ota/viator/v2/availability/calendar` | Público | 13 §6.R | 🌐 |
| POST | `/api/v1/ota/viator/v2/availability/check` | Público | 13 §6.R | 🌐 |
| POST | `/api/v1/ota/viator/v2/reserve` | Público | 13 §6.R | 🌐 |
| GET | `/api/v1/platform/backups` | autenticado | 13 §6.R |  |
| GET | `/api/v1/platform/backups/destination` | autenticado | 13 §6.R |  |
| PUT | `/api/v1/platform/backups/destination` | autenticado | 13 §6.R |  |
| POST | `/api/v1/platform/backups/destination/test` | autenticado | 13 §6.R |  |
| GET | `/api/v1/platform/backups/extractions` | autenticado | 13 §6.R |  |
| GET | `/api/v1/platform/backups/extractions/{id}/download` | autenticado | 13 §6.R |  |
| POST | `/api/v1/platform/backups/keys` | autenticado | 13 §6.R | 🔑 |
| GET | `/api/v1/platform/backups/legacy` | autenticado | 13 §6.R |  |
| GET | `/api/v1/platform/backups/restore-tests` | autenticado | 13 §6.R |  |
| POST | `/api/v1/platform/backups/restore-tests` | autenticado | 13 §6.R | 🔑 |
| PUT | `/api/v1/platform/backups/retention` | autenticado | 13 §6.R |  |
| POST | `/api/v1/platform/backups/run` | autenticado | 13 §6.R | 🔑 |
| GET | `/api/v1/platform/backups/{id}/download` | autenticado | 13 §6.R |  |
| POST | `/api/v1/platform/backups/{id}/extract` | autenticado | 13 §6.R | 🔑 |
| GET | `/api/v1/platform/branding` | autenticado | 13 §6.R |  |
| PUT | `/api/v1/platform/branding` | autenticado | 13 §6.R |  |
| PUT | `/api/v1/platform/branding/logo` | autenticado | 13 §6.R |  |
| PUT | `/api/v1/platform/branding/product` | autenticado | 13 §6.R |  |
| POST | `/api/v1/platform/branding/reset` | autenticado | 13 §6.R |  |
| GET | `/api/v1/platform/console-users` | autenticado | 13 §6.R |  |
| POST | `/api/v1/platform/console-users` | autenticado | 13 §6.R |  |
| PATCH | `/api/v1/platform/console-users/{id}` | autenticado | 13 §6.R |  |
| POST | `/api/v1/platform/console-users/{id}/deactivate` | autenticado | 13 §6.R |  |
| POST | `/api/v1/platform/console-users/{id}/reactivate` | autenticado | 13 §6.R |  |
| POST | `/api/v1/platform/console-users/{id}/resend-invitation` | autenticado | 13 §6.R |  |
| POST | `/api/v1/platform/console-users/{id}/reset-mfa` | autenticado | 13 §6.R |  |
| GET | `/api/v1/platform/coupons` | super_admin | 13 §6 |  |
| POST | `/api/v1/platform/coupons` | super_admin | 13 §6 |  |
| PATCH | `/api/v1/platform/coupons` | super_admin | 13 §6 |  |
| PATCH | `/api/v1/platform/coupons/{code}` | autenticado | 13 §6.R |  |
| POST | `/api/v1/platform/coupons/{code}/status` | autenticado | 13 §6.R |  |
| GET | `/api/v1/platform/demo-requests` | autenticado | 13 §6.R |  |
| PATCH | `/api/v1/platform/demo-requests/{code}` | autenticado | 13 §6.R |  |
| GET | `/api/v1/platform/dunning` | autenticado | 13 §6.R |  |
| GET | `/api/v1/platform/dunning-policy` | super_admin | 13 §6 |  |
| PATCH | `/api/v1/platform/dunning-policy` | super_admin | 13 §6 |  |
| GET | `/api/v1/platform/feature-overrides` | super_admin | 13 §6 |  |
| POST | `/api/v1/platform/feature-overrides` | super_admin | 13 §6 |  |
| DELETE | `/api/v1/platform/feature-overrides` | super_admin | 13 §6 |  |
| DELETE | `/api/v1/platform/feature-overrides/{id}` | autenticado | 13 §6.R |  |
| GET | `/api/v1/platform/features` | autenticado | 13 §6.R |  |
| GET | `/api/v1/platform/features/{key}/plans/{plan}` | super_admin | 13 §6 |  |
| PUT | `/api/v1/platform/features/{key}/plans/{plan}` | super_admin | 13 §6 |  |
| GET | `/api/v1/platform/fx-providers` | autenticado | 13 §6.R |  |
| POST | `/api/v1/platform/fx-providers` | autenticado | 13 §6.R |  |
| PATCH | `/api/v1/platform/fx-providers/{code}` | autenticado | 13 §6.R |  |
| DELETE | `/api/v1/platform/fx-providers/{code}` | autenticado | 13 §6.R |  |
| POST | `/api/v1/platform/fx-providers/{code}/test` | autenticado | 13 §6.R |  |
| GET | `/api/v1/platform/help/articles` | autenticado | 13 §6.R |  |
| POST | `/api/v1/platform/help/articles` | autenticado | 13 §6.R |  |
| GET | `/api/v1/platform/help/articles/{slug}` | autenticado | 13 §6.R |  |
| PUT | `/api/v1/platform/help/articles/{slug}` | autenticado | 13 §6.R |  |
| POST | `/api/v1/platform/help/articles/{slug}/archive` | autenticado | 13 §6.R |  |
| POST | `/api/v1/platform/help/articles/{slug}/restore` | autenticado | 13 §6.R |  |
| GET | `/api/v1/platform/help/screen` | autenticado | 13 §6.R |  |
| GET | `/api/v1/platform/home` | autenticado | 13 §6.R |  |
| POST | `/api/v1/platform/integration-errors/{id}/resolve` | autenticado | 13 §6.R |  |
| POST | `/api/v1/platform/integration-errors/{id}/retry` | autenticado | 13 §6.R |  |
| GET | `/api/v1/platform/integrations/certificates` | autenticado | 13 §6.R | 🔒 |
| PUT | `/api/v1/platform/integrations/certificates` | autenticado | 13 §6.R | 🔒 |
| POST | `/api/v1/platform/integrations/certificates/test` | autenticado | 13 §6.R |  |
| GET | `/api/v1/platform/integrations/google-signup` | autenticado | 13 §6.R |  |
| PUT | `/api/v1/platform/integrations/google-signup` | autenticado | 13 §6.R |  |
| GET | `/api/v1/platform/integrations/openai` | autenticado | 13 §6.R |  |
| PUT | `/api/v1/platform/integrations/openai` | autenticado | 13 §6.R |  |
| POST | `/api/v1/platform/integrations/openai/test` | autenticado | 13 §6.R |  |
| GET | `/api/v1/platform/integrations/ota` | autenticado | 13 §6.R |  |
| PUT | `/api/v1/platform/integrations/ota/{ota}` | autenticado | 13 §6.R |  |
| POST | `/api/v1/platform/integrations/ota/{ota}/test` | autenticado | 13 §6.R |  |
| GET | `/api/v1/platform/integrations/travel-inventory` | autenticado | 13 §6.R |  |
| PUT | `/api/v1/platform/integrations/travel-inventory` | autenticado | 13 §6.R |  |
| POST | `/api/v1/platform/integrations/travel-inventory/test` | autenticado | 13 §6.R |  |
| GET | `/api/v1/platform/integrations/whatsapp` | autenticado | 13 §6.R |  |
| PUT | `/api/v1/platform/integrations/whatsapp` | autenticado | 13 §6.R |  |
| POST | `/api/v1/platform/integrations/whatsapp/test` | autenticado | 13 §6.R |  |
| GET | `/api/v1/platform/invoices` | super_admin | 13 §6 |  |
| GET | `/api/v1/platform/invoices/{id}` | autenticado | 13 §6.R |  |
| POST | `/api/v1/platform/invoices/{id}/dunning/extend` | super_admin | 13 §6 | 🔑 |
| POST | `/api/v1/platform/invoices/{id}/dunning/suspend` | autenticado | 13 §6.R | 🔑 |
| POST | `/api/v1/platform/invoices/{id}/manual-payment` | super_admin | 13 §6 | 🔑 |
| POST | `/api/v1/platform/invoices/{id}/payment-link` | autenticado | 13 §6.R |  |
| POST | `/api/v1/platform/invoices/{id}/retry` | super_admin | 13 §6 | 🔑 |
| POST | `/api/v1/platform/invoices/{id}/send` | autenticado | 13 §6.R |  |
| POST | `/api/v1/platform/invoices/{id}/void` | super_admin | 13 §6 | 🔑 |
| POST | `/api/v1/platform/jobs/{code}/pause` | autenticado | 13 §6.R |  |
| POST | `/api/v1/platform/jobs/{code}/run` | autenticado | 13 §6.R |  |
| GET | `/api/v1/platform/landing/chat` | autenticado | 13 §6.R |  |
| PUT | `/api/v1/platform/landing/chat` | autenticado | 13 §6.R |  |
| GET | `/api/v1/platform/landing/comment-notice` | autenticado | 13 §6.R |  |
| PUT | `/api/v1/platform/landing/comment-notice` | autenticado | 13 §6.R |  |
| GET | `/api/v1/platform/landing/comments` | autenticado | 13 §6.R |  |
| DELETE | `/api/v1/platform/landing/comments/{id}` | autenticado | 13 §6.R |  |
| POST | `/api/v1/platform/landing/comments/{id}/moderate` | autenticado | 13 §6.R |  |
| POST | `/api/v1/platform/landing/comments/{id}/reply` | autenticado | 13 §6.R |  |
| GET | `/api/v1/platform/landing/crawlers` | autenticado | 13 §6.R |  |
| PUT | `/api/v1/platform/landing/crawlers` | autenticado | 13 §6.R |  |
| GET | `/api/v1/platform/landing/legal` | admin.tenant.manage | 13 §6.R |  |
| PUT | `/api/v1/platform/landing/legal/{document}/draft` | admin.tenant.manage | 13 §6.R | 🔒 |
| DELETE | `/api/v1/platform/landing/legal/{document}/draft` | admin.tenant.manage | 13 §6.R | 🔒 |
| POST | `/api/v1/platform/landing/legal/{document}/publish` | admin.tenant.manage | 13 §6.R | 🔒 |
| POST | `/api/v1/platform/landing/legal/{document}/versions/{version}/withdraw` | admin.tenant.manage | 13 §6.R |  |
| GET | `/api/v1/platform/landing/newsletter-settings` | autenticado | 13 §6.R |  |
| PUT | `/api/v1/platform/landing/newsletter-settings` | autenticado | 13 §6.R |  |
| GET | `/api/v1/platform/landing/popups` | autenticado | 13 §6.R |  |
| POST | `/api/v1/platform/landing/popups` | autenticado | 13 §6.R |  |
| PATCH | `/api/v1/platform/landing/popups/{code}` | autenticado | 13 §6.R |  |
| DELETE | `/api/v1/platform/landing/popups/{code}` | autenticado | 13 §6.R |  |
| POST | `/api/v1/platform/landing/popups/{code}/status` | autenticado | 13 §6.R |  |
| GET | `/api/v1/platform/landing/posts` | autenticado | 13 §6.R |  |
| POST | `/api/v1/platform/landing/posts` | autenticado | 13 §6.R |  |
| PATCH | `/api/v1/platform/landing/posts/{id}` | autenticado | 13 §6.R |  |
| DELETE | `/api/v1/platform/landing/posts/{id}` | autenticado | 13 §6.R |  |
| POST | `/api/v1/platform/landing/posts/{id}/status` | autenticado | 13 §6.R |  |
| GET | `/api/v1/platform/landing/site` | admin.tenant.manage | 13 §6.R | 🔒 |
| PUT | `/api/v1/platform/landing/site/pages/{page}/layout` | admin.tenant.manage | 13 §6.R | 🔒 |
| PUT | `/api/v1/platform/landing/site/pages/{page}/sections/{section}` | admin.tenant.manage | 13 §6.R | 🔒 |
| POST | `/api/v1/platform/landing/site/pages/{page}/sections/{section}/reset` | admin.tenant.manage | 13 §6.R | 🔒 |
| POST | `/api/v1/platform/landing/site/photos` | admin.tenant.manage | 13 §6.R |  |
| POST | `/api/v1/platform/landing/site/photos/{key}` | admin.tenant.manage | 13 §6.R |  |
| DELETE | `/api/v1/platform/landing/site/photos/{key}` | admin.tenant.manage | 13 §6.R |  |
| GET | `/api/v1/platform/landing/subscribers` | autenticado | 13 §6.R |  |
| GET | `/api/v1/platform/marketplace/settings` | autenticado | 13 §6.R |  |
| PUT | `/api/v1/platform/marketplace/settings` | autenticado | 13 §6.R |  |
| GET | `/api/v1/platform/marketplace/settlements` | autenticado | 13 §6.R |  |
| GET | `/api/v1/platform/me` | autenticado | 13 §6.R |  |
| POST | `/api/v1/platform/me/mfa/confirm` | autenticado | 13 §6.R |  |
| POST | `/api/v1/platform/me/mfa/enroll` | autenticado | 13 §6.R |  |
| PATCH | `/api/v1/platform/me/preferences` | autenticado | 13 §6.R |  |
| GET | `/api/v1/platform/metrics` | super_admin | 13 §6 |  |
| GET | `/api/v1/platform/notifications` | autenticado | 13 §6.R |  |
| POST | `/api/v1/platform/notifications/read-all` | autenticado | 13 §6.R |  |
| GET | `/api/v1/platform/operations` | autenticado | 13 §6.R |  |
| GET | `/api/v1/platform/ose-providers` | autenticado | 13 §6.R |  |
| POST | `/api/v1/platform/ose-providers` | autenticado | 13 §6.R |  |
| PATCH | `/api/v1/platform/ose-providers/{code}` | autenticado | 13 §6.R |  |
| DELETE | `/api/v1/platform/ose-providers/{code}` | autenticado | 13 §6.R |  |
| POST | `/api/v1/platform/ose-providers/{code}/webhook-secret` | autenticado | 13 §6.R |  |
| GET | `/api/v1/platform/plan-rules` | super_admin | 13 §6 |  |
| POST | `/api/v1/platform/plan-rules/reset-demo` | super_admin | 13 §6 | 🔑 |
| PUT | `/api/v1/platform/plan-rules/{rule_code}` | super_admin | 13 §6 | 🔒 |
| GET | `/api/v1/platform/plans/{code}` | super_admin | 13 §6 |  |
| PUT | `/api/v1/platform/plans/{code}` | autenticado | 13 §6.R |  |
| PATCH | `/api/v1/platform/plans/{code}` | super_admin | 13 §6 |  |
| GET | `/api/v1/platform/rule-requests` | autenticado | 13 §6.R |  |
| POST | `/api/v1/platform/rule-requests/{code}/decision` | autenticado | 13 §6.R | 🔒 |
| GET | `/api/v1/platform/search` | autenticado | 13 §6.R |  |
| GET | `/api/v1/platform/settings` | autenticado | 13 §6.R |  |
| PUT | `/api/v1/platform/settings/form-protection` | autenticado | 13 §6.R |  |
| GET | `/api/v1/platform/settings/login-lockout` | autenticado | 13 §6.R |  |
| PUT | `/api/v1/platform/settings/login-lockout` | autenticado | 13 §6.R |  |
| GET | `/api/v1/platform/settings/mail-sender` | autenticado | 13 §6.R |  |
| PUT | `/api/v1/platform/settings/mail-sender` | autenticado | 13 §6.R |  |
| PUT | `/api/v1/platform/settings/mfa-policy` | autenticado | 13 §6.R |  |
| GET | `/api/v1/platform/settings/mobile-app` | autenticado | 13 §6.R |  |
| PUT | `/api/v1/platform/settings/mobile-app` | autenticado | 13 §6.R |  |
| PUT | `/api/v1/platform/settings/outgoing-mail` | autenticado | 13 §6.R |  |
| POST | `/api/v1/platform/settings/outgoing-mail/test` | autenticado | 13 §6.R |  |
| GET | `/api/v1/platform/settings/quota-brake` | autenticado | 13 §6.R |  |
| PUT | `/api/v1/platform/settings/quota-brake` | autenticado | 13 §6.R |  |
| GET | `/api/v1/platform/settings/site-defaults` | autenticado | 13 §6.R |  |
| PUT | `/api/v1/platform/settings/site-defaults` | autenticado | 13 §6.R |  |
| GET | `/api/v1/platform/settings/subscription-gateway` | autenticado | 13 §6.R |  |
| PUT | `/api/v1/platform/settings/subscription-gateway` | autenticado | 13 §6.R |  |
| POST | `/api/v1/platform/settings/subscription-gateway/test` | autenticado | 13 §6.R |  |
| PUT | `/api/v1/platform/settings/whatsapp-webhook` | autenticado | 13 §6.R |  |
| PATCH | `/api/v1/platform/settings/{section}` | autenticado | 13 §6.R |  |
| PATCH | `/api/v1/platform/trial-purchases` | autenticado | 13 §6.R |  |
| GET | `/api/v1/platform/trials` | super_admin | 13 §6 |  |
| POST | `/api/v1/platform/trials` | super_admin | 13 §6 |  |
| POST | `/api/v1/platform/trials/{tenant}/convert` | super_admin | 13 §6 | 🔑 |
| POST | `/api/v1/platform/trials/{tenant}/extend` | super_admin | 13 §6 |  |
| GET | `/api/v1/platform/usage` | super_admin | 13 §6 |  |

### Marketing y metas (57)

| Método | Ruta | Permiso | Spec | Marcas |
|---|---|---|---|---|
| GET | `/api/v1/crm/sales-target-policy` | crm.targets.manage (policy: admin.settings.manage) | 14 §6 |  |
| PUT | `/api/v1/crm/sales-target-policy` | crm.targets.manage (policy: admin.settings.manage) | 14 §6 |  |
| GET | `/api/v1/crm/sales-targets` | crm.targets.view \| crm.targets.manage | 14 §6 |  |
| POST | `/api/v1/crm/sales-targets` | crm.targets.manage | 14 §6 |  |
| GET | `/api/v1/crm/sales-targets/ranking` | crm.targets.view \| crm.targets.manage | 14 §6 |  |
| GET | `/api/v1/crm/sales-targets/{code}` | crm.targets.view (propia) \| crm.targets.manage | 14 §6 |  |
| PATCH | `/api/v1/crm/sales-targets/{code}` | (crm.targets.view o crm.targets.manage) y crm.targets.manage | 14 §6.R | 🔒 |
| POST | `/api/v1/crm/sales-targets/{code}/activate` | crm.targets.manage | 14 §6 | 🔒 |
| POST | `/api/v1/crm/sales-targets/{code}/adjust` | crm.targets.manage | 14 §6 | 🔒 |
| POST | `/api/v1/crm/sales-targets/{code}/close` | crm.targets.manage | 14 §6 | 🔑 🔒 |
| POST | `/api/v1/crm/sales-targets/{code}/void` | crm.targets.manage | 14 §6 | 🔒 |
| GET | `/api/v1/crm/sales-teams` | crm.targets.manage (policy: admin.settings.manage) | 14 §6 |  |
| PUT | `/api/v1/crm/sales-teams` | crm.targets.manage (policy: admin.settings.manage) | 14 §6 |  |
| POST | `/api/v1/integrations/email/webhooks` | firma proveedor | 14 §6 | 🪝 |
| POST | `/api/v1/integrations/whatsapp/webhooks/messages` | firma proveedor | 14 §6 | 🪝 |
| POST | `/api/v1/integrations/whatsapp/webhooks/templates` | firma Meta | 14 §6 | 🪝 |
| GET | `/api/v1/marketing/automation-settings` | marketing.campaigns.manage | 14 §6 |  |
| PUT | `/api/v1/marketing/automation-settings` | marketing.campaigns.manage | 14 §6 | 🔒 |
| GET | `/api/v1/marketing/automations` | marketing.campaigns.manage | 14 §6 |  |
| PUT | `/api/v1/marketing/automations/{code}` | marketing.campaigns.manage | 14 §6 | 🔒 |
| POST | `/api/v1/marketing/automations/{code}/activate` | marketing.campaigns.manage | 14 §6 | 🔒 |
| POST | `/api/v1/marketing/automations/{code}/pause` | marketing.campaigns.manage | 14 §6 | 🔒 |
| POST | `/api/v1/marketing/automations/{code}/run` | marketing.campaigns.manage | 14 §6 | 🔑 |
| GET | `/api/v1/marketing/campaigns` | marketing.campaigns.manage | 14 §6 |  |
| POST | `/api/v1/marketing/campaigns` | marketing.campaigns.manage | 14 §6 |  |
| GET | `/api/v1/marketing/campaigns/{code}` | marketing.campaigns.manage | 14 §6 | 🔒 |
| PUT | `/api/v1/marketing/campaigns/{code}` | marketing.campaigns.manage | 14 §6 | 🔒 |
| PATCH | `/api/v1/marketing/campaigns/{code}` | marketing.campaigns.manage | 14 §6.R | 🔒 |
| GET | `/api/v1/marketing/campaigns/{code}/audience` | marketing.campaigns.manage | 14 §6 |  |
| POST | `/api/v1/marketing/campaigns/{code}/cancel` | marketing.campaigns.manage | 14 §6 | 🔒 |
| POST | `/api/v1/marketing/campaigns/{code}/duplicate` | marketing.campaigns.manage | 14 §6 |  |
| GET | `/api/v1/marketing/campaigns/{code}/recipients` | marketing.campaigns.manage | 14 §6 |  |
| POST | `/api/v1/marketing/campaigns/{code}/recipients/{id}/unsubscribe` | marketing.campaigns.manage | 14 §6 |  |
| POST | `/api/v1/marketing/campaigns/{code}/schedule` | marketing.campaigns.manage | 14 §6 | 🔒 |
| POST | `/api/v1/marketing/campaigns/{code}/send` | marketing.campaigns.manage | 14 §6 | 🔑 🔒 |
| POST | `/api/v1/marketing/campaigns/{code}/test-send` | marketing.campaigns.manage | 14 §6 | 🔑 |
| POST | `/api/v1/marketing/campaigns/{code}/unschedule` | marketing.campaigns.manage | 14 §6 | 🔒 |
| GET | `/api/v1/marketing/consents` | marketing.campaigns.manage | 14 §6 |  |
| POST | `/api/v1/marketing/consents` | marketing.campaigns.manage | 14 §6 |  |
| GET | `/api/v1/marketing/consents/{code}/events` | marketing.campaigns.manage | 14 §6 |  |
| POST | `/api/v1/marketing/consents/{code}/revoke` | marketing.campaigns.manage | 14 §6 |  |
| GET | `/api/v1/marketing/contacts` | marketing.campaigns.manage | 14 §6 |  |
| DELETE | `/api/v1/marketing/email-blocks/{id}` | marketing.campaigns.manage | 14 §6.R |  |
| GET | `/api/v1/marketing/measurement` | marketing.campaigns.manage | 14 §6.R | 🔒 |
| PUT | `/api/v1/marketing/measurement` | marketing.campaigns.manage | 14 §6.R |  |
| GET | `/api/v1/marketing/segments` | marketing.campaigns.manage | 14 §6 |  |
| POST | `/api/v1/marketing/segments` | marketing.campaigns.manage | 14 §6 |  |
| POST | `/api/v1/marketing/segments/preview` | marketing.campaigns.manage | 14 §6 |  |
| GET | `/api/v1/marketing/segments/{code}` | marketing.campaigns.manage | 14 §6 | 🔒 |
| PUT | `/api/v1/marketing/segments/{code}` | marketing.campaigns.manage | 14 §6 | 🔒 |
| DELETE | `/api/v1/marketing/segments/{code}` | marketing.campaigns.manage | 14 §6 | 🔒 |
| POST | `/api/v1/marketing/segments/{code}/duplicate` | marketing.campaigns.manage | 14 §6 |  |
| GET | `/api/v1/marketing/templates` | marketing.campaigns.manage | 14 §6 |  |
| POST | `/api/v1/marketing/templates` | marketing.campaigns.manage | 14 §6 |  |
| PUT | `/api/v1/marketing/templates/{code}` | marketing.campaigns.manage | 14 §6 | 🔒 |
| GET | `/api/v1/public/unsubscribe/{token}` | público (token firmado, sin login) | 14 §6 | 🌐 |
| POST | `/api/v1/public/unsubscribe/{token}` | público (token firmado, sin login) | 14 §6 | 🌐 |

### Sitio web público (4)

| Método | Ruta | Permiso | Spec | Marcas |
|---|---|---|---|---|
| GET | `/api/v1/public/reviews` | público \| X-KipuControl-Key + Origin verificado | 15 §6.1, 15 §6.7, 17 §6, 18 §6 | 🌐 |
| POST | `/api/v1/public/reviews/by-token` | — | 15 §6.7, 18 §6 | 🔑 🌐 |
| GET | `/api/v1/public/reviews/by-token/{code}` | Público | 15 §6.R | 🌐 |
| POST | `/api/v1/public/reviews/by-token/{code}/external-click` | Público | 15 §6.R | 🌐 |

### Reglas, comunicaciones y monedas (11)

| Método | Ruta | Permiso | Spec | Marcas |
|---|---|---|---|---|
| GET | `/api/v1/channels/external-reviews` | channels.ecommerce.manage \| crm.clients.manage | 17 §6 |  |
| PUT | `/api/v1/channels/external-reviews/widget` | (channels.ecommerce.manage o crm.clients.manage) y channels.ecommerce.manage | 17 §6.R |  |
| POST | `/api/v1/channels/external-reviews/{id}/escalate` | channels.ecommerce.manage \| crm.clients.manage | 17 §6 | 🔑 |
| POST | `/api/v1/channels/external-reviews/{id}/mark-published` | channels.ecommerce.manage \| crm.clients.manage | 17 §6 | 🔑 |
| POST | `/api/v1/channels/external-reviews/{id}/reply` | channels.ecommerce.manage \| crm.clients.manage | 17 §6 | 🔑 |
| PUT | `/api/v1/channels/external-reviews/{id}/reply` | channels.ecommerce.manage o crm.clients.manage | 17 §6.R |  |
| GET | `/api/v1/integrations/review-sources` | admin.settings.manage | 17 §6 |  |
| POST | `/api/v1/integrations/review-sources` | admin.settings.manage | 17 §6 | 🔑 |
| DELETE | `/api/v1/integrations/review-sources/{provider}` | admin.settings.manage | 17 §6 | 🔑 |
| POST | `/api/v1/integrations/review-sources/{provider}/sync` | admin.settings.manage | 17 §6 |  |
| POST | `/api/v1/reservations/{id}/review-invitations` | channels.ecommerce.manage \| crm.clients.manage | 17 §6 | 🔑 |

### Reseñas propias (16)

| Método | Ruta | Permiso | Spec | Marcas |
|---|---|---|---|---|
| POST | `/api/v1/passenger/reviews` | passenger | 08 §6.8, 18 §6 | 🔑 |
| GET | `/api/v1/passenger/reviews/eligibility` | passenger (su reserva) \| passenger (reserva del token) | 08 §6.8, 18 §6 |  |
| GET | `/api/v1/review-requests` | channels.ecommerce.manage | 18 §6 |  |
| POST | `/api/v1/review-requests/schedule-pending` | channels.ecommerce.manage | 18 §6 | 🔑 |
| POST | `/api/v1/review-requests/{code}/cancel` | channels.ecommerce.manage | 18 §6 |  |
| POST | `/api/v1/review-requests/{code}/send` | channels.ecommerce.manage | 18 §6 |  |
| GET | `/api/v1/reviews` | channels.ecommerce.manage \| crm.clients.manage | 18 §6 |  |
| POST | `/api/v1/reviews/export-feed` | channels.ecommerce.manage | 18 §6 | 🔑 |
| GET | `/api/v1/reviews/stats` | channels.ecommerce.manage \| crm.clients.manage | 18 §6 |  |
| GET | `/api/v1/reviews/{code}` | channels.ecommerce.manage \| crm.clients.manage + policy | 18 §6 |  |
| POST | `/api/v1/reviews/{code}/hide` | channels.ecommerce.manage | 18 §6 | 🔒 |
| POST | `/api/v1/reviews/{code}/publish` | channels.ecommerce.manage | 18 §6 | 🔒 |
| POST | `/api/v1/reviews/{code}/reject` | channels.ecommerce.manage | 18 §6 | 🔒 |
| PUT | `/api/v1/reviews/{code}/reply` | channels.ecommerce.manage | 18 §6 | 🔒 |
| GET | `/api/v1/settings/own-reviews` | channels.ecommerce.manage (params de la regla: admin.settings.manage) | 18 §6 |  |
| PATCH | `/api/v1/settings/own-reviews` | channels.ecommerce.manage (params de la regla: admin.settings.manage) | 18 §6 |  |

### Crecimiento comercial (79)

| Método | Ruta | Permiso | Spec | Marcas |
|---|---|---|---|---|
| GET | `/api/v1/ai/context` | ai.assistant.use | 19 §6.R |  |
| POST | `/api/v1/ai/request-packs/purchase` | admin.billing.manage | 19 §6.R | 🔑 |
| POST | `/api/v1/ai/requests` | ai.assistant.use | 19 §6 | 🔑 |
| GET | `/api/v1/ai/requests/{id}` | ai.assistant.use | 19 §6 |  |
| POST | `/api/v1/ai/requests/{id}/apply` | ai.assistant.use | 19 §6 | 🔑 |
| POST | `/api/v1/ai/requests/{id}/discard` | ai.assistant.use | 19 §6 |  |
| POST | `/api/v1/ai/requests/{id}/quote` | ai.assistant.use (+ quotes.create) | 19 §6 |  |
| POST | `/api/v1/ai/requests/{id}/quote/preview` | ai.assistant.use (+ quotes.create) | 19 §6 |  |
| GET | `/api/v1/ai/usage` | ai.assistant.use | 19 §6 |  |
| GET | `/api/v1/catalog/dynamic-price-rules` | catalog.products.dynamic_pricing | 19 §6 |  |
| POST | `/api/v1/catalog/dynamic-price-rules` | catalog.products.dynamic_pricing | 19 §6 |  |
| POST | `/api/v1/catalog/dynamic-price-rules/simulate` | catalog.products.dynamic_pricing | 19 §6 |  |
| PATCH | `/api/v1/catalog/dynamic-price-rules/{code}` | catalog.products.dynamic_pricing | 19 §6 | 🔒 |
| GET | `/api/v1/catalog/imports` | catalog.products.import | 19 §6.R |  |
| POST | `/api/v1/catalog/imports` | catalog.products.import | 19 §6 | 🔑 |
| GET | `/api/v1/catalog/imports/{code}` | catalog.products.import | 19 §6 |  |
| POST | `/api/v1/catalog/imports/{code}/cancel` | catalog.products.import | 19 §6 |  |
| POST | `/api/v1/catalog/imports/{code}/confirm` | catalog.products.import | 19 §6 | 🔑 |
| GET | `/api/v1/channels/ota/bookings` | channels.ota.manage | 19 §6 |  |
| POST | `/api/v1/channels/ota/bookings/{id}/cancelled-in-ota` | channels.ota.manage | 19 §6.R |  |
| POST | `/api/v1/channels/ota/bookings/{id}/convert` | channels.ota.manage | 19 §6.R | 🔑 |
| GET | `/api/v1/channels/ota/connections` | channels.ota.manage | 19 §6 |  |
| POST | `/api/v1/channels/ota/connections` | channels.ota.manage | 19 §6 |  |
| PATCH | `/api/v1/channels/ota/connections/{code}` | channels.ota.manage | 19 §6 | 🔒 |
| GET | `/api/v1/channels/ota/connections/{code}/mappings` | channels.ota.manage | 19 §6 |  |
| PUT | `/api/v1/channels/ota/connections/{code}/mappings/{productId}` | channels.ota.manage | 19 §6 |  |
| POST | `/api/v1/channels/ota/connections/{code}/sync` | channels.ota.manage | 19 §6 | 🔑 |
| GET | `/api/v1/finance/account-mappings` | finance.accounting_export | 19 §6 |  |
| PUT | `/api/v1/finance/account-mappings` | finance.accounting_export | 19 §6 |  |
| GET | `/api/v1/finance/accounting-exports` | finance.accounting_export | 19 §6 |  |
| POST | `/api/v1/finance/accounting-exports` | finance.accounting_export | 19 §6 | 🔑 |
| GET | `/api/v1/finance/gift-cards` | finance.gift_cards | 19 §6 |  |
| POST | `/api/v1/finance/gift-cards` | finance.gift_cards | 19 §6 | 🔑 |
| GET | `/api/v1/finance/gift-cards/{code}` | finance.gift_cards | 19 §6 |  |
| POST | `/api/v1/finance/gift-cards/{code}/redeem` | finance.gift_cards | 19 §6 | 🔑 |
| POST | `/api/v1/finance/gift-cards/{code}/void` | finance.gift_cards | 19 §6 | 🔒 |
| GET | `/api/v1/finance/payment-links` | finance.payment_links | 19 §6 |  |
| POST | `/api/v1/finance/payment-links` | finance.payment_links | 19 §6 | 🔑 |
| POST | `/api/v1/finance/payment-links/{code}/cancel` | finance.payment_links | 19 §6 | 🔒 |
| POST | `/api/v1/finance/payment-links/{code}/send` | finance.payment_links | 19 §6 |  |
| POST | `/api/v1/help/assistant` | autenticado back-office | 19 §6.R |  |
| POST | `/api/v1/inbox/conversations/{code}/send-template` | inbox.manage | 19 §6 | 🔑 |
| GET | `/api/v1/inbox/whatsapp-templates` | inbox.whatsapp.manage | 19 §6 |  |
| POST | `/api/v1/inbox/whatsapp-templates` | inbox.whatsapp.manage | 19 §6 |  |
| POST | `/api/v1/inbox/whatsapp-templates/team` | inbox.whatsapp.manage | 19 §6.R |  |
| PATCH | `/api/v1/inbox/whatsapp-templates/{id}` | inbox.whatsapp.manage | 19 §6 |  |
| GET | `/api/v1/marketing/recovery-attempts` | marketing.campaigns.manage | 19 §6 |  |
| GET | `/api/v1/marketing/recovery-flows` | marketing.campaigns.manage | 19 §6 |  |
| POST | `/api/v1/marketing/recovery-flows` | marketing.campaigns.manage | 19 §6 |  |
| PATCH | `/api/v1/marketing/recovery-flows/{code}` | marketing.campaigns.manage | 19 §6 |  |
| GET | `/api/v1/marketplace/listings` | channels.marketplace.manage | 19 §6 |  |
| POST | `/api/v1/marketplace/listings` | channels.marketplace.manage | 19 §6 |  |
| PATCH | `/api/v1/marketplace/listings/{id}` | channels.marketplace.manage | 19 §6 |  |
| GET | `/api/v1/marketplace/orders` | channels.marketplace.manage | 19 §6 |  |
| POST | `/api/v1/marketplace/orders` | channels.marketplace.manage | 19 §6 | 🔑 |
| GET | `/api/v1/marketplace/partnerships` | channels.marketplace.manage | 19 §6 |  |
| POST | `/api/v1/marketplace/partnerships` | channels.marketplace.manage | 19 §6 |  |
| POST | `/api/v1/marketplace/partnerships/{id}/decide` | channels.marketplace.manage | 19 §6 |  |
| GET | `/api/v1/marketplace/settlements` | channels.marketplace.manage | 19 §6.R |  |
| GET | `/api/v1/ops/checkin/manifest/{serviceId}` | operations.checkin | 19 §6 |  |
| POST | `/api/v1/ops/checkin/scan` | operations.checkin | 19 §6 | 🔑 |
| GET | `/api/v1/ops/waiver-templates` | operations.checkin | 19 §6 |  |
| POST | `/api/v1/ops/waiver-templates` | operations.checkin | 19 §6 |  |
| GET | `/api/v1/portal/passenger/passes` | pasajero (su reserva) | 19 §6 |  |
| POST | `/api/v1/portal/passenger/waivers` | pasajero (su reserva) | 19 §6 | 🔑 |
| POST | `/api/v1/public/gift-cards` | público (widget key) | 19 §6 | 🔑 🌐 |
| POST | `/api/v1/public/gift-cards/balance` | público (widget key) | 19 §6 | 🌐 |
| POST | `/api/v1/public/gift-cards/payment-session` | Público | 19 §6.R | 🌐 |
| GET | `/api/v1/public/pay/{token}` | público (token firmado) | 19 §6 | 🌐 |
| POST | `/api/v1/public/pay/{token}/checkout` | público (token firmado) | 19 §6 | 🔑 🌐 |
| POST | `/api/v1/public/pay/{token}/payment-session` | Público | 19 §6.R | 🌐 |
| GET | `/api/v1/quotes/{id}/external-offers` | quotes.external_offers | 19 §6.R |  |
| POST | `/api/v1/quotes/{id}/external-offers` | quotes.external_offers | 19 §6 | 🔑 |
| POST | `/api/v1/quotes/{id}/external-offers/search` | quotes.external_offers | 19 §6 |  |
| DELETE | `/api/v1/quotes/{id}/external-offers/{offerId}` | quotes.external_offers | 19 §6 |  |
| POST | `/api/v1/quotes/{id}/external-offers/{offerId}/hold` | quotes.external_offers | 19 §6.R |  |
| GET | `/api/v1/reports/insights` | ai.insights.view | 19 §6 |  |
| POST | `/api/v1/reports/insights/{id}/resolve` | ai.insights.view | 19 §6 |  |
| POST | `/api/v1/webhooks/ota/{ota}` | firma de la OTA | 19 §6 | 🪝 |

### Portal corporativo (46)

| Método | Ruta | Permiso | Spec | Marcas |
|---|---|---|---|---|
| GET | `/api/v1/crm/corporate-accounts` | crm.corporate.manage | 20 §6 |  |
| POST | `/api/v1/crm/corporate-accounts` | crm.corporate.manage | 20 §6 | 🔑 |
| GET | `/api/v1/crm/corporate-accounts/form-options` | crm.corporate.manage | 20 §6.R |  |
| GET | `/api/v1/crm/corporate-accounts/{id}` | crm.corporate.manage | 20 §6 |  |
| PATCH | `/api/v1/crm/corporate-accounts/{id}` | crm.corporate.manage | 20 §6 | 🔒 |
| GET | `/api/v1/crm/corporate-accounts/{id}/cost-centers` | crm.corporate.manage | 20 §6 |  |
| POST | `/api/v1/crm/corporate-accounts/{id}/cost-centers` | crm.corporate.manage | 20 §6 |  |
| PATCH | `/api/v1/crm/corporate-accounts/{id}/cost-centers/{costCenterId}` | crm.corporate.manage | 20 §6 |  |
| GET | `/api/v1/crm/corporate-accounts/{id}/portal-users` | crm.corporate.manage | 20 §6 |  |
| POST | `/api/v1/crm/corporate-accounts/{id}/portal-users` | crm.corporate.manage | 20 §6 | 🔑 |
| PATCH | `/api/v1/crm/corporate-accounts/{id}/portal-users/{portalUserId}` | crm.corporate.manage | 20 §6 |  |
| POST | `/api/v1/crm/corporate-accounts/{id}/portal-users/{portalUserId}/resend-invite` | crm.corporate.manage | 20 §6 |  |
| POST | `/api/v1/crm/corporate-accounts/{id}/suspend` | crm.corporate.manage | 20 §6 | 🔒 |
| GET | `/api/v1/crm/corporate-accounts/{id}/travelers` | crm.corporate.manage | 20 §6 |  |
| POST | `/api/v1/crm/corporate-accounts/{id}/travelers` | crm.corporate.manage | 20 §6 |  |
| POST | `/api/v1/crm/corporate-accounts/{id}/travelers/import` | crm.corporate.manage | 20 §6 | 🔑 |
| PATCH | `/api/v1/crm/corporate-accounts/{id}/travelers/{travelerId}` | crm.corporate.manage | 20 §6 |  |
| GET | `/api/v1/finance/corporate-statements` | finance.corporate_statements | 20 §6 |  |
| POST | `/api/v1/finance/corporate-statements` | finance.corporate_statements | 20 §6 | 🔑 |
| GET | `/api/v1/finance/corporate-statements/{code}` | finance.corporate_statements | 20 §6 |  |
| GET | `/api/v1/finance/corporate-statements/{code}/pdf` | finance.corporate_statements | 20 §6.R |  |
| POST | `/api/v1/finance/corporate-statements/{code}/send` | finance.corporate_statements | 20 §6 | 🔑 |
| POST | `/api/v1/finance/corporate-statements/{code}/void` | finance.corporate_statements | 20 §6 |  |
| GET | `/api/v1/portal/client/corporate/approvals` | customer (administrador, aprobador) | 20 §6 |  |
| POST | `/api/v1/portal/client/corporate/approvals/{code}/approve` | customer (administrador, aprobador) | 20 §6 | 🔑 🔒 |
| POST | `/api/v1/portal/client/corporate/approvals/{code}/reject` | customer (administrador, aprobador) | 20 §6 | 🔒 |
| GET | `/api/v1/portal/client/corporate/cost-centers` | customer (cuenta corporativa) | 20 §6 |  |
| POST | `/api/v1/portal/client/corporate/cost-centers` | customer (administrador) | 20 §6 |  |
| PATCH | `/api/v1/portal/client/corporate/cost-centers/{code}` | customer (administrador) | 20 §6 |  |
| GET | `/api/v1/portal/client/corporate/exports` | customer (cuenta corporativa) | 20 §6 |  |
| POST | `/api/v1/portal/client/corporate/exports` | customer (cuenta corporativa) | 20 §6 | 🔑 |
| GET | `/api/v1/portal/client/corporate/exports/{code}` | customer (cuenta corporativa) | 20 §6 |  |
| GET | `/api/v1/portal/client/corporate/movements` | customer (cuenta corporativa) | 20 §6 |  |
| GET | `/api/v1/portal/client/corporate/purchases` | customer (cuenta corporativa) | 20 §6 |  |
| PATCH | `/api/v1/portal/client/corporate/statement-settings` | customer (administrador, pagador) | 20 §6 | 🔒 |
| GET | `/api/v1/portal/client/corporate/statements` | customer (administrador, pagador, aprobador) | 20 §6 |  |
| GET | `/api/v1/portal/client/corporate/statements/{code}/pdf` | customer (administrador, pagador, aprobador) | 20 §6 |  |
| GET | `/api/v1/portal/client/corporate/summary` | customer (cuenta corporativa) | 20 §6 |  |
| GET | `/api/v1/portal/client/corporate/travelers` | customer (administrador, aprobador) | 20 §6 |  |
| POST | `/api/v1/portal/client/corporate/travelers` | customer (administrador) | 20 §6 |  |
| GET | `/api/v1/portal/client/corporate/users` | customer (administrador) | 20 §6 |  |
| POST | `/api/v1/portal/client/corporate/users` | customer (administrador) | 20 §6 | 🔑 |
| PATCH | `/api/v1/portal/client/corporate/users/{portalUserId}` | customer (administrador) | 20 §6 |  |
| POST | `/api/v1/quotes/{id}/corporate-approval` | quotes.send | 20 §6 | 🔑 |
| GET | `/api/v1/reservations/{id}/cost-allocations` | crm.corporate.manage \| reservations.view | 20 §6 |  |
| PUT | `/api/v1/reservations/{id}/cost-allocations` | crm.corporate.manage \| reservations.modify | 20 §6 | 🔒 |

### Viajes por tramos (15)

| Método | Ruta | Permiso | Spec | Marcas |
|---|---|---|---|---|
| GET | `/api/v1/catalog/hotels/{hotelId}/season-rates` | catalog.products.view | 21 §6 |  |
| POST | `/api/v1/catalog/hotels/{hotelId}/season-rates` | catalog.products.update | 21 §6 |  |
| DELETE | `/api/v1/catalog/hotels/{hotelId}/season-rates/{id}` | catalog.products.update | 21 §6 |  |
| GET | `/api/v1/catalog/products/{id}/trip` | catalog.products.view | 21 §6 |  |
| PUT | `/api/v1/catalog/products/{id}/trip/legs/{legId}/nights` | catalog.products.update | 21 §6 | 🔒 |
| POST | `/api/v1/catalog/products/{id}/trip/tours` | catalog.products.update | 21 §6 |  |
| PATCH | `/api/v1/catalog/products/{id}/trip/tours/{tourId}` | catalog.products.update | 21 §6 |  |
| POST | `/api/v1/catalog/products/{id}/trip/transport` | catalog.products.update | 21 §6 |  |
| PATCH | `/api/v1/catalog/products/{id}/trip/transport/{optionId}` | catalog.products.update | 21 §6 |  |
| GET | `/api/v1/portal/client/reservations/{code}/in-trip` | customer (titular) | 21 §6 |  |
| POST | `/api/v1/portal/client/reservations/{code}/in-trip` | customer (titular) | 21 §6 | 🔑 |
| GET | `/api/v1/reservations/{id}/in-trip-offers` | reservations.view | 21 §6 |  |
| POST | `/api/v1/reservations/{id}/in-trip-offers` | reservations.modify | 21 §6 | 🔑 |
| POST | `/api/v1/reservations/{id}/in-trip-offers/{offerCode}/cancel` | reservations.modify | 21 §6 |  |
| GET | `/api/v1/reservations/{id}/trip` | reservations.view | 21 §6 |  |

### Vitrina, monetización y marca (53)

| Método | Ruta | Permiso | Spec | Marcas |
|---|---|---|---|---|
| GET | `/api/v1/channels/showcase/bookings` | channels.showcase.manage | 22 §6 |  |
| POST | `/api/v1/channels/showcase/bookings/{code}/attendance` | channels.showcase.manage | 22 §6 |  |
| GET | `/api/v1/channels/showcase/fees` | channels.showcase.manage | 22 §6 |  |
| GET | `/api/v1/channels/showcase/listings` | channels.showcase.manage | 22 §6 |  |
| POST | `/api/v1/channels/showcase/listings` | channels.showcase.manage | 22 §6 | 🔑 |
| PATCH | `/api/v1/channels/showcase/listings/{code}` | channels.showcase.manage | 22 §6 |  |
| GET | `/api/v1/cms/domains` | cms.seo.manage | 22 §6 |  |
| POST | `/api/v1/cms/domains` | cms.seo.manage | 22 §6 |  |
| DELETE | `/api/v1/cms/domains/{id}` | cms.seo.manage | 22 §6 |  |
| POST | `/api/v1/cms/domains/{id}/verify` | cms.seo.manage | 22 §6 |  |
| GET | `/api/v1/cms/redirects` | cms.seo.manage | 22 §6 |  |
| POST | `/api/v1/cms/redirects` | cms.seo.manage | 22 §6 |  |
| DELETE | `/api/v1/cms/redirects/{id}` | cms.seo.manage | 22 §6 |  |
| POST | `/api/v1/cms/seo/audit` | cms.seo.manage | 22 §6 |  |
| GET | `/api/v1/cms/seo/pages` | cms.seo.manage | 22 §6 |  |
| PATCH | `/api/v1/cms/seo/pages/{id}` | cms.seo.manage | 22 §6 |  |
| GET | `/api/v1/cms/stories` | cms.seo.manage \| channels.cms.publish | 22 §6 |  |
| POST | `/api/v1/cms/stories` | cms.seo.manage \| channels.cms.publish | 22 §6 |  |
| PATCH | `/api/v1/cms/stories/{id}` | cms.seo.manage o channels.cms.publish | 22 §6.R |  |
| DELETE | `/api/v1/cms/stories/{id}` | cms.seo.manage o channels.cms.publish | 22 §6.R |  |
| POST | `/api/v1/cms/stories/{id}/consent-request` | cms.seo.manage \| channels.cms.publish | 22 §6 |  |
| POST | `/api/v1/cms/stories/{id}/publish` | channels.cms.publish | 22 §6 |  |
| POST | `/api/v1/cms/stories/{id}/unpublish` | channels.cms.publish | 22 §6 |  |
| GET | `/api/v1/finance/gateway-fees` | finance.gateways.manage \| finance.profitability | 22 §6 |  |
| POST | `/api/v1/finance/gateway-fees/import` | finance.gateways.manage | 22 §6 | 🔑 |
| GET | `/api/v1/finance/gateways` | finance.gateways.manage | 22 §6 |  |
| POST | `/api/v1/finance/gateways` | finance.gateways.manage | 22 §6 | 🔑 |
| PATCH | `/api/v1/finance/gateways/{id}` | finance.gateways.manage | 22 §6 |  |
| POST | `/api/v1/finance/gateways/{id}/test` | finance.gateways.manage | 22 §6.R |  |
| GET | `/api/v1/platform/access-passes` | super_admin | 22 §6 |  |
| POST | `/api/v1/platform/access-passes` | super_admin | 22 §6 | 🔑 |
| POST | `/api/v1/platform/access-passes/{code}/convert` | super_admin | 22 §6 | 🔑 |
| POST | `/api/v1/platform/access-passes/{code}/extend` | super_admin | 22 §6 |  |
| POST | `/api/v1/platform/access-passes/{code}/revoke` | super_admin | 22 §6 |  |
| PATCH | `/api/v1/platform/addons/{code}/billing` | super_admin | 22 §6 |  |
| POST | `/api/v1/platform/showcase/agencies/{code}/verify` | super_admin | 22 §6 |  |
| GET | `/api/v1/platform/showcase/billing-policy` | autenticado | 22 §6.R |  |
| PUT | `/api/v1/platform/showcase/billing-policy` | autenticado | 22 §6.R |  |
| GET | `/api/v1/platform/showcase/funnel` | super_admin | 22 §6 |  |
| POST | `/api/v1/platform/showcase/listings/{code}/decision` | super_admin | 22 §6 |  |
| GET | `/api/v1/platform/showcase/moderation` | super_admin | 22 §6 |  |
| GET | `/api/v1/platform/showcase/posts` | super_admin | 22 §6 |  |
| POST | `/api/v1/platform/showcase/posts` | super_admin | 22 §6 |  |
| PATCH | `/api/v1/platform/showcase/posts/{id}` | super_admin | 22 §6 |  |
| POST | `/api/v1/portal/client/stories/{id}/consent` | customer (titular) | 22 §6 |  |
| POST | `/api/v1/showcase/agencies` | público | 22 §6 | 🔑 🌐 |
| POST | `/api/v1/showcase/bookings/{token}/cancel` | público (token) | 22 §6 | 🌐 |
| GET | `/api/v1/showcase/listings` | público | 22 §6 | 🌐 |
| GET | `/api/v1/showcase/listings/{slug}` | público | 22 §6 | 🌐 |
| POST | `/api/v1/showcase/listings/{slug}/bookings` | público | 22 §6 | 🔑 🌐 |
| GET | `/api/v1/showcase/overview` | Público | 22 §6.R | 🌐 |
| GET | `/api/v1/showcase/posts` | público | 22 §6 | 🌐 |
| GET | `/api/v1/showcase/posts/{slug}` | público | 22 §6 | 🌐 |

### Plantillas web y contenido con IA (41)

| Método | Ruta | Permiso | Spec | Marcas |
|---|---|---|---|---|
| GET | `/api/v1/cms/ai/credits` | ai.content.use | 23 §6 |  |
| GET | `/api/v1/cms/ai/credits/ledger` | ai.content.use | 23 §6 |  |
| GET | `/api/v1/cms/ai/images` | ai.content.use | 23 §6 |  |
| POST | `/api/v1/cms/ai/images` | ai.content.use | 23 §6 | 🔑 |
| PATCH | `/api/v1/cms/ai/images/{id}` | ai.content.use | 23 §6 |  |
| GET | `/api/v1/cms/ai/images/{id}/file` | ai.content.use | 23 §6.R |  |
| GET | `/api/v1/cms/ai/jobs` | ai.content.use | 23 §6 |  |
| POST | `/api/v1/cms/ai/jobs` | ai.content.use | 23 §6 | 🔑 |
| GET | `/api/v1/cms/ai/jobs/{id}` | ai.content.use | 23 §6 |  |
| POST | `/api/v1/cms/ai/jobs/{id}/apply` | ai.content.use | 23 §6 | 🔑 |
| POST | `/api/v1/cms/ai/jobs/{id}/discard` | ai.content.use | 23 §6 |  |
| POST | `/api/v1/cms/ai/jobs/{id}/regenerate` | ai.content.use | 23 §6 | 🔑 |
| GET | `/api/v1/cms/ai/packs` | ai.content.use | 23 §6 |  |
| POST | `/api/v1/cms/ai/packs/{code}/purchase` | ai.content.use | 23 §6 | 🔑 |
| GET | `/api/v1/cms/categories` | channels.cms.publish | 23 §6.R |  |
| POST | `/api/v1/cms/categories` | channels.cms.publish | 23 §6.R |  |
| PATCH | `/api/v1/cms/categories/{id}` | channels.cms.publish | 23 §6.R | 🔒 |
| DELETE | `/api/v1/cms/categories/{id}` | channels.cms.publish | 23 §6.R |  |
| POST | `/api/v1/cms/categories/{id}/restore` | channels.cms.publish | 23 §6.R |  |
| POST | `/api/v1/cms/images` | channels.cms.publish o channels.cms.edit | 23 §6.R |  |
| GET | `/api/v1/cms/images/{id}` | channels.cms.publish o channels.cms.edit | 23 §6.R |  |
| GET | `/api/v1/cms/templates` | cms.templates.manage | 23 §6 |  |
| GET | `/api/v1/cms/templates/{code}` | cms.templates.manage | 23 §6 |  |
| POST | `/api/v1/cms/templates/{code}/preview` | cms.templates.manage | 23 §6 |  |
| POST | `/api/v1/cms/templates/{code}/purchase` | cms.templates.manage | 23 §6 | 🔑 |
| GET | `/api/v1/cms/theme` | cms.templates.manage | 23 §6 |  |
| PUT | `/api/v1/cms/theme` | cms.templates.manage | 23 §6 | 🔒 |
| POST | `/api/v1/cms/theme/restore/{id}` | cms.templates.manage | 23 §6 |  |
| PATCH | `/api/v1/cms/theme/tokens` | cms.templates.manage | 23 §6 | 🔒 |
| GET | `/api/v1/platform/ai/packs` | super_admin | 23 §6 |  |
| PATCH | `/api/v1/platform/ai/packs/{code}` | super_admin | 23 §6 |  |
| GET | `/api/v1/platform/ai/request-packs` | autenticado | 23 §6.R |  |
| PUT | `/api/v1/platform/ai/request-packs/{plan}` | autenticado | 23 §6.R |  |
| GET | `/api/v1/platform/template-submissions` | super_admin | 23 §6 |  |
| POST | `/api/v1/platform/template-submissions` | super_admin | 23 §6 | 🔑 |
| POST | `/api/v1/platform/template-submissions/{code}/decision` | super_admin | 23 §6 |  |
| GET | `/api/v1/platform/templates` | super_admin | 23 §6 |  |
| POST | `/api/v1/platform/templates` | super_admin | 23 §6 |  |
| PATCH | `/api/v1/platform/templates/{code}` | super_admin | 23 §6 |  |
| POST | `/api/v1/platform/tenants/{id}/theme` | super_admin | 23 §6 |  |
| GET | `/api/v1/public/site/theme` | público | 23 §6 | 🌐 |

### Seguimiento, conversiones y visitas (35)

| Método | Ruta | Permiso | Spec | Marcas |
|---|---|---|---|---|
| GET | `/api/v1/analytics/web/devices` | analytics.web.view | 24 §6 |  |
| GET | `/api/v1/analytics/web/export` | analytics.web.view | 24 §6 |  |
| GET | `/api/v1/analytics/web/overview` | analytics.web.view | 24 §6 |  |
| GET | `/api/v1/analytics/web/pages` | analytics.web.view | 24 §6 |  |
| GET | `/api/v1/analytics/web/realtime` | analytics.web.view | 24 §6 |  |
| GET | `/api/v1/analytics/web/sources` | analytics.web.view | 24 §6 |  |
| GET | `/api/v1/marketing/tracking/conversions` | marketing.tracking.manage | 24 §6 |  |
| PUT | `/api/v1/marketing/tracking/conversions/{tag}/{event}` | marketing.tracking.manage | 24 §6 |  |
| DELETE | `/api/v1/marketing/tracking/conversions/{tag}/{event}` | marketing.tracking.manage | 24 §6 |  |
| GET | `/api/v1/marketing/tracking/dispatches` | marketing.tracking.manage | 24 §6 |  |
| POST | `/api/v1/marketing/tracking/dispatches/{id}/retry` | marketing.tracking.manage | 24 §6 |  |
| GET | `/api/v1/marketing/tracking/tags` | marketing.tracking.manage | 24 §6 |  |
| POST | `/api/v1/marketing/tracking/tags` | marketing.tracking.manage | 24 §6 | 🔑 |
| GET | `/api/v1/marketing/tracking/tags/{code}` | marketing.tracking.manage | 24 §6 |  |
| PATCH | `/api/v1/marketing/tracking/tags/{code}` | marketing.tracking.manage | 24 §6 | 🔒 |
| DELETE | `/api/v1/marketing/tracking/tags/{code}` | marketing.tracking.manage | 24 §6 |  |
| POST | `/api/v1/marketing/tracking/tags/{code}/decision` | marketing.tracking.approve | 24 §6 |  |
| POST | `/api/v1/marketing/tracking/tags/{code}/pause` | marketing.tracking.manage | 24 §6 |  |
| POST | `/api/v1/marketing/tracking/tags/{code}/submit` | marketing.tracking.manage | 24 §6 |  |
| POST | `/api/v1/marketing/tracking/tags/{code}/verify` | marketing.tracking.manage | 24 §6 |  |
| GET | `/api/v1/platform/analytics/web/agencies` | super_admin | 24 §6 |  |
| GET | `/api/v1/platform/analytics/web/overview` | super_admin | 24 §6 |  |
| POST | `/api/v1/platform/blog/images` | autenticado | 24 §6.R |  |
| POST | `/api/v1/platform/blog/{site}/posts/{id}/preview` | autenticado | 24 §6.R |  |
| GET | `/api/v1/platform/blog/{site}/posts/{id}/translations` | autenticado | 24 §6.R |  |
| PUT | `/api/v1/platform/blog/{site}/posts/{id}/translations/{locale}` | autenticado | 24 §6.R |  |
| DELETE | `/api/v1/platform/blog/{site}/posts/{id}/translations/{locale}` | autenticado | 24 §6.R |  |
| PUT | `/api/v1/platform/tracking/conversions/{tag}/{event}` | super_admin | 24 §6 |  |
| GET | `/api/v1/platform/tracking/tags` | super_admin | 24 §6 |  |
| POST | `/api/v1/platform/tracking/tags` | super_admin | 24 §6 | 🔑 |
| PATCH | `/api/v1/platform/tracking/tags/{code}` | super_admin | 24 §6 | 🔒 |
| POST | `/api/v1/platform/tracking/tags/{code}/decision` | super_admin | 24 §6 |  |
| POST | `/api/v1/public/analytics/hit` | público | 24 §6 | 🌐 |
| POST | `/api/v1/public/consent` | público | 24 §6 | 🌐 |
| GET | `/api/v1/public/site/tags` | público | 24 §6 | 🌐 |

### Landing de KipuControl (9)

| Método | Ruta | Permiso | Spec | Marcas |
|---|---|---|---|---|
| GET | `/api/v1/platform/signups` | super_admin | 25 §6 |  |
| POST | `/api/v1/public/coupons/validate` | público (límite 10/min por IP) | 25 §6 | 🌐 |
| GET | `/api/v1/public/plans` | público | 25 §6 | 🌐 |
| GET | `/api/v1/public/ruc/{ruc}` | público (límite 10/min por IP) | 25 §6 | 🌐 |
| POST | `/api/v1/public/sales-leads` | público (límite 5/min por IP) | 25 §6 | 🔑 🌐 |
| POST | `/api/v1/public/signups` | público (captcha invisible) | 25 §6 | 🔑 🌐 |
| GET | `/api/v1/public/signups/{token}` | público (token firmado) | 25 §6 | 🌐 |
| POST | `/api/v1/public/signups/{token}/checkout` | público (token firmado) | 25 §6 | 🔑 🌐 |
| POST | `/api/v1/public/signups/{token}/reminders/stop` | público (token firmado) | 25 §6 | 🌐 |

## Conflictos y deduplicación

32 operaciones aparecen en más de una fila/spec. Se conserva la fuente del dominio dueño (o la primera) y su fase, la idempotencia/lock más estricta y, si el permiso difiere, se documenta la unión (`a | b`) para decidir en la implementación.

### Con diferencias (25)

| Método | Ruta | Fuentes | Diferencia |
|---|---|---|---|
| POST | `/api/v1/auth/invitations/{token}/accept` | 00 §6; 09 §6.2 Usuarios y sedes (PROC-002) | permiso: «público» (00) ≠ «público (token)» (09) |
| DELETE | `/api/v1/catalog/products/{id}/b2b-rates/{agencyId}` | 02 §6.2 Sub-recursos del producto; 08 §6.1 Back-office B2B | permiso: «catalog.products.update» (02) ≠ «channels.b2b.manage \| catalog.products.manage_b2b» (08)<br>fase: [1, 2] → 1 (la de la spec dueña del dominio) |
| POST | `/api/v1/catalog/products/{id}/promotions` | 02 §6.2 Sub-recursos del producto; 08 §6.3 E-commerce | permiso: «catalog.products.update» (02) ≠ «channels.ecommerce.manage \| catalog.products.manage_promotions» (08)<br>fase: [1, 2] → 1 (la de la spec dueña del dominio) |
| POST | `/api/v1/quotes/{id}/versions/{v}/internal-approval` | 03 §6; 09 §6.7 Auditoría, reportes, exportación y dashboard | permiso: «quotes.approve_internal (+ quotes.discount_override si > 10 %)» (03) ≠ «quotes.approve_internal» (09)<br>fase: [0, 1] → 1 (la de la spec dueña del dominio) |
| POST | `/api/v1/quotes/{id}/convert` | 03 §6; 04 §6 | If-Match: declarado solo en 04 → se exige |
| POST | `/api/v1/finance/payments` | 04 §6; 07 §6.2 Pagos | If-Match: declarado solo en 07 → se exige |
| GET | `/api/v1/mobile/operator/assignments/{id}` | 05 §6.7 App operador (`/mobile/operator`, token Sanctum de guía/conductor; Policy por recurso); 05 §6.9 v2.1; 05 §6.10 v2.0 fase 4 — Especialidades, viáticos y rooming para el hotel | permiso: «operations.view + vínculo recurso + AssignmentPolicy» (05) ≠ «guía/conductor» (05) |
| GET | `/api/v1/mobile/passenger/messages` | 05 §6.8 App pasajero (`/mobile/passenger`, rol passenger; también la consume el portal del pasajero); 05 §6.9 v2.1 | permiso: «reservations.view + vínculo» (05) ≠ «passenger» (05) |
| POST | `/api/v1/webhooks/payments/{gateway}` | 08 §6.3 E-commerce; 13 §6; 15 §6.3 Checkout y pago | permiso: «firma del proveedor» (08) ≠ «firma de la pasarela» (13) ≠ «firma HMAC del proveedor» (15)<br>fase: [2, 3] → 2 (la de la spec dueña del dominio) |
| PUT | `/api/v1/portal/client/reservations/{code}/companions` | 08 §6.7 v2.1 — Endpoints de portales; 15 §6.6 v2.1 — Motor de reservas público | permiso: «customer» (08) ≠ «cliente dueño» (15) |
| GET | `/api/v1/passenger/reviews/eligibility` | 08 §6.8 v2.2 — Endpoints de reseñas del pasajero; 18 §6 | permiso: «passenger (reserva del token)» (08) ≠ «passenger (su reserva)» (18) |
| POST | `/api/v1/platform/tenants/{id}/suspend` | 09 §6.1 Plataforma (PROC-001); 13 §6 | permiso: «admin.tenant.manage» (09) ≠ «super_admin» (13)<br>If-Match: declarado solo en 09 → se exige<br>fase: [0, 3] → 0 (la de la spec dueña del dominio) |
| POST | `/api/v1/platform/tenants/{id}/reactivate` | 09 §6.1 Plataforma (PROC-001); 13 §6 | permiso: «admin.tenant.manage» (09) ≠ «super_admin» (13)<br>If-Match: declarado solo en 09 → se exige<br>fase: [0, 3] → 0 (la de la spec dueña del dominio) |
| GET | `/api/v1/audit-events` | 09 §6.3 Roles y permisos; 09 §6.7 Auditoría, reportes, exportación y dashboard | permiso: «admin.roles.manage» (09) ≠ «admin.audit.view» (09) |
| POST | `/api/v1/public/contact` | 10 §6; 15 §6.4 Captación y legal | permiso: «rate limit» (10) ≠ «público + captcha» (15)<br>idempotencia: none (10), required (15) → se aplica «required» |
| GET | `/api/v1/public/products` | 15 §6.1 Catálogo y contenido (GET, cache); 17 §6 | permiso: «público» (15) ≠ «X-KipuControl-Key + Origin verificado» (17) |
| GET | `/api/v1/public/products/{slug}` | 15 §6.1 Catálogo y contenido (GET, cache); 17 §6 | permiso: «público» (15) ≠ «X-KipuControl-Key + Origin verificado» (17) |
| GET | `/api/v1/public/reviews` | 15 §6.1 Catálogo y contenido (GET, cache); 15 §6.7 v2.2 — Reseñas públicas; 17 §6; 18 §6 | permiso: «público» (18) ≠ «X-KipuControl-Key + Origin verificado» (17) |
| POST | `/api/v1/public/carts` | 15 §6.2 Precio, disponibilidad, carrito; 17 §6 | permiso: «público» (15) ≠ «X-KipuControl-Key + Origin verificado» (17) |
| POST | `/api/v1/public/checkout/orders` | 15 §6.3 Checkout y pago; 15 §6.6 v2.1 — Motor de reservas público | If-Match: declarado solo en 15 → se exige |
| GET | `/api/v1/public/products/{slug}/availability` | 15 §6.6 v2.1 — Motor de reservas público; 16 §6.1 Públicas (sitio, widget, CMS externo) — autenticación por *publishable key* del tenant + rate limit Redis; 17 §6 | permiso: «público» (15) ≠ «pública» (16) ≠ «X-KipuControl-Key + Origin verificado» (17) |
| POST | `/api/v1/public/quote` | 15 §6.6 v2.1 — Motor de reservas público; 16 §6.1 Públicas (sitio, widget, CMS externo) — autenticación por *publishable key* del tenant + rate limit Redis; 17 §6 | permiso: «público» (15) ≠ «pública» (16) ≠ «X-KipuControl-Key + Origin verificado» (17) |
| PUT | `/api/v1/catalog/products/{id}/rule-overrides/{code}` | 16 §6.2 Internas (back-office); 17 §6 | permiso: «catalog.products.update» (16) ≠ «admin.settings.manage» (17)<br>If-Match: declarado solo en 17 → se exige |
| DELETE | `/api/v1/catalog/products/{id}/rule-overrides/{code}` | 16 §6.2 Internas (back-office); 17 §6 | permiso: «catalog.products.update» (16) ≠ «admin.settings.manage» (17)<br>If-Match: declarado solo en 17 → se exige |
| PATCH | `/api/v1/admin/booking-rules/{code}` | 16 §6.2 Internas (back-office); 17 §6 | If-Match: declarado solo en 17 → se exige |

### Repetidos idénticos (7)

- GET `/api/v1/catalog/products/{id}/availability` — 02 §6.2 Sub-recursos del producto; 16 §6.2 Internas (back-office)
- GET `/api/v1/quotes/{id}/conversion-preview` — 03 §6; 04 §6
- GET `/api/v1/ops/orders/{id}` — 05 §6.1 Órdenes y tareas; 05 §6.9 v2.1
- POST `/api/v1/passenger/reviews` — 08 §6.8 v2.2 — Endpoints de reseñas del pasajero; 18 §6
- POST `/api/v1/public/carts/current/items` — 15 §6.2 Precio, disponibilidad, carrito; 15 §6.6 v2.1 — Motor de reservas público
- POST `/api/v1/public/reviews/by-token` — 15 §6.7 v2.2 — Reseñas públicas; 18 §6
- GET `/api/v1/admin/booking-rules` — 16 §6.2 Internas (back-office); 17 §6; 17 §6

### Alias de ruta aplicados

- `/api/v1/operations/rooming/prefill` → `/api/v1/ops/rooming/prefill` (05). 05 §6.9 (v2.1) usa `/operations/…`; 05 §6.1–6.6 fija `/ops/…`.
- `/api/v1/operations/orders/{code}` → `/api/v1/ops/orders/{code}` (05). 05 §6.9 (v2.1) usa `/operations/…`; 05 §6.1–6.6 fija `/ops/…`.
- `/api/v1/fin/supplier-invoices/{id}/validate` → `/api/v1/finance/supplier-invoices/{id}/validate` (06). 06 §6 usa `/fin/supplier-invoices`; 07 §6 fija el prefijo `/api/v1/finance`.
- `/api/v1/fin/supplier-invoices/{id}/observe` → `/api/v1/finance/supplier-invoices/{id}/observe` (06). 06 §6 usa `/fin/supplier-invoices`; 07 §6 fija el prefijo `/api/v1/finance`.
- `/api/v1/fin/supplier-invoices/{id}/reject` → `/api/v1/finance/supplier-invoices/{id}/reject` (06). 06 §6 usa `/fin/supplier-invoices`; 07 §6 fija el prefijo `/api/v1/finance`.

### Nombres de parámetros de ruta unificados

Mismo recurso con distinto nombre de parámetro entre specs (`{id}`/`{code}`…). Se usa el nombre más frecuente en ese prefijo. **Supuesto:** el backend resuelve el recurso por UUID o por `code` (route model binding).

- POST `/api/v1/crm/clients/{code}/contacts/{id}/make-primary` → `/api/v1/crm/clients/{code}/contacts/{contact}/make-primary` (01 §6.4)
- GET `/api/v1/catalog/departures/{id}` → `/api/v1/catalog/departures/{ref}` (02 §6.3)
- POST `/api/v1/catalog/departures/{id}/confirm-seats` → `/api/v1/catalog/departures/{ref}/confirm-seats` (02 §6.3)
- DELETE `/api/v1/catalog/price-rules/{ref}` → `/api/v1/catalog/price-rules/{id}` (02 §6.R)
- DELETE `/api/v1/catalog/products/{code}/route-stops/{stop}` → `/api/v1/catalog/products/{id}/route-stops/{stop}` (02 §6.R)
- DELETE `/api/v1/catalog/products/{code}/translations/{locale}` → `/api/v1/catalog/products/{id}/translations/{locale}` (02 §6.R)
- DELETE `/api/v1/catalog/products/{product}/rates/{ref}` → `/api/v1/catalog/products/{id}/rates/{rateId}` (02 §6.R)
- GET `/api/v1/catalog/products/{code}/editor` → `/api/v1/catalog/products/{id}/editor` (02 §6.R)
- GET `/api/v1/catalog/products/{code}/overview` → `/api/v1/catalog/products/{id}/overview` (02 §6.R)
- GET `/api/v1/catalog/products/{code}/route-stops` → `/api/v1/catalog/products/{id}/route-stops` (02 §6.R)
- GET `/api/v1/catalog/products/{code}/translations` → `/api/v1/catalog/products/{id}/translations` (02 §6.R)
- GET `/api/v1/catalog/products/{id}/media/{key}/file` → `/api/v1/catalog/products/{id}/media/{mediaId}/file` (02 §6.R)
- PATCH `/api/v1/catalog/categories/{ref}/subcategories/{subId}` → `/api/v1/catalog/categories/{id}/subcategories/{subId}` (02 §6.R)
- PATCH `/api/v1/catalog/categories/{ref}` → `/api/v1/catalog/categories/{id}` (02 §6.R)
- PATCH `/api/v1/catalog/products/{code}/minimum-passengers` → `/api/v1/catalog/products/{id}/minimum-passengers` (02 §6.R)
- PATCH `/api/v1/catalog/products/{code}/promotions/{ref}` → `/api/v1/catalog/products/{id}/promotions/{promoId}` (02 §6.R)
- POST `/api/v1/catalog/products/{code}/route-stops/reorder` → `/api/v1/catalog/products/{id}/route-stops/reorder` (02 §6.R)
- POST `/api/v1/catalog/seasons/{ref}/activate` → `/api/v1/catalog/seasons/{id}/activate` (02 §6.R)
- POST `/api/v1/catalog/seasons/{ref}/deactivate` → `/api/v1/catalog/seasons/{id}/deactivate` (02 §6.R)
- PUT `/api/v1/catalog/products/{code}/channels` → `/api/v1/catalog/products/{id}/channels` (02 §6.R)
- PUT `/api/v1/catalog/products/{code}/components` → `/api/v1/catalog/products/{id}/components` (02 §6.R)
- PUT `/api/v1/catalog/products/{code}/itinerary` → `/api/v1/catalog/products/{id}/itinerary` (02 §6.R)
- PUT `/api/v1/catalog/products/{code}/seasons` → `/api/v1/catalog/products/{id}/seasons` (02 §6.R)
- POST `/api/v1/quotes/{code}/schedule/ack` → `/api/v1/quotes/{id}/schedule/ack` (03 §6.9)
- DELETE `/api/v1/quotes/{code}` → `/api/v1/quotes/{id}` (03 §6.R)
- GET `/api/v1/quotes/{code}/follow-up` → `/api/v1/quotes/{id}/follow-up` (03 §6.R)
- GET `/api/v1/quotes/{code}/versions/{version}/pdf` → `/api/v1/quotes/{id}/versions/{v}/pdf` (03 §6.R)
- POST `/api/v1/quotes/{code}/follow-up/pause` → `/api/v1/quotes/{id}/follow-up/pause` (03 §6.R)
- POST `/api/v1/quotes/{code}/follow-up/resume` → `/api/v1/quotes/{id}/follow-up/resume` (03 §6.R)
- POST `/api/v1/quotes/{code}/follow-up/stop` → `/api/v1/quotes/{id}/follow-up/stop` (03 §6.R)
- GET `/api/v1/reservations/{code}/web-snapshot` → `/api/v1/reservations/{id}/web-snapshot` (04 §6)
- PATCH `/api/v1/reservations/{code}/passengers/{id}` → `/api/v1/reservations/{id}/passengers/{pid}` (04 §6)
- GET `/api/v1/reservations/{code}/pax-feedback` → `/api/v1/reservations/{id}/pax-feedback` (04 §6)
- GET `/api/v1/reservations/{code}/pax-messages` → `/api/v1/reservations/{id}/pax-messages` (04 §6)
- GET `/api/v1/reservations/{code}/schedule` → `/api/v1/reservations/{id}/schedule` (04 §6)
- PUT `/api/v1/reservations/{code}/flight-times` → `/api/v1/reservations/{id}/flight-times` (04 §6)
- POST `/api/v1/reservations/{code}/schedule/ack` → `/api/v1/reservations/{id}/schedule/ack` (04 §6)
- GET `/api/v1/reservations/{code}/changes/options` → `/api/v1/reservations/{id}/changes/options` (04 §6.R)
- GET `/api/v1/reservations/{code}/confirm-preview` → `/api/v1/reservations/{id}/confirm-preview` (04 §6.R)
- GET `/api/v1/reservations/{code}/operation-order/preview` → `/api/v1/reservations/{id}/operation-order/preview` (04 §6.R)
- GET `/api/v1/reservations/{code}/web-recreation` → `/api/v1/reservations/{id}/web-recreation` (04 §6.R)
- PATCH `/api/v1/reservations/{code}` → `/api/v1/reservations/{id}` (04 §6.R)
- POST `/api/v1/reservations/{code}/services/cancel/preview` → `/api/v1/reservations/{id}/services/cancel/preview` (04 §6.R)
- POST `/api/v1/reservations/{code}/services/cancel` → `/api/v1/reservations/{id}/services/cancel` (04 §6.R)
- POST `/api/v1/ops/assignments/{id}/validate` → `/api/v1/ops/assignments/{assignment}/validate` (05 §6.3)
- PUT `/api/v1/ops/assignments/{id}/resources` → `/api/v1/ops/assignments/{assignment}/resources` (05 §6.3)
- POST `/api/v1/ops/assignments/{id}/confirm` → `/api/v1/ops/assignments/{assignment}/confirm` (05 §6.3)
- POST `/api/v1/ops/assignments/{id}/release` → `/api/v1/ops/assignments/{assignment}/release` (05 §6.3)
- DELETE `/api/v1/ops/evidences/{id}` → `/api/v1/ops/evidences/{evidence}` (05 §6.6)
- GET `/api/v1/ops/orders/{code}` → `/api/v1/ops/orders/{id}` (05 §6.9)
- DELETE `/api/v1/ops/rooming-lists/{list}/rooms/{room}` → `/api/v1/ops/rooming-lists/{id}/rooms/{room}` (05 §6.R)
- DELETE `/api/v1/ops/rooming-lists/{list}` → `/api/v1/ops/rooming-lists/{id}` (05 §6.R)
- GET `/api/v1/ops/orders/{code}/evidences` → `/api/v1/ops/orders/{id}/evidences` (05 §6.R)
- GET `/api/v1/ops/reservation-services/{service}/no-shows` → `/api/v1/ops/reservation-services/{id}/no-shows` (05 §6.R)
- PATCH `/api/v1/ops/incidents/{code}` → `/api/v1/ops/incidents/{id}` (05 §6.R)
- POST `/api/v1/ops/incidents/{code}/evidences/upload` → `/api/v1/ops/incidents/{id}/evidences/upload` (05 §6.R)
- POST `/api/v1/ops/orders/{code}/evidences/upload` → `/api/v1/ops/orders/{id}/evidences/upload` (05 §6.R)
- POST `/api/v1/supplier/rate-requests/{id}/withdraw` → `/api/v1/supplier/rate-requests/{code}/withdraw` (06 §6)
- GET `/api/v1/b2b/catalog/{productId}/departures` → `/api/v1/b2b/catalog/{code}/departures` (08 §6.2)
- POST `/api/v1/webhooks/payments/{provider}` → `/api/v1/webhooks/payments/{gateway}` (08 §6.3)
- POST `/api/v1/portal/client/receivables/{id}/payments` → `/api/v1/portal/client/receivables/{code}/payments` (08 §6.5)
- DELETE `/api/v1/channels/b2b/agencies/{code}` → `/api/v1/channels/b2b/agencies/{id}` (08 §6.R)
- DELETE `/api/v1/cms/contents/{code}/translations/{locale}` → `/api/v1/cms/contents/{id}/translations/{locale}` (08 §6.R)
- DELETE `/api/v1/cms/contents/{code}` → `/api/v1/cms/contents/{id}` (08 §6.R)
- GET `/api/v1/cms/contents/{code}/translations` → `/api/v1/cms/contents/{id}/translations` (08 §6.R)
- POST `/api/v1/channels/b2b/agencies/{code}/users` → `/api/v1/channels/b2b/agencies/{id}/users` (08 §6.R)
- GET `/api/v1/iam/roles/{code}` → `/api/v1/iam/roles/{id}` (09 §6.R)
- DELETE `/api/v1/catalog/allotments/{code}` → `/api/v1/catalog/allotments/{id}` (11 §6.R)
- GET `/api/v1/reservations/{code}/travel-docs/{passenger}/{type}/file` → `/api/v1/reservations/{id}/travel-docs/{passengerId}/{type}/file` (11 §6.R)
- POST `/api/v1/treasury/movements/{id}/void` → `/api/v1/treasury/movements/{code}/void` (12 §6)
- GET `/api/v1/crm/claim-book/{code}/audit` → `/api/v1/crm/claim-book/{id}/audit` (12 §6.R)
- GET `/api/v1/treasury/counts/{code}/pdf` → `/api/v1/treasury/counts/{id}/pdf` (12 §6.R)
- PATCH `/api/v1/crm/claim-book/{code}` → `/api/v1/crm/claim-book/{id}` (12 §6.R)
- POST `/api/v1/crm/claim-book/{code}/notes` → `/api/v1/crm/claim-book/{id}/notes` (12 §6.R)
- DELETE `/api/v1/integrations/api-keys/{id}` → `/api/v1/integrations/api-keys/{code}` (13 §6)
- POST `/api/v1/integrations/webhook-deliveries/{id}/redeliver` → `/api/v1/integrations/webhook-deliveries/{code}/redeliver` (13 §6)
- GET `/api/v1/public/chat/sessions/{session}` → `/api/v1/public/chat/sessions/{id}` (15 §6.R)
- GET `/api/v1/public/products/{id}/availability` → `/api/v1/public/products/{slug}/availability` (16 §6.1)
- PUT `/api/v1/catalog/products/{id}/rule-overrides/{ruleKey}` → `/api/v1/catalog/products/{id}/rule-overrides/{code}` (16 §6.2)
- PATCH `/api/v1/admin/booking-rules/{ruleKey}` → `/api/v1/admin/booking-rules/{code}` (16 §6.2)
- DELETE `/api/v1/catalog/products/{product}/pax-rules` → `/api/v1/catalog/products/{id}/pax-rules` (16 §6.R)
- DELETE `/api/v1/catalog/products/{product}/payment-policy` → `/api/v1/catalog/products/{id}/payment-policy` (16 §6.R)
- GET `/api/v1/public/products/{code}` → `/api/v1/public/products/{slug}` (17 §6)
- GET `/api/v1/public/products/{code}/availability` → `/api/v1/public/products/{slug}/availability` (17 §6)
- POST `/api/v1/notifications/pax-templates/{code}/duplicate` → `/api/v1/notifications/pax-templates/{id}/duplicate` (17 §6.R)
- POST `/api/v1/inbox/conversations/{id}/send-template` → `/api/v1/inbox/conversations/{code}/send-template` (19 §6)
- GET `/api/v1/reservations/{code}/cost-allocations` → `/api/v1/reservations/{id}/cost-allocations` (20 §6)
- POST `/api/v1/quotes/{code}/corporate-approval` → `/api/v1/quotes/{id}/corporate-approval` (20 §6)
- GET `/api/v1/catalog/products/{code}/trip` → `/api/v1/catalog/products/{id}/trip` (21 §6)
- PUT `/api/v1/catalog/products/{code}/trip/legs/{legId}/nights` → `/api/v1/catalog/products/{id}/trip/legs/{legId}/nights` (21 §6)
- POST `/api/v1/catalog/products/{code}/trip/tours` → `/api/v1/catalog/products/{id}/trip/tours` (21 §6)
- PATCH `/api/v1/catalog/products/{code}/trip/tours/{tourId}` → `/api/v1/catalog/products/{id}/trip/tours/{tourId}` (21 §6)
- POST `/api/v1/catalog/products/{code}/trip/transport` → `/api/v1/catalog/products/{id}/trip/transport` (21 §6)
- PATCH `/api/v1/catalog/products/{code}/trip/transport/{optionId}` → `/api/v1/catalog/products/{id}/trip/transport/{optionId}` (21 §6)
- GET `/api/v1/reservations/{code}/trip` → `/api/v1/reservations/{id}/trip` (21 §6)
- GET `/api/v1/reservations/{code}/in-trip-offers` → `/api/v1/reservations/{id}/in-trip-offers` (21 §6)
- POST `/api/v1/reservations/{code}/in-trip-offers/{offerCode}/cancel` → `/api/v1/reservations/{id}/in-trip-offers/{offerCode}/cancel` (21 §6)

### Expansiones de celdas abreviadas (supuestos)

- 08 §6.5 — `/api/v1/channels/portal-preview/clients/{clientId}/…`: La spec usa `…` (mismos GET del portal del cliente en solo lectura). Se modela como `{portalPath}` (supuesto).
- 08 §6.7 — `/api/v1/portal/passenger/messages/{id}/read · /read-all`: `/read-all` se interpreta a nivel de colección (`/messages/read-all`), igual que `/me/notifications/read-all`.
- 10 §6 — `/api/v1/integrations/whatsapp/webhook · /email/inbound · /public/contact`: Expansión explícita (CELL_OVERRIDES).
- 11 §6 — `…/{type}/validate`: `…` resuelto contra la fila anterior → `/api/v1/reservations/{id}/travel-docs/{passengerId}/{type}/validate`
- 11 §6 — `…/{type}/observe`: `…` resuelto contra la fila anterior → `/api/v1/reservations/{id}/travel-docs/{passengerId}/{type}/observe`
- 11 §6 — `…/{passengerId}/special-attention`: `…` resuelto contra la fila anterior → `/api/v1/reservations/{id}/travel-docs/{passengerId}/special-attention`
- 12 §6 — `/api/v1/crm/claim-book/reports?group=type|sede|month · POST /exports`: «POST `/exports`» se interpreta como `/crm/claim-book/exports` (hermano de `reports`).
- 13 §6 — `/api/v1/integrations/oauth-apps (+ /{id}/secret)`: «Registro, rotación y revocación»: rotación = POST `/{id}/secret`, revocación = DELETE `/{id}` (supuesto).
- 14 §6 — `/api/v1/integrations/email/webhooks · /whatsapp/webhooks/messages`: Expansión explícita (CELL_OVERRIDES).

### Rutas ambiguas (resolver con restricciones de ruta en Laravel)

Pares cruzados: una misma URL podría satisfacer ambas y ninguna es más específica. Resolver con restricciones (`->whereUuid('id')`, `->where('tenant', …)`) o renombrando en la spec. Los casos literal-vs-parámetro simples (`/quotes/kpis` vs `/quotes/{id}`) no se listan: basta registrar la ruta literal antes que la parametrizada.

- `/api/v1/approvals/cancel-preview/{reservation}` ↔ `/api/v1/approvals/{code}/approve`
- `/api/v1/approvals/cancel-preview/{reservation}` ↔ `/api/v1/approvals/{code}/delegate`
- `/api/v1/approvals/cancel-preview/{reservation}` ↔ `/api/v1/approvals/{code}/info-requests`
- `/api/v1/approvals/cancel-preview/{reservation}` ↔ `/api/v1/approvals/{code}/reject`
- `/api/v1/approvals/cancel-preview/{reservation}` ↔ `/api/v1/approvals/{code}/resubmit`
- `/api/v1/approvals/cancel-preview/{reservation}` ↔ `/api/v1/approvals/{code}/withdraw`
- `/api/v1/integrations/api-keys/{code}` ↔ `/api/v1/integrations/{id}/config`
- `/api/v1/integrations/api-keys/{code}` ↔ `/api/v1/integrations/{id}/test`
- `/api/v1/integrations/hook-subscriptions/{code}` ↔ `/api/v1/integrations/{id}/config`
- `/api/v1/integrations/hook-subscriptions/{code}` ↔ `/api/v1/integrations/{id}/test`
- `/api/v1/integrations/oauth-apps/{id}` ↔ `/api/v1/integrations/{id}/config`
- `/api/v1/integrations/oauth-apps/{id}` ↔ `/api/v1/integrations/{id}/test`
- `/api/v1/integrations/review-sources/{provider}` ↔ `/api/v1/integrations/{id}/config`
- `/api/v1/integrations/review-sources/{provider}` ↔ `/api/v1/integrations/{id}/test`
- `/api/v1/integrations/webhook-deliveries/{code}` ↔ `/api/v1/integrations/{id}/config`
- `/api/v1/integrations/webhook-deliveries/{code}` ↔ `/api/v1/integrations/{id}/test`
- `/api/v1/integrations/webhooks/{id}` ↔ `/api/v1/integrations/{id}/config`
- `/api/v1/integrations/webhooks/{id}` ↔ `/api/v1/integrations/{id}/test`

### Otros supuestos del contrato

- Scopes de API key/OAuth: solo se declaran en las rutas de la tabla «Endpoints públicos del tenant» del prototipo y en las lecturas/escrituras equivalentes que describe cada scope; el resto de rutas acepta solo Sanctum.
- Webhooks entrantes: no exigen `Idempotency-Key` (el proveedor no la envía); la deduplicación es por id de evento del proveedor (`x-idempotency.mode = webhook`).
- `requestBody` de alta/edición usa `<Recurso>Input` (columnas escribibles de §3, sin `required`); la obligatoriedad real la definen los FormRequest. Acciones usan el cuerpo que describe la spec (`{…}`) o `ActionBody`.
- Respuestas envueltas en `data` (JsonResource). Tipos PostgreSQL → JSON Schema: uuid→string/uuid, numeric→string decimal, timestamptz→date-time, date→date, jsonb→object, CHECK IN (…)→enum.
- Cabeceras `X-Order-Token` y `X-Signature` y el dominio de staging son nombres propuestos (la spec no los fija).

### Avisos del parser de §3

- 15 §3: tabla sin nombre reconocible antes de «Desde v2.1 **cada línea del carrito genera una reserva** (un» (omitida)

## Canales en tiempo real (Reverb)

- `private-tenant.{tenantId}.user.{userId} (Reverb)` — autenticado — Notificaciones, cambios de permisos (refresca menú) (00)
- `private-webchat.{session}` — token de sesión de chat — Chat web (SIT-BR-24) vía Reverb (15)
