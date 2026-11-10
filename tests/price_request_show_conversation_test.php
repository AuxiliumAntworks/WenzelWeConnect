<?php
declare(strict_types=1);

// Exercise the real detail action and conversation service together. Unrelated
// request data, layout and access infrastructure are isolated from production.
namespace App\Auth {
    final class Auth
    {
        public static bool $canEdit = true;
        public static function requirePermission(string $permission): void {}
        public static function can(string $permission): bool { return self::$canEdit; }
    }
}
namespace App\Core {
    final class Database
    {
        public static \PDO $db;
        public static function pdo(): \PDO { return self::$db; }
    }
}
namespace App\Http {
    final class OfferModuleAccess { public static function requireReady(): void {} }
}
namespace App\Services {
    final class SpotPriceRequestSchemaService { public static function schemaEnsure(\PDO $pdo): void {} }
    final class LoadSecuringService { public static function snapshotHtml(array $snapshot): string { return ''; } }
    final class SpotPriceRequestRenderer { public static function detailMetaHtml(array $request): string { return ''; } }
    final class SpotPriceRequestService
    {
        public static function full(\PDO $pdo, int $id): array
        {
            return ['id' => $id, 'payload' => [], 'status_code' => 'submitted', 'customer_name' => 'Testfirma'];
        }
        public static function typeLabel(string $type): string { return $type; }
        public static function statusLabel(string $status): string { return $status; }
        public static function routeLabel(array $payload): string { return ''; }
        public static function responseCounts(array $request): array { return ['answered' => 0]; }
        public static function expectedPriceCount(array $payload): int { return 0; }
        public static function payloadPriceItems(array $payload): array { return []; }
    }
}
namespace App\Tenancy {
    // Previous path: the price request gate has no effect here (Paket C-II-b2; covered by tenant_price_request_* tests).
    final class TenantPriceRequestAccess { public static function requireRequest(\PDO $pdo, int $id, string $action): void {} public static function current(): ?self { return null; } public static function display(string $action): bool { return true; } public static function scope(\PDO $pdo, string $alias = 'spr'): string { return ''; } }
}
namespace App\Views {
    final class ViewRenderer
    {
        public static array $conversation = [];
        public function render(string $view, array $data = []): string
        {
            if ($view === 'offers/price-request-conversation') {
                self::$conversation = $data;
                extract($data, EXTR_SKIP);
                ob_start();
                try {
                    require __DIR__.'/../app/Views/offers/price-request-conversation.php';
                    return (string)ob_get_clean();
                } catch (\Throwable $error) {
                    ob_end_clean();
                    throw $error;
                }
            }
            return $view === 'offers/price-request-detail-panels' ? $data['conversationHtml'] : '';
        }
    }
}
namespace {
    require __DIR__.'/../app/Services/OfferPriceRequestService.php';
    require __DIR__.'/../app/Services/PriceRequestConversationService.php';
    require __DIR__.'/support/price_request_conversation_fixture.php';

    final class DetailPageFinished extends RuntimeException {}
    function require_login(): void {}
    function current_user_id(): int { return 2; }
    function page_back_action(string $url, string $label): void {}
    function page_start(string $title, string $subtitle = ''): void {}
    function alert_saved(): void {}
    function page_end(): never { throw new DetailPageFinished(); }
    function e(string $value): string { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }
    function csrf_field(): string { return '<input type="hidden" name="_csrf" value="fixture">'; }
    function checkDetail(bool $condition, string $message): void
    {
        if (!$condition) throw new RuntimeException($message);
    }
    function renderDetail(): string
    {
        \App\Views\ViewRenderer::$conversation = [];
        ob_start();
        try {
            (new \App\Services\OfferPriceRequestService())->show();
        } catch (DetailPageFinished) {
            return (string)ob_get_contents();
        } finally {
            ob_end_clean();
        }
        throw new RuntimeException('Detail action did not finish the page');
    }

    $pdo = \App\Core\Database::$db = conversationFixture();
    $service = new \App\Services\PriceRequestConversationService();
    $_GET = ['id' => '19'];
    $_SESSION = ['price_request_conversation' => [19 => ['saved' => true]]];
    $original = $pdo->query('SELECT * FROM spot_price_requests')->fetchAll();
    $html = renderDetail();
    checkDetail(str_contains($html, 'Noch keine Nachrichten.'), 'Empty conversation renders');
    checkDetail(str_contains($html, 'Nachricht gespeichert.'), 'Flash reaches the conversation view');
    checkDetail(!isset($_SESSION['price_request_conversation'][19]), 'Flash is consumed');
    checkDetail(\App\Views\ViewRenderer::$conversation['conversationState']['status'] === 'empty', 'Detail uses the real state API');

    $service->add($pdo, 18, 1, 'Andere Anfrage');
    $service->add($pdo, 19, 2, 'Wann wird geladen?');
    $html = renderDetail();
    checkDetail(!\App\Views\ViewRenderer::$conversation['loadError'], 'Conversation API must load without a swallowed method error');
    checkDetail(str_contains($html, 'Wann wird geladen?') && !str_contains($html, 'Andere Anfrage'), 'Only selected request messages render');
    checkDetail(str_contains($html, 'Rückfragestatus">Offen') && str_contains($html, 'Rückfrage abschließen'), 'Open exchange includes completion for the last author');

    $lastId = (int)$service->state($pdo, 19, 2)['last_message_id'];
    $service->changeStatus($pdo, 19, 2, $lastId, 'complete');
    $html = renderDetail();
    checkDetail(str_contains($html, 'Rückfragestatus">Abgeschlossen') && str_contains($html, 'Rückfrage erneut öffnen'), 'Persisted completion renders');
    checkDetail(!str_contains($html, 'name="message"'), 'Completed exchange has no reply field');
    \App\Auth\Auth::$canEdit = false;
    checkDetail(!str_contains(renderDetail(), '<form'), 'Read-only conversation has no write actions');
    \App\Auth\Auth::$canEdit = true;
    $service->changeStatus($pdo, 19, 2, $lastId, 'reopen');
    checkDetail(str_contains(renderDetail(), 'name="message"'), 'Reopening restores reply field');
    checkDetail($pdo->query('SELECT * FROM spot_price_requests')->fetchAll() === $original, 'Detail and conversation leave request data unchanged');

    $pdo->exec('DROP TABLE spot_price_request_conversation_completion');
    $html = renderDetail();
    checkDetail(\App\Views\ViewRenderer::$conversation['loadError'], 'Database failure is passed to the view');
    checkDetail(str_contains($html, 'Gesprächsverlauf konnte nicht geladen werden') && !str_contains($html, 'aria-label="Rückfragestatus"'), 'Load failure shows a warning without a false status');
    echo "Price request detail conversation integration passed (empty, open, completed, reopened, read-only, isolation, load failure).\n";
}
