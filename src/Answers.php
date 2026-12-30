<?php

declare(strict_types=1);

namespace GlpiPlugin\Gappessentials;

use CommonITILObject;
use CommonITILValidation;
use ITILFollowup;
use ITILSolution;
use PendingReason;
use PendingReason_Item;
use Session;

/** Las respuestas que la v2 nativa no deja dar: solución (E10), validación (E11) y motivo de espera (E13). */
final class Answers
{
    /**
     * E10: aprobar o rechazar la solución pendiente, como el botón de GLPI: un seguimiento con `add_close` o `add_reopen`.
     *
     * @return array{followup_id: int, ticket_status: int}
     */
    public static function solution(CommonITILObject $item, mixed $approve, mixed $content): array
    {
        if (!is_bool($approve)) {
            throw ApiProblem::invalid('approve: expected true or false');
        }
        $content = is_string($content) ? trim($content) : '';
        if (!$approve && $content === '') {
            throw ApiProblem::invalid('content: required to reject');
        }
        if (!$item->canApprove() || !$item->canAddFollowups()) {
            throw ApiProblem::forbidden();
        }
        $solution = new ITILSolution();
        if (!$solution->getFromDBByCrit(['itemtype' => $item::class, 'items_id' => $item->getID(), 'status' => CommonITILValidation::WAITING])) {
            throw new ApiProblem(409, 'ERROR_NO_WAITING_SOLUTION');
        }
        $before = (int) $item->fields['status'];
        $input = ['itemtype' => $item::class, 'items_id' => $item->getID(), 'content' => $content, 'is_private' => 0];
        $input[$approve ? 'add_close' : 'add_reopen'] = 1;
        if (Config::appRequestType() > 0) {
            $input['requesttypes_id'] = Config::appRequestType();
        }
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
        $followup = new ITILFollowup();
        $id = $followup->add($input);
        if (!$id) {
            throw new ApiProblem(409, 'ERROR_ANSWER_NOT_APPLIED', Actors::sessionError());
        }
        $item->getFromDB($item->getID());
        $now = (int) $item->fields['status'];
        $solution->getFromDB($solution->getID());
        // Releer: la solución tiene que haber salido de «esperando» y, al aprobar, el ítem estar cerrado.
        if ((int) $solution->fields['status'] === CommonITILValidation::WAITING || ($approve && $now === $before)) {
            throw new ApiProblem(409, 'ERROR_ANSWER_NOT_APPLIED');
        }

        return ['followup_id' => (int) $id, 'ticket_status' => $now];
    }

    /** E11. @return array<string, mixed> la validación releída, con la forma de `validations` de E5. */
    public static function validation(CommonITILObject $item, int $vid, mixed $approve, mixed $comment): array
    {
        if (!is_bool($approve)) {
            throw ApiProblem::invalid('approve: expected true or false');
        }
        $class = $item::class . 'Validation';
        $v = new $class();
        if (!$v->getFromDB($vid) || (int) $v->fields[$class::$items_id] !== $item->getID()) {
            throw ApiProblem::notFound();
        }
        if (!$v->canAnswer()) {
            throw new ApiProblem(403, 'ERROR_VALIDATION_NOT_ALLOWED');
        }
        if ((int) $v->fields['status'] !== CommonITILValidation::WAITING) {
            throw new ApiProblem(409, 'ERROR_VALIDATION_ANSWERED');
        }
        $comment = is_string($comment) ? trim($comment) : '';
        if (!$approve && $comment === '') {
            throw ApiProblem::invalid('comment: required to reject');
        }
        $status = $approve ? CommonITILValidation::ACCEPTED : CommonITILValidation::REFUSED;
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
        $v->update(['id' => $vid, 'status' => $status, 'comment_validation' => $comment]);
        $again = new $class();
        $again->getFromDB($vid);
        if ((int) $again->fields['status'] !== $status) {
            throw new ApiProblem(409, 'ERROR_ANSWER_NOT_APPLIED', Actors::sessionError());
        }

        return Related::validation($again, (int) $item->fields['entities_id']);
    }

    /**
     * E13: poner el ítem en espera por un motivo, sobre un seguimiento o una tarea ya creados por la ruta nativa.
     *
     * @return array{ticket_status: int}
     */
    public static function pending(CommonITILObject $item, array $body): array
    {
        $type = $body['parent_type'] ?? null;
        $parent_id = filter_var($body['parent_id'] ?? null, FILTER_VALIDATE_INT);
        $reason = filter_var($body['pendingreasons_id'] ?? null, FILTER_VALIDATE_INT);
        if (!in_array($type, ['Followup', 'Task'], true) || $parent_id === false || $reason === false) {
            throw ApiProblem::invalid('parent_type (Followup|Task), parent_id and pendingreasons_id are required');
        }
        $class = $type === 'Followup' ? ITILFollowup::class : $item::getTaskClass();
        $entry = new $class();
        $mine = false;
        if (!$entry->getFromDB($parent_id) || !($type === 'Followup'
            ? $entry->fields['itemtype'] === $item::class && (int) $entry->fields['items_id'] === $item->getID()
            : (int) $entry->fields[$item::getForeignKeyField()] === $item->getID())) {
            throw ApiProblem::notFound();
        }
        $mine = (int) $entry->fields['users_id'] === (int) Session::getLoginUserID();
        if (!$item->canUpdateItem() || !($entry->canUpdateItem() || $mine)) {
            throw ApiProblem::forbidden();
        }
        $pr = new PendingReason();
        if (!$pr->getFromDB($reason)) {
            throw ApiProblem::invalid('pendingreasons_id: not found');
        }
        if ($item->isSolved() || $item->isClosed()) {
            throw new ApiProblem(409, 'ERROR_PENDING_NOT_ALLOWED');
        }
        $frequency = filter_var($body['followup_frequency'] ?? $pr->fields['followup_frequency'], FILTER_VALIDATE_INT);
        $before = filter_var($body['followups_before_resolution'] ?? $pr->fields['followups_before_resolution'], FILTER_VALIDATE_INT);
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
        // La tarea carga su ticket (`_job`) de la clave foránea del input: sin ella, `PendingReason_Item` crea la espera con
        // `items_id` -1 y la base de datos lo rechaza (500). El seguimiento lo carga de `items_id`, que ya está en su ficha.
        $entry->update([
            'id'                          => $parent_id,
            $item::getForeignKeyField()   => $item->getID(),
            'pending'                     => 1,
            'pendingreasons_id'           => $reason,
            'followup_frequency'          => $frequency === false ? 0 : $frequency,
            'followups_before_resolution' => $before === false ? 0 : $before,
        ]);
        $item->getFromDB($item->getID());
        if ((int) $item->fields['status'] !== CommonITILObject::WAITING || !PendingReason_Item::getForItem($item)) {
            throw new ApiProblem(409, 'ERROR_PENDING_NOT_APPLIED', Actors::sessionError());
        }

        return ['ticket_status' => (int) $item->fields['status']];
    }
}
