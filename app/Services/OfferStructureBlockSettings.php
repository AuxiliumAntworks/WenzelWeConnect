<?php
declare(strict_types=1);
namespace App\Services;

use App\Auth\SysadminAccess;
use App\Core\DatabaseSchema;
use DomainException;
use PDO;

/** Global catalog defaults for future insertions; never updates existing offers. */
final class OfferStructureBlockSettings
{
    public function __construct(private readonly PDO $pdo) {}

    public function ready(): bool
    {
        return DatabaseSchema::cachedTableExists($this->pdo, 'offer_structure_block_defaults')
            && DatabaseSchema::cachedHasColumn($this->pdo, 'offer_block_instances', 'structure_fixed_area_key');
    }

    public function authorize(int $actor, ?int $viewRole = null, bool $lock = false): void
    {
        if ($lock && !$this->pdo->inTransaction()) { throw new \LogicException('Transaktion erforderlich.'); }
        $suffix = $lock ? ' FOR UPDATE' : '';
        $q = $this->pdo->prepare('SELECT status FROM users WHERE id=?'.$suffix);
        $q->execute([$actor]);
        if ($q->fetchColumn() !== 'active') { throw new DomainException('Aktives Benutzerkonto erforderlich.'); }
        if ($viewRole === null && SysadminAccess::allows($this->pdo, $actor, $lock)) { return; }
        if ($viewRole === null) {
            $q = $this->pdo->prepare("SELECT r.code,r.name,p.code permission_code FROM user_roles ur JOIN roles r ON r.id=ur.role_id LEFT JOIN role_permissions rp ON rp.role_id=r.id LEFT JOIN permissions p ON p.id=rp.permission_id WHERE ur.user_id=?".$suffix);
            $q->execute([$actor]);
        } else {
            $q = $this->pdo->prepare('SELECT r.code,r.name,p.code permission_code FROM roles r LEFT JOIN role_permissions rp ON rp.role_id=r.id LEFT JOIN permissions p ON p.id=rp.permission_id WHERE r.id=?'.$suffix);
            $q->execute([$viewRole]);
        }
        $permissions = [];
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if ($viewRole === null && (strtolower((string)$row['code']) === 'superadmin' || strtolower((string)$row['name']) === 'superadmin')) { return; }
            $permissions[(string)$row['permission_code']] = true;
        }
        if (!isset($permissions['settings.edit'], $permissions['offers.blocks'])) {
            throw new DomainException('Keine Berechtigung zur Pflege der Bausteinzuordnung.');
        }
    }

    public static function revision(array $block): string
    {
        return hash('sha256', json_encode([(int)$block['id'], $block['structure_insert_area_key'] ?? null, (int)($block['insert_version'] ?? 0), $block['updated_at'] ?? null], JSON_THROW_ON_ERROR));
    }

    public function rows(array $rules): array
    {
        if (!DatabaseSchema::cachedTableExists($this->pdo, 'offer_blocks')) { return []; }
        $where = DatabaseSchema::cachedHasColumn($this->pdo, 'offer_blocks', 'deleted_at') ? ' WHERE b.deleted_at IS NULL' : '';
        $defaultsReady = DatabaseSchema::cachedTableExists($this->pdo, 'offer_structure_block_defaults');
        $select = $defaultsReady ? ',d.area_key AS structure_insert_area_key,d.revision AS insert_version' : ',NULL AS structure_insert_area_key,0 AS insert_version';
        $join = $defaultsReady ? ' LEFT JOIN offer_structure_block_defaults d ON d.block_id=b.id' : '';
        $rows = $this->pdo->query('SELECT b.*'.$select.' FROM offer_blocks b'.$join.$where.' ORDER BY b.name,b.id')->fetchAll(PDO::FETCH_ASSOC);
        $layout = new OfferStructureLayout(array_column($rules, null, 'area_key'));
        foreach ($rows as &$row) {
            $row['insert_area'] = (string)(($row['structure_insert_area_key'] ?? '') ?: $layout->area($row));
            $row['insert_revision'] = self::revision($row);
        }
        unset($row);
        return $rows;
    }

    public function assign(int $actor, ?int $viewRole, int $blockId, string $area, string $revision): void
    {
        if (!$this->ready()) { throw new DomainException('Datenbankupdate 457 ist für die Bausteinzuordnung erforderlich.'); }
        if ($this->pdo->inTransaction()) { throw new \LogicException('Eigene Transaktion erforderlich.'); }
        $this->pdo->beginTransaction();
        try {
            $this->authorize($actor, $viewRole, true);
            $q = $this->pdo->prepare('SELECT * FROM offer_blocks WHERE id=? FOR UPDATE');
            $q->execute([$blockId]);
            $block = $q->fetch(PDO::FETCH_ASSOC);
            if (!$block || !empty($block['deleted_at'])) { throw new DomainException('Baustein nicht verfügbar.'); }
            $q = $this->pdo->prepare('SELECT area_key,revision FROM offer_structure_block_defaults WHERE block_id=? FOR UPDATE');
            $q->execute([$blockId]);
            $prior = $q->fetch(PDO::FETCH_ASSOC) ?: [];
            $block['structure_insert_area_key'] = $prior['area_key'] ?? null;
            $block['insert_version'] = (int)($prior['revision'] ?? 0);
            if (!hash_equals(self::revision($block), $revision)) { throw new DomainException('Der Baustein wurde inzwischen geändert. Bitte die Seite neu laden.'); }
            if ($area !== '') {
                $q = $this->pdo->prepare('SELECT area_key FROM offer_structure_rules WHERE area_key=? AND is_active=1 FOR UPDATE');
                $q->execute([$area]);
                if (!$q->fetchColumn()) { throw new DomainException('Bitte einen aktiven Strukturbereich wählen.'); }
            }
            $this->pdo->prepare('INSERT INTO offer_structure_block_defaults (block_id,area_key,revision,updated_by,updated_at) VALUES (?,?,1,?,NOW()) ON DUPLICATE KEY UPDATE area_key=VALUES(area_key),revision=revision+1,updated_by=VALUES(updated_by),updated_at=NOW()')
                ->execute([$blockId, $area !== '' ? $area : null, $actor]);
            $this->authorize($actor, $viewRole, true);
            $this->pdo->prepare('INSERT INTO audit_logs (user_id,event_type,entity_type,entity_id,ip_address,user_agent,message,new_data,created_at) VALUES (?,?,?,?,?,?,NULL,?,NOW())')
                ->execute([$actor, 'settings.offer_structure.block_assigned', 'offer_block', (string)$blockId, $_SERVER['REMOTE_ADDR'] ?? null, $_SERVER['HTTP_USER_AGENT'] ?? null,
                    json_encode(['previous_area'=>$block['structure_insert_area_key'] ?? null,'insert_area'=>$area !== '' ? $area : null,'scope'=>'future_insertions'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)]);
            $this->pdo->commit();
        } catch (\Throwable $error) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $error;
        }
    }

    /** Resolve only on insertion. Callers retain their existing offer/tenant authority. */
    public static function insertionArea(PDO $pdo, int $blockId): ?string
    {
        if (!(new self($pdo))->ready()) { return null; }
        $q = $pdo->prepare('SELECT d.area_key AS structure_insert_area_key,r.is_active FROM offer_structure_block_defaults d LEFT JOIN offer_structure_rules r ON r.area_key COLLATE utf8mb4_unicode_ci=d.area_key COLLATE utf8mb4_unicode_ci WHERE d.block_id=?');
        $q->execute([$blockId]);
        $row = $q->fetch(PDO::FETCH_ASSOC);
        $area = trim((string)($row['structure_insert_area_key'] ?? ''));
        if ($area === '') { return null; }
        if ((int)($row['is_active'] ?? 0) !== 1) { throw new DomainException('Der für neue Bausteine eingestellte Strukturbereich ist nicht mehr aktiv.'); }
        return $area;
    }
}
