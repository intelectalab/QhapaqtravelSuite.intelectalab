#!/bin/bash
set -u

CONF_DIR=/etc/pgbackrest/conf.d
STATUS_DIR=/backup-status
STANZA="${PGBACKREST_STANZA:-kipucontrol}"

if [ "$(id -u)" = "0" ]; then
  install -d -o postgres -g postgres -m 750 /var/lib/pgbackrest
  chown "${APP_UID:-1000}:postgres" "$CONF_DIR" && chmod 2770 "$CONF_DIR"
  chown postgres:postgres "$STATUS_DIR" && chmod 755 "$STATUS_DIR"
  exec gosu postgres "$0" "$@"
fi

export TZ="${BACKUP_TZ:-America/Lima}"
CONF="$CONF_DIR/$STANZA.conf"
LAST_DAY="$STATUS_DIR/ultimo-dia"
LAST_RUN="$STATUS_DIR/ultima-ejecucion.json"
known_hash=""
last_status=0
retry_at=0

ahora() { date -u +%Y-%m-%dT%H:%M:%S+00:00; }

registrar() {
  local mensaje
  mensaje="$(printf '%s' "$3" | tr '"\\\n\r\t' "'/   " | cut -c1-400)"
  printf '{"type":"%s","ok":%s,"at":"%s","message":"%s"}' "$1" "$2" "$(ahora)" "$mensaje" > "$LAST_RUN.tmp" && mv "$LAST_RUN.tmp" "$LAST_RUN"
  echo "[$(date '+%F %T')] $1: $mensaje"
}

escribir_estado() {
  local info archiver ultima
  info="$(pgbackrest --stanza="$STANZA" info --output=json 2>/dev/null)" || info='[]'
  [ -n "$info" ] || info='[]'
  archiver="$(psql -h /var/run/postgresql -U kipucontrol_owner -d postgres -Atc "select json_build_object('last_archived_time', last_archived_time, 'last_archived_wal', last_archived_wal, 'last_failed_time', last_failed_time, 'last_failed_wal', last_failed_wal) from pg_stat_archiver" 2>/dev/null)" || archiver='{}'
  [ -n "$archiver" ] || archiver='{}'
  ultima='null'
  [ -s "$LAST_RUN" ] && ultima="$(cat "$LAST_RUN")"
  printf '{"generated_at":"%s","info":%s,"archiver":%s,"last_run":%s}\n' "$(ahora)" "$info" "$archiver" "$ultima" > "$STATUS_DIR/info.json.tmp" && mv "$STATUS_DIR/info.json.tmp" "$STATUS_DIR/info.json"
}

repositorios() {
  echo 1
  grep -q '^repo2-type=' "$CONF" && echo 2
}

copiar() {
  local tipo="$1" repo out fallo=0
  for repo in $(repositorios); do
    if out="$(pgbackrest --stanza="$STANZA" --repo="$repo" --type="$tipo" backup 2>&1)"; then
      registrar "$tipo" true "copia $tipo terminada en el repositorio $repo"
    else
      registrar "$tipo" false "repositorio $repo: $(printf '%s' "$out" | tail -n 3)"
      fallo=1
    fi
  done
  return $fallo
}

hay_completa() {
  pgbackrest --stanza="$STANZA" --repo="$1" info --output=json 2>/dev/null | grep -q '"type":"full"'
}

while true; do
  if [ ! -s "$CONF" ]; then
    printf '{"generated_at":"%s","info":[],"archiver":{},"last_run":null,"message":"Falta la configuración de pgBackRest: corre php artisan backups:sync-config."}\n' "$(ahora)" > "$STATUS_DIR/info.json"
    sleep 30
    continue
  fi

  hash="$(cat "$CONF_DIR"/* 2>/dev/null | sha256sum | cut -d' ' -f1)"
  if [ "$hash" != "$known_hash" ]; then
    if out="$(pgbackrest --stanza="$STANZA" stanza-create 2>&1)"; then
      registrar stanza true "repositorios listos"
      known_hash="$hash"
    else
      registrar stanza false "$(printf '%s' "$out" | tail -n 3)"
      escribir_estado
      sleep 60
      continue
    fi
    for repo in $(repositorios); do
      if ! hay_completa "$repo"; then
        tipo_inicial=full
        if out="$(pgbackrest --stanza="$STANZA" --repo="$repo" --type=full backup 2>&1)"; then
          registrar "$tipo_inicial" true "primera copia completa en el repositorio $repo"
        else
          registrar "$tipo_inicial" false "repositorio $repo: $(printf '%s' "$out" | tail -n 3)"
        fi
      fi
    done
    escribir_estado
    last_status="$(date +%s)"
  fi

  hoy="$(date +%F)"
  hora="$(date +%-H)"
  segundos="$(date +%s)"
  if [ "$hora" -ge "${BACKUP_HOUR:-2}" ] && [ "$(cat "$LAST_DAY" 2>/dev/null)" != "$hoy" ] && [ "$segundos" -ge "$retry_at" ]; then
    tipo=diff
    [ "$(date +%u)" = "7" ] && tipo=full
    if copiar "$tipo"; then
      echo "$hoy" > "$LAST_DAY"
    else
      retry_at=$((segundos + 3600))
    fi
    escribir_estado
    last_status="$segundos"
  fi

  if [ $(( $(date +%s) - last_status )) -ge 300 ]; then
    escribir_estado
    last_status="$(date +%s)"
  fi

  sleep 60
done
