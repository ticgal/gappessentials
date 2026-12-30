<?php

declare(strict_types=1);

namespace GlpiPlugin\Gappessentials;

use Group;
use Session;
use Ticket;

/**
 * E4: crear un ticket como lo hace el formulario de GLPI para un Self-Service, y reintentable sin duplicar.
 *
 * Por qué no basta `POST /Assistance/Ticket` nativo (medido en 12.0.3): crea el ticket, pero **no pone al solicitante**
 * (`Ticket::add()` no lo hace solo; el que crea sigue viéndolo por ser quien lo grabó, no por ser solicitante), no valida la
 * categoría contra lo que el formulario ofrece, no aplica la plantilla de la categoría ni acepta ficheros, y un reintento
 * tras un corte duplica el ticket.
 */
final class TicketCreation
{
    /**
     * @param array<string, mixed> $params
     * @param array{names: list<string>, prefixes: list<string>, original_names: list<string>, errors: list<string>} $files
     * @return array{id: int, entity: array{id: int}}
     */
    public static function create(array $params, array $files): array
    {
        if (!Ticket::canCreate()) {
            throw ApiProblem::forbidden();
        }
        if ($files['errors'] !== []) {
            throw self::invalid('file', implode(' ', $files['errors']));
        }

        $content = is_string($params['content'] ?? null) ? trim($params['content']) : '';
        if ($content === '') {
            throw self::invalid('content', 'required');
        }
        $type = filter_var($params['type'] ?? Ticket::INCIDENT_TYPE, FILTER_VALIDATE_INT);
        if (!in_array($type, [Ticket::INCIDENT_TYPE, Ticket::DEMAND_TYPE], true)) {
            throw self::invalid('type', 'expected 1 or 2');
        }
        $entity = array_key_exists('entity', $params) ? filter_var($params['entity'], FILTER_VALIDATE_INT) : (int) $_SESSION['glpiactive_entity'];
        if ($entity === false) {
            throw self::invalid('entity', 'expected an id');
        }
        if (!Session::haveAccessToEntity($entity)) {
            throw ApiProblem::notFound();
        }
        $urgency = filter_var($params['urgency'] ?? 3, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 5]]);
        if ($urgency === false) {
            throw self::invalid('urgency', 'expected 1 to 5');
        }
        $category = (int) ($params['category'] ?? 0);
        $location = (int) ($params['location'] ?? 0);
        if (!TicketOptions::offers('category', $category, $type, $entity)) {
            throw self::invalid('category', 'not offered');
        }
        if (!TicketOptions::offers('location', $location, $type, $entity)) {
            throw self::invalid('location', 'not offered');
        }

        $input = [
            'entities_id'         => $entity,
            'type'                => $type,
            'name'                => trim((string) ($params['name'] ?? '')),
            'content'             => $content,
            'itilcategories_id'   => $category,
            'locations_id'        => $location,
            'urgency'             => $urgency,
            // `Ticket::add()` no lo pone solo (medido): quien abre el formulario es el solicitante.
            '_users_id_requester' => (int) Session::getLoginUserID(),
        ];
        if (Config::appRequestType() > 0) {
            $input['requesttypes_id'] = Config::appRequestType();
        }

        $groups = array_values(array_unique(array_map('intval', (array) ($params['assigned_groups'] ?? []))));
        if ($groups !== []) {
            if (!Session::haveRight(Ticket::$rightname, Ticket::ASSIGN)) {
                throw ApiProblem::forbidden();
            }
            foreach ($groups as $group) {
                $g = new Group();
                if (!$g->getFromDB($group) || (int) $g->fields['is_assign'] !== 1 || !Session::haveAccessToEntity((int) $g->fields['entities_id'], (bool) $g->fields['is_recursive'])) {
                    throw self::invalid('assigned_groups', 'not assignable');
                }
            }
            $input['_groups_id_assign'] = $groups;
        }

        // La plantilla que el núcleo usaría: su id va en `_tickettemplate`. El núcleo solo comprueba los campos obligatorios
        // **presentes** en la entrada, así que se mandan siempre los cinco que la app puede rellenar, aunque vacíos.
        $template = (new Ticket())->getITILTemplateToUse(0, $type, $category, $entity);
        if ((int) $template->getID() > 0) {
            $input['_tickettemplate'] = (int) $template->getID();
        }
        if ($files['names'] !== []) {
            $input['_filename'] = $files['names'];
            $input['_prefix_filename'] = $files['prefixes'];
        }

        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
        $ticket = new Ticket();
        $id = $ticket->add($input);
        $messages = $_SESSION['MESSAGE_AFTER_REDIRECT'][ERROR] ?? [];
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
        if ($id === false) {
            // El núcleo dice por qué solo como mensaje de sesión, en el idioma del usuario.
            throw new ApiProblem(400, 'ERROR_TICKET_NOT_CREATED', $messages === [] ? __('GLPI could not create the ticket', 'gappessentials') : implode("\n", array_map('strval', $messages)));
        }

        return ['id' => (int) $id, 'entity' => ['id' => (int) $ticket->fields['entities_id']]];
    }

    /**
     * Ejecuta [create] una sola vez por `(usuario, request_id)`. La exclusión entre dos envíos simultáneos la da `GET_LOCK` de MySQL (sin espera);
     * el id resultante se guarda un día en la caché de GLPI. Sin tabla: si la caché se vacía entre dos intentos puede duplicarse, como en Gapp 3.
     *
     * @param callable(): array{id: int, entity: array{id: int}} $create
     * @return array{id: int, entity: array{id: int}, replayed: bool}
     */
    public static function once(mixed $request_id, callable $create): array
    {
        /** @var \DBmysql $DB */
        global $DB, $GLPI_CACHE;

        if (!is_string($request_id) || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $request_id) !== 1) {
            throw self::invalid('request_id', 'expected a UUID');
        }
        // `GET_LOCK` admite 64 caracteres, con el prefijo `glpi.` que pone GLPI: un resumen y no el UUID entero.
        $key = 'gapp_' . md5((int) Session::getLoginUserID() . ':' . strtolower($request_id));
        if (!$DB->getLock($key)) {
            throw new ApiProblem(409, 'ERROR_TICKET_SUBMISSION_IN_PROGRESS', __('This ticket is still being created', 'gappessentials'));
        }
        try {
            $done = $GLPI_CACHE->get($key);
            if (is_array($done) && isset($done['id'])) {
                return $done + ['replayed' => true];
            }
            $result = $create();
            $GLPI_CACHE->set($key, $result, 86400);

            return $result + ['replayed' => false];
        } finally {
            $DB->releaseLock($key);
        }
    }

    private static function invalid(string $name, string $reason): ApiProblem
    {
        return new ApiProblem(400, 'ERROR_INVALID_PARAMETER', $name . ': ' . $reason);
    }
}
