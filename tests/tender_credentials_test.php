<?php
declare(strict_types=1);
namespace App\Services {
    final class TenderSchemaService { public static function schemaEnsure(\PDO $pdo): void {} }
}
namespace App\Auth {
    final class Auth {
        public static function requirePermission(string $permission): void {
            if (($GLOBALS['argv'][1] ?? '') === 'denied' && $permission === 'tenders.credentials.reveal') {
                throw new \RuntimeException('Forbidden', 403);
            }
        }
    }
}
namespace App\Core {
    final class Audit {
        public static array $events = [];
        public static function log(mixed ...$args): void { self::$events[] = $args; }
    }
}
namespace {
    require __DIR__.'/support/tender_portal_bootstrap.php';
    use App\Services\TenderCredentialService as Credentials;
    function require_login(): void {}
    function current_user_id(): int { return 1; }
    function csrf_check(): void {
        if (($GLOBALS['argv'][1] ?? '') === 'csrf') { throw new RuntimeException('Invalid CSRF', 419); }
    }
    $pdo = portalFixture();
    (new ReflectionProperty(App\Core\Database::class, 'pdo'))->setValue(null, $pdo);
    $password = ' fixture <password> ä ';
    $encrypted = Credentials::portalPasswordEncrypt($password, $pdo);
    $mode = $argv[1] ?? 'service';
    if ($mode === 'service') {
        portalCheck(Credentials::portalPasswordDecrypt($encrypted) === $password, 'Decrypt without explicit PDO');
        portalCheck(Credentials::portalPasswordDecrypt(Credentials::portalPasswordEncrypt($password), $pdo) === $password, 'Encrypt without explicit PDO');
        foreach (['', 'invalid', 'v1.invalid', 'v1.'.base64_encode(str_repeat('x', 30))] as $invalid) {
            portalCheck(Credentials::portalPasswordDecrypt($invalid) === '', 'Unreadable payload rejected');
        }
        echo "tender credential service tests passed\n";
        exit;
    }
    $pdo->exec('CREATE TABLE tenders(id INTEGER PRIMARY KEY,portal_password_encrypted TEXT)');
    $pdo->prepare('INSERT INTO tenders VALUES(1,?)')->execute([$mode === 'corrupt' ? 'v1.invalid' : $encrypted]);
    $_POST = ['id'=>$mode === 'missing' ? 999 : 1, 'action'=>$mode === 'copy' ? 'copy' : 'reveal'];
    if (in_array($mode, ['denied', 'csrf'], true)) {
        try { (new App\Http\Controller\TenderController())->credentials(); }
        catch (RuntimeException $error) {
            portalCheck($error->getCode() === ($mode === 'denied' ? 403 : 419), 'Access checks enforced');
            portalCheck(App\Core\Audit::$events === [], 'No disclosure audit on denied access');
            echo "tender credential access test passed\n";
            exit;
        }
        throw new RuntimeException('Expected access rejection');
    }
    ob_start();
    register_shutdown_function(static function() use ($mode, $password): void {
        $response = json_decode(ob_get_clean(), true);
        if (in_array($mode, ['missing', 'corrupt'], true)) {
            portalCheck(http_response_code() === 404 && ($response['ok'] ?? null) === false && !isset($response['password']), 'Unreadable password returns 404');
            portalCheck(App\Core\Audit::$events === [], 'Unreadable password is not logged as disclosed');
        } else {
            portalCheck(($response['ok'] ?? false) && $response['password'] === $password, 'Controller returns decrypted password');
            $events = App\Core\Audit::$events;
            portalCheck(count($events) === 1 && $events[0][4]['action'] === $mode, 'Disclosure action audited');
            portalCheck(!str_contains(json_encode($events), $password), 'Audit contains no password');
        }
        echo "tender credential controller test passed ($mode)\n";
    });
    (new App\Http\Controller\TenderController())->credentials();
}
