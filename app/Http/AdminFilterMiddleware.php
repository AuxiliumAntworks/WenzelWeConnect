<?php
namespace App\Http;
use App\Services\AdminFilterMemoryService;

final class AdminFilterMiddleware
{
    public static function handle(string $path): void
    {
        $normalized = rtrim($path, '/') ?: '/';
        $viewValues = \App\Services\UserViewPreferenceService::currentValues();
        if ($viewValues !== []) { \App\Services\UserViewPreferenceService::synchronizeMemory($_SESSION, $viewValues); }
        // Legacy filter memory has no tenant key. Do not restore it into scoped requests.
        if ($normalized === '/system/offers' && \App\Tenancy\OfferReadMode::enabled()) { return; }
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && isset(AdminFilterMemoryService::routes()[$normalized])) {
            $GLOBALS['wenzel_admin_filter_memory_route'] = $normalized;
        }
        $decision = AdminFilterMemoryService::resolve($_GET, $_SESSION, (string)($_SERVER['REQUEST_METHOD'] ?? 'GET'), $path);
        if (!$decision) {
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET'
                && in_array('per_page', AdminFilterMemoryService::routes()[$normalized] ?? [], true)
                && !isset($_GET['per_page'])) {
                $key = $normalized === '/system/customers' ? \App\Services\UserViewPreferenceService::CUSTOMERS : \App\Services\UserViewPreferenceService::STANDARD;
                if (!empty($viewValues[$key])) { $_GET['per_page'] = (string)$viewValues[$key]; }
            }
            return;
        }
        http_response_code($decision['status']);
        if (isset($decision['location'])) { header('Location: '.$decision['location'], true, 303); }
        else { header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0'); }
        exit;
    }
}
