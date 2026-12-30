<?php

declare(strict_types=1);

namespace GlpiPlugin\Gappessentials;

use CommonITILActor;
use CommonITILObject;
use Dropdown;
use Group;
use Session;

/** Los actores de un ítem y lo que el usuario puede hacer con ellos: `actors` y `roles` de E5 y la respuesta de E14. */
final class Actors
{
    /** Papel del contrato → tipo de GLPI. */
    public const ROLES = ['requester' => CommonITILActor::REQUESTER, 'observer' => CommonITILActor::OBSERVER, 'assign' => CommonITILActor::ASSIGN];

    /** @return array{actors: array<string, list<array<string, mixed>>>, roles: array<string, array<string, bool>>} */
    public static function of(CommonITILObject $item): array
    {
        $item->getFromDB($item->getID()); // relee: `users` y `groups` se cargan con el ítem y E14 los cambia
        $entity = (int) $item->fields['entities_id'];
        $actors = [];
        foreach (self::ROLES as $name => $type) {
            $list = [];
            foreach ($item->getUsers($type) as $row) {
                $uid = (int) $row['users_id'];
                $email = (string) ($row['alternative_email'] ?? '');
                if ($uid === 0 && $email === '') {
                    continue;
                }
                $list[] = [
                    'type'  => 'User',
                    'id'    => $uid,
                    'name'  => $uid > 0 ? ItilItem::userName($uid, $entity, $name === 'assign') : '',
                    'email' => $email !== '' ? $email : null,
                ];
            }
            foreach ($item->getGroups($type) as $row) {
                $gid = (int) $row['groups_id'];
                $list[] = ['type' => 'Group', 'id' => $gid, 'name' => (string) Dropdown::getDropdownName('glpi_groups', $gid), 'email' => null];
            }
            foreach ($item->getSuppliers($type) as $row) {
                $sid = (int) $row['suppliers_id'];
                $list[] = ['type' => 'Supplier', 'id' => $sid, 'name' => (string) Dropdown::getDropdownName('glpi_suppliers', $sid), 'email' => null];
            }
            $actors[$name] = $list;
        }

        return ['actors' => $actors, 'roles' => self::roles($item)];
    }

    /** @return array<string, array<string, bool>> `edit`, `me`, `users`, `groups`, `required` por papel. */
    public static function roles(CommonITILObject $item): array
    {
        $none = ['edit' => false, 'me' => false, 'users' => false, 'groups' => false, 'required' => false];
        $roles = ['requester' => $none, 'observer' => $none, 'assign' => $none];
        if (!ItilItem::isCentral()) {
            return $roles;
        }
        $open = !$item->isDeleted() && !$item->isClosed();
        $update = $open && $item->canUpdateItem();
        foreach (['requester', 'observer'] as $role) {
            $roles[$role] = ['edit' => $update, 'me' => false, 'users' => $update, 'groups' => $update, 'required' => false];
        }
        $assign = $item->canAssign();
        $roles['assign'] = [
            'edit'     => $assign,
            'me'       => !$assign && $item->canAssignToMe(),
            'users'    => $assign,
            'groups'   => $assign,
            'required' => false,
        ];

        return $roles;
    }

    /**
     * E14: cambia los actores de un papel. Devuelve nada; quien llama relee con [of].
     *
     * @param list<array{type: string, id: int}> $add
     * @param list<array{type: string, id: int}> $remove
     */
    public static function change(CommonITILObject $item, string $role, array $add, array $remove): void
    {
        if (!isset(self::ROLES[$role])) {
            throw ApiProblem::invalid('role: expected requester, observer or assign');
        }
        if ($add === [] && $remove === []) {
            throw ApiProblem::invalid('add/remove: at least one');
        }
        if (!ItilItem::isCentral()) {
            throw ApiProblem::forbidden();
        }
        $type = self::ROLES[$role];
        $me = (int) Session::getLoginUserID();

        // Asignarse a uno mismo sin ASSIGN: el atajo de GLPI (`_itil_assign`), con el derecho `OWN`.
        $onlyMe = $role === 'assign' && $remove === [] && count($add) === 1 && $add[0]['type'] === 'User' && $add[0]['id'] === $me;
        if ($onlyMe && !$item->canAssign()) {
            if (!$item->canAssignToMe()) {
                throw ApiProblem::forbidden();
            }
            $input = ['id' => $item->getID(), '_itil_assign' => ['_type' => 'user', 'users_id' => $me, 'use_notification' => 1]];
            if (!$item->update($input)) {
                throw new ApiProblem(409, 'ERROR_ACTORS_NOT_SAVED', self::sessionError());
            }

            return;
        }

        $allowed = $role === 'assign' ? $item->canAssign() : (!$item->isDeleted() && !$item->isClosed() && $item->canUpdateItem());
        if (!$allowed) {
            throw ApiProblem::forbidden();
        }

        $key = ['User' => 1, 'Group' => 1];
        $name = ['requester' => 'requester', 'observer' => 'observer', 'assign' => 'assign'][$role];
        $input = ['id' => $item->getID()];
        $current = ['User' => [], 'Group' => []];
        foreach ($item->getUsers($type) as $row) {
            if ((int) $row['users_id'] > 0) {
                $current['User'][] = (int) $row['users_id'];
            }
        }
        foreach ($item->getGroups($type) as $row) {
            $current['Group'][] = (int) $row['groups_id'];
        }
        foreach ($add as $a) {
            if (!isset($key[$a['type']]) || $a['id'] < 1) {
                throw ApiProblem::invalid('add: expected {type: User|Group, id}');
            }
            if ($a['type'] === 'Group') {
                $g = new Group();
                $ok = $g->getFromDB($a['id']) && \Session::haveAccessToEntity((int) $g->fields['entities_id'], (bool) $g->fields['is_recursive'])
                    && (int) $g->fields[['requester' => 'is_requester', 'observer' => 'is_watcher', 'assign' => 'is_assign'][$role]] === 1;
            } else {
                $u = new \User();
                $ok = $u->getFromDB($a['id']) && (int) $u->fields['is_active'] === 1 && (int) $u->fields['is_deleted'] === 0;
            }
            if (!$ok) {
                throw ApiProblem::invalid('add: not offered for this role');
            }
            $current[$a['type']][] = $a['id'];
        }
        foreach ($remove as $r) {
            if (!isset($key[$r['type']])) {
                throw ApiProblem::invalid('remove: expected {type: User|Group, id}');
            }
            $current[$r['type']] = array_values(array_diff($current[$r['type']], [$r['id']]));
        }
        // `_actors` sustituye **todos** los papeles que lleva y los que no, los borra `[HECHO]`: se manda la lista completa de los tres,
        // con la del papel cambiado ya resultante. Los actores por correo y los proveedores que ya estaban se conservan.
        $all = [];
        foreach (self::ROLES as $roleName => $roleType) {
            $list = [];
            if ($roleName === $role) {
                foreach (array_values(array_unique($current['User'])) as $uid) {
                    $list[] = ['itemtype' => 'User', 'items_id' => $uid, 'use_notification' => 1, 'alternative_email' => ''];
                }
                foreach (array_values(array_unique($current['Group'])) as $gid) {
                    $list[] = ['itemtype' => 'Group', 'items_id' => $gid, 'use_notification' => 1, 'alternative_email' => ''];
                }
                foreach ($item->getUsers($roleType) as $row) {
                    if ((int) $row['users_id'] === 0 && (string) ($row['alternative_email'] ?? '') !== '') {
                        $list[] = ['itemtype' => 'User', 'items_id' => 0, 'use_notification' => (int) $row['use_notification'], 'alternative_email' => $row['alternative_email']];
                    }
                }
                foreach ($item->getSuppliers($roleType) as $row) {
                    $list[] = ['itemtype' => 'Supplier', 'items_id' => (int) $row['suppliers_id'], 'use_notification' => (int) ($row['use_notification'] ?? 0), 'alternative_email' => (string) ($row['alternative_email'] ?? '')];
                }
            } else {
                foreach ($item->getUsers($roleType) as $row) {
                    $list[] = ['itemtype' => 'User', 'items_id' => (int) $row['users_id'], 'use_notification' => (int) ($row['use_notification'] ?? 0), 'alternative_email' => (string) ($row['alternative_email'] ?? '')];
                }
                foreach ($item->getGroups($roleType) as $row) {
                    $list[] = ['itemtype' => 'Group', 'items_id' => (int) $row['groups_id'], 'use_notification' => (int) ($row['use_notification'] ?? 0), 'alternative_email' => ''];
                }
                foreach ($item->getSuppliers($roleType) as $row) {
                    $list[] = ['itemtype' => 'Supplier', 'items_id' => (int) $row['suppliers_id'], 'use_notification' => (int) ($row['use_notification'] ?? 0), 'alternative_email' => (string) ($row['alternative_email'] ?? '')];
                }
            }
            $all[$roleName] = $list;
        }
        $input['_actors'] = $all;
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
        if (!$item->update($input)) {
            throw new ApiProblem(409, 'ERROR_ACTORS_NOT_SAVED', self::sessionError());
        }
    }

    public static function sessionError(): string
    {
        $messages = $_SESSION['MESSAGE_AFTER_REDIRECT'][ERROR] ?? [];
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];

        return implode("\n", array_map('strval', $messages));
    }
}
