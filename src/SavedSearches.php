<?php

declare(strict_types=1);

namespace GlpiPlugin\Gappessentials;

use Search;
use SavedSearch;
use Session;

/** Las búsquedas guardadas que el usuario ve (E8) y su resultado (E9), ejecutadas por el motor de búsqueda de GLPI. */
final class SavedSearches
{
    /** Lo que ve el usuario: las suyas privadas y, con derecho de lectura, las públicas de sus entidades (la regla de `SavedSearch::getMine`). */
    private static function visible(string $itemtype): array
    {
        $t = SavedSearch::getTable();
        $own = [$t . '.is_private' => 1, $t . '.users_id' => (int) Session::getLoginUserID()];
        $restrict = Session::haveRight(SavedSearch::$rightname, READ) ? ['OR' => [$own, [$t . '.is_private' => 0]]] : $own;

        return [$t . '.itemtype' => $itemtype] + $restrict + getEntitiesRestrictCriteria($t, '', '', true);
    }

    /**
     * Sin el derecho de ver la lista de esa clase (un Self-Service no tiene `change` ni `problem`), ni se lista ni se ejecuta: 403.
     * La clase la restringe la ruta (`Ticket|Change|Problem`); esto es el cinturón.
     */
    private static function assertCanList(string $itemtype): void
    {
        if (!in_array($itemtype, ['Ticket', 'Change', 'Problem'], true) || !$itemtype::canView()) {
            throw ApiProblem::forbidden();
        }
    }

    /** @return array{saved_searches: list<array<string, mixed>>} */
    public static function list(string $itemtype): array
    {
        /** @var \DBmysql $DB */
        global $DB;

        self::assertCanList($itemtype);

        $t = SavedSearch::getTable();
        $u = 'glpi_savedsearches_users';
        $out = [];
        foreach ($DB->request([
            'SELECT'    => [$t . '.*', $u . '.id AS default_id'],
            'FROM'      => $t,
            'LEFT JOIN' => [$u => ['ON' => [$u => 'savedsearches_id', $t => 'id', ['AND' => [$u . '.users_id' => (int) Session::getLoginUserID()]]]]],
            'WHERE'     => self::visible($itemtype),
            'ORDER'     => [$t . '.name'],
        ]) as $row) {
            $reason = self::reason($row);
            $out[] = [
                'id'         => (int) $row['id'],
                'name'       => (string) $row['name'],
                'is_private' => (int) $row['is_private'] === 1,
                'is_default' => $row['default_id'] !== null,
                'is_mine'    => (int) $row['users_id'] === (int) Session::getLoginUserID(),
                'runnable'   => $reason === null,
                'reason'     => $reason,
            ];
        }

        return ['saved_searches' => $out];
    }

    /** Por qué una búsqueda no se puede ejecutar aquí; `null` si se puede. */
    private static function reason(array $row): ?string
    {
        parse_str((string) $row['query'], $q);
        if (!class_exists((string) $row['itemtype']) || (int) $row['type'] !== SavedSearch::SEARCH || $q === []) {
            return 'broken';
        }
        if (!empty($q['is_deleted'])) {
            return 'trash';
        }
        if (!isset($q['criteria']) || !is_array($q['criteria'])) {
            return 'legacy_format';
        }
        foreach ($q['criteria'] as $c) {
            if (is_array($c) && (!empty($c['meta']) || isset($c['itemtype'])) && strtoupper((string) ($c['link'] ?? 'AND')) === 'OR') {
                return 'asset_criterion_with_or';
            }
        }

        return null;
    }

    /** @return array{id: int, name: string, start: int, total: int, ids: list<int>} */
    public static function run(string $itemtype, int $id, int $start, int $limit): array
    {
        /** @var \DBmysql $DB */
        global $DB;

        self::assertCanList($itemtype);
        $t = SavedSearch::getTable();
        $row = $DB->request(['FROM' => $t, 'WHERE' => [$t . '.id' => $id] + self::visible($itemtype)])->current();
        if (!$row) {
            throw ApiProblem::notFound();
        }
        if (($reason = self::reason($row)) !== null) {
            throw new ApiProblem(409, 'ERROR_GAPP_SAVED_SEARCH_NOT_RUNNABLE', $reason);
        }
        parse_str((string) $row['query'], $params);
        unset($params['savedsearches_id'], $params['reset']);
        $params['start'] = $start;
        $params['list_limit'] = $limit;
        $params['silent_validation'] = true;
        $data = Search::prepareDatasForSearch($itemtype, $params, [2]);
        Search::constructSQL($data);
        Search::constructData($data);
        $ids = [];
        foreach ($data['data']['rows'] ?? [] as $r) {
            $ids[] = (int) ($r['id'] ?? $r['raw']['id'] ?? 0);
        }

        return ['id' => $id, 'name' => (string) $row['name'], 'start' => $start, 'total' => (int) ($data['data']['totalcount'] ?? 0), 'ids' => array_values(array_filter($ids))];
    }
}
