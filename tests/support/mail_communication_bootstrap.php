<?php
declare(strict_types=1);

namespace App\Core {
    final class Audit {
        public static array $events = [];
        public static function log(string $event, mixed ...$arguments): void { self::$events[] = [$event, $arguments]; }
    }
}
namespace {
    require_once __DIR__.'/mail_log_isolation.php';
    $_ENV['APP_KEY'] ??= 'fixture-only-master-key-for-security-tests-2026';
    require_once dirname(__DIR__, 2).'/app/bootstrap.php';
require_once __DIR__.'/settings_reader_stub.php';
    function selected(mixed $a, mixed $b): string { return (string)$a === (string)$b ? ' selected' : ''; }
    function mailSame(mixed $expected, mixed $actual, string $message): void {
        if ($expected !== $actual) { throw new RuntimeException($message.' Expected '.json_encode($expected, JSON_UNESCAPED_UNICODE).'; got '.json_encode($actual, JSON_UNESCAPED_UNICODE)); }
    }
    function mailCheck(bool $condition, string $message): void { mailSame(true, $condition, $message); }
    function mailThrows(callable $operation, string $contains): void {
        try { $operation(); } catch (Throwable $error) {
            mailCheck(str_contains($error->getMessage(), $contains), 'Unexpected error: '.$error->getMessage()); return;
        }
        throw new RuntimeException('Expected error: '.$contains);
    }
    $GLOBALS['mail_settings'] = [];
    function offer_setting_value(string $key, string $default = ''): string { return (string)($GLOBALS['mail_settings'][$key] ?? $default); }
    function wenzel_customer_request_access_crypto_key(): string { return 'isolated-test-key-never-a-runtime-secret'; }
    function wenzel_lead_graph_timezone_name(): string { return 'W. Europe Standard Time'; }
    function wenzel_lead_calendar_schema_ensure(PDO $pdo): void {
        $pdo->exec('CREATE TABLE IF NOT EXISTS user_m365_calendar_connections (user_id INTEGER PRIMARY KEY, microsoft_email TEXT, access_token TEXT, refresh_token TEXT, token_expires_at INTEGER, connection_status TEXT, last_error TEXT, connected_at TEXT, created_at TEXT, updated_at TEXT)');
    }
    final class MailTestPdo extends \Pdo\Sqlite {
        public array $queries = [];
        public bool $noisyInsertId = false;
        public function lastInsertIdForTable(string $table): string|false { return parent::lastInsertId(); }
        public function __construct() {
            parent::__construct('sqlite::memory:');
            $this->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $this->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
            $this->createFunction('NOW', static fn(): string => '2026-09-07 12:34:56');
            $this->createFunction('CONCAT', static fn(...$values): string => implode('', $values));
            $this->createFunction('CONCAT_WS', static fn($separator, ...$values): string => implode($separator, array_filter($values, static fn($value): bool => $value !== null)));
            $this->createFunction('FIND_IN_SET', static fn($needle, $list): int => in_array($needle, explode(',', $list), true) ? 1 : 0);
        }
        private function sql(string $sql): string {
            $this->queries[] = $sql;
            if (preg_match('/^SHOW TABLES LIKE (.+)$/', $sql, $m)) { return "SELECT name FROM sqlite_master WHERE type='table' AND name LIKE ".$m[1]; }
            if (preg_match('/^SHOW COLUMNS FROM `?(\w+)`?$/', $sql, $m)) { return 'SELECT name AS Field FROM pragma_table_info('.$this->quote($m[1]).')'; }
            if (preg_match('/^SHOW COLUMNS FROM `?(\w+)`? LIKE (.+)$/', $sql, $m)) { return 'SELECT name AS Field,type AS Type FROM pragma_table_info('.$this->quote($m[1]).') WHERE name LIKE '.$m[2]; }
            if (str_starts_with($sql, 'CREATE TABLE')) {
                $sql = preg_replace('/id (?:BIGINT|INT) (?:UNSIGNED )?(?:NOT NULL )?AUTO_INCREMENT PRIMARY KEY/', 'id INTEGER PRIMARY KEY AUTOINCREMENT', $sql);
                $sql = preg_replace('/,\s*INDEX \w+ \([^)]*\)/', '', $sql);
                $sql = preg_replace('/id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,/', 'id INTEGER PRIMARY KEY AUTOINCREMENT,', $sql);
                $sql = preg_replace('/,\s*PRIMARY KEY \(id\)/', '', $sql);
                $sql = preg_replace('/UNIQUE KEY \w+ \(/', 'UNIQUE (', $sql);
                $sql = preg_replace('/,\s*KEY `?\w+`? \([^)]*\)/', '', $sql);
                $sql = str_replace(' ON UPDATE CURRENT_TIMESTAMP', '', $sql);
                $sql = preg_replace('/\) ENGINE=InnoDB.*$/s', ')', $sql);
            }
            $sql = str_replace(['COALESCE(:customer_id,0)','COALESCE(:checked_by,0)'], ['COALESCE(CAST(:customer_id AS INTEGER),0)','COALESCE(CAST(:checked_by AS INTEGER),0)'], $sql);
            $sql = preg_replace('/NOW\(\) - INTERVAL (\d+) SECOND/', "datetime(NOW(), '-$1 second')", $sql);
            $sql = preg_replace('/DATE_ADD\((NOW\(\)|:[a-zA-Z_]+|[^,()]+),\s*INTERVAL (\d+) DAY\)/i', "datetime($1, '+$2 day')", $sql);
            $sql = preg_replace('/DATE_SUB\((NOW\(\)|:[a-zA-Z_]+|[^,()]+),\s*INTERVAL (\d+) DAY\)/i', "datetime($1, '-$2 day')", $sql);
            $sql = preg_replace('/ AFTER \w+$/', '', $sql);
            $sql = preg_replace('/ FOR UPDATE\b/', '', $sql);
            $sql = str_replace('INSERT IGNORE INTO', 'INSERT OR IGNORE INTO', $sql);
            $sql = preg_replace('/\bENUM\([^)]*\)/i', 'TEXT', $sql);
            $sql = preg_replace('/\bUNSIGNED\b/', '', $sql);
            $sql = preg_replace('/\bIF\(/', 'IIF(', $sql);
            if (preg_match('/^UPDATE user_m365_mailboxes m INNER JOIN user_m365_connections c ON c.id=m.connection_id SET (.*) WHERE (.*)$/s', $sql, $m)) {
                $sets = preg_replace('/\bm\.(\w+)=/', '$1=', $m[1]);
                $sql = 'UPDATE user_m365_mailboxes AS m SET '.$sets.' FROM user_m365_connections AS c WHERE c.id=m.connection_id AND '.$m[2];
            }
            if (str_contains($sql, 'ON DUPLICATE KEY UPDATE')) {
                preg_match('/INSERT INTO (\w+)/', $sql, $m);
                $key = match ($m[1]) {
                    'user_m365_mailboxes'=>'connection_id,mailbox_address', 'user_preferences'=>'user_id,preference_key', 'dashboard_fuel_price_cache'=>'cache_key',
                    'user_m365_connections'=>'user_id,tenant_id,microsoft_user_id',
                    'lead_follow_up_outlook_events'=>'source_type,source_id',
                    'customer_request_access_tokens'=>'customer_id,access_type', 'lead_email_imports'=>'lead_id,graph_message_id', 'lead_outlook_inbox'=>'user_id,calendar_id,outlook_event_id', 'lead_types'=>'code', 'lead_statuses'=>'code', 'user_signature_values'=>'user_id,field_key', 'offer_statuses'=>'status_key', 'offer_settings'=>'setting_key', default=>'user_id',
                };
                $sql = str_replace('ON DUPLICATE KEY UPDATE', 'ON CONFLICT('.$key.') DO UPDATE SET', $sql);
                $sql = preg_replace('/VALUES\((`?\w+`?)\)/', 'excluded.$1', $sql);
            }
            return $sql;
        }
        public function prepare(string $query, array $options = []): PDOStatement|false {
            preg_match_all('/:[a-zA-Z_]\w*/', $query, $m);
            mailSame(count($m[0]), count(array_unique($m[0])), 'Native PDO must not reuse named placeholders');
            return parent::prepare($this->sql($query), $options);
        }
        public function query(string $query, ?int $fetchMode = null, mixed ...$args): PDOStatement|false {
            $sql = $this->sql($query); return $fetchMode === null ? parent::query($sql) : parent::query($sql, $fetchMode, ...$args);
        }
        public function exec(string $statement): int|false {
            if (preg_match('/^ALTER TABLE (\w+) (ADD COLUMN .*)$/s', $statement, $m)) {
                foreach (preg_split('/,\s*(?=ADD COLUMN)/', $m[2]) as $column) { parent::exec($this->sql('ALTER TABLE '.$m[1].' '.$column)); }
                return 0;
            }
            return parent::exec($this->sql($statement));
        }
        public function lastInsertId(?string $name = null): string|false { return $this->noisyInsertId ? '999999' : parent::lastInsertId($name); }
    }
    function mailFixture(): MailTestPdo {
        $pdo = new MailTestPdo();
        $pdo->exec('CREATE TABLE offer_settings (setting_key TEXT PRIMARY KEY,setting_value TEXT,setting_type TEXT,label TEXT,description TEXT,is_active INTEGER,created_at TEXT,updated_at TEXT)');
        App\Services\M365ConnectionSchemaService::ensure($pdo);
        App\Services\M365CalendarSchemaService::ensure($pdo);
        (new ReflectionProperty(App\Core\Database::class, 'pdo'))->setValue(null, $pdo);
        return $pdo;
    }
    function mailConnection(MailTestPdo $pdo, int $userId = 7, string $scopes = 'User.Read Mail.Read Mail.Send', string $email = 'joerg@example.test'): int {
        return App\Services\M365ConnectionService::save($pdo, $userId,
            ['access_token'=>'access-'.$userId, 'refresh_token'=>'refresh-'.$userId, 'expires_in'=>3600, 'scope'=>$scopes],
            ['id'=>'account-'.$email, 'mail'=>$email, 'displayName'=>'Jörg Müller']);
    }
    final class MailGraphAdapter implements App\Services\GraphHttpTransport {
        public array $requests = [];
        public array $responses = [];
        public ?Closure $handler = null;
        public function request(string $method, string $url, array $headers, ?string $body, int $timeout, int $connectTimeout = 8): array {
            $request = compact('method', 'url', 'headers', 'body', 'timeout', 'connectTimeout');
            $this->requests[] = $request;
            if ($this->handler !== null) { return ($this->handler)($request); }
            if (!$this->responses) { throw new RuntimeException('No controlled HTTP response queued: '.$url); }
            $response = array_shift($this->responses);
            if ($response instanceof Throwable) { throw $response; }
            return $response + ['status'=>200, 'content_type'=>'application/json'];
        }
        public function multiGet(array $urls, array $headers): array {
            $out = [];
            foreach ($urls as $key => $url) {
                try { $out[$key] = ['ok'=>true, 'response'=>$this->request('GET', $url, $headers, null, 30)]; }
                catch (Throwable $error) { $out[$key] = ['ok'=>false, 'error'=>$error->getMessage()]; }
            }
            return $out;
        }
    }
}
