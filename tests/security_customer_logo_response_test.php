<?php
declare(strict_types=1);

$directory=dirname(__DIR__).'/storage/customers/logos';
if(!is_dir($directory)){mkdir($directory,0775,true);}
$fixture = tempnam($directory, 'logo-security-');
unlink($fixture);
$fixture .= '.svg';
$script = <<<'PHP'
namespace App\Auth { class Auth { public static function requirePermission(string $permission): void {} } }
namespace App\Core { class Database { public static function optionalPdo(): ?\PDO { try { return self::pdo(); } catch (\Throwable) { return null; } }
    public static function pdo(): \PDO {
        $pdo = new \PDO('sqlite::memory:');
        $pdo->exec('CREATE TABLE customers (id INTEGER, customer_logo_path TEXT)');
        $pdo->prepare('INSERT INTO customers VALUES (1, ?)')->execute(['storage/customers/logos/'.basename($GLOBALS['argv'][2])]);
        return $pdo;
    }
} }
namespace {
    function require_login(): void {}
    function customer_logo_path($customer): string { return $GLOBALS['argv'][2]; }
    require $argv[1].'/app/bootstrap.php';
    $_GET['id'] = 1;
    register_shutdown_function(static function(): void { fwrite(STDERR, 'status='.(http_response_code() ?: 200)); });
    (new App\Services\CustomerLogoService())->stream();
}
PHP;
try {
    foreach ([
        ['<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><script>alert(2)</script><path d="M0 0L10 10"/></svg>', 200],
        ['<!DOCTYPE svg [<!ENTITY x SYSTEM "file:///private/test-secret">]><svg>&x;</svg>', 404],
    ] as [$content, $status]) {
        file_put_contents($fixture, $content);
        $process = proc_open([PHP_BINARY, '-r', $script, dirname(__DIR__), $fixture], [1=>['pipe','w'],2=>['pipe','w']], $pipes);
        $body = stream_get_contents($pipes[1]); fclose($pipes[1]);
        $errors = stream_get_contents($pipes[2]); fclose($pipes[2]);
        if (proc_close($process) !== 0 || !str_contains($errors, 'status='.$status)) {
            throw new RuntimeException('Logo response failed: '.$errors);
        }
        if (str_contains($body, '<script') || str_contains($body, 'onload') || str_contains($body, 'ENTITY') || ($status === 200 && !str_contains($body, '<path'))) {
            throw new RuntimeException('Historical logo was not sanitized');
        }
    }
    echo "historical customer logo response tests passed\n";
} finally {
    @unlink($fixture);
}
