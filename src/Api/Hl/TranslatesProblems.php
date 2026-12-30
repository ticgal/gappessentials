<?php

declare(strict_types=1);

namespace GlpiPlugin\Gappessentials\Api\Hl;

use Glpi\Api\HL\Controller\AbstractController;
use Glpi\Http\JSONResponse;
use Glpi\Http\Response;
use GlpiPlugin\Gappessentials\ApiProblem;
use Throwable;
use Toolbox;

/**
 * El cuerpo de **toda** ruta del plugin va dentro de {@see guard()}, y de nada más antes.
 *
 * `Glpi\Api\HL\RoutePath::invoke()` llama al método del controlador por reflexión y no lo envuelve en `try/catch`
 * `[HECHO]` (12.0.3): una excepción que suba la atrapa el controlador de la API del núcleo, contesta un 500 con el cuerpo
 * vacío y la escribe solo en `php-errors.log`. Aquí queda en el registro del plugin y el cliente recibe el sobre de errores
 * del núcleo, sin las tripas del servidor.
 */
trait TranslatesProblems
{
    /** @param callable(): Response $operation */
    protected function guard(callable $operation): Response
    {
        try {
            return $operation();
        } catch (ApiProblem $problem) {
            return new JSONResponse(
                AbstractController::getErrorResponseBody($problem->api_code, self::titleFor($problem->status), $problem->getMessage() ?: null),
                $problem->status,
            );
        } catch (Throwable $e) {
            Toolbox::logInFile('gappessentials', sprintf("%s: %s in %s:%d\n%s\n", $e::class, $e->getMessage(), $e->getFile(), $e->getLine(), $e->getTraceAsString()));

            return new JSONResponse(
                AbstractController::getErrorResponseBody(AbstractController::ERROR_GENERIC, self::titleFor(500)),
                500,
            );
        }
    }

    /** El `title` del sobre de errores del núcleo (cadena obligatoria desde 12.0.x): corto, traducido y sin datos; lo concreto va en `detail`. */
    private static function titleFor(int $status): string
    {
        return match ($status) {
            400     => __('Invalid parameter', 'gappessentials'),
            401     => __('Unauthenticated', 'gappessentials'),
            403     => __('Forbidden', 'gappessentials'),
            404     => __('Not found', 'gappessentials'),
            409     => __('Conflict', 'gappessentials'),
            503     => __('Service unavailable', 'gappessentials'),
            default => __('Unexpected error', 'gappessentials'),
        };
    }
}
