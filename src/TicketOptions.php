<?php

declare(strict_types=1);

namespace GlpiPlugin\Gappessentials;

use Entity;
use ITILCategory;
use Location;
use Session;
use Ticket;

/**
 * E3: lo que el formulario de GLPI ofrece para elegir categoría y ubicación, que la v2 nativa da con 403 a un Self-Service
 * (`/Dropdowns/ITILCategory` y `/Dropdowns/Location` piden el derecho de listas desplegables; medido en 12.0.3).
 *
 * Solo los dos campos que la app necesita: el resto de `TicketOptions` de Xtended (actores, elementos, tipos de origen) no se porta.
 */
final class TicketOptions
{
    /**
     * @return array{items: list<array<string, mixed>>, more: bool}
     */
    public static function of(string $field, int $type, int $entity, string $filter, int $page, int $limit): array
    {
        /** @var \DBmysql $DB */
        global $DB;

        $is_category = $field === 'category';
        $table = $is_category ? ITILCategory::getTable() : Location::getTable();
        $class = $is_category ? ITILCategory::class : Location::class;

        $where = [];
        if ($is_category) {
            // Las categorías de la entidad y sus ancestros (si son recursivas), como el formulario.
            $where += getEntitiesRestrictCriteria($table, '', $entity, true);
            $where[$type === Ticket::DEMAND_TYPE ? 'is_request' : 'is_incident'] = 1;
            if (Session::getCurrentInterface() === 'helpdesk') {
                $where['is_helpdeskvisible'] = 1;
            }
        } else {
            // Las de la entidad y sus hijas.
            $where += getEntitiesRestrictCriteria($table, '', getSonsOf('glpi_entities', $entity), true);
        }
        if ($filter !== '') {
            $where['completename'] = ['LIKE', '%' . addcslashes($filter, '%_\\') . '%'];
        }

        $rows = $DB->request([
            'SELECT' => ['id', 'name', 'completename', 'level', $is_category ? 'itilcategories_id' : 'locations_id'],
            'FROM'   => $table,
            'WHERE'  => $where,
            'ORDER'  => 'completename ASC',
            'START'  => ($page - 1) * $limit,
            'LIMIT'  => $limit + 1,
        ]);

        $items = [];
        foreach ($rows as $row) {
            $parent = (int) $row[$is_category ? 'itilcategories_id' : 'locations_id'];
            $items[] = [
                'itemtype' => $class,
                'id'       => (int) $row['id'],
                'name'     => (string) $row['name'],
                'group'    => $parent > 0 ? (string) \Dropdown::getDropdownName($table, $parent) : null,
                'level'    => (int) $row['level'],
                'path'     => (string) $row['completename'],
            ];
        }
        $more = count($items) > $limit;

        return ['items' => array_slice($items, 0, $limit), 'more' => $more];
    }

    /** ¿Existe la categoría `$id` y sale en E3 para ese tipo y entidad? */
    public static function offers(string $field, int $id, int $type, int $entity): bool
    {
        if ($id === 0) {
            return true;
        }
        $all = self::of($field, $type, $entity, '', 1, 100000);
        foreach ($all['items'] as $item) {
            if ($item['id'] === $id) {
                return true;
            }
        }

        return false;
    }
}
