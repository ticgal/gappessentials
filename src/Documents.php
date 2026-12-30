<?php

declare(strict_types=1);

namespace GlpiPlugin\Gappessentials;

use CommonITILObject;
use Document;
use Document_Item;
use ITILFollowup;
use ITILSolution;
use Session;

/** Los adjuntos de un ítem: lo que lista E5, lo que baja E6 y lo que sube E7. La visibilidad es la del propio GLPI. */
final class Documents
{
    /** Clase de GLPI → `parent.type` del contrato. El propio ítem sale como `Ticket`, también si es un cambio (como X). */
    private const PARENT = [ITILFollowup::class => 'Followup', ITILSolution::class => 'Solution'];

    /**
     * Los vínculos documento-ítem que el usuario ve: el criterio es el de la línea de tiempo de GLPI
     * (`getAssociatedDocumentsCriteria` y la privacidad del vínculo), sin reglas propias.
     *
     * @return list<array<string, mixed>>
     */
    public static function listFor(CommonITILObject $item): array
    {
        /** @var \DBmysql $DB */
        global $DB;

        $task = $item::getTaskClass();
        // GLPI 11 no guarda el tamaño: ahí `size` sale `null`, que el contrato ya admite.
        $size = $DB->fieldExists('glpi_documents', 'filesize') ? ['glpi_documents.filesize'] : [];
        $rows = $DB->request([
            'SELECT'     => [
                'glpi_documents_items.id AS link_id', 'glpi_documents_items.itemtype AS parent_type', 'glpi_documents_items.items_id AS parent_id',
                'glpi_documents_items.users_id AS link_user', 'glpi_documents_items.date_creation AS link_date',
                'glpi_documents.id AS doc_id', 'glpi_documents.name', 'glpi_documents.filename', 'glpi_documents.mime',
                'glpi_documents.users_id AS doc_user', 'glpi_documents.date_creation AS doc_date', ...$size,
            ],
            'FROM'       => 'glpi_documents_items',
            'INNER JOIN' => ['glpi_documents' => ['ON' => ['glpi_documents_items' => 'documents_id', 'glpi_documents' => 'id']]],
            'WHERE'      => [
                $item->getAssociatedDocumentsCriteria(),
                ...self::privacyCriteria(),
                'glpi_documents.is_deleted' => 0,
            ],
            'ORDER'      => 'glpi_documents_items.id',
        ]);
        $entity = (int) $item->fields['entities_id'];
        $out = [];
        foreach ($rows as $r) {
            $type = match (true) {
                $r['parent_type'] === $item::class => 'Ticket',
                $r['parent_type'] === $task        => 'Task',
                default                            => self::PARENT[$r['parent_type']] ?? null,
            };
            if ($type === null) { // las validaciones no cuelgan documentos en la app
                continue;
            }
            $uid = (int) ($r['link_user'] ?: $r['doc_user']);
            $out[] = [
                'link_id'   => (int) $r['link_id'],
                'id'        => (int) $r['doc_id'],
                'name'      => (string) $r['name'],
                'filename'  => (string) $r['filename'],
                'mime'      => $r['mime'] !== null && $r['mime'] !== '' ? (string) $r['mime'] : null,
                'size'      => isset($r['filesize']) ? (int) $r['filesize'] : null,
                'date'      => ItilItem::iso($r['link_date'] ?: $r['doc_date']),
                'user_id'   => $uid > 0 ? $uid : null,
                'user_name' => $uid > 0 ? ItilItem::userName($uid, $entity, ItilItem::isAgent($item, $uid)) : null,
                'parent'    => ['type' => $type, 'id' => $type === 'Ticket' ? $item->getID() : (int) $r['parent_id']],
            ];
        }

        return $out;
    }

    /**
     * Fuera los vínculos privados que el usuario no puede ver. Lo da el núcleo desde alguna 12.0.x posterior a la 12.0.0; en las
     * que no lo tienen se aplica la misma regla que `Document_Item::canViewItem()`: públicos, propios o con `SEEPRIVATE`. GLPI 11 no
     * tiene vínculos privados (ni la columna ni el derecho), así que no hay nada que quitar.
     *
     * @return list<array<string, mixed>>
     */
    private static function privacyCriteria(): array
    {
        if (method_exists(Document_Item::class, 'getPrivacyRestrictionCriteria')) {
            return Document_Item::getPrivacyRestrictionCriteria();
        }
        if (!defined(Document_Item::class . '::SEEPRIVATE')) {
            return [];
        }
        if (Session::haveRight(Document::$rightname, Document_Item::SEEPRIVATE)) {
            return [];
        }
        $public = [Document_Item::getTableField('is_private') => 0];
        $user = Session::getLoginUserID();

        // Sin usuario, solo los públicos: comparar con `false` daría los vínculos sin autor, guardados con un 0.
        return [$user === false ? $public : ['OR' => $public + [Document_Item::getTableField('users_id') => $user]]];
    }

    /** E6: el documento `{doc}` si aparece entre los que ve el usuario en este ítem; si no, 404. */
    public static function find(CommonITILObject $item, int $doc): Document
    {
        foreach (self::listFor($item) as $row) {
            if ($row['id'] === $doc) {
                $d = new Document();
                if ($d->getFromDB($doc)) {
                    return $d;
                }
            }
        }
        throw ApiProblem::notFound();
    }

    /**
     * E7: crea el documento y lo vincula al ítem o a una de sus entradas. Devuelve los ids.
     *
     * @param array{names: list<string>, prefixes: list<string>, original_names: list<string>, errors: list<string>} $files
     * @return array{documents_id: int, document_item_id: int, filename: string, mime: ?string, sha1sum: ?string}
     */
    public static function attach(CommonITILObject $item, array $files, ?string $parent_type, int $parent_id): array
    {
        if ($files['errors'] !== []) {
            throw ApiProblem::invalid('file: ' . implode(' ', $files['errors']));
        }
        if ($files['names'] === []) {
            throw ApiProblem::invalid('file: required');
        }
        if (($parent_type === null) !== ($parent_id === 0)) {
            throw ApiProblem::invalid('parent_type and parent_id go together');
        }
        $target = $item;
        if ($parent_type !== null) {
            $class = match ($parent_type) {
                'Followup' => ITILFollowup::class,
                'Task'     => $item::getTaskClass(),
                'Solution' => ITILSolution::class,
                default    => throw ApiProblem::invalid('parent_type: expected Followup, Task or Solution'),
            };
            $entry = new $class();
            if (!$entry->getFromDB($parent_id) || !self::belongs($entry, $item) || !$entry->canViewItem()) {
                throw ApiProblem::notFound();
            }
            $mine = (int) ($entry->fields['users_id'] ?? 0) === (int) Session::getLoginUserID();
            if (!$entry->canAddItem(Document::class) && !($mine && Document::canCreate())) {
                throw ApiProblem::forbidden();
            }
            if ($item->isClosed()) {
                throw ApiProblem::forbidden();
            }
            $target = $entry;
        } elseif (!Document::canCreate() || !$item->canAddItem(Document::class)) {
            throw ApiProblem::forbidden();
        }

        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
        $doc = new Document();
        $id = $doc->add([
            'name'             => $files['original_names'][0] ?? $files['names'][0],
            'entities_id'      => (int) $item->fields['entities_id'],
            '_filename'        => [$files['names'][0]],
            '_prefix_filename' => [$files['prefixes'][0] ?? ''],
            '_tag_filename'    => [''],
            'itemtype'         => $target::class,
            'items_id'         => $target->getID(),
            'users_id'         => (int) Session::getLoginUserID(),
        ]);
        if (!$id) {
            throw new ApiProblem(500, 'ERROR_DOCUMENT_NOT_SAVED', Actors::sessionError());
        }
        $doc->getFromDB((int) $id);
        $di = new Document_Item();
        $linkId = $di->getFromDBByCrit(['documents_id' => $id, 'itemtype' => $target::class, 'items_id' => $target->getID()]) ? (int) $di->getID() : 0;

        return [
            'documents_id'     => (int) $id,
            'document_item_id' => $linkId,
            'filename'         => (string) $doc->fields['filename'],
            'mime'             => $doc->fields['mime'] ?: null,
            'sha1sum'          => $doc->fields['sha1sum'] ?: null,
        ];
    }

    private static function belongs(object $entry, CommonITILObject $item): bool
    {
        if ($entry instanceof ITILFollowup || $entry instanceof ITILSolution) {
            return $entry->fields['itemtype'] === $item::class && (int) $entry->fields['items_id'] === $item->getID();
        }

        return (int) ($entry->fields[$item::getForeignKeyField()] ?? 0) === $item->getID();
    }
}
