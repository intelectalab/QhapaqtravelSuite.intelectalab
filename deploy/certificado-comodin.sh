#!/bin/bash
set -euo pipefail
. "$(dirname "$(readlink -f "$0")")/comun.sh"

MODO="${1:-}"
PLUGIN_DNS="${KIPU_DNS_PLUGIN:-cloudflare}"
CREDENCIALES_DNS="${KIPU_DNS_CREDENCIALES:-/root/.secrets/kipucontrol-dns.ini}"
CERT_COMODIN="$DOMINIO-comodin"
ACME_DIR="${KIPU_ACME:-/var/lib/kipucontrol/acme}"
CERTIFICADOS_DIR="${KIPU_CERTIFICADOS:-/var/lib/kipucontrol/certificados}"
NGINX_DOMINIOS="/etc/nginx/sites-available/zz-kipucontrol-dominios.conf"

uso() {
  cat <<TEXTO
Uso: bash $APP_DIR/deploy/certificado-comodin.sh MODO

  manual   Pide el certificado *.$DOMINIO creando tú el registro TXT en el DNS.
           Hay que repetirlo antes de cada vencimiento (cada 90 días); la consola avisa.
  dns_api  Lo pide y lo renueva solo, usando la API del DNS ($PLUGIN_DNS).
           Necesita el plugin python3-certbot-dns-$PLUGIN_DNS y el archivo $CREDENCIALES_DNS (permisos 600).
  nginx    Solo instala o actualiza el sitio de Nginx de subdominios y dominios propios.
TEXTO
  exit 1
}

exigir_root
cargar_secretos
command -v certbot >/dev/null || falla "Certbot no está instalado."
[ -n "${EMAIL_CERTIFICADOS:-}" ] || EMAIL_CERTIFICADOS="${MAIL_FROM_ADDRESS:-}"

preparar_carpetas() {
  paso "Carpetas de desafíos y certificados de los dominios propios"
  install -d -o "$APP_USER" -g www-data -m 2755 "$ACME_DIR" "$ACME_DIR/.well-known" "$ACME_DIR/.well-known/acme-challenge"
  install -d -o "$APP_USER" -g www-data -m 2750 "$CERTIFICADOS_DIR"
  listo "$ACME_DIR y $CERTIFICADOS_DIR listas (la web las lee con el grupo www-data)"
}

pedir_manual() {
  paso "Certificado comodín *.$DOMINIO (manual)"
  aviso "Certbot te mostrará un registro TXT _acme-challenge.$DOMINIO. Créalo en el DNS, espera un par de minutos y recién pulsa Enter."
  certbot certonly --manual --preferred-challenges dns \
    -d "*.$DOMINIO" --cert-name "$CERT_COMODIN" \
    ${EMAIL_CERTIFICADOS:+-m "$EMAIL_CERTIFICADOS"} --agree-tos --no-eff-email
}

pedir_dns_api() {
  paso "Certificado comodín *.$DOMINIO (API del DNS: $PLUGIN_DNS)"
  [ -f "$CREDENCIALES_DNS" ] || falla "Falta $CREDENCIALES_DNS con el token de la API del DNS."
  [ "$(stat -c '%a' "$CREDENCIALES_DNS")" = "600" ] || falla "$CREDENCIALES_DNS debe tener permisos 600 (chmod 600 $CREDENCIALES_DNS)."
  certbot plugins 2>/dev/null | grep -q "dns-$PLUGIN_DNS" || falla "Falta el plugin de Certbot dns-$PLUGIN_DNS. Instálalo con: apt install python3-certbot-dns-$PLUGIN_DNS"
  certbot certonly --non-interactive "--dns-$PLUGIN_DNS" "--dns-$PLUGIN_DNS-credentials" "$CREDENCIALES_DNS" \
    -d "*.$DOMINIO" --cert-name "$CERT_COMODIN" \
    ${EMAIL_CERTIFICADOS:+-m "$EMAIL_CERTIFICADOS"} --agree-tos --no-eff-email \
    --deploy-hook "nginx -t && systemctl reload nginx"
  listo "Certbot lo renovará solo con su temporizador."
}

instalar_nginx() {
  [ -f "/etc/letsencrypt/live/$CERT_COMODIN/fullchain.pem" ] || falla "Aún no existe el certificado comodín. Corre primero el modo manual o dns_api."
  paso "Sitio de Nginx para subdominios y dominios propios"
  local antes
  antes="$(mktemp)"
  foto_otros_sitios >"$antes"
  local previo=""
  [ -f "$NGINX_DOMINIOS" ] && previo="$(mktemp)" && cp "$NGINX_DOMINIOS" "$previo"
  sed -e "s|__DOMINIO__|$DOMINIO|g" \
      -e "s|__CERT_COMODIN__|$CERT_COMODIN|g" \
      -e "s|__ACME_DIR__|$ACME_DIR|g" \
      -e "s|__CERTIFICADOS_DIR__|$CERTIFICADOS_DIR|g" \
      -e "s|__API_PORT__|$API_PORT|g" \
      -e "s|__WEB_PORT__|$WEB_PORT|g" \
      -e "s|__STORAGE_PORT__|$STORAGE_PORT|g" \
      "$APP_DIR/deploy/plantillas/nginx-dominios.conf" >"$NGINX_DOMINIOS"
  ln -sf "$NGINX_DOMINIOS" /etc/nginx/sites-enabled/zz-kipucontrol-dominios.conf
  if ! nginx -t; then
    if [ -n "$previo" ]; then cp "$previo" "$NGINX_DOMINIOS"; else rm -f /etc/nginx/sites-enabled/zz-kipucontrol-dominios.conf; fi
    falla "nginx -t encontró un error. Se dejó Nginx como estaba; los demás sitios no cambiaron."
  fi
  systemctl reload nginx
  listo "Nginx recargado"
  revisar_otros_sitios "$antes"
  local prueba="demo.$DOMINIO"
  echo "   $prueba responde $(codigo_http "$prueba")"
}

case "$MODO" in
  manual) preparar_carpetas; pedir_manual; instalar_nginx ;;
  dns_api) preparar_carpetas; pedir_dns_api; instalar_nginx ;;
  nginx) preparar_carpetas; instalar_nginx ;;
  *) uso ;;
esac

paso "Siguiente paso"
echo "   En la consola: Integraciones › Certificados › Editar, elige el modo de renovación ($MODO) y pulsa Probar."
