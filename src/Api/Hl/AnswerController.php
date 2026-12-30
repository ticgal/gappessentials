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
use GlpiPlugin\Gappessentials\Actors;
use GlpiPlugin\Gappessentials\Answers;
use GlpiPlugin\Gappessentials\ApiProblem;
use GlpiPlugin\Gappessentials\ItilItem;
use GlpiPlugin\Gappessentials\Related;
use GlpiPlugin\Gappessentials\Satisfaction;

/** E10 a E14: lo que el usuario contesta o cambia en un ítem y la v2 nativa no deja (solución, validación, encuesta, espera, actores). */
final class AnswerController extends AbstractController
{
    use TranslatesProblems;

    /** E10-E12: solución, validación y encuesta; un problema no tiene ni validaciones ni encuesta y GLPI acepta su solución al momento. */
    private const REQ = ['it' => 'Ticket|Change', 'id' => '\d+'];

    /** E13 y E14: motivo de espera y actores, que un problema también tiene. */
    private const REQ_ANY = ['it' => 'Ticket|Change|Problem', 'id' => '\d+'];

    #[Route(path: '/GappEssentials/Assistance/{it}/{id}/Solution/Answer', methods: ['POST'], requirements: self::REQ, security_level: Route::SECURITY_AUTHENTICATED, tags: ['GappEssentials'])]
    #[RouteVersion(introduced: ApiVersion::INTRODUCED, removed: ApiVersion::REMOVED)]
    #[Doc\Route(description: 'Approves or rejects the pending solution: `{approve, content}`. 201 `{followup_id, ticket_status}`.')]
    public function solution(Request $request): Response
    {
        return $this->guard(function () use ($request): Response {
            $item = ItilItem::load((string) $request->getAttribute('it'), (int) $request->getAttribute('id'));
            $p = $request->getParameters();

            return new JSONResponse(Answers::solution($item, $p['approve'] ?? null, $p['content'] ?? ''), 201);
        });
    }

    #[Route(path: '/GappEssentials/Assistance/{it}/{id}/Validation/{vid}/Answer', methods: ['POST'], requirements: self::REQ + ['vid' => '\d+'], security_level: Route::SECURITY_AUTHENTICATED, tags: ['GappEssentials'])]
    #[RouteVersion(introduced: ApiVersion::INTRODUCED, removed: ApiVersion::REMOVED)]
    #[Doc\Route(description: 'Answers a validation addressed to the user (or one of their groups): `{approve, comment}`. 200 the validation.')]
    public function validation(Request $request): Response
    {
        return $this->guard(function () use ($request): Response {
            $item = ItilItem::load((string) $request->getAttribute('it'), (int) $request->getAttribute('id'));
            $p = $request->getParameters();

            return new JSONResponse(Answers::validation($item, (int) $request->getAttribute('vid'), $p['approve'] ?? null, $p['comment'] ?? ''));
        });
    }

    #[Route(path: '/GappEssentials/Assistance/{it}/{id}/Satisfaction', methods: ['PATCH'], requirements: self::REQ, security_level: Route::SECURITY_AUTHENTICATED, tags: ['GappEssentials'])]
    #[RouteVersion(introduced: ApiVersion::INTRODUCED, removed: ApiVersion::REMOVED)]
    #[Doc\Route(description: 'Answers the internal satisfaction survey: `{rating, comment}`. 200 the survey.')]
    public function satisfaction(Request $request): Response
    {
        return $this->guard(function () use ($request): Response {
            $item = ItilItem::load((string) $request->getAttribute('it'), (int) $request->getAttribute('id'));
            $p = $request->getParameters();

            return new JSONResponse(Satisfaction::answer($item, $p['rating'] ?? null, $p['comment'] ?? ''));
        });
    }

    #[Route(path: '/GappEssentials/Assistance/{it}/{id}/Pending', methods: ['POST'], requirements: self::REQ_ANY, security_level: Route::SECURITY_AUTHENTICATED, tags: ['GappEssentials'])]
    #[RouteVersion(introduced: ApiVersion::INTRODUCED, removed: ApiVersion::REMOVED)]
    #[Doc\Route(description: 'Puts the item on hold for a pending reason, on a followup or task already created. 200 `{ticket_status}`.')]
    public function pending(Request $request): Response
    {
        return $this->guard(function () use ($request): Response {
            $item = ItilItem::load((string) $request->getAttribute('it'), (int) $request->getAttribute('id'));

            return new JSONResponse(Answers::pending($item, $request->getParameters()));
        });
    }

    #[Route(path: '/GappEssentials/Assistance/{it}/{id}/Actors', methods: ['PATCH'], requirements: self::REQ_ANY, security_level: Route::SECURITY_AUTHENTICATED, tags: ['GappEssentials'])]
    #[RouteVersion(introduced: ApiVersion::INTRODUCED, removed: ApiVersion::REMOVED)]
    #[Doc\Route(description: 'Adds or removes actors of one role: `{role, add: [{type, id}], remove: [{type, id}]}`. 200 `{actors, roles}`.')]
    public function actors(Request $request): Response
    {
        return $this->guard(function () use ($request): Response {
            $item = ItilItem::load((string) $request->getAttribute('it'), (int) $request->getAttribute('id'));
            $p = $request->getParameters();
            $list = static function (mixed $raw): array {
                if ($raw === null) {
                    return [];
                }
                if (!is_array($raw)) {
                    throw ApiProblem::invalid('add/remove: expected a list');
                }
                $out = [];
                foreach ($raw as $a) {
                    if (!is_array($a) || !is_string($a['type'] ?? null) || filter_var($a['id'] ?? null, FILTER_VALIDATE_INT) === false) {
                        throw ApiProblem::invalid('add/remove: expected {type, id}');
                    }
                    $out[] = ['type' => $a['type'], 'id' => (int) $a['id']];
                }

                return $out;
            };
            Actors::change($item, (string) ($p['role'] ?? ''), $list($p['add'] ?? null), $list($p['remove'] ?? null));

            return new JSONResponse(Actors::of(ItilItem::load($item::class, $item->getID())));
        });
    }
}
