<?php

declare(strict_types=1);

namespace GlpiPlugin\Gappessentials;

use Change;
use Change_Item;
use Change_Problem;
use Change_Ticket;
use CommonITILObject;
use CommonITILValidation;
use Contract;
use Entity;
use Item_Problem;
use Item_Ticket;
use Problem;
use Problem_Problem;
use Problem_Ticket;
use Session;
use Ticket;
use Ticket_Contract;
use Ticket_Ticket;

/** E5: todo lo que cuelga de un ítem y la v2 nativa no da, en una sola lectura (ESSENTIALS_API §3, E5). */
final class Related
{
    /** @return array<string, mixed> */
    public static function of(CommonITILObject $item): array
    {
        $central = ItilItem::isCentral();

        return [
            'documents'    => Documents::listFor($item),
            'validations'  => self::validations($item),
            'satisfaction' => $item instanceof Problem ? null : Satisfaction::of($item),
            'linked'       => self::linked($item),
            'items'        => $central ? self::items($item) : null,
            'contracts'    => $central && $item instanceof Ticket ? self::contracts($item) : null,
            'time_to_own'  => $item instanceof Ticket ? self::timeToOwn($item) : null,
            'pending_reason' => self::pendingReason($item),
            'analysis'     => $central && ($item instanceof Change || $item instanceof Problem) ? self::analysis($item) : null,
        ] + Actors::of($item);
    }

    /** @return list<array<string, mixed>>|null */
    private static function validations(CommonITILObject $item): ?array
    {
        /** @var \DBmysql $DB */
        global $DB;

        $class = $item::class . 'Validation';
        if (!class_exists($class)) {
            return null;
        }
        $all = $class::canView();
        $entity = (int) $item->fields['entities_id'];
        $out = [];
        foreach ($DB->request(['FROM' => $class::getTable(), 'WHERE' => [$class::$items_id => $item->getID()], 'ORDER' => 'id']) as $row) {
            $v = new $class();
            $v->getFromDB((int) $row['id']);
            $mine = $v->canAnswer();
            if (!$all && !$mine) {
                continue;
            }
            $out[] = self::validation($v, $entity, $mine);
        }

        return $out;
    }

    /** @return array<string, mixed> La forma de `validations` de E5; también la respuesta de E11. */
    public static function validation(CommonITILValidation $v, int $entity, ?bool $canAnswer = null): array
    {
        $f = $v->fields;
        $answer = $canAnswer ?? $v->canAnswer();

        return [
            'id'                      => (int) $f['id'],
            'status'                  => (int) $f['status'],
            'requester'               => ItilItem::person((int) $f['users_id'], $entity, true),
            'approver'                => ItilItem::person((int) $f['users_id_validate'], $entity, true),
            'requested_approver_type' => (string) $f['itemtype_target'],
            'requested_approver_id'   => (int) $f['items_id_target'],
            'submission_comment'      => $f['comment_submission'] !== '' ? $f['comment_submission'] : null,
            'approval_comment'        => ($f['comment_validation'] ?? '') !== '' ? $f['comment_validation'] : null,
            'submission_date'         => ItilItem::iso($f['submission_date'] ?? null),
            'approval_date'           => ItilItem::iso($f['validation_date'] ?? null),
            'can_answer'              => $answer && (int) $f['status'] === CommonITILValidation::WAITING,
        ];
    }

    /** @return list<array<string, mixed>> */
    private static function linked(CommonITILObject $item): array
    {
        /** @var \DBmysql $DB */
        global $DB;

        $rows = [];
        if ($item instanceof Ticket) {
            foreach ($DB->request(['FROM' => Ticket_Ticket::getTable(), 'WHERE' => ['OR' => ['tickets_id_1' => $item->getID(), 'tickets_id_2' => $item->getID()]], 'ORDER' => 'id']) as $r) {
                $inverted = (int) $r['tickets_id_2'] === $item->getID();
                $rows[] = ['Ticket', (int) ($inverted ? $r['tickets_id_1'] : $r['tickets_id_2']), (int) $r['link'], $inverted];
            }
            foreach ($DB->request(['FROM' => Change_Ticket::getTable(), 'WHERE' => ['tickets_id' => $item->getID()], 'ORDER' => 'id']) as $r) {
                $rows[] = ['Change', (int) $r['changes_id'], 1, false];
            }
            if (Problem::canView()) {
                foreach ($DB->request(['FROM' => Problem_Ticket::getTable(), 'WHERE' => ['tickets_id' => $item->getID()], 'ORDER' => 'id']) as $r) {
                    $rows[] = ['Problem', (int) $r['problems_id'], 1, false];
                }
            }
        } elseif ($item instanceof Change) {
            foreach ($DB->request(['FROM' => Change_Ticket::getTable(), 'WHERE' => ['changes_id' => $item->getID()], 'ORDER' => 'id']) as $r) {
                $rows[] = ['Ticket', (int) $r['tickets_id'], 1, false];
            }
            foreach ($DB->request(['FROM' => 'glpi_changes_changes', 'WHERE' => ['OR' => ['changes_id_1' => $item->getID(), 'changes_id_2' => $item->getID()]], 'ORDER' => 'id']) as $r) {
                $inverted = (int) $r['changes_id_2'] === $item->getID();
                $rows[] = ['Change', (int) ($inverted ? $r['changes_id_1'] : $r['changes_id_2']), (int) $r['link'], $inverted];
            }
            if (Problem::canView()) {
                foreach ($DB->request(['FROM' => Change_Problem::getTable(), 'WHERE' => ['changes_id' => $item->getID()], 'ORDER' => 'id']) as $r) {
                    $rows[] = ['Problem', (int) $r['problems_id'], 1, false];
                }
            }
        } elseif ($item instanceof Problem) {
            foreach ($DB->request(['FROM' => Problem_Ticket::getTable(), 'WHERE' => ['problems_id' => $item->getID()], 'ORDER' => 'id']) as $r) {
                $rows[] = ['Ticket', (int) $r['tickets_id'], 1, false];
            }
            foreach ($DB->request(['FROM' => Change_Problem::getTable(), 'WHERE' => ['problems_id' => $item->getID()], 'ORDER' => 'id']) as $r) {
                $rows[] = ['Change', (int) $r['changes_id'], 1, false];
            }
            foreach ($DB->request(['FROM' => Problem_Problem::getTable(), 'WHERE' => ['OR' => ['problems_id_1' => $item->getID(), 'problems_id_2' => $item->getID()]], 'ORDER' => 'id']) as $r) {
                $inverted = (int) $r['problems_id_2'] === $item->getID();
                $rows[] = ['Problem', (int) ($inverted ? $r['problems_id_1'] : $r['problems_id_2']), (int) $r['link'], $inverted];
            }
        }
        $out = [];
        foreach ($rows as [$type, $id, $link, $inverted]) {
            $other = match ($type) {
                'Ticket'  => new Ticket(),
                'Change'  => new Change(),
                default   => new Problem(),
            };
            $visible = $other->getFromDB($id) && $other->canViewItem();
            $out[] = [
                'itemtype' => $type,
                'id'       => $id,
                'name'     => $visible ? (string) $other->fields['name'] : null,
                'status'   => $visible ? (int) $other->fields['status'] : null,
                'link'     => $link,
                'inverted' => $inverted,
                'access'   => $visible ? 'visible' : 'forbidden',
                'entity'   => $visible ? (int) $other->fields['entities_id'] : null,
            ];
        }

        return $out;
    }

    /** @return list<array<string, mixed>> */
    private static function items(CommonITILObject $item): array
    {
        /** @var \DBmysql $DB */
        global $DB;

        $table = match (true) {
            $item instanceof Ticket  => Item_Ticket::getTable(),
            $item instanceof Problem => Item_Problem::getTable(),
            default                  => Change_Item::getTable(),
        };
        $key = $item::getForeignKeyField();
        $out = [];
        foreach ($DB->request(['FROM' => $table, 'WHERE' => [$key => $item->getID()], 'ORDER' => 'id']) as $r) {
            $o = getItemForItemtype((string) $r['itemtype']);
            if ($o && $o->getFromDB((int) $r['items_id']) && $o->can((int) $r['items_id'], READ)) {
                $out[] = ['itemtype' => (string) $r['itemtype'], 'id' => (int) $r['items_id'], 'name' => (string) ($o->fields['name'] ?? '')];
            }
        }

        return $out;
    }

    /** @return list<array<string, mixed>> */
    private static function contracts(Ticket $item): array
    {
        /** @var \DBmysql $DB */
        global $DB;

        $out = [];
        foreach ($DB->request(['FROM' => Ticket_Contract::getTable(), 'WHERE' => ['tickets_id' => $item->getID()], 'ORDER' => 'id']) as $r) {
            $c = new Contract();
            if (!$c->getFromDB((int) $r['contracts_id']) || !$c->can((int) $r['contracts_id'], READ)) {
                continue;
            }
            $f = $c->fields;
            $out[] = [
                'id'              => (int) $f['id'],
                'name'            => (string) $f['name'],
                'number'          => ($f['num'] ?? '') !== '' ? $f['num'] : null,
                'type'            => ['name' => (string) \Dropdown::getDropdownName('glpi_contracttypes', (int) $f['contracttypes_id'])],
                'entity'          => ['name' => (string) \Dropdown::getDropdownName('glpi_entities', (int) $f['entities_id'])],
                'begin_date'      => $f['begin_date'] ?: null,
                'duration'        => (int) $f['duration'],
                'end_date'        => $f['begin_date'] ? date('Y-m-d', strtotime($f['begin_date'] . ' +' . (int) $f['duration'] . ' months -1 day')) : null,
                'expiration_date' => null,
                'renewal'         => [0 => 'none', 1 => 'tacit', 2 => 'express'][(int) $f['renewal']] ?? 'none',
                'notice'          => (int) $f['notice'],
                'comment'         => ($f['comment'] ?? '') !== '' ? $f['comment'] : null,
            ];
        }

        return $out;
    }

    /**
     * El motivo de espera del ítem (el que GLPI guarda para el propio ítem cuando pasa a «En espera»); `null` si no está en
     * espera o no tiene motivo. La v2 nativa no lo da, y Gapp 3 lo enseñaba también a un Self-Service.
     *
     * @return array{name: string, since: ?string}|null
     */
    private static function pendingReason(CommonITILObject $item): ?array
    {
        /** @var \DBmysql $DB */
        global $DB;

        if ((int) $item->fields['status'] !== CommonITILObject::WAITING) {
            return null;
        }
        $row = $DB->request([
            'SELECT'    => ['glpi_pendingreasons.name'],
            'FROM'      => \PendingReason_Item::getTable(),
            'INNER JOIN' => [\PendingReason::getTable() => ['FKEY' => [\PendingReason_Item::getTable() => 'pendingreasons_id', \PendingReason::getTable() => 'id']]],
            'WHERE'     => ['itemtype' => $item::class, 'items_id' => $item->getID()],
            'ORDER'     => [\PendingReason_Item::getTable() . '.id DESC'],
            'LIMIT'     => 1,
        ])->current();
        if (!$row) {
            return null;
        }
        $since = $item->fields['begin_waiting_date'] ?? null;

        return ['name' => (string) $row['name'], 'since' => $since ? ItilItem::iso($since) : null];
    }

    /**
     * Los textos de análisis que la v2 nativa no da y Gapp 3 enseñaba a un técnico. Solo lectura; los vacíos salen como `''`.
     * Un cambio: impacto, lista de control y los planes. Un problema: impacto, causas y síntomas.
     *
     * @return array<string, string>
     */
    private static function analysis(Change|Problem $item): array
    {
        $f = $item->fields;
        if ($item instanceof Problem) {
            return [
                'impact'   => (string) ($f['impactcontent'] ?? ''),
                'cause'    => (string) ($f['causecontent'] ?? ''),
                'symptoms' => (string) ($f['symptomcontent'] ?? ''),
            ];
        }

        return [
            'impact'       => (string) ($f['impactcontent'] ?? ''),
            'control_list' => (string) ($f['controlistcontent'] ?? ''),
            'rollout_plan' => (string) ($f['rolloutplancontent'] ?? ''),
            'backout_plan' => (string) ($f['backoutplancontent'] ?? ''),
            'checklist'    => (string) ($f['checklistcontent'] ?? ''),
        ];
    }

    /** El plazo de primera atención; `null` si no lo hay o la plantilla lo oculta. */
    private static function timeToOwn(Ticket $item): ?string
    {
        $date = $item->fields['time_to_own'] ?? null;
        if ($date === null || $date === '') {
            return null;
        }
        $template = $item->getITILTemplateToUse(0, (int) $item->fields['type'], (int) $item->fields['itilcategories_id'], (int) $item->fields['entities_id']);
        if ($template->isHiddenField('time_to_own')) {
            return null;
        }

        return ItilItem::iso($date);
    }
}
