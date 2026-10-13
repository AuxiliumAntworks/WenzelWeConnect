<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DatabaseSchema;
use PDO;
use RuntimeException;
use Throwable;

/** Operator-only deployment step. Never called by a page or an offer write workflow. */
final class OfferContactCatalogPreparation
{
    private const PACKAGE = 'offer-contact-catalog-20261012-v1';
    private const RECEIPTS = 'offer_contact_catalog_preparations';

    public function __construct(private readonly PDO $pdo) {}

    public function inspect(): array
    {
        $this->requireFreshConnection();
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
        $this->pdo->beginTransaction();
        try {
            $this->requireCatalog();
            $state = $this->snapshot(false);
            $result = ['package'=>self::PACKAGE, 'completed'=>self::completed($this->pdo), 'expected'=>$this->fingerprint($state),
                'block_ids'=>array_column($state['blocks'], 'id'), 'group_ids'=>array_column($state['groups'], 'id')];
            $this->pdo->commit();
            return $result;
        } catch (Throwable $error) {
            $this->pdo->rollBack();
            throw $error;
        }
    }

    public function apply(string $expected): array
    {
        $this->requireFreshConnection();
        if (!preg_match('/^[a-f0-9]{64}$/D', $expected)) { throw new RuntimeException('Gültiger Vorschau-Prüfwert erforderlich.'); }
        // Separate operators must not initialize the same catalog concurrently.
        $lockName = 'offer-contact-'.substr(hash('sha256', (string)$this->pdo->query('SELECT DATABASE()')->fetchColumn()), 0, 40);
        $lock = $this->pdo->prepare('SELECT GET_LOCK(?,0)'); $lock->execute([$lockName]);
        if ((int)$lock->fetchColumn() !== 1) { throw new RuntimeException('Katalogvorbereitung läuft bereits.'); }
        try {
            $this->requireCatalog();
            // DDL is intentionally outside the data transaction. A failed first attempt
            // may leave an empty receipt table; catalog writes and receipt remain atomic.
            $this->pdo->exec('CREATE TABLE IF NOT EXISTS '.self::RECEIPTS.' (
                package_key VARCHAR(80) NOT NULL PRIMARY KEY,
                before_values LONGTEXT NOT NULL, after_values LONGTEXT NOT NULL,
                executed_by VARCHAR(190) NOT NULL, executed_at DATETIME(6) NOT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
            $this->requireEngine(self::RECEIPTS);
            $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');
            $this->pdo->beginTransaction();
            try {
                // Replay is a no-op even after later manual catalog changes.
                if (self::completed($this->pdo)) { $this->pdo->commit(); return ['package'=>self::PACKAGE, 'applied'=>false, 'completed'=>true]; }
                $before = $this->snapshot(true);
                if (!hash_equals($this->fingerprint($before), $expected)) { throw new RuntimeException('Katalog wurde seit der Vorschau geändert. Neue Vorschau erforderlich.'); }
                OfferContactCatalogService::ensureContactGroup($this->pdo, true);
                OfferContactCatalogService::ensureBookingPlaceholder($this->pdo, true);
                $after = $this->snapshot(true);
                if (count($after['blocks']) !== 2 || count($after['groups']) !== 2) { throw new RuntimeException('Kontaktkatalog wurde nicht vollständig vorbereitet.'); }
                $statement = $this->pdo->prepare('INSERT INTO '.self::RECEIPTS.' VALUES(?,?,?,CURRENT_USER(),NOW(6))');
                $statement->execute([self::PACKAGE, $this->encode($before), $this->encode($after)]);
                $this->pdo->commit();
                return ['package'=>self::PACKAGE, 'applied'=>true, 'completed'=>true];
            } catch (Throwable $error) {
                if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
                throw $error;
            }
        } finally {
            $release = $this->pdo->prepare('SELECT RELEASE_LOCK(?)'); $release->execute([$lockName]);
        }
    }

    private function requireFreshConnection(): void
    {
        if ($this->pdo->inTransaction() || $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql'
            || $this->pdo->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION) {
            throw new RuntimeException('Katalogvorbereitung benötigt eine freie MySQL-Verbindung mit Exception-Fehlermodus.');
        }
    }

    private function requireEngine(string $table): void
    {
        $query = $this->pdo->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');
        $query->execute([$table]);
        if (strtoupper((string)$query->fetchColumn()) !== 'INNODB') { throw new RuntimeException('Transaktionale Katalogtabelle fehlt: '.$table); }
    }

    private function requireCatalog(): void
    {
        foreach (['offer_blocks','offer_block_groups','offer_block_categories'] as $table) { $this->requireEngine($table); }
        $columns = DatabaseSchema::cachedColumns($this->pdo, 'offer_blocks', true);
        foreach (['category_id','group_code','default_display_number','default_title','default_content','default_data_json','config_json','is_required','is_repeatable','sort_order','is_active','created_at','updated_at'] as $column) {
            if (!isset($columns[$column])) { throw new RuntimeException('Kontaktkatalog-Spalte fehlt: '.$column); }
        }
        if (!(int)$this->pdo->query('SELECT COUNT(*) FROM offer_block_categories')->fetchColumn()) { throw new RuntimeException('Bausteinkategorien fehlen.'); }
    }

    /** Read-only receipt lookup; existing initialization callers honor this transition too. */
    public static function completed(PDO $pdo): bool
    {
        if (!DatabaseSchema::tableExists($pdo, self::RECEIPTS)) { return false; }
        $query = $pdo->prepare('SELECT package_key FROM '.self::RECEIPTS.' WHERE package_key=?');
        $query->execute([self::PACKAGE]);
        return (bool)$query->fetchColumn();
    }

    private function snapshot(bool $lock): array
    {
        $suffix = $lock ? ' FOR UPDATE' : '';
        // Lock complete category selection plus the two unique code ranges. No offer
        // instances, histories, user grants or unrelated catalog records are changed.
        return [
            'categories'=>$this->pdo->query('SELECT * FROM offer_block_categories ORDER BY id'.$suffix)->fetchAll(PDO::FETCH_ASSOC),
            'groups'=>$this->pdo->query("SELECT * FROM offer_block_groups WHERE code IN ('contact_group','booking_contact') ORDER BY code,id".$suffix)->fetchAll(PDO::FETCH_ASSOC),
            'blocks'=>$this->pdo->query("SELECT * FROM offer_blocks WHERE code IN ('wenzel.contact_group','wenzel.booking_contact_placeholder') ORDER BY code,id".$suffix)->fetchAll(PDO::FETCH_ASSOC),
        ];
    }

    private function encode(array $state): string { return json_encode($state, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR); }
    private function fingerprint(array $state): string { return hash('sha256', $this->encode($state)); }
}
