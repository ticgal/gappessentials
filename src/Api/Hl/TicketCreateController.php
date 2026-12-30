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
use GlpiPlugin\Gappessentials\TicketCreation;
use GlpiPlugin\Gappessentials\TicketOptions;
use Session;
use Ticket;

/** E3 y E4: elegir categoría y ubicación, y crear el ticket (ver {@see TicketOptions} y {@see TicketCreation} por qué la v2 no basta). */
final class TicketCreateController extends AbstractController
{
    use TranslatesProblems;
    use HandlesUploads;

    #[Route(path: '/GappEssentials/Assistance/Ticket/Options/{field}', methods: ['GET'], requirements: ['field' => 'category|location'], security_level: Route::SECURITY_AUTHENTICATED, tags: ['GappEssentials'])]
    #[RouteVersion(introduced: ApiVersion::INTRODUCED, removed: ApiVersion::REMOVED)]
    #[Doc\Route(description: 'The categories or locations GLPI\'s ticket form offers: `type` (1 incident, 2 request), `entity`, `filter`, `page`, `limit`. `{items, more}`.')]
    public function options(Request $request): Response
    {
        return $this->guard(function () use ($request): Response {
            if (!Session::haveRight(Ticket::$rightname, CREATE) && !Session::haveRight(Ticket::$rightname, UPDATE)) {
                throw ApiProblem::forbidden();
            }
            $params = $request->getParameters();
            $type = filter_var($params['type'] ?? Ticket::INCIDENT_TYPE, FILTER_VALIDATE_INT);
            if (!in_array($type, [Ticket::INCIDENT_TYPE, Ticket::DEMAND_TYPE], true)) {
                throw ApiProblem::invalid('type: expected 1 or 2');
            }
            $entity = array_key_exists('entity', $params) ? filter_var($params['entity'], FILTER_VALIDATE_INT) : (int) $_SESSION['glpiactive_entity'];
            if ($entity === false) {
                throw ApiProblem::invalid('entity: expected an id');
            }
            if (!Session::haveAccessToEntity($entity)) {
                throw ApiProblem::notFound();
            }
            $page = max(1, min(1000000, (int) ($params['page'] ?? 1)));
            $limit = max(1, min(100, (int) ($params['limit'] ?? 50)));

            return new JSONResponse(TicketOptions::of(
                (string) $request->getAttribute('field'),
                $type,
                $entity,
                trim((string) ($params['filter'] ?? '')),
                $page,
                $limit,
            ));
        });
    }

    #[Route(path: '/GappEssentials/Assistance/Ticket', methods: ['POST'], security_level: Route::SECURITY_AUTHENTICATED, tags: ['GappEssentials'])]
    #[RouteVersion(introduced: ApiVersion::INTRODUCED, removed: ApiVersion::REMOVED)]
    #[Doc\Route(description: 'Creates a ticket for the authenticated user as GLPI\'s form does: JSON, or multipart with the JSON in the field `ticket` and the files in `file[]`. `request_id` (UUID) makes a retry safe. 201 `{id, entity, replayed}`; 200 if `request_id` was already served.')]
    public function create(Request $request): Response
    {
        return $this->guard(function () use ($request): Response {
            $params = $request->getParameters();
            if (isset($params['ticket']) && is_string($params['ticket'])) {
                $decoded = json_decode($params['ticket'], true);
                if (!is_array($decoded)) {
                    throw ApiProblem::invalid('ticket: expected a JSON object');
                }
                $params = $decoded;
            }
            $files = $this->moveUploadedFiles();

            $result = TicketCreation::once(
                $params['request_id'] ?? null,
                static fn(): array => TicketCreation::create($params, $files),
            );

            return new JSONResponse($result, $result['replayed'] ? 200 : 201);
        });
    }
}
