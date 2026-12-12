# KipuControl

SaaS multi-tenant de gestión para agencias de viajes y tour operadores del Perú. Se sirve desde `kipucontrol.com`.

Monorepo: `backend/` (Laravel 12, PHP 8.4, PostgreSQL 17, Redis 8) · `web/` (Next.js 16, React 19, TypeScript) · `mobile/` (React Native con Expo) · `vitrina-cms/` · `docs/`.

La interfaz, los mensajes de error, los nombres de rama y los mensajes de commit van en español.

## Dos marcas, no una

El repositorio sirve **dos productos** y los dos nombres son correctos:

- **KipuControl** (`kipucontrol.com`) es el SaaS que se le vende a la agencia de viajes.
- **Rutas Libres** (`rutaslibres.pe`) es la vitrina gratuita donde varias agencias publican free tours, con su propio blog en Payload CMS y su propia base de datos. Está definida en las especificaciones 22 y 24.

`rutaslibres` en el código **no es un error ni un nombre viejo**: aparece en 93 archivos, en la columna `site` de `platform_blog_posts`, en `ShowcaseRules`, en el CMS y en los respaldos. No lo renombre ni lo quite por su cuenta. El nombre figura como provisional en la especificación 22; si alguna vez cambia, es una decisión de negocio, no una limpieza.


## Comandos

```bash
make up              # levanta el stack
make setup           # primera vez: dependencias, clave, migraciones y datos demo
make ci              # todo lo que corre el CI: lint test openapi-check web-lint web-test
make test-f FILTER=Quote   # Pest filtrado
make fix             # Pint con corrección
```

`make ci` es la verificación que importa antes de dar algo por terminado. El CI además corre `composer audit`, `npm audit`, la validación de los `.sql` del kit y las pruebas con roles de PostgreSQL **sin** `BYPASSRLS`.

## Reglas que no se rompen

**Aislamiento entre agencias.** Cada tabla con `tenant_id` tiene RLS en PostgreSQL. `docs/kit/database/90_rls.sql` termina con una verificación que lanza una excepción si alguna queda sin política: si agrega una tabla con `tenant_id`, agregue su política. Nunca desactive RLS ni use un rol con `BYPASSRLS` para que pase una prueba.

**El dinero se calcula con `BigDecimal`.** Cobros, pagos, comisiones, liquidaciones, penalidades y tipo de cambio. La API devuelve los montos como texto, no como número de punto flotante. Nunca use `float` para dinero.

**Las rutas de escritura exigen `If-Match`.** Son 112 hoy. Si agrega una, respete el patrón de `lock_version`.

**Toda ruta nueva va al contrato OpenAPI.** Si por alguna razón no puede, regístrela en `docs/RUTAS-PROPIAS.md` con su justificación. `make openapi-check` compara el código contra el contrato.

**Datos de pasajeros.** La regla `DOC-BR-009` prohíbe guardar diagnósticos o términos clínicos: la atención especial registra solo la indicación operativa. Respétela, es una decisión de protección de datos, no un descuido.

## Dónde vive qué

| Qué busca | Dónde está |
| --- | --- |
| Lógica de negocio | `backend/app/Domain/<Modulo>/Actions/` |
| Consultas de lectura | `backend/app/Domain/<Modulo>/Support/` |
| Validación de entrada | `backend/app/Domain/<Modulo>/Http/Requests/` |
| Tareas en cola | `backend/app/Jobs/` |
| Esquema de base de datos | `docs/kit/database/*.sql` (no en migraciones) |
| Especificación de un módulo | `docs/especificaciones/NN-*.md` |
| Contrato de la API | `docs/kit/api/openapi.yaml` |
| Pantallas | `web/src/app/(backoffice)/` |
| Componentes de pantalla | `web/src/features/<modulo>/` |

El esquema vive en los `.sql` del kit, no en migraciones de Laravel. Un cambio de esquema se escribe ahí y se valida con `make db-validate`.

## Cómo está escrito el backend

La capa de dominio usa en su mayoría el constructor de consultas (`DB::table()`), no Eloquent. Hay 12 modelos, para las entidades centrales. Esto es deliberado y está documentado en `docs/04-HALLAZGOS-Y-DECISIONES.md`.

Consecuencia práctica: **los casts de Laravel no se aplican.** Si necesita cifrar una columna o convertir un tipo, hágalo explícitamente; declarar un cast en un modelo que nadie usa no hace nada.

## Antes de dar algo por terminado

1. `make ci` en verde.
2. Si tocó el esquema, `make db-validate`.
3. Si agregó una ruta, que `make openapi-check` pase.
4. Si tocó una regla de negocio, que su caso de prueba esté en `docs/especificaciones/` con su identificador.

## Trabajo pendiente

`docs/ENTREGA-DESARROLLO.md` tiene el mapa de lo que falta, con el orden sugerido y las decisiones de negocio que hay que tomar antes de programar.

El detalle de cada punto —evidencia con archivo y línea, propuesta de diseño y criterio de aceptación— está en `docs/incidencias/`, una por archivo, con su índice. Para trabajar la incidencia 33, lea `docs/incidencias/33-*.md`.

Esa carpeta es una copia: **GitHub es la fuente de verdad**. Si una incidencia se cerró o cambió allá, la copia queda vieja hasta que alguien ejecute `python3 docs/incidencias/exportar.py`, que necesita `gh` autenticado.
