#!/bin/bash
set -euo pipefail
. "$(dirname "$(readlink -f "$0")")/comun.sh"

FORZAR=false
[ "${1:-}" = "--forzar" ] && FORZAR=true

exigir_root
cargar_secretos
cd "$APP_DIR"

if [ -z "${KIPU_DESDE:-}" ]; then
  FOTO="$(mktemp)"
  trap 'rm -f "$FOTO"' EXIT
  foto_otros_sitios >"$FOTO"

  paso "Lo nuevo en GitHub"
  ANTES="$(como_app git -C "$APP_DIR" rev-parse HEAD)"
  como_app git -C "$APP_DIR" fetch --quiet origin main
  DESPUES="$(como_app git -C "$APP_DIR" rev-parse origin/main)"
  if [ "$ANTES" = "$DESPUES" ] && [ "$FORZAR" = false ]; then
    listo "El servidor ya tiene lo último de GitHub ($(como_app git -C "$APP_DIR" log -1 --format='%h %s'))."
    echo "   Si igual quieres recompilar y reiniciar: bash $APP_DIR/deploy/actualizar.sh --forzar"
    exit 0
  fi
  como_app git -C "$APP_DIR" log --format='   %h  %ad  %s' --date=format:'%d/%m %H:%M' "$ANTES..$DESPUES" || true

  paso "Copia de seguridad de la base"
  PLATAFORMA="${RESPALDOS_PLATAFORMA:-$RESPALDOS/plataforma}"
  PREVIAS="$PLATAFORMA/previas"
  mkdir -p "$PREVIAS"
  chown "$APP_UID:$APP_GID" "$PLATAFORMA" "$PREVIAS"
  chmod 750 "$PLATAFORMA" "$PREVIAS"
  COPIA="$PREVIAS/kipucontrol-previa-$(date +%Y%m%d-%H%M).dump"
  dc exec -T postgres pg_dump -U kipucontrol_owner -d kipucontrol -Fc --no-owner </dev/null >"$COPIA"
  [ -s "$COPIA" ] || falla "La copia de seguridad salió vacía. No actualicé nada."
  chown "$APP_UID:$APP_GID" "$COPIA"
  chmod 640 "$COPIA"
  ls -1t "$PREVIAS"/kipucontrol-previa-*.dump | tail -n +11 | xargs -r rm -f
  listo "$COPIA ($(du -h "$COPIA" | cut -f1)); se guardan las 10 últimas."

  paso "Descarga del código"
  como_app git -C "$APP_DIR" merge --ff-only --quiet origin/main || falla "El servidor tiene cambios propios que no están en GitHub. No los toqué; revisa con: sudo -u $APP_USER git -C $APP_DIR status"
  listo "Ahora en $(como_app git -C "$APP_DIR" log -1 --format='%h %s')"

  if ! como_app git -C "$APP_DIR" diff --quiet "$ANTES" HEAD -- deploy/; then
    listo "Cambiaron los scripts de despliegue; sigo con la versión nueva."
    trap - EXIT
    exec env KIPU_DESDE="$ANTES" KIPU_COPIA="$COPIA" KIPU_FOTO="$FOTO" bash "$APP_DIR/deploy/actualizar.sh" "$@"
  fi
else
  ANTES="$KIPU_DESDE"
  COPIA="$KIPU_COPIA"
  FOTO="$KIPU_FOTO"
  trap 'rm -f "$FOTO"' EXIT
  paso "Versión nueva de los scripts de despliegue"
  listo "Sigo desde $(como_app git -C "$APP_DIR" log -1 --format='%h' "$ANTES"); la copia previa ya está en $COPIA."
fi

CAMBIADOS="$(como_app git -C "$APP_DIR" diff --name-only "$ANTES" HEAD)"
cambio() { [ "$FORZAR" = true ] || grep -qE "$1" <<<"$CAMBIADOS"; }

if cambio '^docker/php/'; then
  paso "Imagen de PHP"
  dc build api
fi

if cambio '^docker/(postgres|pgbackrest)/'; then
  paso "Imágenes de PostgreSQL y pgBackRest"
  dc build postgres pgbackrest
fi

paso "API"
if cambio '^backend/composer\.(json|lock)$'; then
  dc run --rm --no-deps --user "$APP_UID:$APP_GID" -e COMPOSER_HOME=/tmp/composer api composer install --no-dev --optimize-autoloader --no-interaction </dev/null
fi
dc up -d --wait api
artisan migrate --database=pgsql_owner --force
artisan db:seed --class=HelpArticleSeeder --database=pgsql_owner --force
artisan tenant:sequences
artisan tenant:jobs
artisan optimize:clear
artisan backups:register-file "/var/backups/plataforma/previas/$(basename "$COPIA")" --kind=previa_actualizacion "--reason=Antes de actualizar a $(como_app git -C "$APP_DIR" log -1 --format='%h')" || aviso "No pude registrar la copia previa en la consola; el archivo está en $COPIA."
dc up -d nginx
dc restart api
artisan horizon:terminate || true
dc up -d queue scheduler reverb
dc restart queue scheduler reverb
listo "API, cola, procesos programados y tiempo real al día"

if cambio '^web/'; then
  paso "Web"
  INSTALAR="true"
  cambio '^web/package(-lock)?\.json$' && INSTALAR="npm ci --include=dev --no-audit --no-fund"
  rm -rf "$APP_DIR/web/.next-nueva" "$APP_DIR/web/.next-tipos-anteriores"
  [ -d "$APP_DIR/web/.next/types" ] && mv "$APP_DIR/web/.next/types" "$APP_DIR/web/.next-tipos-anteriores"
  dc stop clamav queue </dev/null
  if ! dc run --rm --no-deps -e NODE_ENV=development -e HOME=/tmp -e NEXT_DIST_DIR=.next-nueva -e NODE_OPTIONS=--max-old-space-size=3072 web sh -c "$INSTALAR && NODE_ENV=production npm run build" </dev/null; then
    [ -d "$APP_DIR/web/.next-tipos-anteriores" ] && mv "$APP_DIR/web/.next-tipos-anteriores" "$APP_DIR/web/.next/types"
    dc up -d clamav queue </dev/null
    falla "La web no compiló. La versión anterior sigue funcionando; la base ya está migrada (copia en $COPIA)."
  fi
  dc up -d clamav queue </dev/null
  rm -rf "$APP_DIR/web/.next-tipos-anteriores" "$APP_DIR/web/.next-anterior"
  [ -d "$APP_DIR/web/.next" ] && mv "$APP_DIR/web/.next" "$APP_DIR/web/.next-anterior"
  mv "$APP_DIR/web/.next-nueva" "$APP_DIR/web/.next"
  dc up -d web
  dc restart web
  listo "Web recompilada"
fi

if cambio '^(docker-compose\.prod\.yml|docker/)'; then
  paso "Contenedores con la configuración nueva"
  dc up -d --remove-orphans
fi

paso "Copia continua"
mkdir -p "${RESPALDOS_PLATAFORMA:-$RESPALDOS/plataforma}"
chown "$APP_UID:$APP_GID" "${RESPALDOS_PLATAFORMA:-$RESPALDOS/plataforma}"
chmod 750 "${RESPALDOS_PLATAFORMA:-$RESPALDOS/plataforma}"
dc up -d pgbackrest </dev/null
sleep 5
artisan backups:sync-config || aviso "No pude escribir la configuración de pgBackRest. Revisa: docker compose logs pgbackrest"
listo "pgBackRest configurado; la primera copia completa sale sola en unos minutos (míralo en la consola, Respaldos)"

paso "Buckets de archivos con versionado"
dc --profile init run --rm storage-init </dev/null >/dev/null || falla "No pude activar el versionado de los buckets. La aplicación ya está actualizada; revisa: docker compose logs storage"
listo "Versiones anteriores de fotos y PDF guardadas 30 días"

paso "KipuControl responde"
for intento in $(seq 1 20); do
  codigo="$(codigo_http "$DOMINIO")"
  [[ "$codigo" =~ ^(2|3) ]] && break
  sleep 3
done
[[ "$codigo" =~ ^(2|3) ]] && listo "https://$DOMINIO responde ($codigo)" || aviso "https://$DOMINIO responde $codigo. Mira: bash $APP_DIR/deploy/estado.sh"

revisar_otros_sitios "$FOTO"
paso "Listo"
