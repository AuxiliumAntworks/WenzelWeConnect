<?php
declare(strict_types=1);
namespace App\Tenancy;

use InvalidArgumentException;

/** Independently granted document actions. Existing offer role standards grant none of these. */
final class TenantOfferCustomerDocumentActionCatalog
{
    public const LABELS = [
        'documents.upload'=>'Kundendokument hochladen',
        'documents.edit'=>'Kundendokument bearbeiten',
        'documents.version.restore'=>'Kundendokumentversion wiederherstellen',
        'documents.approval.request'=>'Kundendokumentprüfung anfordern',
        'documents.approval.approve'=>'Kundendokument freigeben',
        'documents.approval.reject'=>'Kundendokument ablehnen',
        'documents.release'=>'Kundendokument öffentlich freigeben',
        'documents.revoke'=>'Öffentliche Kundendokumentfreigabe widerrufen',
        'documents.send.external'=>'Kundendokument extern senden',
        'documents.send.internal'=>'Kundendokument intern senden',
        'documents.delivery.reconcile'=>'Dokumentversand klären',
    ];
    public const FORM_ACTIONS = [
        'request_review'=>['documents.approval.request'],
        'approve'=>['documents.approval.approve'],
        'reject'=>['documents.approval.reject'],
        'restore_version'=>['documents.version.restore'],
        'release'=>['documents.release'],
        'release_and_send'=>['documents.release','documents.send.external'],
        'revoke'=>['documents.revoke'],
        'send_contact'=>['documents.send.external'],
        'send_internal'=>['documents.send.internal'],
    ];

    public static function requiredLevel(string $action): AccessLevel
    {
        $prefix='action.offers.';
        if (!str_starts_with($action,$prefix) || !array_key_exists(substr($action,strlen($prefix)),self::LABELS)) {
            throw new InvalidArgumentException('Unbekanntes Dokumentrecht.');
        }
        return AccessLevel::Write;
    }

    /** A combined release/send requires both independent rights; workflow gates remain separate. */
    public static function forFormAction(string $action): array
    {
        if (!isset(self::FORM_ACTIONS[$action])) throw new InvalidArgumentException('Unbekannte Dokumentaktion.');
        return self::FORM_ACTIONS[$action];
    }
}
