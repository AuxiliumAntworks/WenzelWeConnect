<?php
declare(strict_types=1);
namespace App\Auth {
    final class Auth {
        public static string $allowed = 'customers.edit';
        public static function requirePermission(string $permission): void {
            if ($permission !== self::$allowed) { throw new \DomainException('forbidden'); }
        }
    }
}
namespace App\Tenancy { final class CustomerTenantGuard { static function denied(string $a): ?string { return null; } } final class LegacyOfferTenantGate { static function active(): bool { return false; } } }
namespace {
    require __DIR__.'/../app/Core/Env.php';
    require __DIR__.'/../app/Services/ContactSignatureAiService.php';
    require __DIR__.'/../app/Http/Controller/AbstractController.php';
    require __DIR__.'/../app/Http/Controller/ContactSignatureController.php';
    function require_login(): void { if (empty($GLOBALS['loggedIn'])) { throw new DomainException('login'); } }
    function csrf_check(): void { if (($_POST['_csrf'] ?? '') !== 'fixture') { throw new DomainException('csrf'); } }
    function checkSignature(bool $ok): void { if (!$ok) { throw new RuntimeException('Controller assertion failed'); } }
    $controller = new \App\Http\Controller\ContactSignatureController();
    $_ENV['CONTACT_SIGNATURE_AI_ENABLED'] = '0';
    $_SESSION = [];
    $_POST = ['text'=>'Anna Muster', '_csrf'=>'fixture'];
    foreach (['login','forbidden','csrf'] as $expected) {
        $GLOBALS['loggedIn'] = $expected !== 'login';
        \App\Auth\Auth::$allowed = $expected === 'forbidden' ? 'none' : 'customers.edit';
        $_POST['_csrf'] = $expected === 'csrf' ? 'bad' : 'fixture';
        try { $controller->customer(); throw new RuntimeException('Missing guard'); }
        catch (DomainException $e) { checkSignature($e->getMessage() === $expected); }
    }
    $_POST['_csrf'] = 'fixture';
    foreach (['customer'=>'customers.edit','offer'=>'offers.edit'] as $method=>$permission) {
        \App\Auth\Auth::$allowed = $permission;
        $result = json_decode($controller->$method(), true);
        checkSignature(!$result['ok'] && http_response_code() === 503);
    }
    $_POST['text'] = ['invalid'];
    checkSignature(!json_decode($controller->offer(),true)['ok'] && http_response_code() === 422);
    $_POST['text'] = 'Text';
    $_SESSION['contact_signature_ai_attempts'] = array_fill(0, 5, time());
    checkSignature(!json_decode($controller->offer(),true)['ok'] && http_response_code() === 429);
    $_SESSION['contact_signature_ai_attempts'] = array_fill(0, 5, time()-61);
    checkSignature(!json_decode($controller->offer(),true)['ok'] && http_response_code() === 503);
    echo "Contact signature controller guards and shared session limit passed.\n";
}
