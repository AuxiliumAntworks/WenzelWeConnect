<?php
declare(strict_types=1);

namespace App\Tenancy;

use App\Auth\SysadminAccess;
use DomainException;
use PDO;
use RuntimeException;
use Throwable;

/** Prepares Wenzel's new KV sequence while the legacy counter remains in service. */
final class TenantCooperationNumberRangePreparation
{
    private const LOCK_NAME = 'weconnect_tenant_number_range_bootstrap';
    private const PREFIX = 'WKV';
    private const FORMAT = '{prefix}{yy}-{number:5}';

    public function __construct(private readonly PDO $pdo) {}

    /** @return array<string,mixed> */
    public function inspect(): array
    {
        return $this->snapshot(false);
    }

    /**
     * Applies only the inspected state. The actor is rechecked inside the write transaction.
     * @return array<string,mixed>
     */
    public function apply(int $actor, string $expectedVersion): array
    {
        if ($this->pdo->inTransaction()) throw new RuntimeException('Die Nummernkreisvorbereitung benötigt eine eigene Transaktion.');
        $lock = $this->pdo->prepare('SELECT GET_LOCK(?,0)');
        $lock->execute([self::LOCK_NAME]);
        if ((int)$lock->fetchColumn() !== 1) throw new RuntimeException('Eine andere Nummernkreisvorbereitung läuft bereits.');
        try {
            $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');
            $this->pdo->beginTransaction();
            if (!SysadminAccess::allows($this->pdo, $actor, true)) throw new DomainException('Nur ein aktiver globaler Sysadmin darf den Wenzel-KV-Nummernkreis vorbereiten.');
            $before = $this->snapshot(true);
            if (!hash_equals($before['version'], $expectedVersion)) throw new DomainException('Der Nummernkreisstand hat sich seit der Prüfung geändert.');
            if (!$before['can_apply']) throw new DomainException('Der Wenzel-KV-Nummernkreis wird bereits verwendet oder der Arbeitsbereich ist freigeschaltet.');
            if ($before['prepared']) {
                $this->pdo->commit();
                return ['changed'=>false, 'before'=>$before, 'after'=>$before];
            }
            $tenant = $before['tenant_id'];
            if ($before['range'] === null) {
                $statement = $this->pdo->prepare("INSERT INTO tenant_number_ranges(tenant_id,kind,prefix,format,next_value,revision) VALUES(?,'cooperations',?,?,1,1)");
                $statement->execute([$tenant,self::PREFIX,self::FORMAT]);
            } else {
                $statement = $this->pdo->prepare("UPDATE tenant_number_ranges SET prefix=?,format=?,next_value=1,revision=revision+1 WHERE tenant_id=? AND kind='cooperations'");
                $statement->execute([self::PREFIX,self::FORMAT,$tenant]);
            }
            $after = $this->snapshot(true);
            if (!$after['prepared'] || !$after['can_apply'] || $after['legacy_counter'] !== $before['legacy_counter']) {
                throw new RuntimeException('Der vorbereitete KV-Nummernkreis konnte nicht vollständig verifiziert werden.');
            }
            $statement = $this->pdo->prepare("INSERT INTO tenant_operation_audit(tenant_id,area,actor_id,before_values,after_values,reason) VALUES(?,'numbering',?,?,?,'Neuer Wenzel-KV-Mandantennummernkreis vorbereitet')");
            $statement->execute([$tenant,$actor,json_encode($before['range'],JSON_THROW_ON_ERROR),json_encode($after['range'],JSON_THROW_ON_ERROR)]);
            $this->pdo->commit();
            return ['changed'=>true, 'before'=>$before, 'after'=>$after];
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $error;
        } finally {
            $release = $this->pdo->prepare('SELECT RELEASE_LOCK(?)');
            $release->execute([self::LOCK_NAME]);
        }
    }

    /** @return array<string,mixed> */
    private function snapshot(bool $lock): array
    {
        $statement = $this->pdo->query("SELECT id FROM app_tenants WHERE code='wenzel'".($lock?' FOR UPDATE':''));
        $ids = $statement->fetchAll(PDO::FETCH_COLUMN);
        if (count($ids) !== 1 || (int)$ids[0] < 1) throw new RuntimeException('Der Wenzel-Mandant ist nicht eindeutig vorhanden.');
        $tenant = (int)$ids[0];
        $statement = $this->pdo->prepare("SELECT prefix,format,next_value,revision FROM tenant_number_ranges WHERE tenant_id=? AND kind='cooperations'".($lock?' FOR UPDATE':''));
        $statement->execute([$tenant]);
        $range = $statement->fetch(PDO::FETCH_ASSOC) ?: null;
        $statement = $this->pdo->prepare('SELECT is_ready FROM tenant_workspace_releases WHERE tenant_id=?'.($lock?' FOR UPDATE':''));
        $statement->execute([$tenant]);
        $ready = (int)($statement->fetchColumn() ?: 0);
        $statement = $this->pdo->prepare("SELECT COUNT(*) FROM tenant_number_reservations WHERE tenant_id=? AND kind='cooperations'");
        $statement->execute([$tenant]);
        $reservations = (int)$statement->fetchColumn();
        $existingNumbers = (int)$this->pdo->query("SELECT COUNT(*) FROM cooperation_agreements WHERE agreement_number LIKE 'WKV%'")->fetchColumn();
        $otherOwner = (int)$this->pdo->query("SELECT COUNT(*) FROM tenant_number_ranges WHERE kind='cooperations' AND prefix='WKV' AND tenant_id<>".$tenant)->fetchColumn();
        $statement = $this->pdo->prepare("SELECT setting_value FROM offer_settings WHERE setting_key='cooperation_number_next' AND is_active=1 LIMIT 1");
        $statement->execute();
        $legacyCounter = $statement->fetchColumn();
        $prepared = $range !== null && $range['prefix'] === self::PREFIX && $range['format'] === self::FORMAT && (int)$range['next_value'] === 1;
        $canApply = $ready === 0 && $reservations === 0 && $existingNumbers === 0 && $otherOwner === 0;
        $state = ['tenant_id'=>$tenant,'range'=>$range,'ready'=>$ready,'reservations'=>$reservations,'existing_wkv_numbers'=>$existingNumbers,'other_wkv_owner'=>$otherOwner,'legacy_counter'=>$legacyCounter === false ? null : (string)$legacyCounter,'prepared'=>$prepared,'can_apply'=>$canApply,'proposed'=>['prefix'=>self::PREFIX,'format'=>self::FORMAT,'next_value'=>1,'preview'=>TenantNumberService::preview(self::PREFIX,self::FORMAT,1)]];
        $state['version'] = hash('sha256',json_encode($state,JSON_THROW_ON_ERROR));
        return $state;
    }
}
