<?php

/**
 * -------------------------------------------------------------------------
 * Gapp Essentials 4 plugin for GLPI
 * Copyright (C) 2019 - 2026 by TICGAL.
 * https://tic.gal
 * -------------------------------------------------------------------------
 * LICENSE
 * This file is part of Gapp Essentials.
 * Gapp Essentials is free software; you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published
 * by the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 * -------------------------------------------------------------------------
 */

use Glpi\Http\Firewall;
use Glpi\Plugin\Hooks;
use GlpiPlugin\Gappessentials\Api\Hl\AnswerController;
use GlpiPlugin\Gappessentials\Api\Hl\ConfigController;
use GlpiPlugin\Gappessentials\Api\Hl\OAuthClientController;
use GlpiPlugin\Gappessentials\Api\Hl\RelatedController;
use GlpiPlugin\Gappessentials\Api\Hl\SavedSearchController;
use GlpiPlugin\Gappessentials\Api\Hl\TicketCreateController;
use GlpiPlugin\Gappessentials\Api\Hl\TimelineGuardMiddleware;
use GlpiPlugin\Gappessentials\ActorFilters;
use GlpiPlugin\Gappessentials\Config;

/** La misma que la versión pública de la app (`VERSION_PUBLICA`): se cambian a la vez. */
define('PLUGIN_GAPPESSENTIALS_VERSION', '4.0.1');
/** El número del contrato HTTP (docs/CONTRATO.md). Sube solo con un cambio incompatible. */
define('PLUGIN_GAPPESSENTIALS_CONTRACT', 1);
/** Hasta la 11.0.10 la API no aplica la zona horaria del usuario, y una tarea se planificaría a otra hora (ESSENTIALS_API §20). */
define('PLUGIN_GAPPESSENTIALS_MIN_GLPI', '11.0.11');
define('PLUGIN_GAPPESSENTIALS_MAX_GLPI', '12.0.99');
define('PLUGIN_GAPPESSENTIALS_ICON', 'ti ti-device-mobile');

/**
 * Init hooks of the plugin.
 */
function plugin_init_gappessentials(): void
{
    /** @var array $PLUGIN_HOOKS */
    global $PLUGIN_HOOKS;

    $plugin = new Plugin();
    if ($plugin->isActivated('gappessentials')) {
        // El login en el idioma de la app se abre antes de tener sesión (contrato §21).
        Firewall::addPluginStrategyForLegacyScripts('gappessentials', '#^/front/login\.php$#', Firewall::STRATEGY_NO_CHECK);
        Plugin::registerClass(Config::class, ['addtabon' => 'Config']);
        $PLUGIN_HOOKS[Hooks::CONFIG_PAGE]['gappessentials'] = 'front/config.form.php';
        $PLUGIN_HOOKS[Hooks::API_CONTROLLERS]['gappessentials'] = [
            OAuthClientController::class,
            ConfigController::class,
            TicketCreateController::class,
            RelatedController::class,
            AnswerController::class,
            SavedSearchController::class,
        ];
        // Filtros por actor (contrato §6).
        $PLUGIN_HOOKS[Hooks::REDEFINE_API_SCHEMAS]['gappessentials'] = [ActorFilters::class, 'redefine'];
        // Cierra la fuga de la línea de tiempo nativa (contrato §5).
        $PLUGIN_HOOKS[Hooks::API_MIDDLEWARE]['gappessentials'] = [
            ['middleware' => TimelineGuardMiddleware::class, 'condition' => [TimelineGuardMiddleware::class, 'appliesTo']],
        ];
    }
}

/**
 * Name and version of the plugin.
 *
 * @return array<string, mixed>
 */
function plugin_version_gappessentials(): array
{
    return [
        'name'         => 'Gapp Essentials',
        'version'      => PLUGIN_GAPPESSENTIALS_VERSION,
        'author'       => '<a href="https://tic.gal">TICGAL</a>',
        'license'      => 'AGPLv3+',
        'homepage'     => 'https://tic.gal/gapp',
        'requirements' => [
            'glpi' => [
                'min' => PLUGIN_GAPPESSENTIALS_MIN_GLPI,
                'max' => PLUGIN_GAPPESSENTIALS_MAX_GLPI,
            ],
        ],
    ];
}

function plugin_gappessentials_check_prerequisites(): bool
{
    return true;
}

function plugin_gappessentials_check_config($verbose = false): bool
{
    return true;
}
