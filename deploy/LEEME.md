# Publicar KipuControl en kipucontrol.intelectalab.com

Cada paso dice **dónde** se hace. Hay tres lugares:

| Lugar | Cómo llegas | Cómo sabes que estás ahí |
|---|---|---|
| **Tu PC** | GitHub Desktop, o PowerShell (la terminal de Windows) | La línea empieza con `PS C:\Users\ADMIN>` |
| **El servidor** | En PowerShell de tu PC escribe `ssh licoria` y pulsa Enter | La línea cambia a `root@vmi3223152:~#` |
| **GitHub** | El navegador, en github.com | — |

Para salir del servidor y volver a tu PC, escribe `exit`.

El servidor es compartido. Estos scripts solo crean cosas nuevas de KipuControl:

- el usuario `kipucontrol`;
- la carpeta `/var/www/kipucontrol`;
- sus contenedores;
- el sitio de Nginx `kipucontrol.conf`;
- su certificado;
- las copias en `/var/backups/kipucontrol`;
- su servicio de copia continua `pgbackrest`.

No tocan los demás proyectos.

## Cada vez que quieras publicar lo nuevo

**1. En tu PC (GitHub Desktop):** haz commit y push de tus cambios.

**2. En tu PC (PowerShell):** entra al servidor.

```bash
ssh licoria
```

**3. En el servidor:** corre la actualización.

```bash
bash /var/www/kipucontrol/deploy/actualizar.sh
```

El script hace esto, en orden:

1. **Mira si hay algo nuevo.** Trae solo lo que ya está en GitHub, en la rama `main`. Si no hay nada nuevo, lo dice y termina sin tocar nada.
2. **Saca una copia de la base** en `/var/backups/kipucontrol/plataforma/previas`, guarda las 10 últimas y la registra en la consola (Respaldos › Copias).
3. **Se vuelve a ejecutar si cambió `deploy/`.** Después de bajar el código, si cambiaron los scripts de despliegue, sigue con su versión nueva sin repetir la copia.
4. **Actualiza la API:** aplica las migraciones y reinicia.
5. **Recompila la web**, solo si cambió algo en `web/`. Si la compilación falla, la versión anterior sigue funcionando.
6. **Activa el versionado de los buckets** de fotos y PDF (las versiones anteriores se guardan 30 días).
7. **Revisa los sitios.** Comprueba que KipuControl y los demás sitios respondan igual que antes.

Otros comandos útiles, también **en el servidor**:

- `bash /var/www/kipucontrol/deploy/actualizar.sh --forzar` recompila y reinicia aunque no haya cambios.
- `bash /var/www/kipucontrol/deploy/estado.sh` muestra cómo está todo: los contenedores, los últimos errores y la memoria.

## La primera vez (una sola vez)

### Paso 1 · En tu PC (PowerShell): entra al servidor

```bash
ssh licoria
```

Todo lo que sigue hasta el paso 3 se escribe **en el servidor**, en esa misma ventana.

### Paso 2 · En el servidor: crea el usuario y la llave de solo lectura

```bash
useradd --create-home --shell /bin/bash kipucontrol
```

```bash
sudo -u kipucontrol -H bash -c 'mkdir -p ~/.ssh && ssh-keygen -t ed25519 -N "" -C kipucontrol-deploy -f ~/.ssh/kipucontrol_deploy && printf "Host github.com\n  IdentityFile ~/.ssh/kipucontrol_deploy\n  IdentitiesOnly yes\n" > ~/.ssh/config && ssh-keyscan github.com >> ~/.ssh/known_hosts && cat ~/.ssh/kipucontrol_deploy.pub'
```

Al final aparece una línea que empieza con `ssh-ed25519`. Cópiala: la necesitas en el paso 3. El usuario no tiene contraseña ni permisos de administrador.

### Paso 3 · En GitHub (navegador): registra la llave

1. Abre el repositorio `intelectalab/QhapaqtravelSuite.intelectalab`.
2. Ve a Settings → Deploy keys → Add deploy key.
3. En el título pon `kipucontrol servidor`. En la llave, pega la línea `ssh-ed25519…` que copiaste.
4. Deja **sin marcar** «Allow write access»: el servidor solo descarga, nunca sube.
5. Pulsa «Add key».

### Paso 4 · En el servidor: descarga el repositorio

Vuelve a la ventana de PowerShell donde estás dentro del servidor.

```bash
install -d -o kipucontrol -g kipucontrol /var/www/kipucontrol
```

```bash
sudo -u kipucontrol -H git clone git@github.com:intelectalab/QhapaqtravelSuite.intelectalab.git /var/www/kipucontrol
```

### Paso 5 · En el servidor: instala

```bash
bash /var/www/kipucontrol/deploy/instalar.sh
```

Tarda unos 10 minutos. El script hace esto, en orden:

1. **Comprueba los puertos.** Revisa que estén libres y anota cómo responden los demás sitios.
2. **Genera las contraseñas** del servidor. Solo las lee root y no van a GitHub.
3. **Levanta KipuControl:** la base, Redis, los archivos, el antivirus, la API, la cola y la web compilada.
4. **Carga los datos de ejemplo.**
5. **Publica el sitio:** crea el sitio de Nginx y saca el certificado.
6. **Revisa los sitios.** Comprueba que KipuControl responda y que los demás sitios sigan igual.

Si se corta a la mitad, se puede volver a correr: conserva lo que ya creó.

### Paso 6 · En el servidor: mira la contraseña de los usuarios de ejemplo

```bash
grep DEMO_ /var/www/kipucontrol/deploy/servidor.env
```

No son las de tu equipo: se generaron solo para el servidor. `DEMO_PASSWORD` es la contraseña y `DEMO_TOTP_SECRET`, la llave del segundo paso.

### Paso 7 · En el navegador: configura el correo

1. Entra a `https://kipucontrol.intelectalab.com/login` con el Super Admin.
2. Ve a Configuración → Correo de salida y escribe:
   - servidor `mail.intelectalab.com`;
   - cifrado SSL, puerto 465;
   - usuario y remitente `prueba@intelectalab.com`;
   - la contraseña del buzón.
3. Guarda y pulsa «Enviar prueba».

## Respaldos y restauración

KipuControl se respalda solo; no hace falta correr nada a diario.

| Copia | Cuándo | Dónde queda |
|---|---|---|
| Diaria (base completa + archivos) | 03:00 de Lima, o «Respaldar ahora» en la consola | `/var/backups/kipucontrol/plataforma/diarias` y el destino externo |
| Continua (cada cambio de la base) | Siempre, con menos de 5 minutos de atraso | volumen `pgbackrest_repo` y el destino externo si usa S3 o SFTP con clave SSH |
| Antes de actualizar | Cada `actualizar.sh` | `/var/backups/kipucontrol/plataforma/previas` |

El estado, el destino externo, las claves de cifrado y las pruebas de restauración se manejan en la consola, en **Operación › Respaldos**. Si algo falla, avisa en la campana y por correo a los Super Admin.

### Restaurar toda la plataforma

Solo cuando la base quedó dañada o se borró algo que no se recupera de otra forma. Para recuperar los datos de una sola agencia usa **Extraer agencia** en la consola: no detiene nada.

**1. En tu PC (PowerShell):** entra al servidor.

```bash
ssh licoria
```

**2. En el servidor:** elige una de las dos formas.

A una copia diaria (mira el nombre del archivo en la consola, Respaldos › Copias):

```bash
bash /var/www/kipucontrol/deploy/restaurar.sh diaria /var/backups/kipucontrol/plataforma/diarias/kipucontrol-diaria-AAAAMMDD-HHMMSS.tar.age
```

A un minuto exacto, con hora de Lima (la consola dice desde cuándo se puede volver):

```bash
bash /var/www/kipucontrol/deploy/restaurar.sh pitr "2026-12-08 10:30"
```

El script:

1. explica lo que va a pasar y pide escribir `RESTAURAR`;
2. si la copia está cifrada, pide la clave privada (no se guarda ni se ve al escribirla);
3. guarda una copia del estado actual en `plataforma/previas`;
4. detiene la API, la cola, los procesos programados, el tiempo real y la web;
5. restaura la base y deja los archivos de la copia en `plataforma/archivos-…` para recuperar a mano los que falten;
6. levanta todo y registra la copia del estado anterior en la consola.

Si te arrepientes, restaura la copia del estado anterior con el mismo script (`diaria` y la ruta de `previas`). Solo toca los contenedores de KipuControl; el PostgreSQL del sistema, que usan los demás proyectos, no se toca.

## Subdominios y dominios propios de las agencias

Cada agencia tiene su sitio en `agencia.DOMINIO` y puede sumar su propio dominio (por ejemplo `www.andesviajes.pe`) desde **Canales › Dominio y SEO**. Hace falta:

- un certificado comodín `*.DOMINIO`, que solo se emite validando por DNS;
- el sitio de Nginx `zz-kipucontrol-dominios.conf`, que atiende los subdominios con el comodín y los dominios propios con el certificado de cada uno (Nginx 1.15.9 o más nuevo);
- el emisor real en la API (`DOMAIN_PROVISIONER=acme`), que pide a Let's Encrypt el certificado de cada dominio propio por HTTP y lo deja en `/var/lib/kipucontrol/certificados`.

Los dominios propios no necesitan recargar Nginx: cada certificado se lee al conectarse. El sitio nuevo va al final (`zz-`) y solo atiende nombres que ningún otro proyecto del servidor tiene.

### Paso 1 · En el DNS del dominio de la plataforma

Crea dos registros apuntando a la IP del servidor:

| Tipo | Nombre | Valor |
|---|---|---|
| A | `*` | IP del servidor |
| A | `sites` | IP del servidor |

`sites.DOMINIO` es a donde las agencias apuntan su CNAME.

### Paso 2 · En el servidor: el certificado comodín y el sitio de Nginx

Elige uno de los dos modos.

**Manual guiado** (sin API del DNS; hay que repetirlo cada 90 días y la consola avisa antes):

```bash
bash /var/www/kipucontrol/deploy/certificado-comodin.sh manual
```

**Automático por la API del DNS** (por ejemplo Cloudflare). Primero guarda el token, solo legible por root:

```bash
mkdir -p /root/.secrets && nano /root/.secrets/kipucontrol-dns.ini
```

Escribe `dns_cloudflare_api_token = TU_TOKEN`, guarda y luego:

```bash
chmod 600 /root/.secrets/kipucontrol-dns.ini
```

```bash
apt install python3-certbot-dns-cloudflare
```

```bash
bash /var/www/kipucontrol/deploy/certificado-comodin.sh dns_api
```

Los dos modos corren `nginx -t` antes de recargar, devuelven Nginx a como estaba si algo falla y comparan los demás sitios antes y después.

### Paso 3 · En el servidor: activa el emisor real

Agrega estas líneas al final de `/var/www/kipucontrol/backend/.env` (con `nano`):

```
DOMAIN_PROVISIONER=acme
ACME_CHALLENGE_DIR=/var/acme
CERTIFICATES_DIR=/var/certificados
SITES_CNAME_TARGET=sites.DOMINIO
```

y luego publica de nuevo:

```bash
bash /var/www/kipucontrol/deploy/actualizar.sh
```

### Paso 4 · En el navegador: la consola

En **Integraciones › Certificados**, pulsa **Editar**: escribe el correo de la cuenta del emisor, elige el modo de renovación del comodín (y su responsable si es manual) y pulsa **Probar**. La tarea diaria de las 07:00 revisa el comodín y avisa en la campana antes de que venza.

## Blog de Rutas Libres en Payload (cuando lo actives)

El CMS viene apagado (perfil `cms`). Mientras esté apagado, la vitrina muestra los artículos nativos de KipuControl. Para encenderlo hacen falta:

| Dato | De dónde sale | Dónde va |
|---|---|---|
| Dominio del panel, por ejemplo `cms.rutaslibres.pe` | DNS apuntando al servidor | `CMS_PUBLIC_URL` y un bloque de nginx con SSL hacia 127.0.0.1:3240 |
| Dominio público de la vitrina | El mismo de `SHOWCASE_DOMAIN` | `SITE_PUBLIC_URL` (con `https://`) |
| Contraseña de la base del blog | Se genera en el servidor | `DB_PAYLOAD_PASSWORD` en `servidor.env` y en `DATABASE_URI` |
| `PAYLOAD_SECRET` | Se genera en el servidor (`openssl rand -hex 32`) | `vitrina-cms/.env` |
| Clave de firma del aviso | Consola › Integraciones › Blog de la vitrina › «Generar clave» | `KIPU_WEBHOOK_SECRET` en `vitrina-cms/.env` |
| Almacenamiento de imágenes | El S3 propio (bucket `rutaslibres-media`) u otro S3 con CDN | `S3_*` en `vitrina-cms/.env` |
| Clave de IndexNow (opcional) | Se genera; se publica como `/<clave>.txt` en la vitrina | `INDEXNOW_KEY` |

Pasos en el servidor (después de `ssh licoria`, en `/var/www/kipucontrol`):

1. Copia `deploy/plantillas/cms.env` a `vitrina-cms/.env` y completa los datos de la tabla.
2. Crea la base del blog una sola vez: `docker compose -f docker-compose.prod.yml exec -T -e PAYLOAD_DB_PASSWORD=<la contraseña> postgres bash /docker-entrypoint-initdb.d/02-payload.sh`.
3. Crea el bucket: `docker compose -f docker-compose.prod.yml --profile init run --rm storage-init`.
4. Compila y enciende: `docker compose -f docker-compose.prod.yml --profile cms run --rm --no-deps cms sh -c "npm ci && npm run build"` y luego `docker compose -f docker-compose.prod.yml --profile cms up -d cms`.
5. En `web/.env.production.local` pon `PAYLOAD_INTERNAL_URL=http://cms:3000` y reinicia `web`.
6. Abre el panel: la primera vez pide crear el usuario administrador. Después corre `docker compose -f docker-compose.prod.yml --profile cms exec cms npm run importar` para pasar los artículos actuales a Payload como borradores.

## Cómo queda armado

| Pieza | Dónde |
|---|---|
| Web | contenedor `web`, 127.0.0.1:3230 |
| API | contenedores `api` + `nginx`, 127.0.0.1:8230, publicada en `/api` |
| Tiempo real (Reverb) | 127.0.0.1:8231, publicado en `/app` |
| Archivos (S3) | 127.0.0.1:9230, publicado en `/almacen` para los enlaces de descarga firmados |
| Blog de Rutas Libres (Payload) | contenedor `cms`, 127.0.0.1:3240, apagado hasta configurarlo |
| Base de datos | PostgreSQL 17 propio, sin puerto hacia afuera |
| Redis, antivirus | propios, sin puerto hacia afuera |
| Contraseñas | `/var/www/kipucontrol/deploy/servidor.env` (solo root) |
| Copias de la base | `/var/backups/kipucontrol/plataforma` (diarias, previas, extracciones) y el volumen `pgbackrest_repo` |

El servidor corre con `APP_ENV=staging`: los cobros con tarjeta, la facturación electrónica y WhatsApp usan los simuladores hasta que haya un proveedor real. En modo `production` esos simuladores están prohibidos.
