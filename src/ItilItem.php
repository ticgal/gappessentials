<?php

declare(strict_types=1);

namespace GlpiPlugin\Gappessentials;

use Change;
use CommonITILObject;
use DateTimeImmutable;
use Problem;
use Session;
use Ticket;
use User;

/** Cargar el ítem de una ruta `{it}/{id}` (ESSENTIALS_API §2, regla 3) y los pequeños formatos que comparten E5-E14. */
final class ItilItem
{
    /** `Ticket|Change|Problem`; la ruta ya lo restringe, esto es el cinturón. */
    public static function load(string $itemtype, int $id): CommonITILObject
    {
        $item = match ($itemtype) {
            'Ticket' => new Ticket(),
            'Change' => new Change(),
            'Problem' => new Problem(),
            default  => throw ApiProblem::notFound(),
        };
        // «No existe» y «no lo puedes ver» se contestan igual.
        if ($id < 1 || !$item->getFromDB($id) || !$item->canViewItem()) {
            throw ApiProblem::notFound();
        }

        return $item;
    }

    public static function isCentral(): bool
    {
        return Session::getCurrentInterface() === 'central';
    }

    /** ISO 8601 con zona; `null` si no hay fecha. GLPI guarda la hora local de la sesión (ver `$_SESSION['glpi_currenttime']`). */
    public static function iso(?string $date): ?string
    {
        if ($date === null || $date === '' || str_starts_with($date, '0000')) {
            return null;
        }

        return (new DateTimeImmutable($date))->format(DATE_ATOM);
    }

    /** El nombre de un usuario como lo enseña GLPI; en interfaz simplificada y con la opción de anonimizar, el anónimo. */
    public static function userName(int $users_id, int $entity, bool $anonymize_agents = false): string
    {
        if ($users_id < 1) {
            return '';
        }
        if ($anonymize_agents && !self::isCentral()) {
            $anonymous = User::getAnonymizedNameForUser($users_id, $entity);
            if ($anonymous !== null) {
                return $anonymous;
            }
        }

        return trim((string) getUserName($users_id)) ?: '';
    }

    /** `{id, name}` o `null`. */
    public static function person(int $users_id, int $entity, bool $anonymize = false): ?array
    {
        return $users_id > 0 ? ['id' => $users_id, 'name' => self::userName($users_id, $entity, $anonymize)] : null;
    }

    /** ¿Es un agente (no solicitante) para anonimizarlo? Un usuario que no es solicitante del ítem. */
    public static function isAgent(CommonITILObject $item, int $users_id): bool
    {
        return !$item->isUser(\CommonITILActor::REQUESTER, $users_id);
    }
}
