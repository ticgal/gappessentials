<?php

declare(strict_types=1);

namespace GlpiPlugin\Gappessentials;

use Change;
use CommonITILActor;
use Glpi\Api\HL\Controller\ITILController;
use Glpi\Api\HL\Doc;
use Glpi\DBAL\QuerySubQuery;
use GlpiPlugin\Gappessentials\Api\Hl\ApiVersion;
use Problem;
use Ticket;

/**
 * Seis propiedades de esquema para filtrar tickets, cambios y problemas por actor (ESSENTIALS_API §6): `gapp_{requester,assigned,observer}_{users,groups}`.
 *
 * La v2 nativa no puede decir «los asignados a mí»: `team` es un campo calculado después de la consulta y filtrar por él da 500. Se añade, con el gancho
 * `redefine_api_schemas`, una propiedad **unida**: un array de objetos `{id, name}` con `x-join` y `ref-join`, que es lo que usa el núcleo para los grupos de un activo.
 *
 * **La forma importa y es la de Xtended** (`gapp_assigned_users.id==7`, con `.id`): la app ya escribe así. Una propiedad entera (`gapp_assigned_users==7`) no casa con
 * `.id`, y el núcleo **ignora en silencio** el filtro de un camino que no existe: «asignados a mí» devolvía todos los tickets, medido en 12.0.3 con la app. Dentro
 * de un grupo con paréntesis, una propiedad entera da 500.
 *
 * Dos cosas que debe saber quien filtre: `gapp_assigned_users.id!=7` es «tiene algún asignado distinto de 7», no «no asignado a 7» (la condición se aplica a cada fila unida);
 * y los nombres vienen en cada ticket de la lista (un actor que solo existe por correo, `users_id` 0, se deja fuera con una subconsulta).
 */
final class ActorFilters
{
    /** @var array<string, array{0: string, 1: 'users'|'groups', 2: string, 3: int, 4: string}> */
    private const PROPERTIES = [
        'gapp_requester_users'  => ['glpi_users', 'users', 'users_id', CommonITILActor::REQUESTER, 'User'],
        'gapp_assigned_users'   => ['glpi_users', 'users', 'users_id', CommonITILActor::ASSIGN, 'User'],
        'gapp_observer_users'   => ['glpi_users', 'users', 'users_id', CommonITILActor::OBSERVER, 'User'],
        'gapp_requester_groups' => ['glpi_groups', 'groups', 'groups_id', CommonITILActor::REQUESTER, 'Group'],
        'gapp_assigned_groups'  => ['glpi_groups', 'groups', 'groups_id', CommonITILActor::ASSIGN, 'Group'],
        'gapp_observer_groups'  => ['glpi_groups', 'groups', 'groups_id', CommonITILActor::OBSERVER, 'Group'],
    ];

    /** @var array<class-string, array{users: string, groups: string, fkey: string}> */
    private const LINKS = [
        Ticket::class => ['users' => 'glpi_tickets_users', 'groups' => 'glpi_groups_tickets', 'fkey' => 'tickets_id'],
        Change::class => ['users' => 'glpi_changes_users', 'groups' => 'glpi_changes_groups', 'fkey' => 'changes_id'],
        Problem::class => ['users' => 'glpi_problems_users', 'groups' => 'glpi_groups_problems', 'fkey' => 'problems_id'],
    ];

    /**
     * Gancho `redefine_api_schemas`.
     *
     * @param array{controller: class-string, schemas: array<string, array<string, mixed>>} $params
     * @return array{controller: class-string, schemas: array<string, array<string, mixed>>}
     */
    public static function redefine(array $params): array
    {
        if ($params['controller'] !== ITILController::class) {
            return $params;
        }
        foreach (self::LINKS as $itemtype => $links) {
            if (!isset($params['schemas'][$itemtype]['properties'])) {
                continue;
            }
            foreach (self::PROPERTIES as $name => [$table, $kind, $fkey, $type, $schema]) {
                $params['schemas'][$itemtype]['properties'][$name] = [
                    'x-version-introduced' => ApiVersion::INTRODUCED,
                    'x-version-removed'    => ApiVersion::REMOVED,
                    'type'                 => Doc\Schema::TYPE_ARRAY,
                    'readOnly'             => true,
                    'items'                => [
                        'type'          => Doc\Schema::TYPE_OBJECT,
                        'x-full-schema' => $schema,
                        'x-join'        => [
                            'table'    => $table,
                            'fkey'     => $fkey,
                            'field'    => 'id',
                            'ref-join' => [
                                'table'     => $links[$kind],
                                'fkey'      => 'id',
                                'field'     => $links['fkey'],
                                // Solo filas cuyo usuario o grupo existe. Una subconsulta y no `['>', 0]`: el núcleo antepone el alias a cada clave
                                // de un array anidado en la condición de una unión, así que solo sobreviven un escalar o un objeto (`Search::getJoins()`).
                                'condition' => ['type' => $type, $fkey => new QuerySubQuery(['SELECT' => 'id', 'FROM' => $table])],
                            ],
                        ],
                        'properties'    => [
                            'id'   => ['type' => Doc\Schema::TYPE_INTEGER, 'format' => Doc\Schema::FORMAT_INTEGER_INT64],
                            'name' => ['type' => Doc\Schema::TYPE_STRING],
                        ],
                    ],
                ];
            }
            $params['schemas'][$itemtype]['properties']['gapp_pending_reason'] = self::pendingReason($itemtype);
        }

        return $params;
    }

    /**
     * `gapp_pending_reason`: el motivo de espera del propio ítem (`glpi_pendingreasons_items` con su `itemtype`), **dentro de la lista** y en la misma petición que
     * ella: un array de `{id, name}` (vacío si no hay). Lo usa la tarjeta de la lista, para no pedir E5 una vez por ticket. Es una propiedad unida, como las de actor, y no
     * una ruta nueva. Una fila vieja de un ítem que ya no está en espera puede salir: quien la lea mira antes el estado.
     *
     * @param class-string $itemtype
     * @return array<string, mixed>
     */
    private static function pendingReason(string $itemtype): array
    {
        return [
            'x-version-introduced' => ApiVersion::INTRODUCED,
            'x-version-removed'    => ApiVersion::REMOVED,
            'type'                 => Doc\Schema::TYPE_ARRAY,
            'readOnly'             => true,
            'items'                => [
                'type'          => Doc\Schema::TYPE_OBJECT,
                'x-full-schema' => 'PendingReason',
                'x-join'        => [
                    'table'    => 'glpi_pendingreasons',
                    'fkey'     => 'pendingreasons_id',
                    'field'    => 'id',
                    'ref-join' => [
                        'table'     => 'glpi_pendingreasons_items',
                        'fkey'      => 'id',
                        'field'     => 'items_id',
                        'condition' => ['itemtype' => $itemtype],
                    ],
                ],
                'properties'    => [
                    'id'   => ['type' => Doc\Schema::TYPE_INTEGER, 'format' => Doc\Schema::FORMAT_INTEGER_INT64],
                    'name' => ['type' => Doc\Schema::TYPE_STRING],
                ],
            ],
        ];
    }
}
