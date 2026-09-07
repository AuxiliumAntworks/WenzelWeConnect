<?php
declare(strict_types=1);

namespace App\Auth {
    final class Auth { public static function requirePermission(string $permission): void { if ($permission !== 'settings.mail') { throw new \RuntimeException('Wrong permission'); } } }
}
namespace App\Core {
    final class Database { public static function pdo(): \PDO { return $GLOBALS['pdo']; } }
    final class Audit { public static function log(...$args): void {} }
}
namespace App\Services {
    final class TenderMailService { public static function finalDocumentsMailDefaults(): array { return []; } }
}
namespace {
    require dirname(__DIR__).'/vendor/autoload.php';
    function require_login(): void {}
    function require_offers_ready(): void {}
    function csrf_check(): void { $GLOBALS['csrf_checked'] = true; }
    function csrf_field(): string { return '<input name="csrf" value="test">'; }
    function db_table_exists(...$args): bool { return true; }
    function wenzel_customer_contact_intro_defaults(): array { return []; }
    function wenzel_mail_template_eyebrow_settings(): array { return []; }
    function wenzel_mail_template_textarea_value(string $value): string { return $value; }
    function wenzel_user_invitation_template_sanitize(string $value): string { return $value; }
    function current_user_id(): int { return 1; }
    function offer_setting_value(string $key, string $default = ''): string { return $GLOBALS['saved'][$key] ?? $default; }
    function page_start(...$args): void {}
    function page_end(): void {}
    function alert_saved(): void {}
    function e(mixed $value): string { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
    function check(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } }
    final class RecipientPdo extends PDO {
        public function __construct() {}
        public function prepare(string $query, array $options = []): PDOStatement|false { return new RecipientStatement(); }
    }
    final class RecipientStatement extends PDOStatement {
        public function __construct() {}
        public function execute(?array $params = null): bool { $GLOBALS['saved'][$params['key']] = $params['value']; return true; }
    }
    $GLOBALS['pdo'] = new RecipientPdo();
    $GLOBALS['saved'] = [];
    $controller = new App\Http\Controller\MailTemplateSettingsController();
    if (($argv[1] ?? '') === 'save') {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = ['public_request_internal_to'=>'  intake@example.com  '];
        register_shutdown_function(function () use ($controller): void {
            check(($GLOBALS['saved']['public_request_internal_to'] ?? '') === 'intake@example.com', 'Recipient was not saved and trimmed');
            check($GLOBALS['csrf_checked'] ?? false, 'CSRF check missing');
            $_SERVER['REQUEST_METHOD'] = 'GET';
            $html = $controller->index();
            check(str_contains($html, 'value="intake@example.com"'), 'Saved recipient not displayed');
            echo "saved and reloaded\n";
        });
        $controller->index();
    }
    foreach (['invalid', 'one@example.com,two@example.com', "a@example.com\r\nBcc: b@example.com", ['a@example.com']] as $invalid) {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = ['public_request_internal_to'=>$invalid, 'offer_mail_default_subject'=>'Preserve <draft>'];
        $html = $controller->index();
        check(http_response_code() === 422, 'Invalid recipient must return 422');
        check($GLOBALS['saved'] === [], 'Invalid recipient must prevent all writes');
        check(str_contains($html, 'gültige Empfänger-Adresse'), 'Validation message missing');
        check(str_contains($html, 'Preserve &lt;draft&gt;'), 'Draft not preserved safely');
    }
    check(App\Services\PublicRequestSettingsService::validateRecipient('  ') === '', 'Empty recipient must retain fallback');
    check(App\Services\PublicRequestSettingsService::validateRecipient('  intake@example.com ') === 'intake@example.com', 'Valid recipient');
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $html = $controller->index();
    check(str_contains($html, 'id="external-form-settings"'), 'Direct settings link target missing');
    check(str_contains($html, 'type="email" id="public_request_internal_to"'), 'Email input missing');
    exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__FILE__).' save 2>&1', $output, $status);
    check($status === 0 && in_array('saved and reloaded', $output, true), 'Save/reload failed: '.implode("\n", $output));
    echo "public request recipient settings test passed\n";
}
