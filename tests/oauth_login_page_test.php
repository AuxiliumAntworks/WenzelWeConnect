<?php
declare(strict_types=1);
namespace App\Auth {
    final class Auth {
        public static bool $allowed = true;
        public static function requirePermission(string $permission): void {
            if ($permission !== 'system.view' || !self::$allowed) { throw new \RuntimeException('Forbidden',403); }
        }
    }
}
namespace App\Services {
    // Avoid MySQL-specific schema DDL; use the real calendar lookup and settings services.
    final class M365CalendarSchemaService { public static function ensure(\PDO $pdo): void {} }
}
namespace {
    require __DIR__.'/../app/bootstrap.php';
    function require_login(): void {}
    function current_user_id(): int { return 7; }
    function current_user_is_sysadmin(): bool { return true; }
    function page_start(string $title, string $subtitle = ''): void { echo '<h1>'.e($title).'</h1>'; }
    function page_end(): void {}
    function checked(bool $value): string { return $value ? ' checked' : ''; }
    function selected(mixed $value, mixed $expected): string { return $value === $expected ? ' selected' : ''; }
    $assert = static function(bool $condition, string $message): void { if (!$condition) { throw new RuntimeException($message); } };
    $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $pdo->exec("CREATE TABLE offer_settings(setting_key TEXT,setting_value TEXT,is_active INTEGER);
        INSERT INTO offer_settings VALUES('app_url','https://oauth-settings.test',1),('auth_m365_client_id','test-client-id',1),('auth_m365_client_secret','test-secret-must-stay-hidden',1);
        CREATE TABLE user_m365_calendar_connections(user_id INTEGER,microsoft_email TEXT,appointment_calendar_name TEXT,lead_calendar_name TEXT,last_error TEXT);");
    (new ReflectionProperty(App\Core\Database::class, 'pdo'))->setValue(null, $pdo);
    $_SERVER=['REQUEST_METHOD'=>'GET','HTTPS'=>'on','HTTP_HOST'=>'oauth-settings.test'];
    $_GET=$_POST=[];
    set_error_handler(static function(int $level,string $message,string $file,int $line): never { throw new ErrorException($message,0,$level,$file,$line); });
    $render = static function(): string {
        ob_start();
        try { (new App\Http\Controller\SystemAdministrationController())->oauthLogin(); return (string)ob_get_contents(); }
        finally { ob_end_clean(); }
    };
    $pdo->exec('PRAGMA query_only=ON');
    $html=$render();
    $assert(str_contains($html,'Microsoft Login') && str_contains($html,'Nicht verbunden'),'GET renders for user without calendar connection');
    $assert(str_contains($html,'https://oauth-settings.test/webhooks/microsoft/lead-calendar'),'Webhook URL uses initialized PDO');
    $assert(str_contains($html,'test-client-id') && !str_contains($html,'test-secret-must-stay-hidden'),'Settings snapshot rendered without leaking secret');
    $assert(str_contains($html,'https://oauth-settings.test/admin/leads/microsoft/callback'),'Calendar redirect URI rendered');
    $pdo->exec('PRAGMA query_only=OFF');
    $pdo->exec("INSERT INTO user_m365_calendar_connections VALUES(7,'calendar@example.test','Test Termine','Test Leads',NULL)");
    $pdo->exec('PRAGMA query_only=ON');
    $html=$render();
    $assert(str_contains($html,'calendar@example.test') && str_contains($html,'Test Termine') && str_contains($html,'Kalenderverbindung trennen'),'Connected account also renders');
    App\Auth\Auth::$allowed=false;
    try { $render(); throw new RuntimeException('Permission bypass'); } catch (RuntimeException $e) { $assert($e->getCode()===403,'system.view remains mandatory'); }
    restore_error_handler();
    echo "oauth login page tests passed\n";
}
