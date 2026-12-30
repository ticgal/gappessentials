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
use GlpiPlugin\Gappessentials\Documents;
use GlpiPlugin\Gappessentials\ItilItem;
use GlpiPlugin\Gappessentials\Related;

/** E5, E6 y E7: lo que cuelga de un ítem (documentos, validaciones, encuesta, vinculados, actores…), bajar un adjunto y subirlo. */
final class RelatedController extends AbstractController
{
    use TranslatesProblems;
    use HandlesUploads;

    #[Route(path: '/GappEssentials/Assistance/{it}/{id}/Related', methods: ['GET'], requirements: ['it' => 'Ticket|Change|Problem', 'id' => '\d+'], security_level: Route::SECURITY_AUTHENTICATED, tags: ['GappEssentials'])]
    #[RouteVersion(introduced: ApiVersion::INTRODUCED, removed: ApiVersion::REMOVED)]
    #[Doc\Route(description: 'Everything that hangs from a Ticket, Change or Problem and the native API does not give: documents, validations, satisfaction survey, linked items, assets, contracts, actors and the rules to edit them. `null` is "not applicable or no right"; `[]` is "none".')]
    public function related(Request $request): Response
    {
        return $this->guard(fn(): Response => new JSONResponse(
            Related::of(ItilItem::load((string) $request->getAttribute('it'), (int) $request->getAttribute('id'))),
        ));
    }

    #[Route(path: '/GappEssentials/Assistance/{it}/{id}/Document/{doc}/Download', methods: ['GET'], requirements: ['it' => 'Ticket|Change|Problem', 'id' => '\d+', 'doc' => '\d+'], security_level: Route::SECURITY_AUTHENTICATED, tags: ['GappEssentials'])]
    #[RouteVersion(introduced: ApiVersion::INTRODUCED, removed: ApiVersion::REMOVED)]
    #[Doc\Route(description: 'Downloads an attachment the user sees in `documents` of `Related`.')]
    public function download(Request $request): Response
    {
        try {
            $item = ItilItem::load((string) $request->getAttribute('it'), (int) $request->getAttribute('id'));
            $doc = Documents::find($item, (int) $request->getAttribute('doc'));
            $path = GLPI_DOC_DIR . '/' . $doc->fields['filepath'];
            if (!is_file($path)) {
                throw ApiProblem::notFound();
            }
            if ($doc->fields['sha1sum'] !== '' && $doc->fields['sha1sum'] !== null && sha1_file($path) !== $doc->fields['sha1sum']) {
                throw new ApiProblem(500, 'ERROR_FILE_ALTERED');
            }

            return $this->downloadFile($request, $path, (string) $doc->fields['filename'], $doc->fields['mime'] ?: null);
        } catch (\Throwable $e) {
            // `guard` pide una operación que devuelva `Response`; aquí la respuesta es el binario y los problemas se traducen igual.
            return $this->guard(static function () use ($e): Response {
                throw $e;
            });
        }
    }

    #[Route(path: '/GappEssentials/Assistance/{it}/{id}/Document', methods: ['POST'], requirements: ['it' => 'Ticket|Change|Problem', 'id' => '\d+'], security_level: Route::SECURITY_AUTHENTICATED, tags: ['GappEssentials'])]
    #[RouteVersion(introduced: ApiVersion::INTRODUCED, removed: ApiVersion::REMOVED)]
    #[Doc\Route(description: 'Attaches one file (multipart `file`) to the item, or to one of its followups, tasks or solutions (`parent_type` and `parent_id`).')]
    public function upload(Request $request): Response
    {
        return $this->guard(function () use ($request): Response {
            $item = ItilItem::load((string) $request->getAttribute('it'), (int) $request->getAttribute('id'));
            $params = $request->getParameters();
            $type = isset($params['parent_type']) && $params['parent_type'] !== '' ? (string) $params['parent_type'] : null;
            $parent = (int) ($params['parent_id'] ?? 0);
            $files = $this->moveUploadedFiles();

            return new JSONResponse(Documents::attach($item, $files, $type, $parent), 201);
        });
    }
}
