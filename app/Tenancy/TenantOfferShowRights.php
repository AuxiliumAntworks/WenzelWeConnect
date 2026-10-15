<?php
declare(strict_types=1);
namespace App\Tenancy;

use DomainException;
use PDO;

/** Current object/action grants for controls in the original full offer view. */
final class TenantOfferShowRights
{
    public const ACTIONS = [
        'edit', 'status.change', 'approval.view', 'approval.request',
        'approval.approve', 'approval.reject', 'logistics.reuse',
        'link.send', 'pdf.send', 'customer_link.open', 'pdf.open',
        'pdf.download', 'documents.view', 'download_log.view',
        'cooperation.create', 'cooperation.open', 'cooperation.delete',
        'archives.view', 'comments.view', 'comment.create', 'notes.create',
        'internal.send', 'version.create', 'duplicate', 'trash.move',
        'trash.restore', 'operational_data.edit', 'sent_edit.unlock',
    ];

    public function __construct(private readonly PDO $pdo) {}

    /** @return array<string,bool> */
    public function data(int $actor, int $tenant, int $offer): array
    {
        if (!OfferReadMode::enabled()) {
            throw new DomainException('Mandanten-Angebotsbetrieb ist nicht freigegeben.');
        }
        if (!$this->pdo->inTransaction()) {
            throw new \LogicException('Angebotsaktionen benötigen die autorisierte Lesemomentaufnahme.');
        }
        (new TenantOfferAccess($this->pdo))->offer($actor, $tenant, $offer, 'view');
        $permission = new OfferObjectPermission($this->pdo);
        $rights = [];
        foreach (self::ACTIONS as $action) {
            $rights[$action] = $permission->permits($actor, $tenant, $offer, 'action.offers.'.$action);
        }
        return $rights;
    }
}
