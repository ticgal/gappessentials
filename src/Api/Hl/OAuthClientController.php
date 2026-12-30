<?php

declare(strict_types=1);

namespace GlpiPlugin\Gappessentials\Api\Hl;

use Glpi\Api\HL\Controller\AbstractController;
use Glpi\Api\HL\Doc as Doc;
use Glpi\Api\HL\Route;
use Glpi\Api\HL\RouteVersion;
use Glpi\Http\JSONResponse;
use Glpi\Http\Request;
use Glpi\Http\Response;
use GlpiPlugin\Gappessentials\ApiProblem;
use GlpiPlugin\Gappessentials\OAuthClientManager;

/**
 * E1 · `GET /GappEssentials/OAuthClient`, **sin sesión**.
 *
 * Es lo único que la app necesita para saber que el servidor es válido y con qué cliente OAuth pedir el código: sin ella el usuario
 * tendría que copiar a mano un identificador y un secreto (ADR-0165). Se justifica porque GLPI no da el cliente por ninguna ruta
 * nativa y la app es pública: no puede llevarlo de fábrica, cada servidor tiene el suyo.
 *
 * El cliente solo admite `authorization_code` con un `redirect_uri` exacto y el scope `api` ({@see OAuthClientManager}): lo que
 * se entrega es un identificador, no una llave. No dice versión de GLPI ni del plugin.
 */
final class OAuthClientController extends AbstractController
{
    use TranslatesProblems;

    #[Route(path: '/GappEssentials/OAuthClient', methods: ['GET'], security_level: Route::SECURITY_NONE, tags: ['GappEssentials'])]
    #[RouteVersion(introduced: ApiVersion::INTRODUCED, removed: ApiVersion::REMOVED)]
    #[Doc\Route(description: 'The OAuth client the Gapp app signs in with, and the contract number of this plugin. No session needed.')]
    public function show(Request $request): Response
    {
        return $this->guard(function (): Response {
            $credentials = OAuthClientManager::credentials();
            if ($credentials === null) {
                throw new ApiProblem(503, 'ERROR_OAUTH_CLIENT_MISSING', __('The OAuth client of the app is missing or disabled', 'gappessentials'));
            }

            return new JSONResponse(
                [
                    'contract'      => PLUGIN_GAPPESSENTIALS_CONTRACT,
                    'client_id'     => $credentials['client_id'],
                    'client_secret' => $credentials['client_secret'],
                    'scope'         => implode(' ', OAuthClientManager::SCOPES),
                    'redirect_uri'  => OAuthClientManager::REDIRECT_URI,
                    'web_entry'     => OAuthClientManager::WEB_ENTRY,
                    'web_login'     => OAuthClientManager::WEB_LOGIN,
                ],
                200,
                ['Cache-Control' => 'no-store'],
            );
        });
    }
}
