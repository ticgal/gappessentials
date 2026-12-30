#!/bin/sh
# Deja el GLPI de pruebas como recién instalado y sembrado (borra volúmenes). Uso: ./reset.sh  (desde tests/)
# Otra versión de GLPI, al lado de la de siempre: GLPI=11.0.12 PUERTO=8211 ./reset.sh  (y luego PUERTO=8211 python3 casos.py).
# Cada puerto es un proyecto aparte, con sus volúmenes y su seed-<puerto>.json.
set -e
cd "$(dirname "$0")"
# CLI=podman para Podman; por omisión, Docker.
CLI=${CLI:-docker}
export GLPI=${GLPI:-12.0.3} PUERTO=${PUERTO:-8201}
P=gappessentials4-test; X=
[ "$PUERTO" = 8201 ] || { P=$P-$PUERTO; X=-$PUERTO; }
[ -f .env ] || cp .env.example .env
$CLI compose -p $P down -v >/dev/null 2>&1 || true
$CLI compose -p $P up -d
C=$($CLI ps -q --filter label=com.docker.compose.project=$P --filter label=com.docker.compose.service=glpi | head -n1)
until curl -s -o /dev/null -w '%{http_code}' http://127.0.0.1:$PUERTO/ | grep -q 200; do sleep 3; done
sleep 5
$CLI exec $C php bin/console plugin:install gappessentials -u glpi
$CLI exec $C php bin/console plugin:activate gappessentials
$CLI exec $C php bin/console config:set url_base http://127.0.0.1:$PUERTO
for f in seed seed2; do
  $CLI exec -i $C sh -c "cat > /tmp/$f.php; cd /var/www/glpi && php /tmp/$f.php" < $f.php > $f$X.json 2> $f$X.err
done
# La URI de vuelta del id de pruebas (…gapp4), para poder entrar con esa compilación (docs/desarrolladores/ENTORNO_Y_COMPROBACIONES.md).
CLI=$CLI ./registrar_uri_pruebas.sh
cat seed$X.json seed2$X.json; head -c 800 seed2$X.err
