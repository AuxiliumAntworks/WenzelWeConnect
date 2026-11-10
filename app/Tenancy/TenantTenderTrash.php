<?php
declare(strict_types=1);

namespace App\Tenancy;

use App\Auth\SysadminAccess;
use App\Auth\TrashPermission;
use App\Core\DatabaseSchema;
use App\Services\PaginationService;
use PDO;

/** Reversible visibility state. No tender, document or workflow evidence is deleted. */
final class TenantTenderTrash
{
    public function __construct(private PDO $pdo) {}

    public static function ready(PDO $pdo): bool
    {
        return DatabaseSchema::tableExists($pdo, 'tenant_tender_trash');
    }

    public static function activeSql(PDO $pdo, string $alias = 't'): string
    {
        if (!preg_match('/^[a-z_]+$/D', $alias)) throw new \InvalidArgumentException('Invalid tender alias');
        // Files may be deployed before the additive migration; no trash action is then exposed.
        if (!self::ready($pdo)) return '1=1';
        return "NOT EXISTS(SELECT 1 FROM tenant_tender_trash trash WHERE trash.tender_id=$alias.id AND trash.deleted_at IS NOT NULL)";
    }

    public static function revision(PDO $pdo, int $tender): int
    {
        if (!self::ready($pdo)) return 0;
        $s = $pdo->prepare('SELECT revision FROM tenant_tender_trash WHERE tender_id=?');
        $s->execute([$tender]);
        return (int)$s->fetchColumn();
    }

    public function authorize(int $actor, int $tenant, bool $lock = false): void
    {
        if (!TrashPermission::allows($this->pdo, $actor, TrashPermission::TENDERS, $lock)) {
            throw new \DomainException('Keine Berechtigung zum Löschen von Ausschreibungen.');
        }
        if (!self::ready($this->pdo)) throw new \DomainException('Der Ausschreibungs-Papierkorb ist noch nicht eingerichtet.');
        (new TenantTenderWorkspace($this->pdo))->requireWrite($actor, $tenant);
    }

    public static function acquire(PDO $pdo, int $tender): string
    {
        $key='wc_tender_trash:'.substr(hash('sha256',(string)$pdo->query('SELECT DATABASE()')->fetchColumn()),0,16).':'.$tender;
        $s=$pdo->prepare('SELECT GET_LOCK(?,5)');$s->execute([$key]);
        if((int)$s->fetchColumn()!==1)throw new PermissionConflict('Die Ausschreibung wird gerade bearbeitet. Bitte erneut versuchen.');
        return $key;
    }

    public static function release(PDO $pdo, string $key): void
    {
        $s=$pdo->prepare('SELECT RELEASE_LOCK(?)');$s->execute([$key]);
    }

    public function change(int $actor, int $tenant, int $tender, bool $restore, string $expected, string $request): void
    {
        if (!preg_match('/^[a-f0-9]{64}$/D', $expected) || !preg_match('/^[a-f0-9]{32}$/D', $request)) {
            throw new \InvalidArgumentException('Ungültiger Papierkorbbezug.');
        }
        $lock=self::acquire($this->pdo,$tender);
        try {
            $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');
            $this->pdo->beginTransaction();
            $this->authorize($actor, $tenant, true);
            $row = (new TenantTenderWorkspace($this->pdo))->find($actor, $tenant, $tender, true, true);
            $s = $this->pdo->prepare('SELECT * FROM tenant_tender_trash WHERE tender_id=? FOR UPDATE');
            $s->execute([$tender]); $state = $s->fetch(PDO::FETCH_ASSOC);
            if ($state && (int)$state['tenant_id'] !== $tenant) throw new \DomainException('Ungültiger Mandantenbezug.');
            if ((!empty($state['deleted_at'])) !== $restore || !hash_equals(TenantTenderWorkspace::version($row), $expected)) {
                throw new PermissionConflict('Die Ausschreibung wurde inzwischen geändert. Bitte neu laden.');
            }
            if (!$restore) $this->requireIdle($tenant, $tender);
            $revision = (int)($state['revision'] ?? 0) + 1;
            if (!$state) {
                $this->pdo->prepare('INSERT INTO tenant_tender_trash(tender_id,tenant_id,revision,deleted_at,deleted_by) VALUES(?,?,?,NOW(6),?)')
                    ->execute([$tender, $tenant, $revision, $actor]);
            } else {
                $set = $restore ? 'deleted_at=NULL,deleted_by=NULL,restored_at=NOW(6),restored_by=?' : 'deleted_at=NOW(6),deleted_by=?';
                $this->pdo->prepare('UPDATE tenant_tender_trash SET '.$set.',revision=? WHERE tender_id=? AND tenant_id=?')
                    ->execute([$actor, $revision, $tender, $tenant]);
            }
            // The audit participates in the same transaction, including on restore.
            $this->pdo->prepare('INSERT INTO tender_activity_log(tender_id,actor_user_id,event_type,message,metadata_json,created_at) VALUES(?,?,?,?,?,NOW(6))')
                ->execute([$tender, $actor, $restore ? 'tender.trash_restored' : 'tender.trashed',
                    $restore ? 'Ausschreibung aus dem Papierkorb wiederhergestellt' : 'Ausschreibung in den Papierkorb verschoben',
                    json_encode(['tenant'=>$tenant,'request'=>$request,'revision'=>$revision,'sysadmin'=>SysadminAccess::allows($this->pdo, $actor)], JSON_THROW_ON_ERROR)]);
            $this->pdo->commit();
        } catch (\Throwable $error) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $error;
        } finally {
            self::release($this->pdo,$lock);
        }
    }

    private function requireIdle(int $tenant, int $tender): void
    {
        foreach (['tenant_tender_deliveries', 'tenant_tender_overview_deliveries'] as $table) {
            if (!DatabaseSchema::tableExists($this->pdo, $table)) continue;
            $s = $this->pdo->prepare("SELECT id FROM $table WHERE tenant_id=? AND tender_id=? AND status IN ('sending','uncertain') LIMIT 1 FOR UPDATE");
            $s->execute([$tenant, $tender]);
            if ($s->fetchColumn()) throw new PermissionConflict('Ein Versand läuft noch oder sein Ergebnis ist ungeklärt. Bitte zuerst den Versand abschließen oder klären.');
        }
        if (DatabaseSchema::tableExists($this->pdo, 'tenant_tender_reminder_deliveries')) {
            $s = $this->pdo->prepare("SELECT id FROM tenant_tender_reminder_deliveries WHERE tenant_id=? AND kind='deadline' AND object_id=? AND status='sending' LIMIT 1 FOR UPDATE");
            $s->execute([$tenant, $tender]);
            if ($s->fetchColumn()) throw new PermissionConflict('Eine Erinnerung wird gerade versendet. Bitte anschließend erneut versuchen.');
        }
    }

    public function page(int $actor, int $tenant, array $input): array
    {
        $this->authorize($actor, $tenant);
        $query = $input['q'] ?? '';
        if (!is_string($query) || !mb_check_encoding($query, 'UTF-8') || mb_strlen($query) > 120) throw new \InvalidArgumentException('Ungültige Suche.');
        $query = trim($query);
        $from = ' FROM tenant_tender_trash trash JOIN tenders t ON t.id=trash.tender_id AND t.tenant_id=trash.tenant_id JOIN customers c ON c.id=t.customer_id LEFT JOIN users u ON u.id=trash.deleted_by';
        $where = " WHERE trash.tenant_id=? AND trash.deleted_at IS NOT NULL AND CONCAT_WS(' ',t.id,t.title,c.name) LIKE ? ESCAPE '!' AND EXISTS(SELECT 1 FROM users u WHERE u.id=? AND ".TrashPermission::userSql().")";
        $params = [$tenant, '%'.strtr($query, ['!'=>'!!','%'=>'!%','_'=>'!_']).'%', $actor, TrashPermission::TENDERS];
        $s = $this->pdo->prepare('SELECT COUNT(*)'.$from.$where); $s->execute($params);
        $pagination = PaginationService::state($input, (int)$s->fetchColumn());
        $s = $this->pdo->prepare('SELECT t.id,t.title,t.status_code,c.name AS customer_name,trash.deleted_at,u.name AS deleted_by_name'.$from.$where.' ORDER BY trash.deleted_at DESC,t.id DESC LIMIT '.(int)$pagination['per_page'].' OFFSET '.(int)$pagination['offset']);
        $s->execute($params); $rows = $s->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$row) {
            $record = (new TenantTenderWorkspace($this->pdo))->find($actor, $tenant, (int)$row['id'], false, true);
            $row['expected'] = TenantTenderWorkspace::version($record);
        }
        unset($row);
        return compact('rows', 'pagination', 'query');
    }
}
