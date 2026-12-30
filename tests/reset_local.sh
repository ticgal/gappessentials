#!/bin/sh
# Como reset.sh, pero sin contenedores: GLPI 12.0.3 descomprimido en /var/www/glpi (php -S en 127.0.0.1:8201) y MySQL local.
# Para sesiones donde Docker Hub no deja bajar imágenes (la nube). Requisitos: PHP 8.3 con bcmath, MySQL 8, el plugin enlazado en
# /var/www/glpi/plugins/gappessentials. Uso: ./reset_local.sh  (desde tests/)
set -e
cd "$(dirname "$0")"
GLPI=${GLPI:-/var/www/glpi}
# Zonas horarias en MySQL (E2 `timezone`, C-45): en la imagen de Docker ya vienen; aquí se cargan una vez.
[ "$(mysql -uroot -N -e 'select count(*) from mysql.time_zone_name')" -gt 0 ] || mysql_tzinfo_to_sql /usr/share/zoneinfo | mysql -uroot mysql
mysql -uroot -e "GRANT SELECT ON mysql.time_zone_name TO 'glpi'@'%'" 2>/dev/null || true
mysql -uroot -e "DROP DATABASE IF EXISTS glpi; CREATE DATABASE glpi CHARACTER SET utf8mb4;"
rm -f "$GLPI/config/config_db.php" "$GLPI/config/glpicrypt.key"
(cd "$GLPI" && php bin/console database:install --allow-superuser --db-host=127.0.0.1 --db-name=glpi --db-user=glpi --db-password=prueba-local --no-interaction --force >/dev/null \
  && php bin/console plugin:install gappessentials -u glpi --allow-superuser >/dev/null \
  && php bin/console plugin:activate gappessentials --allow-superuser >/dev/null \
  && php bin/console config:set url_base http://127.0.0.1:8201 --allow-superuser >/dev/null \
  && php bin/console database:enable_timezones --allow-superuser --no-interaction >/dev/null)
for f in seed seed2; do
  (cd "$GLPI" && php "$OLDPWD/$f.php") > $f.json 2> $f.err
done
cat seed.json seed2.json; head -c 800 seed2.err
