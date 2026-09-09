<?php

namespace App\Http\Controller;

use App\Services\PublicRequestService;
use App\Services\PublicRequestVatService;
use Throwable;

final class PublicRequestController
{
    private PublicRequestService $service;
    private PublicRequestVatService $vatService;

    public function __construct()
    {
        $this->service = new PublicRequestService();
        $this->vatService = new PublicRequestVatService();
    }

    public function uidCheck(): void
    {
        @ini_set('display_errors', '0');
        @ini_set('html_errors', '0');
        if (ob_get_level() === 0) { ob_start(); }

        $responseSent = false;
        $send = static function (array $payload) use (&$responseSent): never {
            $responseSent = true;
            while (ob_get_level() > 0) { @ob_end_clean(); }
            if (!headers_sent()) {
                http_response_code(200);
                header('Content-Type: application/json; charset=utf-8');
                header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
            }
            echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        };
        register_shutdown_function(static function () use (&$responseSent): void {
            if ($responseSent) { return; }
            $error = error_get_last();
            if (!$error || !in_array((int)($error['type'] ?? 0), [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) { return; }
            error_log('public request uid-check fatal: '.($error['message'] ?? 'unknown').' in '.($error['file'] ?? '').':'.($error['line'] ?? ''));
            while (ob_get_level() > 0) { @ob_end_clean(); }
            if (!headers_sent()) {
                http_response_code(200);
                header('Content-Type: application/json; charset=utf-8');
                header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
            }
            echo json_encode(self::vatFallback(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        });

        try {
            $send($this->vatService->check(\App\Core\Database::pdo(), $_POST));
        } catch (Throwable $e) {
            error_log('public request uid-check failed: '.$e->getMessage());
            $send(self::vatFallback());
        }
    }

    public function form(): void
    {
        $this->service->handle();
    }

    private static function vatFallback(): array
    {
        return ['ok' => false, 'valid' => false, 'message' => 'Firmendaten konnten nicht geladen werden. Bitte Daten manuell eingeben.'];
    }
}
