<?php

/**
 * Gapp Essentials 4 — install and uninstall.
 * Copyright (C) 2019 - 2026 by TICGAL. AGPLv3+.
 */

use GlpiPlugin\Gappessentials\Config;
use GlpiPlugin\Gappessentials\OAuthClientManager;

function plugin_gappessentials_install(): bool
{
    global $GLPI_CACHE;

    $migration = new Migration(PLUGIN_GAPPESSENTIALS_VERSION);
    Config::install($migration);
    // El cliente OAuth se crea una vez y se respeta después (ADR-0165 §1): si el administrador lo cambió, no se toca.
    OAuthClientManager::ensure();
    // Las rutas de la API de alto nivel se guardan en caché: sin esto la ruta nueva da 404.
    $GLPI_CACHE->delete('hlapi_routes');

    return true;
}

function plugin_gappessentials_uninstall(): bool
{
    global $GLPI_CACHE;

    // Desinstalar es lo único que corta el acceso del cliente: su secreto es público (ADR-0165, ajuste).
    OAuthClientManager::purge();
    Config::uninstall(new Migration(PLUGIN_GAPPESSENTIALS_VERSION));
    $GLPI_CACHE->delete('hlapi_routes');

    return true;
}
