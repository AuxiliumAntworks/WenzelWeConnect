<?php
declare(strict_types=1);

namespace App\Auth {
    final class Auth { public static function requirePermission(string $permission): void { if ($permission !== 'settings.mail') { throw new \RuntimeException('Wrong permission'); } } }
}
namespace App\Core {
    final class Database { public static function optionalPdo(): ?\PDO { try { return self::pdo(); } catch (\Throwable) { return null; } } public static function pdo(): \PDO { return $GLOBALS['pdo']; } }
    final class Audit { public static function log(...$args): void {} }
}
namespace App\Services {
    final class TenderMailService { public static function finalDocumentsMailDefaults(): array { return []; } }
}
namespace {
    require_once __DIR__.'/support/settings_reader_stub.php';
    require dirname(__DIR__).'/vendor/autoload.php';
    function require_login(): void {}
    require_once __DIR__.'/support/offer_module_access_stub.php';
function require_offers_ready(): void {}
    function csrf_check(): void { $GLOBALS['csrf_checked'] = true; }
    function csrf_field(): string { return '<input name="csrf" value="test">'; }
    function db_table_exists(...$args): bool { return true; }
    function wenzel_customer_contact_intro_defaults(): array { return []; }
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
        public function quote(string $value, int $type = PDO::PARAM_STR): string|false { return "'".str_replace("'", "''", $value)."'"; }
        public function query(string $query, ?int $fetchMode = null, mixed ...$args): PDOStatement|false { return new RecipientStatement($query); }
        public function prepare(string $query, array $options = []): PDOStatement|false { return new RecipientStatement($query); }
    }
    final class RecipientStatement extends PDOStatement {
        private array $params = [];
        public function __construct(private string $query) {}
        public function execute(?array $params = null): bool {
            $this->params = $params ?? [];
            if (str_starts_with($this->query, 'INSERT')) { $GLOBALS['saved'][$params['key']] = $params['value']; }
            return true;
        }
        public function fetchColumn(int $column = 0): mixed { return str_starts_with($this->query, 'SHOW') ? 'offer_settings' : ($GLOBALS['saved'][$this->params[':k'] ?? ''] ?? false); }
    }
    $GLOBALS['pdo'] = new RecipientPdo();
    $GLOBALS['saved'] = [];
    $controller = new App\Http\Controller\MailTemplateSettingsController();
    if (($argv[1] ?? '') === 'save') {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $GLOBALS['saved']['lead_introduction_subject'] = 'Historischer Betreff';
        $_POST = ['lead_introduction_subject'=>'Nicht mehr speichern', 'lead_introduction_body'=>'Nicht mehr speichern', 'lead_introduction_eyebrow'=>'Nicht mehr speichern', 'public_request_request_internal_to'=>'  intake@example.com  ', 'public_request_order_internal_to'=>'  orders@example.com  '];
        register_shutdown_function(function () use ($controller): void {
            check(($GLOBALS['saved']['public_request_request_internal_to'] ?? '') === 'intake@example.com', 'Recipient was not saved and trimmed');
            check(($GLOBALS['saved']['public_request_order_internal_to'] ?? '') === 'orders@example.com', 'Order recipient was not saved');
            check($GLOBALS['csrf_checked'] ?? false, 'CSRF check missing');
            check($GLOBALS['saved']['lead_introduction_subject'] === 'Historischer Betreff', 'Retired settings must not overwrite historical values');
            check(!isset($GLOBALS['saved']['lead_introduction_body']) && !isset($GLOBALS['saved']['lead_introduction_eyebrow']), 'Retired settings must not be created');
            $_SERVER['REQUEST_METHOD'] = 'GET';
            $html = $controller->index();
            check(str_contains($html, 'value="intake@example.com"'), 'Saved recipient not displayed');
            check(str_contains($html, 'value="orders@example.com"'), 'Saved order recipient not displayed');
            check(App\Services\PublicRequestSettingsService::internalRecipient('request') === 'intake@example.com', 'Request must use saved request recipient');
            check(App\Services\PublicRequestSettingsService::internalRecipient('order') === 'orders@example.com', 'Order must use saved order recipient');
            echo "saved and reloaded\n";
        });
        $controller->index();
    }
    foreach (['public_request_request_internal_to', 'public_request_order_internal_to'] as $recipientKey) {
    foreach (['invalid', 'one@example.com,two@example.com', "a@example.com\r\nBcc: b@example.com", ['a@example.com']] as $invalid) {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = [$recipientKey=>$invalid, 'offer_mail_default_subject'=>'Preserve <draft>'];
        $html = $controller->index();
        check(http_response_code() === 422, 'Invalid recipient must return 422');
        check($GLOBALS['saved'] === [], 'Invalid recipient must prevent all writes');
        check(str_contains($html, 'gültige Empfänger-Adresse'), 'Validation message missing');
        check(str_contains($html, 'Preserve &lt;draft&gt;'), 'Draft not preserved safely');
    }
    }
    check(App\Services\PublicRequestSettingsService::validateRecipient('  ') === '', 'Empty recipient must retain fallback');
    check(App\Services\PublicRequestSettingsService::validateRecipient('  intake@example.com ') === 'intake@example.com', 'Valid recipient');
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $html = $controller->index();
    foreach (['lead_introduction_subject', 'lead_introduction_body', 'lead_introduction_eyebrow'] as $retiredKey) {
        check(!str_contains($html, 'name="'.$retiredKey.'"'), 'Retired introduction setting remains editable: '.$retiredKey);
    }
    check(str_contains($html, 'ausschließlich über das Newslettersystem'), 'Newsletter notice missing');
    check(str_contains($html, 'id="external-form-settings"'), 'Direct settings link target missing');
    foreach (['public_request_request_internal_to', 'public_request_order_internal_to'] as $key) {
        check(str_contains($html, 'type="email" id="'.$key.'"'), 'Email input missing: '.$key);
    }
    $GLOBALS['saved'] = ['public_request_internal_to'=>'legacy@example.com', 'offer_mail_reply_to_email'=>'reply@example.com', 'offer_mail_from_email'=>'sender@example.com'];
    foreach (['request', 'order'] as $kind) {
        check(App\Services\PublicRequestSettingsService::internalRecipient($kind) === 'legacy@example.com', 'Legacy recipient must remain effective');
    }
    $GLOBALS['saved']['public_request_request_internal_to'] = 'inquiry@example.com';
    $GLOBALS['saved']['public_request_order_internal_to'] = 'orders@example.com';
    check(App\Services\PublicRequestSettingsService::internalRecipient('request') === 'inquiry@example.com', 'Request routing');
    check(App\Services\PublicRequestSettingsService::internalRecipient('order') === 'orders@example.com', 'Order routing');
    $GLOBALS['saved']['public_request_order_internal_to'] = ' ';
    check(App\Services\PublicRequestSettingsService::internalRecipient('order') === 'legacy@example.com', 'Empty order recipient must not use request recipient');
    $GLOBALS['saved']['public_request_internal_to'] = '';
    check(App\Services\PublicRequestSettingsService::internalRecipient('order') === 'reply@example.com', 'Reply-To fallback');
    $GLOBALS['saved']['offer_mail_reply_to_email'] = '';
    check(App\Services\PublicRequestSettingsService::internalRecipient('order') === 'sender@example.com', 'Sender fallback');
    $GLOBALS['saved'] = [];
    check(App\Services\PublicRequestSettingsService::internalRecipient('order') === 'angebote@wenzel-logistics.com', 'Default fallback');
    $source = file_get_contents(dirname(__DIR__).'/app/Services/PublicRequestService.php');
    check(str_contains($source, 'PublicRequestSettingsService::internalRecipient($requestKind)'), 'Submission must route by normalized request kind');
    exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__FILE__).' save 2>&1', $output, $status);
    check($status === 0 && in_array('saved and reloaded', $output, true), 'Save/reload failed: '.implode("\n", $output));
    echo "public request recipient settings test passed\n";
}
