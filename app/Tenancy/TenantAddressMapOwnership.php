<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Auth\SysadminAccess;
use App\Core\DatabaseSchema;
use DomainException;
use InvalidArgumentException;
use LogicException;
use PDO;
use RuntimeException;
use Throwable;

/** Reviewed, bounded legacy ownership only; no inferred records, file writes or runtime activation. */
final class TenantAddressMapOwnership
{
    private const FORMAT = 'address-map-ownership-v1';
    private const MAX_BYTES = 40*1024*1024;

    public function __construct(private readonly PDO $pdo, private readonly string $projectRoot) {}

    public static function fingerprint(array $row): string
    {
        unset($row['tenant_id']);
        ksort($row);
        // PDO native/string fetch configuration must not alter the approved identity.
        foreach ($row as &$value) if ($value !== null) $value = (string)$value;
        unset($value);
        return hash('sha256', json_encode($row, JSON_THROW_ON_ERROR));
    }

    /** May inspect the unmigrated legacy schema; emits only IDs, sizes and hashes. */
    public function inspect(int $actor, string $tenantCode, array $ids): array
    {
        $ids = $this->ids($ids);
        return $this->transaction($actor, $tenantCode, false, function(int $tenant) use ($ids, $tenantCode): array {
            $state = $this->state($ids, $tenant, false, false);
            return $this->plan($tenantCode, $state);
        });
    }

    /** The backup callback must durably retain the passed pre-write snapshot before returning. */
    public function execute(int $actor, array $plan, bool $apply = false, ?callable $backup = null): array
    {
        if (($plan['format'] ?? null) !== self::FORMAT || !is_string($plan['tenant_code'] ?? null)
            || !is_array($plan['maps'] ?? null) || !array_is_list($plan['maps'])
            || !is_string($plan['relations_sha256'] ?? null) || !preg_match('/^[a-f0-9]{64}$/D', $plan['relations_sha256'])) {
            throw new InvalidArgumentException('Ungültiger Karten-Zuordnungsplan.');
        }
        $ids = $this->ids(array_column($plan['maps'], 'id'));
        if (count($ids) !== count($plan['maps'])) throw new InvalidArgumentException('Ungültige Planzeilen.');
        $expected = [];
        foreach ($plan['maps'] as $entry) {
            foreach (['sha256','image_sha256'] as $key) if (!is_string($entry[$key] ?? null) || !preg_match('/^[a-f0-9]{64}$/D', $entry[$key])) {
                throw new InvalidArgumentException('Ungültige Karten-Prüfsumme.');
            }
            if (!is_int($entry['image_size'] ?? null) || $entry['image_size'] < 8 || $entry['image_size'] > 10*1024*1024) {
                throw new InvalidArgumentException('Ungültige Bildgröße im Plan.');
            }
            $expected[$entry['id']] = $entry;
        }
        ksort($expected, SORT_NUMERIC);
        $plan = ['format'=>self::FORMAT, 'tenant_code'=>$plan['tenant_code'],
            'maps'=>array_values($expected), 'relations_sha256'=>$plan['relations_sha256']];
        $planHash = hash('sha256', json_encode($plan, JSON_THROW_ON_ERROR));
        if ($apply && $backup === null) throw new InvalidArgumentException('Gesicherter Vorherstand erforderlich.');
        return $this->transaction($actor, $plan['tenant_code'], $apply,
            function(int $tenant) use ($actor, $plan, $planHash, $ids, $expected, $apply, $backup): array {
                $state = $this->state($ids, $tenant, $apply, true);
                $current = $this->plan($plan['tenant_code'], $state);
                if ($current !== $plan) throw new DomainException('Karte, Bild oder Zuordnung seit Prüfung geändert; Plan erneut prüfen.');
                $pending = array_keys(array_filter($state['maps'], static fn(array $row): bool => $row['tenant_id'] === null));
                if ($apply) {
                    // No addresses are printed; the CLI writes this snapshot outside the project directory.
                    $backup(['format'=>'address-map-ownership-backup-v1', 'created_at_utc'=>gmdate('c'),
                        'actor_id'=>$actor, 'tenant_id'=>$tenant, 'plan'=>$plan, 'plan_sha256'=>$planHash,
                        'maps'=>array_values($state['maps']), 'relations'=>$state['relations'], 'binding'=>$state['binding']]);
                    if ($pending) {
                        $q = $this->pdo->prepare('UPDATE customer_address_maps SET tenant_id=? WHERE tenant_id IS NULL AND id IN ('.$this->slots($pending).')');
                        $q->execute([$tenant, ...$pending]);
                        if ($q->rowCount() !== count($pending)) throw new DomainException('Parallele Zuordnung; Vorgang abgebrochen.');
                        $values = []; $params = [];
                        foreach ($pending as $id) {
                            $values[] = "(?,'address_map.ownership_assigned','customer_address_map',?,?,?,NOW())";
                            array_push($params, $actor, (string)$id, '{"tenant_id":null}', json_encode([
                                'tenant_id'=>$tenant, 'reviewed_sha256'=>$expected[$id]['sha256'],
                                'image_sha256'=>$expected[$id]['image_sha256'], 'plan_sha256'=>$planHash], JSON_THROW_ON_ERROR));
                        }
                        $q = $this->pdo->prepare('INSERT INTO audit_logs(user_id,event_type,entity_type,entity_id,old_data,new_data,created_at) VALUES '.implode(',', $values));
                        $q->execute($params);
                    }
                    if ($state['binding']['tenant_id'] === null) {
                        $q = $this->pdo->prepare('UPDATE tenant_address_map_legacy_binding SET tenant_id=?,prepared_by=?,prepared_at=NOW(6) WHERE id=1 AND tenant_id IS NULL AND activated_at IS NULL');
                        $q->execute([$tenant, $actor]);
                        if ($q->rowCount() !== 1) throw new DomainException('Karten-Übergangsbindung wurde geändert.');
                    }
                    if (!SysadminAccess::allows($this->pdo, $actor, true)) throw new DomainException('Globale Sysadmin-Berechtigung wurde entzogen.');
                }
                return ['mode'=>$apply?'apply':'check', 'tenant_id'=>$tenant, 'reviewed'=>count($ids),
                    'pending_before'=>count($pending), 'assigned'=>$apply?count($pending):0,
                    'already_assigned'=>count($ids)-count($pending), 'plan_sha256'=>$planHash, 'activated'=>false];
            });
    }

    private function ids(array $ids): array
    {
        if (!array_is_list($ids) || !$ids || count($ids)>100) throw new InvalidArgumentException('Ein Plan benötigt 1 bis 100 ausdrückliche Karten-IDs.');
        foreach ($ids as $id) if (!is_int($id) || $id<1) throw new InvalidArgumentException('Ungültige Karten-ID.');
        if (count(array_unique($ids)) !== count($ids)) throw new InvalidArgumentException('Doppelte Karten-ID.');
        sort($ids, SORT_NUMERIC); return $ids;
    }

    private function slots(array $values): string { return implode(',', array_fill(0, count($values), '?')); }

    private function transaction(int $actor, string $tenantCode, bool $apply, callable $action): array
    {
        if ($this->pdo->inTransaction()) throw new LogicException('Eigene Transaktion erforderlich.');
        if (!preg_match('/^[a-z0-9_-]{1,60}$/D', $tenantCode)) throw new InvalidArgumentException('Ungültiger Mandantencode.');
        $this->pdo->exec($apply ? 'SET TRANSACTION ISOLATION LEVEL SERIALIZABLE' : 'SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
        $this->pdo->beginTransaction(); $committing = false;
        try {
            if (!SysadminAccess::allows($this->pdo, $actor, $apply)) throw new DomainException('Aktiver globaler Sysadmin erforderlich.');
            $q = $this->pdo->prepare('SELECT id,access_enabled FROM app_tenants WHERE code=?'.($apply?' FOR UPDATE':''));
            $q->execute([$tenantCode]); $tenants = $q->fetchAll(PDO::FETCH_ASSOC);
            if (count($tenants)!==1 || !(int)$tenants[0]['access_enabled']) throw new DomainException('Zielmandant fehlt oder ist nicht freigegeben.');
            $result = $action((int)$tenants[0]['id']);
            $committing = true; $this->pdo->commit(); return $result;
        } catch (Throwable $e) {
            try { if ($this->pdo->inTransaction()) $this->pdo->rollBack(); }
            catch (Throwable) { throw new RuntimeException('Transaktionsabschluss ungeklärt. Sicherung erhalten und denselben Plan lesend prüfen.', 0, $e); }
            if ($committing && $apply) throw new RuntimeException('Zuordnungsabschluss ungeklärt. Sicherung erhalten und denselben Plan lesend prüfen.', 0, $e);
            throw $e;
        }
    }

    private function state(array $ids, int $tenant, bool $write, bool $requireSchema): array
    {
        $lock = $write ? ' FOR UPDATE' : '';
        $columns = DatabaseSchema::columns($this->pdo, 'customer_address_maps');
        foreach (['id','customer_id','title','rows_json','image_name','created_by','created_at'] as $column) {
            if (!isset($columns[$column])) throw new DomainException('Kartenschema unvollständig.');
        }
        if ($requireSchema && !isset($columns['tenant_id'])) throw new DomainException('Karten-Mandantenspalte fehlt. Migration 461 prüfen.');
        $binding = null;
        if (DatabaseSchema::tableExists($this->pdo, 'tenant_address_map_legacy_binding')) {
            $binding = $this->pdo->query('SELECT * FROM tenant_address_map_legacy_binding WHERE id=1'.$lock)->fetch(PDO::FETCH_ASSOC) ?: null;
        }
        if ($requireSchema && !$binding) throw new DomainException('Karten-Übergangsschema fehlt. Migration 461 prüfen.');
        if ($binding && ($binding['activated_at'] !== null || ($binding['tenant_id'] !== null && (int)$binding['tenant_id'] !== $tenant))) {
            throw new DomainException('Karten-Bestandsbindung ist bereits aktiviert oder gehört zu einem anderen Mandanten.');
        }
        $q = $this->pdo->prepare('SELECT id,OCTET_LENGTH(rows_json) bytes FROM customer_address_maps WHERE id IN ('.$this->slots($ids).') ORDER BY id'.$lock);
        $q->execute($ids); $sizes = $q->fetchAll(PDO::FETCH_ASSOC);
        if (count($sizes)!==count($ids) || array_sum(array_column($sizes, 'bytes'))>self::MAX_BYTES) throw new DomainException('Karten fehlen oder Plan überschreitet die Datenmenge.');
        $q = $this->pdo->prepare('SELECT * FROM customer_address_maps WHERE id IN ('.$this->slots($ids).') ORDER BY id'.$lock);
        $q->execute($ids); $maps = [];
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $row += ['tenant_id'=>null];
            if ($row['tenant_id']!==null && (int)$row['tenant_id']!==$tenant) throw new DomainException('Bestehende fremde Mandantenzuordnung bleibt unverändert.');
            if (!preg_match('/^[a-f0-9]{48}\.png$/D', (string)$row['image_name'])) throw new DomainException('Ungültige Kartendatei.');
            $maps[(int)$row['id']] = $row;
        }
        $customers = array_values(array_unique(array_column($maps, 'customer_id')));
        $q = $this->pdo->prepare('SELECT id FROM customers WHERE id IN ('.$this->slots($customers).') ORDER BY id'.$lock);
        $q->execute($customers);
        if (count($q->fetchAll(PDO::FETCH_COLUMN))!==count($customers)) throw new DomainException('Kundenbezug fehlt.');
        $relations = [];
        foreach (['offer','lead'] as $kind) {
            if (!DatabaseSchema::tableExists($this->pdo, $kind.'_address_maps')) continue;
            $q = $this->pdo->prepare('SELECT a.*,p.id parent_id,p.tenant_id parent_tenant,p.customer_id parent_customer
                FROM '.$kind.'_address_maps a LEFT JOIN '.$kind.'s p ON p.id=a.'.$kind.'_id
                WHERE a.map_id IN ('.$this->slots($ids).') ORDER BY a.map_id,a.'.$kind.'_id LIMIT 1001'.$lock);
            $q->execute($ids); $rows = $q->fetchAll(PDO::FETCH_ASSOC);
            if (count($rows)>1000) throw new DomainException('Zu viele Kartenbezüge; Plan kleiner aufteilen.');
            foreach ($rows as $row) {
                if (!$row['parent_id'] || (int)$row['parent_tenant']!==$tenant || (int)$row['parent_customer']!==(int)$maps[(int)$row['map_id']]['customer_id']) {
                    throw new DomainException('Vorgangsbezug widerspricht der bestätigten Kartenzuordnung.');
                }
                ksort($row); foreach ($row as &$value) if ($value!==null) $value=(string)$value; unset($value);
                $relations[] = ['kind'=>$kind, 'row'=>$row];
            }
        }
        // Detect legacy filename sharing without a query for every map.
        $names = array_values(array_unique(array_column($maps, 'image_name')));
        $owner = isset($columns['tenant_id']) ? 'tenant_id' : 'NULL AS tenant_id';
        $q = $this->pdo->prepare('SELECT id,'.$owner.' FROM customer_address_maps WHERE image_name IN ('.$this->slots($names).') ORDER BY id LIMIT 1001'.$lock);
        $q->execute($names); $shared = $q->fetchAll(PDO::FETCH_ASSOC);
        if (count($shared)>1000) throw new DomainException('Zu viele gemeinsame Dateireferenzen.');
        foreach ($shared as $row) if (!isset($maps[(int)$row['id']]) && (int)($row['tenant_id']??0)!==$tenant) {
            throw new DomainException('Kartendatei hat eine fremde oder ungeprüfte weitere Referenz.');
        }
        $images = []; $total = 0;
        foreach ($names as $name) {
            $bytes = (new TenantOfferAssetFile($this->projectRoot))->read('storage/customer_address_maps/'.$name, 10*1024*1024);
            if (!str_starts_with($bytes, "\x89PNG\r\n\x1a\n")) throw new DomainException('Kartendatei ist ungültig.');
            $total += strlen($bytes);
            if ($total>self::MAX_BYTES) throw new DomainException('Plan überschreitet die Bilddatenmenge.');
            $images[$name] = ['image_size'=>strlen($bytes), 'image_sha256'=>hash('sha256', $bytes)];
        }
        return ['maps'=>$maps, 'relations'=>$relations, 'images'=>$images, 'binding'=>$binding];
    }

    private function plan(string $tenantCode, array $state): array
    {
        $entries = [];
        foreach ($state['maps'] as $id=>$row) $entries[] = ['id'=>$id, 'sha256'=>self::fingerprint($row)] + $state['images'][$row['image_name']];
        return ['format'=>self::FORMAT, 'tenant_code'=>$tenantCode, 'maps'=>$entries,
            'relations_sha256'=>hash('sha256', json_encode($state['relations'], JSON_THROW_ON_ERROR))];
    }
}
