#!/bin/bash
set -euo pipefail
. "$(dirname "$(readlink -f "$0")")/comun.sh"

uso() {
  echo "Uso:"
  echo "  bash $APP_DIR/deploy/restaurar.sh diaria <archivo de la copia>"
  echo "  bash $APP_DIR/deploy/restaurar.sh pitr \"AAAA-MM-DD HH:MM\"   (hora de Lima)"
  exit 1
}

MODO="${1:-}"
PUNTO="${2:-}"
[ -n "$MODO" ] && [ -n "$PUNTO" ] || uso

exigir_root
cargar_secretos
cd "$APP_DIR"

COPIAS="${RESPALDOS_PLATAFORMA:-$RESPALDOS/plataforma}"
DENTRO="${KIPU_COPIAS_DENTRO:-/var/backups/plataforma}"
MARCA="$(date +%Y%m%d-%H%M%S)"
TRABAJO="$COPIAS/restaurar-$MARCA"
PREVIA="$COPIAS/previas/kipucontrol-antes-de-restaurar-$MARCA.dump"
SERVICIOS=(api queue scheduler reverb web)
OWNER_PASSWORD="${DB_OWNER_PASSWORD:?Falta DB_OWNER_PASSWORD en los secretos}"

adentro() { printf '%s' "${1/#$COPIAS/$DENTRO}"; }

limpiar() { rm -rf "$TRABAJO"; }
trap limpiar EXIT

con_php() {
  dc run --rm --no-deps -T --user "$APP_UID:$APP_GID" -e PGPASSWORD="$OWNER_PASSWORD" api "$@" </dev/null
}

psql_owner() {
  dc exec -T postgres psql -v ON_ERROR_STOP=1 -U kipucontrol_owner -d postgres -c "$1" </dev/null
}

case "$MODO" in
  diaria)
    ARCHIVO="$(readlink -f "$PUNTO" || true)"
    [ -n "$ARCHIVO" ] && [ -f "$ARCHIVO" ] || falla "No encuentro la copia $PUNTO."
    case "$ARCHIVO" in
      "$COPIAS"/*) ;;
      *) falla "La copia tiene que estar dentro de $COPIAS. Cópiala ahí (cp $PUNTO $COPIAS/) y vuelve a correr el script." ;;
    esac
    case "$ARCHIVO" in
      *.tar | *.tar.age | *.dump) ;;
      *) falla "Solo se restauran copias diarias (.tar o .tar.age) o volcados de PostgreSQL (.dump)." ;;
    esac
    DESCRIPCION="la copia $(basename "$ARCHIVO")"
    ;;
  pitr)
    [[ "$PUNTO" =~ ^[0-9]{4}-[0-9]{2}-[0-9]{2}\ [0-9]{2}:[0-9]{2}$ ]] || falla "Escribe la fecha y hora de Lima así: \"2026-12-08 10:30\"."
    OBJETIVO="$PUNTO:00-05"
    DESCRIPCION="el minuto $PUNTO (hora de Lima)"
    ;;
  *) uso ;;
esac

paso "Qué va a pasar"
echo "   1. Se guarda una copia del estado actual en $PREVIA"
echo "   2. Se detienen la API, la cola, los procesos programados, el tiempo real y la web"
echo "   3. La base de KipuControl vuelve a $DESCRIPCION; lo que se hizo después se pierde"
echo "   4. Se levanta todo y la restauración queda registrada en la consola"
aviso "Solo toca los contenedores de KipuControl (proyecto $(basename "$APP_DIR")). El PostgreSQL del sistema no se toca."
read -r -p "   Escribe RESTAURAR para seguir: " RESPUESTA
[ "$RESPUESTA" = "RESTAURAR" ] || falla "No escribiste RESTAURAR. No toqué nada."

mkdir -p "$TRABAJO" "$COPIAS/previas"
chown "$APP_UID:$APP_GID" "$TRABAJO" "$COPIAS/previas"
chmod 700 "$TRABAJO"

if [ "$MODO" = "diaria" ]; then
  paso "Preparar la copia"
  case "$ARCHIVO" in
    *.tar.age)
      read -r -s -p "   Clave privada (AGE-SECRET-KEY-1…, no se guarda): " CLAVE
      echo
      [[ "$CLAVE" == AGE-SECRET-KEY-1* ]] || falla "La clave privada empieza con AGE-SECRET-KEY-1. No toqué nada."
      install -m 600 -o "$APP_UID" -g "$APP_GID" /dev/null "$TRABAJO/.identidad"
      printf '%s\n' "$CLAVE" >"$TRABAJO/.identidad"
      unset CLAVE
      con_php sh -c "age -d -i '$(adentro "$TRABAJO")/.identidad' '$(adentro "$ARCHIVO")' | tar -x -C '$(adentro "$TRABAJO")'" \
        || falla "No pude abrir la copia: la clave no corresponde o el archivo está dañado. No toqué nada."
      rm -f "$TRABAJO/.identidad"
      ;;
    *.tar)
      con_php tar -x -C "$(adentro "$TRABAJO")" -f "$(adentro "$ARCHIVO")" || falla "El archivo está dañado. No toqué nada."
      ;;
    *.dump)
      mkdir -p "$TRABAJO/bases"
      cp "$ARCHIVO" "$TRABAJO/bases/kipucontrol.dump"
      chown -R "$APP_UID:$APP_GID" "$TRABAJO/bases"
      ;;
  esac
  [ -s "$TRABAJO/bases/kipucontrol.dump" ] || falla "La copia no trae la base de KipuControl (bases/kipucontrol.dump). No toqué nada."
  con_php pg_restore --list "$(adentro "$TRABAJO")/bases/kipucontrol.dump" >/dev/null || falla "El volcado de la base está dañado. No toqué nada."
  listo "Copia abierta y revisada"
fi

paso "Copia del estado actual"
if dc exec -T postgres pg_isready -U kipucontrol_owner -d kipucontrol </dev/null >/dev/null 2>&1; then
  dc exec -T postgres pg_dump -U kipucontrol_owner -d kipucontrol -Fc --no-owner </dev/null >"$PREVIA"
  [ -s "$PREVIA" ] || falla "La copia del estado actual salió vacía. No toqué nada."
  chown "$APP_UID:$APP_GID" "$PREVIA"
  chmod 640 "$PREVIA"
  listo "$PREVIA ($(du -h "$PREVIA" | cut -f1))"
else
  aviso "La base no responde: no se pudo copiar el estado actual. Sigo con la restauración."
  PREVIA=""
fi

paso "Detener KipuControl"
dc stop "${SERVICIOS[@]}" </dev/null
listo "API, cola, procesos programados, tiempo real y web detenidos"

if [ "$MODO" = "diaria" ]; then
  paso "Restaurar la base"
  psql_owner "drop database if exists kipucontrol with (force)"
  psql_owner "create database kipucontrol owner kipucontrol_owner"
  con_php pg_restore -h postgres -U kipucontrol_owner -d kipucontrol --no-owner --exit-on-error "$(adentro "$TRABAJO")/bases/kipucontrol.dump" \
    || falla "pg_restore falló. La copia del estado anterior está en $PREVIA: restáurala con este mismo script (modo diaria)."
  psql_owner "grant connect on database kipucontrol to kipucontrol_app, kipucontrol_platform"
  if [ -s "$TRABAJO/bases/rutaslibres_cms.dump" ] && dc exec -T postgres psql -U kipucontrol_owner -d postgres -tAc "select 1 from pg_roles where rolname = 'payload_role'" </dev/null | grep -q 1; then
    psql_owner "drop database if exists rutaslibres_cms with (force)"
    psql_owner "create database rutaslibres_cms owner payload_role"
    con_php pg_restore -h postgres -U kipucontrol_owner -d rutaslibres_cms --no-owner --role=payload_role --exit-on-error "$(adentro "$TRABAJO")/bases/rutaslibres_cms.dump" \
      || aviso "La base del blog no se pudo restaurar; KipuControl sí quedó restaurado."
    psql_owner "revoke connect on database rutaslibres_cms from public"
    psql_owner "grant connect on database rutaslibres_cms to payload_role"
  fi
  if [ -d "$TRABAJO/archivos" ]; then
    mkdir -p "$COPIAS/archivos-$MARCA"
    chmod 700 "$COPIAS/archivos-$MARCA"
    mv "$TRABAJO/archivos" "$COPIAS/archivos-$MARCA/"
    aviso "Los archivos de la copia quedaron en $COPIAS/archivos-$MARCA para recuperar a mano los que hagan falta. Las fotos y PDF del almacenamiento guardan además sus versiones anteriores 30 días."
  fi
  listo "Base restaurada desde $(basename "$ARCHIVO")"
else
  paso "Volver al minuto $PUNTO"
  dc stop postgres </dev/null
  dc run --rm --no-deps -T --user postgres --entrypoint pgbackrest postgres \
    --stanza=kipucontrol --delta --type=time "--target=$OBJETIVO" --target-action=promote restore </dev/null \
    || { dc up -d postgres </dev/null; falla "pgBackRest no pudo restaurar a ese minuto. La base quedó como estaba; revisa que el minuto esté dentro de lo que muestra la consola (Respaldos › Estado)."; }
  dc up -d --wait postgres </dev/null
  for intento in $(seq 1 60); do
    [ "$(dc exec -T postgres psql -U kipucontrol_owner -d kipucontrol -tAc 'select pg_is_in_recovery()' </dev/null 2>/dev/null | tr -d '[:space:]')" = "f" ] && break
    sleep 5
  done
  [ "$(dc exec -T postgres psql -U kipucontrol_owner -d kipucontrol -tAc 'select pg_is_in_recovery()' </dev/null | tr -d '[:space:]')" = "f" ] || falla "PostgreSQL sigue recuperando después de 5 minutos. Mira: docker compose logs postgres"
  listo "Base en el minuto $PUNTO"
fi

paso "Levantar KipuControl"
dc up -d --wait api </dev/null
artisan migrate --database=pgsql_owner --force
artisan optimize:clear
dc up -d "${SERVICIOS[@]}" </dev/null
listo "Todo arriba"

paso "Dejar constancia"
if [ -n "$PREVIA" ]; then
  artisan backups:register-file "$(adentro "$PREVIA")" --kind=previa_actualizacion "--reason=Estado anterior a restaurar $DESCRIPCION el $(date '+%d/%m/%Y %H:%M')"
fi
dc exec -T postgres psql -U kipucontrol_owner -d kipucontrol -tAc "select pg_switch_wal()" </dev/null >/dev/null 2>&1 || true
listo "La copia del estado anterior aparece en la consola (Respaldos › Copias)"
aviso "Lanza una prueba de restauración en la consola y revisa que los usuarios puedan ingresar."
paso "Listo"
