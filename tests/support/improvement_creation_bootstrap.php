<?php
declare(strict_types=1);
namespace App\Auth {
    final class Auth {
        public static function user(): array { return ['id'=>7,'name'=>'Jörg Müller','email'=>'joerg@example.test']; }
        public static function requirePermission(string $permission): void { if (($_GET['role'] ?? '') !== 'sysadmin') { http_response_code(403); exit('Forbidden'); } }
    }
}
namespace App\Core {
    final class Audit {
        public static array $events=[];
        public static function log(string $event,mixed ...$args): void { self::$events[]=[$event,$args]; }
    }
}
namespace {
    require_once __DIR__.'/../../app/bootstrap.php';
    function require_login(): void { if (($_GET['role'] ?? '') === 'anonymous') { http_response_code(401); exit('Login'); } }
    function current_user_id(): int { return 7; }
    function current_user_is_sysadmin(): bool { return ($_GET['role'] ?? '') === 'sysadmin'; }
    function csrf_check(): void { if (($_POST['_token'] ?? '') !== 'test-csrf') { http_response_code(403); exit('CSRF'); } }
    function page_start(string $title,string $subtitle=''): void { echo '<!doctype html><meta charset="utf-8"><h1>'.e($title).'</h1>'; }
    function page_end(): void {}
    class ImprovementCreationTestPdo extends \Pdo\Sqlite {
        public int $auditBypasses=0;
        public function __construct(string $dsn='sqlite::memory:') {
            parent::__construct($dsn,null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
            $this->createFunction('NOW',static fn()=>'2026-09-15 12:00:00');
        }
        public function withoutAudit(callable $callback): mixed { $this->auditBypasses++;return $callback($this); }
        public function query(string $sql,?int $mode=null,mixed ...$args): \PDOStatement|false {
            if (preg_match('/^SHOW TABLES LIKE (.+)$/',$sql,$m)) { $sql="SELECT name FROM sqlite_master WHERE type='table' AND name LIKE ".$m[1]; }
            elseif (preg_match('/^SHOW COLUMNS FROM `([^`]+)`$/',$sql,$m)) { $sql='SELECT name AS Field FROM pragma_table_info('.$this->quote($m[1]).')'; }
            return $mode===null ? parent::query($sql) : parent::query($sql,$mode,...$args);
        }
    }
    function improvementCreationSchema(PDO $pdo,bool $referrer=true): void {
        $pdo->exec('CREATE TABLE IF NOT EXISTS improvement_suggestions (
            id INTEGER PRIMARY KEY AUTOINCREMENT,user_id INTEGER,user_name TEXT,user_email TEXT,category TEXT,subject TEXT,description TEXT,
            page_url TEXT,page_path TEXT,screenshot_path TEXT,screenshot_mime TEXT,screenshot_size INTEGER,screenshot_sha256 TEXT,
            client_ip TEXT,user_agent TEXT,client_metadata_json TEXT,status TEXT,created_at TEXT,updated_at TEXT'.($referrer?',referrer_url TEXT,referrer_path TEXT':'').')');
    }
    function improvementAssert(bool $ok,string $message): void { if (!$ok) { throw new RuntimeException($message); } }
}
