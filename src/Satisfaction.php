<?php

declare(strict_types=1);

namespace GlpiPlugin\Gappessentials;

use Change;
use ChangeSatisfaction;
use CommonITILObject;
use CommonITILSatisfaction;
use Entity;
use Ticket;
use TicketSatisfaction;

/** La encuesta de satisfacción de un ítem: su lectura (E5) y su respuesta (E12). */
final class Satisfaction
{
    /** @return class-string<CommonITILSatisfaction> */
    private static function classFor(CommonITILObject $item): string
    {
        return $item instanceof Change ? ChangeSatisfaction::class : TicketSatisfaction::class;
    }

    private static function suffix(CommonITILObject $item): string
    {
        return $item instanceof Ticket ? '' : '_change';
    }

    private static function config(CommonITILObject $item, string $field): mixed
    {
        $s = self::suffix($item);

        return Entity::getUsedConfig('inquest_config' . $s, (int) $item->fields['entities_id'], $field . $s);
    }

    /** @return array<string, mixed> */
    public static function of(CommonITILObject $item): array
    {
        $class = self::classFor($item);
        $row = new $class();
        $max = (int) self::config($item, 'inquest_max_rate');
        $base = ['max_rate' => $max, 'default_rate' => (int) self::config($item, 'inquest_default_rate'), 'comment_required_up_to' => (int) self::config($item, 'inquest_mandatory_comment')];
        if (!$row->getFromDBByCrit([$item::getForeignKeyField() => $item->getID()])) {
            return ['type' => 'none'] + $base;
        }
        if ((int) $row->fields['type'] === CommonITILSatisfaction::TYPE_EXTERNAL) {
            $url = (string) Entity::generateLinkSatisfaction($item);

            return ['type' => 'external', 'url' => $url !== '' ? $url : null] + $base;
        }
        $answered = $row->fields['date_answered'];
        $duration = (int) self::config($item, 'inquest_duration');
        $begin = (string) $row->fields['date_begin'];
        $expired = $duration !== 0 && $begin !== '' && (time() - strtotime($begin)) > $duration * DAY_TIMESTAMP;

        return [
            'type'           => 'internal',
            'rating'         => $answered !== null ? (int) $row->fields['satisfaction'] : null,
            'comment'        => ($row->fields['comment'] ?? '') !== '' ? $row->fields['comment'] : null,
            'started_at'     => ItilItem::iso($begin),
            'answered_at'    => ItilItem::iso($answered),
            'expired'        => $expired,
            'can_answer'     => !$expired && $row->canUpdateItem(),
            'editable_until' => $answered !== null ? date(DATE_ATOM, strtotime((string) $answered) + 12 * HOUR_TIMESTAMP) : null,
        ] + $base;
    }

    /** E12. @return array<string, mixed> la encuesta releída, con la forma de E5. */
    public static function answer(CommonITILObject $item, mixed $rating, mixed $comment): array
    {
        $class = self::classFor($item);
        $row = new $class();
        if (!$row->getFromDBByCrit([$item::getForeignKeyField() => $item->getID()]) || (int) $row->fields['type'] !== CommonITILSatisfaction::TYPE_INTERNAL) {
            throw new ApiProblem(404, 'ERROR_SURVEY_NOT_FOUND');
        }
        $max = (int) self::config($item, 'inquest_max_rate');
        $rate = filter_var($rating, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => $max]]);
        if ($rate === false || !is_string($comment ?? '') && $comment !== null) {
            throw ApiProblem::invalid('rating: expected 0 to ' . $max);
        }
        $comment = trim((string) $comment);
        if (!$row->canUpdateItem()) {
            // Ni solicitante ni quien lo grabó con derecho de encuesta, o ya pasaron las 12 h de gracia.
            if ($row->fields['date_answered'] !== null && time() - strtotime((string) $row->fields['date_answered']) > 12 * HOUR_TIMESTAMP) {
                throw new ApiProblem(409, 'ERROR_SURVEY_CLOSED');
            }
            throw new ApiProblem(403, 'ERROR_SURVEY_NOT_ALLOWED');
        }
        $duration = (int) self::config($item, 'inquest_duration');
        $begin = (string) $row->fields['date_begin'];
        if ($duration !== 0 && $begin !== '' && (time() - strtotime($begin)) > $duration * DAY_TIMESTAMP) {
            throw new ApiProblem(409, 'ERROR_SURVEY_CLOSED');
        }
        $needs = (int) self::config($item, 'inquest_mandatory_comment');
        if ($needs > 0 && $rate <= $needs && $comment === '') {
            throw new ApiProblem(400, 'ERROR_SURVEY_COMMENT_REQUIRED', sprintf(__('Comment is required if score is less than or equal to %d'), $needs));
        }
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
        // La clave primaria de la encuesta es el id del ítem (`getIndexName`), no su `id`.
        $row->update([$class::getIndexName() => $item->getID(), 'satisfaction' => $rate, 'comment' => $comment]);
        $again = new $class();
        $again->getFromDB($item->getID());
        if ((int) $again->fields['satisfaction'] !== $rate || $again->fields['date_answered'] === null) {
            throw new ApiProblem(409, 'ERROR_SURVEY_NOT_APPLIED', Actors::sessionError());
        }

        return self::of($item);
    }
}
