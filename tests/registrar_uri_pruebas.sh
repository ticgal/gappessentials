#!/bin/sh
# Registra, en el cliente OAuth «Gapp Selfservice» del GLPI de pruebas, la URI de vuelta de una compilación de pruebas.
#
# Una compilación con otro `applicationId` (`ORG_GRADLE_PROJECT_applicationIdOverride`) usa otro esquema de vuelta
# (`GAPP_CALLBACK_SCHEME` en su `defines/`) y GLPI solo acepta la URI exacta registrada: sin esto el login termina en
# error al volver del navegador. Idempotente (si ya está, no hace nada) y no borra nada.
#
# Uso (desde tests/):  CLI=podman ./registrar_uri_pruebas.sh [esquema]
#   esquema  por omisión, el del id de pruebas: gal.tic.gappmultiplatform.gapp4
set -e
cd "$(dirname "$0")"
CLI=${CLI:-docker}
ESQUEMA=${1:-${ESQUEMA_PRUEBAS:-gal.tic.gappmultiplatform.gapp4}}
# Solo caracteres de un esquema de URI: el valor acaba dentro de una sentencia SQL.
case "$ESQUEMA" in *[!A-Za-z0-9.+-]*|'') echo "Esquema no válido: $ESQUEMA" >&2; exit 2 ;; esac
# PUERTO, como en reset.sh: el GLPI de pruebas de otro puerto es otro proyecto.
P=gappessentials4-test
[ "${PUERTO:-8201}" = 8201 ] || P=$P-$PUERTO
D=$($CLI ps -q --filter label=com.docker.compose.project=$P --filter label=com.docker.compose.service=db | head -n1)
[ -n "$D" ] || { echo "No hay contenedor de la base de pruebas en marcha (¿./reset.sh?)." >&2; exit 1; }
URI="$ESQUEMA://oauth"
sql() { $CLI exec "$D" sh -c "mysql -N -u\"\$MYSQL_USER\" -p\"\$MYSQL_PASSWORD\" \"\$MYSQL_DATABASE\" -e \"$1\"" 2>/dev/null; }
HAY=$(sql "select count(*) from glpi_oauthclients where name='Gapp Selfservice' and json_contains(redirect_uri, json_quote('$URI'))")
if [ "$HAY" = 1 ]; then echo "Ya registrada: $URI"; exit 0; fi
sql "update glpi_oauthclients set redirect_uri=json_array_append(redirect_uri,'\$','$URI') where name='Gapp Selfservice'"
HAY=$(sql "select count(*) from glpi_oauthclients where name='Gapp Selfservice' and json_contains(redirect_uri, json_quote('$URI'))")
[ "$HAY" = 1 ] && echo "Registrada: $URI" || { echo "No se pudo registrar $URI" >&2; exit 1; }
