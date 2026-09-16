<?php
declare(strict_types=1);

namespace App\Http\Controller;

use Throwable;

final class IntermodalController extends AbstractController
{
    public function placeSearch(): never
    {
        \App\Http\OfferModuleAccess::requireReady();
        if (session_status() === PHP_SESSION_ACTIVE) { session_write_close(); }
        header('Content-Type: application/json; charset=utf-8');
        try {
            echo json_encode(\App\Services\IntermodalRoutingService::nominatimSearch(trim((string) ($_GET['q'] ?? '')), trim((string) ($_GET['country'] ?? ''))), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } catch (Throwable $error) {
            \App\Core\ServerErrorMonitor::capture($error);http_response_code(500);
            echo json_encode(['ok' => false, 'message' => 'Suche fehlgeschlagen.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        exit;
    }

    public function roadRoute(): never
    {
        \App\Http\OfferModuleAccess::requireReady();
        if (session_status() === PHP_SESSION_ACTIVE) { session_write_close(); }
        header('Content-Type: application/json; charset=utf-8');
        $number = static fn (mixed $value): float => (float) str_replace(',', '.', (string) $value);
        try {
            echo json_encode(\App\Services\IntermodalRoutingService::roadRoute($number($_GET['from_lat'] ?? ''), $number($_GET['from_lng'] ?? ''), $number($_GET['to_lat'] ?? ''), $number($_GET['to_lng'] ?? '')), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } catch (Throwable $error) {
            \App\Core\ServerErrorMonitor::capture($error);http_response_code(500);
            echo json_encode(['ok' => false, 'message' => 'Routenberechnung fehlgeschlagen.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        exit;
    }

    public function geocode(): never
    {
        \App\Http\OfferModuleAccess::requireReady();
        if (session_status() === PHP_SESSION_ACTIVE) { session_write_close(); }
        header('Content-Type: application/json; charset=utf-8');
        try {
            echo json_encode(\App\Services\IntermodalRoutingService::geocodeAddress(trim((string) ($_GET['q'] ?? '')), trim((string) ($_GET['country'] ?? ''))), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } catch (Throwable $error) {
            \App\Core\ServerErrorMonitor::capture($error);http_response_code(500);
            echo json_encode(['ok' => false, 'message' => 'Geokodierung fehlgeschlagen.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        exit;
    }

    public function pdfMapDiagnostics(): void
    {
        \App\Http\OfferModuleAccess::requireReady();
        $diagnostics = \App\Services\IntermodalDiagnosticsService::build($_GET);
        header('Content-Type: text/html; charset=utf-8');
        echo (new \App\Views\ViewRenderer())->render('intermodal/pdf-map-diagnostics', $diagnostics);
    }
}
