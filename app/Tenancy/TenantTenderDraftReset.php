<?php
declare(strict_types=1);
namespace App\Tenancy;

use DomainException;
use PDO;

/** Guards correction of a legacy done status; never withdraws workflow evidence. */
final class TenantTenderDraftReset
{
    public function __construct(private PDO $pdo) {}

    /** Called only after authorization and locking the parent in the resume transaction. */
    public function assertUnbound(int $tenant, int $tender): void
    {
        if (!$this->pdo->inTransaction()) {
            throw new \LogicException('Draft reset requires the authorized parent transaction.');
        }
        $queries = [
            "SELECT a.id FROM tenant_tender_approvals a
             WHERE a.tenant_id=? AND a.tender_id=? AND a.status<>'rejected'
             AND ".TenantTenderParticipation::activeRoundSql('a')."
             AND NOT EXISTS (SELECT 1 FROM tenant_tender_write_audit reopened
                 WHERE reopened.tenant_id=a.tenant_id AND reopened.tender_id=a.tender_id
                 AND reopened.operation='reopen'
                 AND CAST(JSON_UNQUOTE(JSON_EXTRACT(reopened.new_data,'$.round_id')) AS UNSIGNED)=a.id)
             LIMIT 1 FOR UPDATE",
            "SELECT s.id FROM tenant_tender_submissions s
             LEFT JOIN tenant_tender_submission_withdrawals w ON w.submission_id=s.id
             WHERE s.tenant_id=? AND s.tender_id=? AND w.id IS NULL
             AND ".TenantTenderParticipation::activeRoundSql('s')." LIMIT 1 FOR UPDATE",
            "SELECT r.id FROM tenant_tender_results r
             JOIN tenant_tender_submissions s ON s.id=r.submission_id AND s.tenant_id=r.tenant_id AND s.tender_id=r.tender_id
             LEFT JOIN tenant_tender_result_withdrawals w ON w.result_id=r.id
             WHERE r.tenant_id=? AND r.tender_id=? AND w.id IS NULL
             AND ".TenantTenderParticipation::activeRoundSql('s')." LIMIT 1 FOR UPDATE",
            'SELECT id FROM tenant_tender_public_links WHERE tenant_id=? AND tender_id=? AND revoked_at IS NULL LIMIT 1 FOR UPDATE',
        ];
        foreach ($queries as $sql) {
            $statement = $this->pdo->prepare($sql);
            $statement->execute([$tenant, $tender]);
            if ($statement->fetchColumn()) {
                throw new DomainException('Zurücksetzen auf Entwurf ist nur ohne aktuelle Freigabe, Abgabe, Ergebnis oder aktiven Kundenlink möglich. Bitte den bestehenden Rücknahmeablauf verwenden.');
            }
        }
    }
}
