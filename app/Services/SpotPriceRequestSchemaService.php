<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;

final class SpotPriceRequestSchemaService
{
    public static function sqlName(string $name): string {
        return '`' . str_replace('`', '``', $name) . '`';
    }

    public static function columnInfo(PDO $pdo, string $table, string $column): array {
        try {
            $safeTable = str_replace('`', '``', $table);
            $stmt = $pdo->query('SHOW COLUMNS FROM `'.$safeTable.'` LIKE '.$pdo->quote($column));
            $row = $stmt ? $stmt->fetch(PDO::FETCH_ASSOC) : false;
            return is_array($row) ? $row : [];
        } catch (Throwable) { return []; }
    }

    public static function columnIsAutoIncrement(PDO $pdo, string $table, string $column = 'id'): bool {
        $info = \App\Services\SpotPriceRequestSchemaService::columnInfo($pdo, $table, $column);
        return stripos((string)($info['Extra'] ?? ''), 'auto_increment') !== false;
    }

    public static function addColumn(PDO $pdo, string $table, string $column, string $definition): void {
        if (\App\Core\DatabaseSchema::hasColumn($pdo, $table, $column)) { return; }
        try {
            $pdo->exec('ALTER TABLE '.\App\Services\SpotPriceRequestSchemaService::sqlName($table).' ADD COLUMN '.\App\Services\SpotPriceRequestSchemaService::sqlName($column).' '.$definition);
        } catch (Throwable $e) {
            error_log('spot price request add column failed '.$table.'.'.$column.': '.$e->getMessage());
        }
    }

    public static function primaryKeyColumns(PDO $pdo, string $table): array {
        try {
            $safeTable = str_replace('`', '``', $table);
            $rows = $pdo->query('SHOW KEYS FROM `'.$safeTable.'` WHERE Key_name = "PRIMARY"')->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $cols = [];
            foreach ($rows as $row) { if (!empty($row['Column_name'])) { $cols[] = (string)$row['Column_name']; } }
            return $cols;
        } catch (Throwable) { return []; }
    }

    public static function ensureIdColumn(PDO $pdo, string $table): void {
        if (!\App\Core\DatabaseSchema::hasColumn($pdo, $table, 'id')) {
            try { $pdo->exec('ALTER TABLE '.\App\Services\SpotPriceRequestSchemaService::sqlName($table).' ADD COLUMN id INT UNSIGNED NOT NULL FIRST'); } catch (Throwable $e) { error_log('spot id add failed '.$table.': '.$e->getMessage()); }
        }
        $pkCols = \App\Services\SpotPriceRequestSchemaService::primaryKeyColumns($pdo, $table);
        if (!$pkCols) {
            try { $pdo->exec('ALTER TABLE '.\App\Services\SpotPriceRequestSchemaService::sqlName($table).' ADD PRIMARY KEY (id)'); } catch (Throwable $e) { error_log('spot primary key add failed '.$table.': '.$e->getMessage()); }
        }
        try { $pdo->exec('ALTER TABLE '.\App\Services\SpotPriceRequestSchemaService::sqlName($table).' MODIFY id INT UNSIGNED NOT NULL AUTO_INCREMENT'); } catch (Throwable $e) { error_log('spot id auto_increment repair skipped '.$table.': '.$e->getMessage()); }
    }

    public static function schemaEnsure(PDO $pdo): void {
        try {
            $pdo->exec("CREATE TABLE IF NOT EXISTS spot_price_requests (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                offer_id INT UNSIGNED NULL,
                block_instance_id INT UNSIGNED NULL,
                customer_id INT UNSIGNED NULL,
                customer_contact_id INT UNSIGNED NULL,
                request_type VARCHAR(20) NOT NULL DEFAULT 'ltl',
                status_code VARCHAR(40) NOT NULL DEFAULT 'submitted',
                source_code VARCHAR(30) NOT NULL DEFAULT 'quick',
                title VARCHAR(255) NOT NULL DEFAULT '',
                data_json LONGTEXT NULL,
                dispatcher_note TEXT NULL,
                dispatcher_price VARCHAR(120) NULL,
                locked_by INT UNSIGNED NULL,
                locked_at DATETIME NULL,
                created_by INT UNSIGNED NULL,
                updated_by INT UNSIGNED NULL,
                responded_by INT UNSIGNED NULL,
                responded_at DATETIME NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NULL,
                INDEX idx_spot_price_offer (offer_id),
                INDEX idx_spot_price_block (block_instance_id),
                INDEX idx_spot_price_customer (customer_id),
                INDEX idx_spot_price_status (status_code),
                INDEX idx_spot_price_lock (locked_by, locked_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $pdo->exec("CREATE TABLE IF NOT EXISTS spot_price_request_dispatchers (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                request_id INT UNSIGNED NOT NULL,
                user_id INT UNSIGNED NOT NULL,
                mail_status VARCHAR(30) NOT NULL DEFAULT 'pending',
                mail_error TEXT NULL,
                sent_at DATETIME NULL,
                response_status VARCHAR(30) NOT NULL DEFAULT 'pending',
                response_price VARCHAR(120) NULL,
                response_note TEXT NULL,
                response_data_json LONGTEXT NULL,
                responded_at DATETIME NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uq_spot_request_dispatcher (request_id, user_id),
                INDEX idx_spot_dispatcher_user (user_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    
            \App\Services\SpotPriceRequestSchemaService::ensureIdColumn($pdo, 'spot_price_requests');
            \App\Services\SpotPriceRequestSchemaService::ensureIdColumn($pdo, 'spot_price_request_dispatchers');
    
            $requestCols = [
                'offer_id' => 'INT UNSIGNED NULL',
                'block_instance_id' => 'INT UNSIGNED NULL',
                'customer_id' => 'INT UNSIGNED NULL',
                'customer_contact_id' => 'INT UNSIGNED NULL',
                'request_type' => "VARCHAR(20) NOT NULL DEFAULT 'ltl'",
                'status_code' => "VARCHAR(40) NOT NULL DEFAULT 'submitted'",
                'source_code' => "VARCHAR(30) NOT NULL DEFAULT 'quick'",
                'title' => "VARCHAR(255) NOT NULL DEFAULT ''",
                'data_json' => 'LONGTEXT NULL',
                'dispatcher_note' => 'TEXT NULL',
                'dispatcher_price' => 'VARCHAR(120) NULL',
                'locked_by' => 'INT UNSIGNED NULL',
                'locked_at' => 'DATETIME NULL',
                'created_by' => 'INT UNSIGNED NULL',
                'updated_by' => 'INT UNSIGNED NULL',
                'responded_by' => 'INT UNSIGNED NULL',
                'responded_at' => 'DATETIME NULL',
                'created_at' => 'DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP',
                'updated_at' => 'DATETIME NULL',
            ];
            foreach ($requestCols as $col => $def) { \App\Services\SpotPriceRequestSchemaService::addColumn($pdo, 'spot_price_requests', $col, $def); }
    
            $dispatcherCols = [
                'request_id' => 'INT UNSIGNED NOT NULL DEFAULT 0',
                'user_id' => 'INT UNSIGNED NOT NULL DEFAULT 0',
                'mail_status' => "VARCHAR(30) NOT NULL DEFAULT 'pending'",
                'mail_error' => 'TEXT NULL',
                'sent_at' => 'DATETIME NULL',
                'response_status' => "VARCHAR(30) NOT NULL DEFAULT 'pending'",
                'response_price' => 'VARCHAR(120) NULL',
                'response_note' => 'TEXT NULL',
                'response_data_json' => 'LONGTEXT NULL',
                'responded_at' => 'DATETIME NULL',
                'created_at' => 'DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP',
            ];
            foreach ($dispatcherCols as $col => $def) { \App\Services\SpotPriceRequestSchemaService::addColumn($pdo, 'spot_price_request_dispatchers', $col, $def); }
    
            try { $pdo->exec("ALTER TABLE spot_price_requests MODIFY offer_id INT UNSIGNED NULL"); } catch (Throwable) {}
            try { $pdo->exec("ALTER TABLE spot_price_requests MODIFY block_instance_id INT UNSIGNED NULL"); } catch (Throwable) {}
            try { $pdo->exec("ALTER TABLE spot_price_requests MODIFY customer_id INT UNSIGNED NULL"); } catch (Throwable) {}
            try { $pdo->exec("ALTER TABLE spot_price_requests MODIFY customer_contact_id INT UNSIGNED NULL"); } catch (Throwable) {}
            foreach ([
                'idx_spot_price_customer' => 'ALTER TABLE spot_price_requests ADD INDEX idx_spot_price_customer (customer_id)',
                'idx_spot_price_status' => 'ALTER TABLE spot_price_requests ADD INDEX idx_spot_price_status (status_code)',
                'idx_spot_price_lock' => 'ALTER TABLE spot_price_requests ADD INDEX idx_spot_price_lock (locked_by, locked_at)',
                'idx_spot_dispatcher_user' => 'ALTER TABLE spot_price_request_dispatchers ADD INDEX idx_spot_dispatcher_user (user_id)',
                'uq_spot_request_dispatcher' => 'ALTER TABLE spot_price_request_dispatchers ADD UNIQUE KEY uq_spot_request_dispatcher (request_id, user_id)',
            ] as $idx => $sql) { try { $pdo->exec($sql); } catch (Throwable) {} }
            \App\Services\SpotPriceRequestSchemaService::roleEnsure($pdo);
            PriceRequestConversationService::ensureSchema($pdo);
        } catch (Throwable $e) {
            error_log('spot price request schema ensure failed: '.$e->getMessage());
        }
    }

    public static function roleEnsure(PDO $pdo): void {
        try {
            if (!\App\Core\DatabaseSchema::cachedTableExists($pdo, 'roles')) { return; }
            $stmt = $pdo->prepare('SELECT id FROM roles WHERE code=:code OR name=:name LIMIT 1');
            $stmt->execute([':code'=>'dispatcher', ':name'=>'Disponent']);
            if (!$stmt->fetchColumn()) {
                $hasSystem = \App\Core\DatabaseSchema::hasColumn($pdo, 'roles', 'is_system');
                if ($hasSystem) {
                    $ins = $pdo->prepare('INSERT INTO roles (name, code, description, is_system, created_at, updated_at) VALUES (:name,:code,:description,1,NOW(),NOW())');
                } else {
                    $ins = $pdo->prepare('INSERT INTO roles (name, code, description, created_at, updated_at) VALUES (:name,:code,:description,NOW(),NOW())');
                }
                $ins->execute([':name'=>'Disponent', ':code'=>'dispatcher', ':description'=>'Disposition: Bearbeitung von Tagespreis-Preisanfragen aus Angeboten.']);
            }
        } catch (Throwable $e) { error_log('dispatcher role ensure failed: '.$e->getMessage()); }
    }
}
