<?php

use Glpi\Exception\Http\BadRequestHttpException;
use GlpiPlugin\Gappessentials\OAuthClientManager;

/**
 * La entrada de la app por el navegador (contrato §18): lleva a la autorización OAuth de este GLPI con todos sus parámetros.
 *
 * Existe porque GLPI, al validar el segundo factor, reenvía el `redirect` del login **sin codificar** (`MFAController::verify()`,
 * 12.0.0 y 12.0.3) y se pierde lo que va detrás del primer `&`. Aquí la autorización entera viaja en un solo parámetro.
 *
 * Pide sesión, como todo `front/` de un plugin: sin ella, GLPI enseña su login y vuelve aquí.
 *
 * @var array $CFG_GLPI
 */
global $CFG_GLPI;

$target = OAuthClientManager::authorizeTarget($_GET['q'] ?? null);
if ($target === null) {
    throw new BadRequestHttpException();
}

Html::redirect($CFG_GLPI['root_doc'] . $target);
