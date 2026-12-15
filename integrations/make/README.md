# App de Make

Bloques de la app personalizada de Make: base, conexión, webhooks dedicados, módulos y RPC. Cada archivo `*.iml.json` corresponde a una pestaña del editor de apps de Make; `app.json` resume cómo se enlazan.

## Qué trae

| Tipo | Módulo | Ruta de la API |
| --- | --- | --- |
| Disparador instantáneo | Lead nuevo, lead convertido, oportunidad ganada, oportunidad perdida, reserva confirmada, pago aplicado | `attach`: `POST /integrations/hook-subscriptions` · `detach`: `DELETE /integrations/hook-subscriptions/{id}` |
| Acción | Crear lead (duplicado detectado o sumado al lead abierto) | `POST /crm/leads` |
| Acción | Registrar actividad | `POST /crm/activities` |
| Búsqueda | Buscar cliente | `GET /crm/client-lookup` |
| RPC | Canales, fuentes e intereses | `GET /crm/catalogs` |
| Conexión | Llave de API y dirección de la API | `GET /integrations/connection` |

## Probar

```bash
docker run --rm -v "$PWD":/w -w /w node:22 npm test
```

## Publicar

1. Crear la cuenta de desarrollador del equipo en Make y una app nueva en el editor de apps (o con la extensión de Make para VS Code).
2. Copiar cada bloque en su pestaña: `base.iml.json`, la conexión `kipucontrol`, los seis webhooks dedicados, los nueve módulos y los tres RPC. Enlazar cada disparador con el webhook que indica su `metadata.json`.
3. Probar con «Run once» contra una agencia de prueba; revisar que la salida del disparador muestre el evento completo.
4. Para hacerla pública: logo, textos, escenario de ejemplo y la revisión de Make.
