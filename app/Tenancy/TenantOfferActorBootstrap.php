<?php
declare(strict_types=1);

namespace App\Tenancy;

use DomainException;
use PDO;
use RuntimeException;
use Throwable;

/** Backfills immutable creators, current sales assignments and Wenzel internal contacts. */
final class TenantOfferActorBootstrap
{
    private const LOCK_NAME = 'weconnect_tenant_offer_actor_bootstrap';

    public function __construct(private readonly PDO $pdo) {}

    /** @return array<string,mixed> */
    public function inspect(string $tenantCode = 'wenzel'): array
    {
        return $this->snapshot($this->tenantId($tenantCode), $tenantCode);
    }

    /** @return array<string,mixed> */
    public function apply(string $tenantCode = 'wenzel'): array
    {
        if ((int)$this->pdo->query("SELECT GET_LOCK('".self::LOCK_NAME."',0)")->fetchColumn() !== 1) {
            throw new RuntimeException('Eine andere Kontakt-/Erstellerübernahme läuft bereits.');
        }
        try {
            $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');
            $this->pdo->beginTransaction();
            $tenantId = $this->tenantId($tenantCode);
            $before = $this->snapshot($tenantId, $tenantCode);
            if (!$before['can_apply']) throw new DomainException('Kontakt-/Erstellerübernahme wegen Konflikten oder aktivem Arbeitsbereich abgebrochen.');

            $contacts = $this->pdo->exec(
                'INSERT INTO tenant_internal_contacts(tenant_id,contact_id) '
                .'SELECT '.$tenantId.',source.id FROM wenzel_contacts source '
                .'LEFT JOIN tenant_internal_contacts target ON target.tenant_id='.$tenantId.' AND target.contact_id=source.id '
                .'WHERE target.contact_id IS NULL'
            );
            $creators = $this->pdo->exec(
                'INSERT INTO tenant_offer_creators(tenant_id,offer_id,user_id) '
                .'SELECT offers.tenant_id,offers.id,offers.created_by FROM offers '
                .'LEFT JOIN tenant_offer_creators target ON target.tenant_id=offers.tenant_id AND target.offer_id=offers.id '
                .'WHERE offers.tenant_id='.$tenantId.' AND target.offer_id IS NULL'
            );
            $assignments = $this->pdo->exec(
                'INSERT INTO tenant_offer_assignments(tenant_id,offer_id,user_id) '
                .'SELECT DISTINCT offers.tenant_id,assignments.offer_id,users.id '
                .'FROM offer_contact_assignments assignments '
                .'JOIN offers ON offers.id=assignments.offer_id AND offers.tenant_id='.$tenantId.' '
                .'JOIN users ON users.wenzel_contact_id=assignments.contact_id AND users.status=\'active\' '
                .'JOIN user_tenant_memberships memberships ON memberships.user_id=users.id AND memberships.tenant_id=offers.tenant_id AND memberships.status=\'active\' '
                .'LEFT JOIN tenant_offer_assignments target ON target.tenant_id=offers.tenant_id AND target.offer_id=assignments.offer_id AND target.user_id=users.id '
                .'WHERE assignments.assignment_role=\'sales\' AND target.user_id IS NULL'
            );

            $after = $this->snapshot($tenantId, $tenantCode);
            if (!$after['can_apply'] || $after['internal_contacts']['missing'] !== 0 || $after['creators']['missing'] !== 0 || $after['sales_assignments']['missing'] !== 0) {
                throw new RuntimeException('Kontakt-/Erstellerübernahme konnte nicht vollständig verifiziert werden.');
            }
            $this->pdo->commit();
            return [
                'mode'=>'apply',
                'tenant'=>$after['tenant'],
                'inserted'=>['internal_contacts'=>(int)$contacts, 'creators'=>(int)$creators, 'sales_assignments'=>(int)$assignments, 'total'=>(int)$contacts+(int)$creators+(int)$assignments],
                'before'=>$before,
                'after'=>$after,
            ];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        } finally {
            $statement = $this->pdo->prepare('SELECT RELEASE_LOCK(?)');
            $statement->execute([self::LOCK_NAME]);
        }
    }

    private function tenantId(string $code): int
    {
        $statement = $this->pdo->prepare('SELECT id FROM app_tenants WHERE code=?');
        $statement->execute([$code]);
        $ids = $statement->fetchAll(PDO::FETCH_COLUMN);
        if (count($ids) !== 1 || (int)$ids[0] <= 0) throw new RuntimeException('Mandantencode ist nicht eindeutig vorhanden: '.$code);
        return (int)$ids[0];
    }

    /** @return array<string,mixed> */
    private function snapshot(int $tenantId, string $tenantCode): array
    {
        $ready = (int)$this->pdo->query('SELECT COUNT(*) FROM tenant_workspace_releases WHERE is_ready=1')->fetchColumn();
        $contactSource = (int)$this->pdo->query('SELECT COUNT(*) FROM wenzel_contacts')->fetchColumn();
        $contactTarget = (int)$this->pdo->query('SELECT COUNT(*) FROM tenant_internal_contacts WHERE tenant_id='.$tenantId)->fetchColumn();
        $contactMissing = (int)$this->pdo->query('SELECT COUNT(*) FROM wenzel_contacts source LEFT JOIN tenant_internal_contacts target ON target.tenant_id='.$tenantId.' AND target.contact_id=source.id WHERE target.contact_id IS NULL')->fetchColumn();
        $contactOrphaned = (int)$this->pdo->query('SELECT COUNT(*) FROM tenant_internal_contacts target LEFT JOIN wenzel_contacts source ON source.id=target.contact_id WHERE target.tenant_id='.$tenantId.' AND source.id IS NULL')->fetchColumn();

        $creatorSource = (int)$this->pdo->query('SELECT COUNT(*) FROM offers WHERE tenant_id='.$tenantId)->fetchColumn();
        $invalidCreators = (int)$this->pdo->query(
            'SELECT COUNT(*) FROM offers '
            .'LEFT JOIN users ON users.id=offers.created_by '
            .'LEFT JOIN user_tenant_memberships memberships ON memberships.user_id=offers.created_by AND memberships.tenant_id=offers.tenant_id '
            .'WHERE offers.tenant_id='.$tenantId.' AND (offers.created_by IS NULL OR offers.created_by=0 OR users.id IS NULL OR memberships.user_id IS NULL OR memberships.status<>\'active\')'
        )->fetchColumn();
        $creatorCorrect = (int)$this->pdo->query('SELECT COUNT(*) FROM tenant_offer_creators target JOIN offers ON offers.tenant_id=target.tenant_id AND offers.id=target.offer_id WHERE target.tenant_id='.$tenantId.' AND target.user_id=offers.created_by')->fetchColumn();
        $creatorConflicts = (int)$this->pdo->query('SELECT COUNT(*) FROM tenant_offer_creators target LEFT JOIN offers ON offers.tenant_id=target.tenant_id AND offers.id=target.offer_id WHERE target.tenant_id='.$tenantId.' AND (offers.id IS NULL OR target.user_id<>offers.created_by)')->fetchColumn();
        $creatorMissing = (int)$this->pdo->query('SELECT COUNT(*) FROM offers LEFT JOIN tenant_offer_creators target ON target.tenant_id=offers.tenant_id AND target.offer_id=offers.id WHERE offers.tenant_id='.$tenantId.' AND target.offer_id IS NULL')->fetchColumn();

        $salesRows = (int)$this->pdo->query("SELECT COUNT(*) FROM offer_contact_assignments assignments JOIN offers ON offers.id=assignments.offer_id AND offers.tenant_id=$tenantId WHERE assignments.assignment_role='sales'")->fetchColumn();
        $ambiguousSales = (int)$this->pdo->query(
            'SELECT COUNT(*) FROM ('
            .'SELECT assignments.offer_id,assignments.contact_id,COUNT(DISTINCT users.id) candidate_users '
            .'FROM offer_contact_assignments assignments '
            .'JOIN offers ON offers.id=assignments.offer_id AND offers.tenant_id='.$tenantId.' '
            .'LEFT JOIN users ON users.wenzel_contact_id=assignments.contact_id AND users.status=\'active\' '
            .'LEFT JOIN user_tenant_memberships memberships ON memberships.user_id=users.id AND memberships.tenant_id=offers.tenant_id AND memberships.status=\'active\' '
            .'WHERE assignments.assignment_role=\'sales\' '
            .'GROUP BY assignments.offer_id,assignments.contact_id HAVING COUNT(DISTINCT CASE WHEN memberships.user_id IS NOT NULL THEN users.id END)<>1'
            .') invalid'
        )->fetchColumn();
        $derivedSalesSql = 'SELECT DISTINCT offers.tenant_id,assignments.offer_id,users.id user_id '
            .'FROM offer_contact_assignments assignments '
            .'JOIN offers ON offers.id=assignments.offer_id AND offers.tenant_id='.$tenantId.' '
            .'JOIN users ON users.wenzel_contact_id=assignments.contact_id AND users.status=\'active\' '
            .'JOIN user_tenant_memberships memberships ON memberships.user_id=users.id AND memberships.tenant_id=offers.tenant_id AND memberships.status=\'active\' '
            .'WHERE assignments.assignment_role=\'sales\'';
        $derivedSales = (int)$this->pdo->query('SELECT COUNT(*) FROM ('.$derivedSalesSql.') derived')->fetchColumn();
        $salesMissing = (int)$this->pdo->query('SELECT COUNT(*) FROM ('.$derivedSalesSql.') derived LEFT JOIN tenant_offer_assignments target ON target.tenant_id=derived.tenant_id AND target.offer_id=derived.offer_id AND target.user_id=derived.user_id WHERE target.user_id IS NULL')->fetchColumn();
        $salesExtra = (int)$this->pdo->query('SELECT COUNT(*) FROM tenant_offer_assignments target LEFT JOIN ('.$derivedSalesSql.') derived ON derived.tenant_id=target.tenant_id AND derived.offer_id=target.offer_id AND derived.user_id=target.user_id WHERE target.tenant_id='.$tenantId.' AND derived.user_id IS NULL')->fetchColumn();

        return [
            'mode'=>'check',
            'tenant'=>['id'=>$tenantId, 'code'=>$tenantCode],
            'internal_contacts'=>['source'=>$contactSource, 'registered'=>$contactTarget, 'missing'=>$contactMissing, 'orphaned'=>$contactOrphaned],
            'creators'=>['source_offers'=>$creatorSource, 'valid_source'=>$creatorSource-$invalidCreators, 'invalid_source'=>$invalidCreators, 'registered_correct'=>$creatorCorrect, 'conflicts'=>$creatorConflicts, 'missing'=>$creatorMissing],
            'sales_assignments'=>['source_rows'=>$salesRows, 'derived'=>$derivedSales, 'ambiguous_or_unmapped'=>$ambiguousSales, 'missing'=>$salesMissing, 'extra'=>$salesExtra],
            'ready_workspaces'=>$ready,
            'can_apply'=>$ready === 0 && $contactOrphaned === 0 && $invalidCreators === 0 && $creatorConflicts === 0 && $ambiguousSales === 0 && $salesExtra === 0,
        ];
    }
}
