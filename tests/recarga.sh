#!/bin/sh
# Vacía la caché de rutas de la API tras tocar los controladores (desactivar y activar lo hace el hook del plugin).
C=gappessentials4-test-glpi-1
docker exec $C php bin/console plugin:deactivate gappessentials >/dev/null 2>&1
docker exec $C php bin/console plugin:activate gappessentials >/dev/null 2>&1
