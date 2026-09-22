<?php
namespace App\Http;
use App\Services\AdminFilterMemoryService;

final class AdminFilterMiddleware
{
    public static function handle(string $path): void
    {
        $normalized = rtrim($path, '/') ?: '/';
        // Legacy filter memory has no tenant key. Do not restore it into scoped requests.
        if ($normalized === '/system/offers' && \App\Tenancy\OfferReadMode::enabled()) { return; }
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && isset(AdminFilterMemoryService::routes()[$normalized])) {
            $GLOBALS['wenzel_admin_filter_memory_route'] = $normalized;
        }
        $decision = AdminFilterMemoryService::resolve($_GET, $_SESSION, (string)($_SERVER['REQUEST_METHOD'] ?? 'GET'), $path);
        if (!$decision) { return; }
        http_response_code($decision['status']);
        if (isset($decision['location'])) { header('Location: '.$decision['location'], true, 303); }
        else { header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0'); }
        exit;
    }
}
