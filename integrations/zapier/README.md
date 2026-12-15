# App de Zapier

Definición de la app con Zapier Platform CLI. Usa la API pública de la agencia con una llave de API.

## Qué trae

| Tipo | Nombre | Ruta de la API |
| --- | --- | --- |
| Disparador | Lead nuevo, lead convertido, oportunidad ganada, oportunidad perdida, reserva confirmada, pago aplicado | `POST` y `DELETE /integrations/hook-subscriptions` (REST hooks) |
| Acción | Crear lead (duplicado detectado o sumado al lead abierto) | `POST /crm/leads` |
| Acción | Registrar actividad | `POST /crm/activities` |
| Búsqueda | Buscar cliente por correo o documento | `GET /crm/client-lookup` |
| Prueba de la conexión | Agencia y llave | `GET /integrations/connection` |

## Probar

```bash
docker run --rm -v "$PWD":/w -w /w node:22 npm test
```

## Publicar

1. Crear la cuenta de desarrollador del equipo en Zapier e instalar `zapier-platform-cli`.
2. `npm install`, `zapier login` y `zapier register "KipuControl"`.
3. En la app de Zapier, definir la variable `API_BASE_URL` con el dominio de producción si no es el de `lib/http.js`.
4. `zapier push` y probar con una agencia de prueba y una llave con los alcances `webhooks:manage`, `crm:write` y `crm:read`.
5. Para hacerla pública: logo, textos de ayuda, cuenta de prueba para la revisión de Zapier y `zapier promote`.
