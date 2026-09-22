<?php
namespace App\Core;

use PDO;
use Throwable;

final class Audit
{
    /** @var array<int,array<string,mixed>> */
    private static array $pendingDbChanges = [];
    private static bool $shutdownRegistered = false;

    public static function log(string $eventType, ?int $userId = null, ?string $entityType = null, ?string $entityId = null, ?array $data = null): void
    {
        try {
            $pdo = Database::pdo();
            self::ensureLegacyCompatible($pdo);
            $stmt = $pdo->prepare('INSERT INTO audit_logs (user_id, event_type, entity_type, entity_id, ip_address, user_agent, message, new_data, created_at) VALUES (:user_id, :event_type, :entity_type, :entity_id, :ip, :ua, :message, :new_data, NOW())');
            $stmt->execute([
                ':user_id' => $userId,
                ':event_type' => $eventType,
                ':entity_type' => $entityType,
                ':entity_id' => $entityId,
                ':ip' => $_SERVER['REMOTE_ADDR'] ?? null,
                ':ua' => $_SERVER['HTTP_USER_AGENT'] ?? null,
                ':message' => $data['message'] ?? null,
                ':new_data' => $data ? json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
            ]);
        } catch (Throwable $e) {
            error_log('Audit failed: ' . $e->getMessage());
        }

        // v400: Nach fachlichen Save-Events sofort finalisieren.
        // In v399 wurde nur auf den Shutdown-Hook vertraut; je nach Redirect/Server-Setup
        // kam dadurch kein Eintrag im change_logs an. Wenn z.B. offer.saved, customer.updated
        // oder user.saved nach dem Speichern aufgerufen wird, wird der zuvor gepufferte
        // DB-Vorher-Stand direkt gegen den aktuellen DB-Stand verglichen.
        if ($entityType !== null && $entityId !== null) {
            self::finalizePendingFor($entityType, $entityId);
        }
    }

    public static function change(string $entityType, string $entityId, ?array $before, ?array $after, ?int $userId = null, string $eventType = 'change.updated', array $meta = []): void
    {
        try {
            $pdo = Database::pdo();
            if (!self::tableExists($pdo, 'change_logs')) { self::log($eventType, $userId, $entityType, $entityId, $meta + ['before'=>$before, 'after'=>$after]); return; }
            [$changed, $diff] = self::diff($before ?? [], $after ?? []);
            if (!$changed && $eventType === 'change.updated') { return; }
            $stmt = $pdo->prepare('INSERT INTO change_logs (user_id,event_type,entity_type,entity_id,table_name,record_id,url,method,ip_address,user_agent,before_data,after_data,changed_fields,meta_data,created_at) VALUES (:uid,:event,:etype,:eid,:table_name,:record_id,:url,:method,:ip,:ua,:before_data,:after_data,:changed_fields,:meta,NOW())');
            $stmt->execute([
                ':uid'=>$userId,
                ':event'=>$eventType,
                ':etype'=>$entityType,
                ':eid'=>$entityId,
                ':table_name'=>$meta['table_name'] ?? null,
                ':record_id'=>$meta['record_id'] ?? null,
                ':url'=>substr((string)($_SERVER['REQUEST_URI'] ?? ''),0,500),
                ':method'=>(string)($_SERVER['REQUEST_METHOD'] ?? ''),
                ':ip'=>$_SERVER['REMOTE_ADDR'] ?? null,
                ':ua'=>$_SERVER['HTTP_USER_AGENT'] ?? null,
                ':before_data'=>json_encode($before, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),
                ':after_data'=>json_encode($after, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),
                ':changed_fields'=>json_encode($diff, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),
                ':meta'=>json_encode($meta, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),
            ]);
        } catch (Throwable $e) { error_log('Audit change failed: '.$e->getMessage()); }
    }

    public static function request(?int $userId = null): void
    {
        // v403: keine POST-Feld-Protokollierung mehr.
        // Die bisherige POST-/Shutdown-Logik hat Formular-Hilfsfelder, Defaults und
        // Editor.js-Metadaten als fachliche Änderung gewertet. Ab v403 protokolliert
        // ausschließlich der zentrale DB-Mutationslayer nach erfolgreichem SQL-Write.
        // Dadurch gilt: gespeichert = protokolliert, aber nur tatsächliche DB-Änderungen.
        return;
    }

    public static function snapshotRow(PDO $pdo, string $table, int|string $id, string $pk = 'id'): ?array
    {
        try {
            if (!self::tableExists($pdo, $table)) { return null; }
            $safeTable = str_replace('`','``',$table); $safePk = str_replace('`','``',$pk);
            $stmt = $pdo->prepare("SELECT * FROM `{$safeTable}` WHERE `{$safePk}`=:id LIMIT 1");
            $stmt->execute([':id'=>$id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            return $row ?: null;
        } catch (Throwable) { return null; }
    }

    public static function restore(int $logId, ?int $userId = null): bool
    {
        $pdo = Database::pdo();
        if (!self::tableExists($pdo, 'change_logs')) { return false; }
        $stmt = $pdo->prepare('SELECT * FROM change_logs WHERE id=:id LIMIT 1');
        $stmt->execute([':id'=>$logId]);
        $log = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$log || !empty($log['reverted_at'])) { return false; }
        $table = (string)($log['table_name'] ?? ''); $recordId = (string)($log['record_id'] ?? '');
        if ($table === '' || $recordId === '') { return false; }
        $before = json_decode((string)($log['before_data'] ?? ''), true);
        if (!is_array($before) || !$before) { return false; }
        $cols = self::columns($pdo, $table);
        $sets=[]; $params=[':id'=>$recordId];
        foreach ($before as $k=>$v) {
            if ($k === 'id' || !isset($cols[$k])) { continue; }
            $safe = str_replace('`','``',$k); $ph=':c_'.$k; $sets[]="`{$safe}`={$ph}"; $params[$ph]=$v;
        }
        if (!$sets) { return false; }
        $safeTable = str_replace('`','``',$table);
        $pdo->prepare("UPDATE `{$safeTable}` SET ".implode(',', $sets)." WHERE id=:id LIMIT 1")->execute($params);
        $pdo->prepare('UPDATE change_logs SET reverted_by=:uid,reverted_at=NOW() WHERE id=:id')->execute([':uid'=>$userId, ':id'=>$logId]);
        self::log('change.reverted', $userId, (string)$log['entity_type'], (string)$log['entity_id'], ['log_id'=>$logId,'table'=>$table,'record_id'=>$recordId]);
        return true;
    }

    public static function ensureChangeLogStorage(PDO $pdo): void
    {
        // MySQL beendet aktive Transaktionen bei DDL implizit. Schema-Reparaturen
        // dürfen daher ausschließlich außerhalb fachlicher Transaktionen laufen.
        if ($pdo->inTransaction()) { return; }
        try {
            $pdo->exec("CREATE TABLE IF NOT EXISTS change_logs (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                user_id INT UNSIGNED NULL,
                event_type VARCHAR(120) NOT NULL DEFAULT 'change.updated',
                entity_type VARCHAR(120) NULL,
                entity_id VARCHAR(190) NULL,
                table_name VARCHAR(120) NULL,
                record_id VARCHAR(190) NULL,
                url VARCHAR(500) NULL,
                method VARCHAR(12) NULL,
                ip_address VARCHAR(64) NULL,
                user_agent VARCHAR(500) NULL,
                before_data LONGTEXT NULL,
                after_data LONGTEXT NULL,
                changed_fields LONGTEXT NULL,
                meta_data LONGTEXT NULL,
                reverted_by INT UNSIGNED NULL,
                reverted_at DATETIME NULL,
                created_at DATETIME NOT NULL,
                PRIMARY KEY (id),
                KEY idx_change_logs_entity (entity_type, entity_id),
                KEY idx_change_logs_table_record (table_name, record_id),
                KEY idx_change_logs_user_created (user_id, created_at),
                KEY idx_change_logs_created (created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            self::ensureChangeLogCompatible($pdo);
        } catch (Throwable $e) {
            error_log('Audit change_logs storage repair failed: '.$e->getMessage());
        }
    }

    public static function redactUrl(string $url): string
    {
        $url = trim($url);
        if ($url === '' || !str_contains($url, '?')) { return $url; }
        [$path, $query] = array_pad(explode('?', $url, 2), 2, '');
        if ($query === '') { return $path; }
        $parts = [];
        foreach (explode('&', $query) as $part) {
            [$rawKey, $rawValue] = array_pad(explode('=', $part, 2), 2, '');
            $key = strtolower(urldecode($rawKey));
            if (preg_match('/(?:^|_)(?:secret|token|password|api[_-]?key|credential|auth|code|key)(?:$|_)/i', $key)) {
                $rawValue = rawurlencode('[REDACTED]');
            }
            $parts[] = $rawKey.($rawValue !== '' ? '='.$rawValue : '');
        }
        return $path.'?'.implode('&', $parts);
    }



    public static function beforePostChangeLog(?int $userId = null): void
    {
        // Kompatibilitätswrapper für ältere Aufrufe.
        self::captureBeforeSave($userId);
    }

    private static function captureBeforeSave(?int $userId = null): void
    {
        try {
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') { return; }
            $pdo = Database::pdo();
            if (!self::tableExists($pdo, 'change_logs')) { return; }
            self::ensureChangeLogCompatible($pdo);
            $path = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '';
            $targets = self::detectChangeTargets($path, $_POST);
            foreach ($targets as $target) {
                $table = (string)$target['table'];
                $id = (string)$target['id'];
                $pk = (string)($target['pk'] ?? 'id');
                if ($table === '' || $id === '') { continue; }
                $before = self::snapshotRow($pdo, $table, $id, $pk);
                if (!$before) { continue; }
                $key = $table.':'.$pk.':'.$id;
                self::$pendingDbChanges[$key] = [
                    'user_id' => $userId,
                    'table' => $table,
                    'pk' => $pk,
                    'id' => $id,
                    'entity_type' => (string)($target['entity_type'] ?? $table),
                    'before' => $before,
                    'url' => substr((string)($_SERVER['REQUEST_URI'] ?? ''),0,500),
                    'method' => (string)($_SERVER['REQUEST_METHOD'] ?? ''),
                ];
            }
            if (self::$pendingDbChanges && !self::$shutdownRegistered) {
                self::$shutdownRegistered = true;
                register_shutdown_function([self::class, 'finalizeDbChangeLog']);
            }
        } catch (Throwable $e) { error_log('Audit captureBeforeSave failed: '.$e->getMessage()); }
    }

    public static function finalizeDbChangeLog(): void
    {
        if (!self::$pendingDbChanges) { return; }
        try {
            $pdo = Database::pdo();
            if (!self::tableExists($pdo, 'change_logs')) { return; }
            self::ensureChangeLogCompatible($pdo);
            foreach (self::$pendingDbChanges as $pending) {
                $table = (string)$pending['table'];
                $pk = (string)$pending['pk'];
                $id = (string)$pending['id'];
                $before = is_array($pending['before'] ?? null) ? $pending['before'] : [];
                $after = self::snapshotRow($pdo, $table, $id, $pk);
                if (!$after) { continue; }
                [$changed, $diff] = self::diffDbRows($before, $after);
                if (!$changed) { continue; }
                self::insertChangeLog(
                    $pdo,
                    (string)($pending['entity_type'] ?? $table),
                    $id,
                    $before,
                    $after,
                    (int)($pending['user_id'] ?? 0) ?: null,
                    'change.updated',
                    [
                        'table_name' => $table,
                        'record_id' => $id,
                        'change_kind' => 'db_before_after',
                        'note' => 'Echte Änderung aus Datenbankvergleich: Stand vor dem Speichern gegen Stand nach dem Speichern.',
                    ],
                    $diff,
                    (string)($pending['url'] ?? ''),
                    (string)($pending['method'] ?? 'POST')
                );
            }
        } catch (Throwable $e) { error_log('Audit finalizeDbChangeLog failed: '.$e->getMessage()); }
    }

    public static function finalizePendingFor(?string $entityType = null, int|string|null $entityId = null): void
    {
        if (!self::$pendingDbChanges) { return; }
        try {
            $pdo = Database::pdo();
            if (!self::tableExists($pdo, 'change_logs')) { return; }
            self::ensureChangeLogCompatible($pdo);

            foreach (array_keys(self::$pendingDbChanges) as $key) {
                $pending = self::$pendingDbChanges[$key];
                if ($entityType !== null && (string)($pending['entity_type'] ?? '') !== (string)$entityType) { continue; }
                if ($entityId !== null && (string)($pending['id'] ?? '') !== (string)$entityId) { continue; }

                $table = (string)$pending['table'];
                $pk = (string)$pending['pk'];
                $id = (string)$pending['id'];
                $before = is_array($pending['before'] ?? null) ? $pending['before'] : [];
                $after = self::snapshotRow($pdo, $table, $id, $pk);
                if (!$after) { unset(self::$pendingDbChanges[$key]); continue; }

                [$changed, $diff] = self::diffDbRows($before, $after);
                if ($changed) {
                    self::insertChangeLog(
                        $pdo,
                        (string)($pending['entity_type'] ?? $table),
                        $id,
                        $before,
                        $after,
                        (int)($pending['user_id'] ?? 0) ?: null,
                        'change.updated',
                        [
                            'table_name' => $table,
                            'record_id' => $id,
                            'change_kind' => 'db_before_after_immediate',
                            'note' => 'Echte Änderung aus Datenbankvergleich: vor dem Speichern gegen nach dem Speichern. Sofort finalisiert nach Save-Event.',
                        ],
                        $diff,
                        (string)($pending['url'] ?? ''),
                        (string)($pending['method'] ?? 'POST')
                    );
                }
                unset(self::$pendingDbChanges[$key]);
            }
        } catch (Throwable $e) { error_log('Audit finalizePendingFor failed: '.$e->getMessage()); }
    }

    private static function ensureChangeLogCompatible(PDO $pdo): void
    {
        if ($pdo->inTransaction()) { return; }
        if (!self::tableExists($pdo, 'change_logs')) { return; }
        $cols = self::columns($pdo, 'change_logs');
        $definitions = [
            'table_name' => 'ALTER TABLE change_logs ADD COLUMN table_name VARCHAR(120) NULL AFTER entity_id',
            'record_id' => 'ALTER TABLE change_logs ADD COLUMN record_id VARCHAR(190) NULL AFTER table_name',
            'url' => 'ALTER TABLE change_logs ADD COLUMN url VARCHAR(500) NULL AFTER record_id',
            'method' => 'ALTER TABLE change_logs ADD COLUMN method VARCHAR(12) NULL AFTER url',
            'ip_address' => 'ALTER TABLE change_logs ADD COLUMN ip_address VARCHAR(64) NULL AFTER method',
            'user_agent' => 'ALTER TABLE change_logs ADD COLUMN user_agent VARCHAR(500) NULL AFTER ip_address',
            'before_data' => 'ALTER TABLE change_logs ADD COLUMN before_data LONGTEXT NULL AFTER user_agent',
            'after_data' => 'ALTER TABLE change_logs ADD COLUMN after_data LONGTEXT NULL AFTER before_data',
            'changed_fields' => 'ALTER TABLE change_logs ADD COLUMN changed_fields LONGTEXT NULL AFTER after_data',
            'meta_data' => 'ALTER TABLE change_logs ADD COLUMN meta_data LONGTEXT NULL AFTER changed_fields',
            'reverted_by' => 'ALTER TABLE change_logs ADD COLUMN reverted_by INT UNSIGNED NULL AFTER meta_data',
            'reverted_at' => 'ALTER TABLE change_logs ADD COLUMN reverted_at DATETIME NULL AFTER reverted_by',
        ];
        foreach ($definitions as $column => $sql) {
            if (!isset($cols[$column])) {
                try { $pdo->exec($sql); } catch (Throwable $e) { error_log('Audit change_logs column repair failed '.$column.': '.$e->getMessage()); }
            }
        }
    }

    private static function insertChangeLog(PDO $pdo, string $entityType, string $entityId, ?array $before, ?array $after, ?int $userId, string $eventType, array $meta, array $diff, ?string $url = null, ?string $method = null): void
    {
        self::ensureChangeLogCompatible($pdo);
        // Zentrale letzte Schutzschicht: Auch manuell erzeugte Snapshots dürfen
        // keine Passwörter, Tokens, Secrets oder technische Felder persistieren.
        $before = is_array($before) ? self::filterAuditRow($before, array_keys($before), true) : null;
        $after = is_array($after) ? self::filterAuditRow($after, array_keys($after), true) : null;
        $diff = array_filter(
            $diff,
            static fn (mixed $value, string|int $field): bool => self::isMeaningfulAuditField((string)$field),
            ARRAY_FILTER_USE_BOTH
        );
        $stmt = $pdo->prepare('INSERT INTO change_logs (user_id,event_type,entity_type,entity_id,table_name,record_id,url,method,ip_address,user_agent,before_data,after_data,changed_fields,meta_data,created_at) VALUES (:uid,:event,:etype,:eid,:table_name,:record_id,:url,:method,:ip,:ua,:before_data,:after_data,:changed_fields,:meta,NOW())');
        $stmt->execute([
            ':uid'=>$userId,
            ':event'=>$eventType,
            ':etype'=>$entityType,
            ':eid'=>$entityId,
            ':table_name'=>$meta['table_name'] ?? null,
            ':record_id'=>$meta['record_id'] ?? null,
            ':url'=>substr(self::redactUrl((string)($url ?? ($_SERVER['REQUEST_URI'] ?? ''))),0,500),
            ':method'=>(string)($method ?? ($_SERVER['REQUEST_METHOD'] ?? '')),
            ':ip'=>$_SERVER['REMOTE_ADDR'] ?? null,
            ':ua'=>$_SERVER['HTTP_USER_AGENT'] ?? null,
            ':before_data'=>json_encode($before, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),
            ':after_data'=>json_encode($after, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),
            ':changed_fields'=>json_encode($diff, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),
            ':meta'=>json_encode($meta, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),
        ]);
    }

    private static function sanitizePost(array $post): array
    {
        foreach (['csrf_token','password','password_confirm','client_secret','smtp_password'] as $sensitive) {
            if (array_key_exists($sensitive, $post)) { $post[$sensitive] = '[geschützt]'; }
        }
        return $post;
    }

    private static function detectChangeTargets(string $path, array $post): array
    {
        $id = $post['id'] ?? ($_GET['id'] ?? null);
        $targets = [];
        $map = [
            '/system/offers/edit' => ['offers', 'offer'],
            '/system/offers/show' => ['offers', 'offer'],
            '/system/customers' => ['customers', 'customer'],
            '/system/users' => ['users', 'user'],
            '/system/roles' => ['roles', 'role'],
            '/system/settings/blocks' => ['offer_blocks', 'offer_block'],
            '/system/settings/offers' => ['offer_settings', 'offer_settings'],
            '/system/settings/customer-portal' => ['offer_settings', 'offer_settings'],
        ];
        foreach ($map as $needle => [$table, $entity]) {
            if (str_starts_with($path, $needle)) {
                if ($table === 'offer_settings') { return []; }
                if ($id !== null && (string)$id !== '' && ctype_digit((string)$id)) { $targets[] = ['table'=>$table, 'id'=>(string)$id, 'entity_type'=>$entity, 'pk'=>'id']; }
            }
        }
        foreach (['offer_id' => ['offers','offer'], 'customer_id' => ['customers','customer'], 'user_id' => ['users','user'], 'role_id' => ['roles','role']] as $key => [$table,$entity]) {
            if (!empty($post[$key]) && ctype_digit((string)$post[$key])) { $targets[] = ['table'=>$table, 'id'=>(string)$post[$key], 'entity_type'=>$entity, 'pk'=>'id']; }
        }
        $seen=[]; $out=[];
        foreach($targets as $t){ $k=$t['table'].':'.$t['id']; if(isset($seen[$k])) continue; $seen[$k]=true; $out[]=$t; }
        return $out;
    }

    private static function listTables(PDO $pdo): array
    {
        try { return array_map('strval', $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN)); } catch (Throwable) { return []; }
    }

    private static function diff(array $before, array $after): array
    {
        // Wichtig: Bei Formularspeicherungen enthält $after bewusst nur die tatsächlich
        // gesendeten und zur Zieltabelle passenden Felder. Nicht gesendete DB-Spalten
        // dürfen daher NICHT als Änderung gegen NULL gewertet werden.
        $keys = array_keys($after);
        $diff = [];
        foreach ($keys as $k) {
            if (in_array($k, ['updated_at','created_at'], true)) { continue; }
            $a = $before[$k] ?? null;
            $b = $after[$k] ?? null;
            if (!self::auditValuesEqual($a, $b)) {
                $diff[$k] = ['before'=>$a, 'after'=>$b];
            }
        }
        return [!empty($diff), $diff];
    }


    private static function diffDbRows(array $before, array $after): array
    {
        $ignore = [
            'updated_at' => true,
            'updated_by' => true,
            'last_login_at' => true,
            'last_seen_at' => true,
        ];
        $keys = array_unique(array_merge(array_keys($before), array_keys($after)));
        $diff = [];
        foreach ($keys as $k) {
            if (isset($ignore[$k])) { continue; }
            $aExists = array_key_exists($k, $before);
            $bExists = array_key_exists($k, $after);
            if (!$aExists && !$bExists) { continue; }
            $a = $aExists ? $before[$k] : null;
            $b = $bExists ? $after[$k] : null;
            if (!self::auditValuesEqual($a, $b)) {
                $diff[$k] = ['before'=>$a, 'after'=>$b];
            }
        }
        return [!empty($diff), $diff];
    }

    private static function auditValuesEqual(mixed $a, mixed $b): bool
    {
        return self::normalizeAuditValue($a) === self::normalizeAuditValue($b);
    }

    private static function normalizeAuditValue(mixed $value): string
    {
        if ($value === null) { return ''; }
        if (is_bool($value)) { return $value ? '1' : '0'; }
        if (is_int($value) || is_float($value)) { return rtrim(rtrim((string)$value, '0'), '.'); }
        if (is_array($value)) { $value = json_encode($value, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES); }
        $string = trim((string)$value);
        if ($string === '') { return ''; }

        // Editor.js-Inhalte neutralisieren: verglichen wird der sichtbare Text,
        // nicht technische JSON-Metadaten wie version 2.31.6.
        $decoded = json_decode($string, true);
        if (is_array($decoded) && array_key_exists('blocks', $decoded)) {
            if (function_exists('editorjs_plain_text')) {
                $string = trim((string)\editorjs_plain_text($string));
            } else {
                $parts = [];
                foreach (($decoded['blocks'] ?? []) as $block) {
                    if (!is_array($block)) { continue; }
                    $data = $block['data'] ?? [];
                    if (isset($data['text'])) { $parts[] = (string)$data['text']; }
                    if (isset($data['items']) && is_array($data['items'])) { $parts[] = implode(' ', array_map('strval', $data['items'])); }
                }
                $string = trim(strip_tags(implode("
", $parts)));
            }
        }

        // Whitespace normalisieren, damit Browser-Zeilenumbrüche/Spaces nicht als
        // künstliche Änderung zählen.
        $string = html_entity_decode(strip_tags($string), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $string = preg_replace('/\s+/u', ' ', trim($string)) ?? trim($string);
        return $string;
    }


    public static function isSqlMutation(string $sql): bool
    {
        $sql = trim($sql);
        if ($sql === '') { return false; }
        if (!preg_match('/^(INSERT|UPDATE|DELETE)\b/i', $sql)) { return false; }
        $table = self::extractMutationTable($sql);
        if ($table === null) { return false; }
        return self::isAuditableTable($table);
    }

    public static function captureSqlMutationBefore(PDO $pdo, string $sql, array $params = []): array
    {
        if ($pdo instanceof AuditedPDO && !$pdo->auditEnabled()) { return []; }
        try {
            $table = self::extractMutationTable($sql);
            $type = self::extractMutationType($sql);
            if (!$table || !$type || !self::tableExists($pdo, $table)) { return []; }
            if (!self::isAuditableTable($table)) { return []; }
            self::ensureChangeLogCompatible($pdo);

            $recordId = self::extractRecordId($sql, $params);
            $setColumns = $type === 'UPDATE' ? self::extractUpdateSetColumns($sql) : [];
            $insertColumns = $type === 'INSERT' ? self::extractInsertColumns($sql) : [];
            $rows = [];

            if (($type === 'UPDATE' || $type === 'DELETE') && $recordId !== null) {
                $row = self::snapshotRow($pdo, $table, $recordId, 'id');
                if ($row) { $rows[(string)$recordId] = $row; }
            }

            return [
                'type' => $type,
                'table' => $table,
                'record_id' => $recordId,
                'before_rows' => $rows,
                'set_columns' => $setColumns,
                'insert_columns' => $insertColumns,
                'url' => substr((string)($_SERVER['REQUEST_URI'] ?? ''), 0, 500),
                'method' => (string)($_SERVER['REQUEST_METHOD'] ?? ''),
                'params' => self::sanitizeAuditParams($params, $sql),
            ];
        } catch (Throwable $e) {
            error_log('Audit SQL before failed: '.$e->getMessage());
            return [];
        }
    }

    public static function finalizeSqlMutationAfter(PDO $pdo, string $sql, array $params = [], array $ctx = [], int $affectedRows = 0): void
    {
        try {
            $table = (string)($ctx['table'] ?? self::extractMutationTable($sql) ?? '');
            $type = (string)($ctx['type'] ?? self::extractMutationType($sql) ?? '');
            if ($table === '' || $type === '' || !self::isAuditableTable($table) || !self::tableExists($pdo, 'change_logs')) { return; }
            self::ensureChangeLogCompatible($pdo);

            $userId = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
            $recordId = $ctx['record_id'] ?? self::extractRecordId($sql, $params);
            $beforeRows = is_array($ctx['before_rows'] ?? null) ? $ctx['before_rows'] : [];
            $url = (string)($ctx['url'] ?? ($_SERVER['REQUEST_URI'] ?? ''));
            $method = (string)($ctx['method'] ?? ($_SERVER['REQUEST_METHOD'] ?? ''));
            $eventType = 'db.'.strtolower($type);
            $entityType = self::humanEntityTypeFromTable($table);

            if ($type === 'INSERT') {
                $newId = self::extractInsertId($pdo, $sql, $params);
                $afterFull = $newId !== null ? self::snapshotRow($pdo, $table, $newId, 'id') : null;
                $columns = is_array($ctx['insert_columns'] ?? null) ? $ctx['insert_columns'] : [];
                $after = is_array($afterFull) ? self::filterAuditRow($afterFull, $columns ?: array_keys($afterFull), true) : null;
                $diff = [];
                if (is_array($after)) {
                    foreach ($after as $k => $v) { $diff[$k] = ['before'=>null, 'after'=>$v]; }
                }
                if (!$diff && $affectedRows <= 0) { return; }
                self::insertChangeLog($pdo, $entityType, (string)($newId ?? ''), null, $after, $userId, $eventType, [
                    'table_name'=>$table,
                    'record_id'=>$newId !== null ? (string)$newId : null,
                    'change_kind'=>'field_exact_db_audit',
                    'sql_operation'=>$type,
                    'affected_rows'=>$affectedRows,
                    'note'=>'Datensatz erstellt. Protokolliert werden nur fachliche Felder, keine technischen Hilfsfelder.',
                ], $diff, $url, $method);
                return;
            }

            if ($type === 'UPDATE' && $recordId !== null) {
                $beforeFull = $beforeRows[(string)$recordId] ?? null;
                $afterFull = self::snapshotRow($pdo, $table, $recordId, 'id');
                if (is_array($beforeFull) && is_array($afterFull)) {
                    $setColumns = is_array($ctx['set_columns'] ?? null) ? $ctx['set_columns'] : [];
                    // Entscheidend: Nur Spalten aus dem SET-Teil der konkreten UPDATE-Anweisung prüfen.
                    // Dadurch zählen nicht mehr alle Formularfelder oder automatisch mitgeladene DB-Spalten.
                    $before = self::filterAuditRow($beforeFull, $setColumns, false);
                    $after = self::filterAuditRow($afterFull, $setColumns, false);
                    [$changed, $diff] = self::diffDbRows($before, $after);
                    if (!$changed) { return; }
                    self::insertChangeLog($pdo, $entityType, (string)$recordId, $before, $after, $userId, $eventType, [
                        'table_name'=>$table,
                        'record_id'=>(string)$recordId,
                        'change_kind'=>'field_exact_db_audit',
                        'sql_operation'=>$type,
                        'affected_rows'=>$affectedRows,
                        'audited_columns'=>array_values(array_keys($before + $after)),
                        'note'=>'Feldgenauer DB-Vergleich: nur fachliche Spalten aus dem SET-Teil der ausgeführten UPDATE-Anweisung.',
                    ], $diff, $url, $method);
                    return;
                }
            }

            if ($type === 'DELETE' && $recordId !== null) {
                $beforeFull = $beforeRows[(string)$recordId] ?? null;
                if (is_array($beforeFull)) {
                    $before = self::filterAuditRow($beforeFull, array_keys($beforeFull), true);
                    $diff = [];
                    foreach ($before as $k=>$v) { $diff[$k] = ['before'=>$v, 'after'=>null]; }
                    self::insertChangeLog($pdo, $entityType, (string)$recordId, $beforeFull, null, $userId, $eventType, [
                        'table_name'=>$table,
                        'record_id'=>(string)$recordId,
                        'change_kind'=>'field_exact_db_audit',
                        'sql_operation'=>$type,
                        'affected_rows'=>$affectedRows,
                        'note'=>'Datensatz gelöscht. Vorher-Stand wurde für Nachvollziehbarkeit und Rückgängig gesichert.',
                    ], $diff, $url, $method);
                    return;
                }
            }

            // v403: Kein irreführender Feld-Fallback mehr.
            // Wenn keine eindeutige Datensatz-ID ermittelt werden kann, wird nur eine technische Sammelaktion protokolliert.
            if ($affectedRows > 0) {
                self::insertChangeLog($pdo, $entityType, '', null, null, $userId, $eventType, [
                    'table_name'=>$table,
                    'record_id'=>null,
                    'change_kind'=>'technical_bulk_change',
                    'sql_operation'=>$type,
                    'affected_rows'=>$affectedRows,
                    'sql'=>self::redactSqlForAudit($sql),
                    'params'=>self::sanitizeAuditParams($params, $sql),
                    'note'=>'Technische Sammeländerung ohne eindeutig ermittelbare Datensatz-ID. Keine Feldänderungen ausgewiesen, damit nichts Falsches angezeigt wird.',
                ], [], $url, $method);
            }
        } catch (Throwable $e) {
            error_log('Audit SQL after failed: '.$e->getMessage());
        }
    }

    private static function isAuditableTable(string $table): bool
    {
        $t = strtolower($table);
        $ignore = [
            'change_logs'=>true, 'audit_logs'=>true, 'sessions'=>true, 'password_resets'=>true,
            'remember_tokens'=>true, 'login_attempts'=>true, 'migrations'=>true,
            // Technische Umsatz-Importtabellen besitzen ein eigenes revisionssicheres
            // Importprotokoll. Einzelne Buchungen dürfen nicht zusätzlich change_logs fluten.
            'revenue_facts'=>true, 'revenue_import_files'=>true, 'revenue_import_errors'=>true,
        ];
        return !isset($ignore[$t]);
    }

    private static function filterAuditRow(array $row, array $columns, bool $includeAllWhenEmpty = false): array
    {
        $out = [];
        $columns = array_values(array_unique(array_filter(array_map('strval', $columns))));
        if (!$columns && $includeAllWhenEmpty) { $columns = array_keys($row); }
        foreach ($columns as $col) {
            if (!array_key_exists($col, $row)) { continue; }
            if (!self::isMeaningfulAuditField($col)) { continue; }
            $out[$col] = $row[$col];
        }
        if (isset($out['setting_key']) && self::isSensitiveOfferSettingKey((string)$out['setting_key'])
            && array_key_exists('setting_value', $out)) {
            $out['setting_value'] = '[geschützt]';
        }
        return $out;
    }

    public static function isSensitiveOfferSettingKey(string $key): bool
    {
        return preg_match('/(^|_)(secret|token|password|api_key|credential)(_|$)/i', trim($key)) === 1;
    }

    private static function isMeaningfulAuditField(string $field): bool
    {
        $f = strtolower($field);
        $ignore = [
            'id'=>true, 'created_at'=>true, 'updated_at'=>true, 'created_by'=>true, 'updated_by'=>true,
            'deleted_at'=>true, 'deleted_by'=>true, 'last_login_at'=>true, 'last_login_ip'=>true,
            'last_seen_at'=>true, 'failed_login_count'=>true, 'sort_order'=>true,
        ];
        if (isset($ignore[$f])) { return false; }
        if (preg_match('/(^|_)(token|secret|password|hash|csrf|remember)(_|$)/i', $field)) { return false; }
        return true;
    }

    private static function extractUpdateSetColumns(string $sql): array
    {
        if (!preg_match('/\bSET\b([\s\S]*?)(?:\bWHERE\b|$)/i', $sql, $m)) { return []; }
        $set = $m[1];
        $cols = [];
        foreach (self::splitSqlList($set) as $part) {
            if (preg_match('/^\s*`?([a-zA-Z0-9_]+)`?\s*=/u', trim($part), $cm)) {
                $col = $cm[1];
                if (self::isMeaningfulAuditField($col)) { $cols[] = $col; }
            }
        }
        return array_values(array_unique($cols));
    }

    private static function extractInsertColumns(string $sql): array
    {
        if (!preg_match('/^\s*INSERT\s+INTO\s+`?[a-zA-Z0-9_]+`?\s*\(([^)]*)\)/i', $sql, $m)) { return []; }
        $cols = [];
        foreach (explode(',', $m[1]) as $raw) {
            $col = trim((string)$raw);
            $col = trim($col, '`');
            if ($col !== '' && self::isMeaningfulAuditField($col)) { $cols[] = $col; }
        }
        return array_values(array_unique($cols));
    }

    private static function splitSqlList(string $input): array
    {
        $parts = []; $buf = ''; $depth = 0; $quote = null; $len = strlen($input);
        for ($i=0; $i<$len; $i++) {
            $ch = $input[$i];
            if ($quote !== null) {
                $buf .= $ch;
                if ($ch === $quote && ($i === 0 || $input[$i-1] !== '\\')) { $quote = null; }
                continue;
            }
            if ($ch === "'" || $ch === '"') { $quote = $ch; $buf .= $ch; continue; }
            if ($ch === '(') { $depth++; $buf .= $ch; continue; }
            if ($ch === ')') { $depth = max(0, $depth-1); $buf .= $ch; continue; }
            if ($ch === ',' && $depth === 0) { $parts[] = $buf; $buf = ''; continue; }
            $buf .= $ch;
        }
        if (trim($buf) !== '') { $parts[] = $buf; }
        return $parts;
    }

    private static function extractMutationType(string $sql): ?string
    {
        return preg_match('/^\s*(INSERT|UPDATE|DELETE)\b/i', $sql, $m) ? strtoupper($m[1]) : null;
    }

    private static function extractMutationTable(string $sql): ?string
    {
        $sql = trim($sql);
        if (preg_match('/^INSERT\s+INTO\s+`?([a-zA-Z0-9_]+)`?/i', $sql, $m)) { return $m[1]; }
        if (preg_match('/^UPDATE\s+`?([a-zA-Z0-9_]+)`?/i', $sql, $m)) { return $m[1]; }
        if (preg_match('/^DELETE\s+FROM\s+`?([a-zA-Z0-9_]+)`?/i', $sql, $m)) { return $m[1]; }
        return null;
    }

    private static function extractRecordId(string $sql, array $params = []): int|string|null
    {
        // Der WHERE-Platzhalter ist verlässlicher als die Reihenfolge der Parameter:
        // UPDATEs enthalten oft zusätzlich updated_by oder andere Fremdschlüssel.
        if (preg_match('/\bWHERE\b[\s\S]*?\b`?id`?\s*=\s*:([a-zA-Z_][a-zA-Z0-9_]*)/i', $sql, $whereMatch)) {
            foreach ([':'.$whereMatch[1], $whereMatch[1]] as $key) {
                if (array_key_exists($key, $params) && is_scalar($params[$key]) && (string)$params[$key] !== '') {
                    return (string)$params[$key];
                }
            }
        }
        foreach ($params as $key => $value) {
            $normalized = ltrim((string)$key, ':');
            if (($normalized === 'id' || str_ends_with($normalized, '_id'))
                && is_scalar($value) && (string)$value !== '') {
                return (string)$value;
            }
        }
        if (preg_match('/\bWHERE\b[\s\S]*?\bid\s*=\s*(\d+)\b/i', $sql, $m)) { return $m[1]; }
        return null;
    }

    private static function extractInsertId(PDO $pdo, string $sql, array $params = []): int|string|null
    {
        $last = $pdo->lastInsertId();
        if ($last !== false && $last !== '' && $last !== '0') { return $last; }
        return self::extractRecordId($sql, $params);
    }

    private static function humanEntityTypeFromTable(string $table): string
    {
        $map = [
            'offers'=>'offer',
            'offer_block_instances'=>'offer_block_instance',
            'offer_blocks'=>'offer_block',
            'customers'=>'customer',
            'customer_contacts'=>'customer_contact',
            'customer_addresses'=>'customer_address',
            'users'=>'user',
            'roles'=>'role',
            'permissions'=>'permission',
            'offer_settings'=>'offer_settings',
            'design_settings'=>'design_settings',
        ];
        return $map[$table] ?? $table;
    }

    /** @return array<string,string> Param name without colon => SQL column */
    private static function extractAuditParamColumns(string $sql): array
    {
        $map = [];
        if (preg_match('/\bSET\b([\s\S]*?)(?:\bWHERE\b|$)/i', $sql, $updateMatch)) {
            foreach (self::splitSqlList($updateMatch[1]) as $part) {
                if (preg_match('/^\s*`?([a-zA-Z0-9_]+)`?\s*=\s*:([a-zA-Z_][a-zA-Z0-9_]*)\s*$/u', trim($part), $match)) {
                    $map[$match[2]] = $match[1];
                }
            }
            return $map;
        }

        if (preg_match('/^\s*INSERT\s+INTO\s+`?[a-zA-Z0-9_]+`?\s*\(([^)]*)\)\s*VALUES\s*\(([^)]*)\)/i', $sql, $insertMatch)) {
            $columns = self::splitSqlList($insertMatch[1]);
            $values = self::splitSqlList($insertMatch[2]);
            foreach ($values as $index => $valueExpression) {
                if (!isset($columns[$index]) || !preg_match('/^\s*:([a-zA-Z_][a-zA-Z0-9_]*)\s*$/', trim($valueExpression), $match)) {
                    continue;
                }
                $column = trim(trim((string)$columns[$index]), '`');
                if ($column !== '') { $map[$match[1]] = $column; }
            }
        }
        return $map;
    }

    private static function sanitizeAuditParams(array $params, string $sql = ''): array
    {
        $out = [];
        $paramColumns = $sql !== '' ? self::extractAuditParamColumns($sql) : [];
        $sensitiveOfferSetting = false;
        if (strcasecmp((string)self::extractMutationTable($sql), 'offer_settings') === 0) {
            foreach ($params as $paramKey => $paramValue) {
                $normalizedParamKey = ltrim((string)$paramKey, ':');
                if (($paramColumns[$normalizedParamKey] ?? null) === 'setting_key'
                    && is_scalar($paramValue)
                    && self::isSensitiveOfferSettingKey((string)$paramValue)) {
                    $sensitiveOfferSetting = true;
                    break;
                }
            }
            if (!$sensitiveOfferSetting
                && preg_match('/\bsetting_key\b\s*=\s*:([a-zA-Z_][a-zA-Z0-9_]*)/i', $sql, $settingKeyMatch)) {
                foreach ([':'.$settingKeyMatch[1], $settingKeyMatch[1]] as $settingKeyParam) {
                    if (array_key_exists($settingKeyParam, $params)
                        && is_scalar($params[$settingKeyParam])
                        && self::isSensitiveOfferSettingKey((string)$params[$settingKeyParam])) {
                        $sensitiveOfferSetting = true;
                        break;
                    }
                }
            }
        }
        foreach ($params as $k=>$v) {
            $key = (string)$k;
            $normalizedKey = ltrim($key, ':');
            $column = $paramColumns[$normalizedKey] ?? null;
            if (($sensitiveOfferSetting && $column === 'setting_value')
                || ($column !== null && !self::isMeaningfulAuditField($column))
                || preg_match('/(^|_)(password|passwd|secret|token|csrf|key|hash|credential|remember)(_|$)/i', $normalizedKey)) {
                $out[$key] = '[geschützt]';
                continue;
            }
            if (is_scalar($v) || $v === null) { $out[$key] = $v; }
            else { $out[$key] = '[komplexer Wert]'; }
        }
        return $out;
    }

    private static function redactSqlForAudit(string $sql): string
    {
        $sql = preg_replace('/\s+/u', ' ', trim($sql)) ?? trim($sql);
        return substr($sql, 0, 1000);
    }

    private static function ensureLegacyCompatible(PDO $pdo): void
    {
        if (!self::tableExists($pdo, 'audit_logs')) { return; }
    }
    private static function tableExists(PDO $pdo, string $table): bool
    {
        try { $stmt=$pdo->query('SHOW TABLES LIKE '.$pdo->quote($table)); return $stmt && (bool)$stmt->fetchColumn(); } catch (Throwable) { return false; }
    }
    private static function columns(PDO $pdo, string $table): array
    {
        $cols=[]; try { foreach($pdo->query('SHOW COLUMNS FROM `'.str_replace('`','``',$table).'`')->fetchAll(PDO::FETCH_ASSOC) as $r){ $cols[(string)$r['Field']]=true; } } catch (Throwable) {}
        return $cols;
    }
}
