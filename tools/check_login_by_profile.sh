#!/bin/bash

#
#  -------------------------------------------------------------------------
#  GappEssentials plugin for GLPI
#  Copyright (C) 2019 - 2026 by TICGAL.
#  https://tic.gal
#  https://github.com/pluginsGLPI/gappessentials
#  -------------------------------------------------------------------------
#
#  LICENSE
#
#  This file is part of GappEssentials.
#
#  GappEssentials is free software; you can redistribute it and/or modify
#  it under the terms of the GNU General Public License as published by
#  the Free Software Foundation; either version 2 of the License, or
#  (at your option) any later version.
#
#  GappEssentials is distributed in the hope that it will be useful,
#  but WITHOUT ANY WARRANTY; without even the implied warranty of
#  MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
#  GNU General Public License for more details.
#
#  You should have received a copy of the GNU General Public License
#  along with GappEssentials. If not, see <http://www.gnu.org/licenses/>.
#  --------------------------------------------------------------------------
#  * @package   gappessentials
#  * @author    the TICGAL team
#  * @copyright Copyright (C) 2019 - 2026 TICGAL team
#  * @license   AGPL License 3.0 or (at your option) any later version
#  *            http://www.gnu.org/licenses/agpl-3.0-standalone.html
#  * @link      https://www.tic.gal
#  * @since     2019
#  * -------------------------------------------------------------------------
#

# Checks the login sequence of the Gapp Selfservice app against a TEST GLPI instance, once per factory profile:
# initSession and pluginList through the Essentials API. Every profile must get HTTP 200 and a list that only
# contains gappessentials, whose entry keeps the shape of Plugin::getList() (the app parses it as is).
#
# It creates one user per profile (gapp_check_<profile>) on the instance. Use it only on a test instance with the
# legacy API enabled (Setup > General > API) and an API client without IP or App-Token restrictions.
#
# Usage: GLPI_URL=http://127.0.0.1:8080 ADMIN_USER=glpi ADMIN_PASS=glpi tools/check_login_by_profile.sh

set -u

GLPI_URL="${GLPI_URL:-http://127.0.0.1:8080}"
ADMIN_USER="${ADMIN_USER:-glpi}"
ADMIN_PASS="${ADMIN_PASS:-glpi}"
API="${GLPI_URL%/}/apirest.php"
ESSENTIALS="${GLPI_URL%/}/plugins/gappessentials/apirest.php"
USER_PASS="${USER_PASS:-Gapp-check-$(date +%Y)!}"
# Profile ids of a stock GLPI install
PROFILES="1:Self-Service 2:Observer 3:Admin 4:Super-Admin 5:Hotliner 6:Technician 7:Supervisor 8:Read-Only"

for cmd in curl jq; do
    command -v "$cmd" >/dev/null || { echo "Missing dependency: $cmd" >&2; exit 2; }
done

init_session() {
    curl -s -u "$1:$2" "$API/initSession" | jq -r '.session_token // empty'
}

admin_token=$(init_session "$ADMIN_USER" "$ADMIN_PASS")
[ -n "$admin_token" ] || { echo "Cannot open an admin session on $API" >&2; exit 2; }

failures=0
for entry in $PROFILES; do
    id="${entry%%:*}"
    name="${entry#*:}"
    login="gapp_check_$(echo "$name" | tr 'A-Z-' 'a-z_')"

    # Create the user (a second run finds it already created)
    curl -s -o /dev/null -X POST "$API/User" -H "Session-Token: $admin_token" -H 'Content-Type: application/json' \
        -d "{\"input\":{\"name\":\"$login\",\"password\":\"$USER_PASS\",\"password2\":\"$USER_PASS\",\"_profiles_id\":$id,\"_entities_id\":0,\"is_recursive\":1}}"

    token=$(init_session "$login" "$USER_PASS")
    if [ -z "$token" ]; then
        printf 'FAIL  %-12s initSession\n' "$name"
        failures=$((failures + 1))
        continue
    fi

    body=$(mktemp)
    code=$(curl -s -o "$body" -w '%{http_code}' "$ESSENTIALS/pluginList" -H "Session-Token: $token")
    # Exactly one entry, gappessentials, with the fields the app reads
    shape=$(jq -r 'if (type == "array" and length == 1 and .[0].directory == "gappessentials"
        and ([.[0] | has("name","directory","version","state","author","homepage","license")] | all))
        then "ok" else "bad" end' "$body" 2>/dev/null)

    if [ "$code" = "200" ] && [ "$shape" = "ok" ]; then
        printf 'OK    %-12s pluginList 200, version %s\n' "$name" "$(jq -r '.[0].version' "$body")"
    else
        printf 'FAIL  %-12s pluginList HTTP %s, %s\n' "$name" "$code" "$(head -c 120 "$body")"
        failures=$((failures + 1))
    fi
    rm -f "$body"
done

[ "$failures" -eq 0 ] && echo "All profiles can log in." || echo "$failures profile(s) failed."
exit $((failures > 0))
