<?php

declare(strict_types=1);

namespace GlpiPlugin\Gappessentials\Api\Hl;

use Glpi\Api\HL\Middleware\AbstractMiddleware;
use Glpi\Api\HL\Middleware\MiddlewareInput;
use Glpi\Api\HL\Middleware\RequestMiddlewareInterface;
use Glpi\Api\HL\Controller\AbstractController;
use Glpi\Http\JSONResponse;
use Session;
use Throwable;
use Toolbox;

/**
 * Cierra la fuga de la línea de tiempo nativa (ESSENTIALS_API §5) `[HECHO]` en GLPI 12.0.3: `GET /Assistance/{Ticket|Change|Problem}/{id}/Timeline…`
 * contesta 200 con los seguimientos y las tareas públicos de un ítem **que el usuario no puede ver**, también de otra entidad; la ficha del
 * mismo ítem sí da 404. Aquí se le da el mismo 404. Solo cambia la respuesta a quien no puede ver el ítem.
 */
final class TimelineGuardMiddleware extends AbstractMiddleware implements RequestMiddlewareInterface
{
    /** La condición con la que se registra (`Hooks::API_MIDDLEWARE`): solo las rutas de la línea de tiempo del núcleo. */
    public static function appliesTo(object $route): bool
    {
        return str_starts_with($route->getRoutePath(), '/Assistance/{itemtype}/{id}/Timeline');
    }

    public function process(MiddlewareInput $input, callable $next): void
    {
        try {
            // Un `HEAD` llega ya convertido en GET; lo que escribe lo protege el propio núcleo.
            if ($input->request->getMethod() !== 'GET' || Session::isRightChecksDisabled() || Session::isCron()) {
                $next($input);

                return;
            }
            $itemtype = (string) $input->request->getAttribute('itemtype');
            $id = (int) $input->request->getAttribute('id');
            if (!in_array($itemtype, ['Ticket', 'Change', 'Problem'], true)) {
                $next($input);

                return;
            }
            $item = new $itemtype();
            if ($id < 1 || !$item->getFromDB($id) || !$item->canViewItem()) {
                $input->response = new JSONResponse(AbstractController::getErrorResponseBody(AbstractController::ERROR_ITEM_NOT_FOUND, 'Not found'), 404);

                return;
            }
        } catch (Throwable $e) {
            // Un fallo del propio middleware no tumba la API: se registra y esa ruta contesta 404.
            Toolbox::logInFile('gappessentials', sprintf("%s: %s in %s:%d\n", $e::class, $e->getMessage(), $e->getFile(), $e->getLine()));
            $input->response = new JSONResponse(AbstractController::getErrorResponseBody(AbstractController::ERROR_ITEM_NOT_FOUND, 'Not found'), 404);

            return;
        }
        $next($input);
    }
}
