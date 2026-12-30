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
use GlpiPlugin\Gappessentials\Config;
use Session;
use Toolbox;

/**
 * E2 · `GET /GappEssentials/Config`: lo que la app lee una vez por sesión y GLPI no da a un Self-Service por ninguna ruta nativa.
 *
 * - **Límites de fichero**: `Document` solo es legible con el derecho `document` (403 medido a un Self-Service, 12.0.3).
 * - **Colores de prioridad** y **valores por defecto de la línea de tiempo**: son preferencias del usuario con la configuración
 *   general de respaldo; `/Administration/User/Me/Preference` pide el scope `user` y el derecho `user`. Una petición v2 con OAuth ya
 *   las tiene resueltas en la sesión (`Router::startTemporarySession()` → `Session::init()` → `User::computePreferences()`).
 * - **Origen de la petición** elegido en la configuración del plugin.
 */
final class ConfigController extends AbstractController
{
    use TranslatesProblems;

    #[Route(path: '/GappEssentials/Config', methods: ['GET'], security_level: Route::SECURITY_AUTHENTICATED, tags: ['GappEssentials'])]
    #[RouteVersion(introduced: ApiVersion::INTRODUCED, removed: ApiVersion::REMOVED)]
    #[Doc\Route(description: 'Plugin contract, file limits, request source, priority colours and timeline defaults for the authenticated user.')]
    public function show(Request $request): Response
    {
        return $this->guard(function (): Response {
            /** @var \DBmysql $DB */
            global $DB;

            $types = [];
            foreach (
                $DB->request([
                    'SELECT' => ['name', 'ext', 'mime'],
                    'FROM'   => 'glpi_documenttypes',
                    'WHERE'  => ['is_uploadable' => 1],
                    'ORDER'  => 'name ASC',
                ]) as $row
            ) {
                $types[] = $row;
            }

            $limits = array_filter([
                Toolbox::return_bytes_from_ini_vars(ini_get('upload_max_filesize')),
                (int) ($GLOBALS['CFG_GLPI']['document_max_size'] ?? 0) * 1024 * 1024,
            ]);

            $colors = [];
            for ($level = 1; $level <= 6; $level++) {
                $value = trim((string) ($_SESSION['glpipriority_' . $level] ?? ''));
                if (preg_match('/^#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $value) === 1) {
                    $colors[] = ['level' => $level, 'color' => strtolower($value)];
                }
            }

            $source = Config::appRequestType();

            return new JSONResponse([
                'plugin'            => ['key' => 'gappessentials', 'version' => PLUGIN_GAPPESSENTIALS_VERSION],
                'glpi'              => ['version' => GLPI_VERSION],
                'contract'          => PLUGIN_GAPPESSENTIALS_CONTRACT,
                'documents'         => ['max_size' => $limits === [] ? 0 : min($limits), 'document_types' => $types],
                'request_type'      => $source > 0 ? ['id' => $source, 'name' => \Dropdown::getDropdownName(\RequestType::getTable(), $source)] : null,
                'priority_colors'   => $colors,
                'timezone'          => self::timezone(),
                'timeline_defaults' => [
                    'followup_private' => (int) ($_SESSION['glpifollowup_private'] ?? 0) !== 0,
                    'task_private'     => (int) ($_SESSION['glpitask_private'] ?? 0) !== 0,
                    'task_state'       => (int) ($_SESSION['glpitask_state'] ?? 1),
                ],
            ]);
        });
    }

    /**
     * La zona horaria con la que GLPI lee y escribe las fechas de esta sesión y sus cambios de hora. La v2 guarda una fecha de
     * pared **sin mirar el desfase que lleve** (12.0.3), así que quien escribe una (la planificación de una tarea) necesita el
     * desfase **del instante que escribe**, no el de ahora. Es la zona de la sesión SQL de GLPI: la del usuario si usa zonas
     * horarias en la base y la tiene elegida; si no, la del servidor. `rules`: desde hace dos años hasta dentro de cuatro, la
     * primera con el desfase al empezar y las demás, cada cambio de hora; en segundos respecto de UTC.
     *
     * @return array{name: string, rules: list<array{at: string, offset: int}>}|null
     */
    private static function timezone(): ?array
    {
        /** @var \DBmysql $DB */
        global $DB;

        $name = (string) ($_SESSION['glpitimezone'] ?? '0');
        if (!$DB->use_timezones || $name === '0' || $name === '') {
            $name = date_default_timezone_get();
        }
        try {
            $zone = new \DateTimeZone($name);
        } catch (\Throwable) {
            return null;
        }
        $rules = [];
        foreach ($zone->getTransitions(time() - 2 * 365 * 86400, time() + 4 * 365 * 86400) as $t) {
            $rules[] = ['at' => gmdate('Y-m-d\TH:i:s\Z', $t['ts']), 'offset' => (int) $t['offset']];
        }

        return ['name' => $name, 'rules' => $rules];
    }
}
