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
use GlpiPlugin\Gappessentials\SavedSearches;

/** E8 y E9: las búsquedas guardadas de tickets, cambios o problemas y su resultado (ids y total) ejecutado por el motor de GLPI. */
final class SavedSearchController extends AbstractController
{
    use TranslatesProblems;

    #[Route(path: '/GappEssentials/Assistance/{it}/SavedSearch', methods: ['GET'], requirements: ['it' => 'Ticket|Change|Problem'], security_level: Route::SECURITY_AUTHENTICATED, tags: ['GappEssentials'])]
    #[RouteVersion(introduced: ApiVersion::INTRODUCED, removed: ApiVersion::REMOVED)]
    #[Doc\Route(description: 'The saved searches of that type the user sees.')]
    public function list(Request $request): Response
    {
        return $this->guard(fn(): Response => new JSONResponse(SavedSearches::list((string) $request->getAttribute('it'))));
    }

    #[Route(path: '/GappEssentials/Assistance/{it}/SavedSearch/{sid}/Result', methods: ['GET'], requirements: ['it' => 'Ticket|Change|Problem', 'sid' => '\d+'], security_level: Route::SECURITY_AUTHENTICATED, tags: ['GappEssentials'])]
    #[RouteVersion(introduced: ApiVersion::INTRODUCED, removed: ApiVersion::REMOVED)]
    #[Doc\Route(description: 'Runs a saved search: `start` (0), `limit` (20, 1-100). `{id, name, start, total, ids}`; the cards come from the native list.')]
    public function result(Request $request): Response
    {
        return $this->guard(function () use ($request): Response {
            $p = $request->getParameters();
            $start = max(0, (int) ($p['start'] ?? 0));
            $limit = max(1, min(100, (int) ($p['limit'] ?? 20)));

            return new JSONResponse(SavedSearches::run((string) $request->getAttribute('it'), (int) $request->getAttribute('sid'), $start, $limit));
        });
    }
}
