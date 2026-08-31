<?php

declare(strict_types=1);

use App\Core\Env;
use App\Core\Database;
use App\Core\Audit;
use App\Auth\Auth;
use App\Auth\Totp;
use App\Auth\WebAuthn;
use App\Admin\Layout;
use App\Admin\Ui;
use App\Admin\SuperadminDataDashboard;
use App\External\MssqlContacts;
use App\Services\Address0ImportAnalysisService;
use App\Services\MonthlyVatCheckService;
use App\Services\MssqlAddressJobService;
use App\Services\PublicRequestTransitTimeService;
use App\Services\TrustedNetworkService;
use App\Services\UserPreferenceService;
use App\Support\CountryNormalizer;
use App\Help\HelpService;

return static function (): void {
    Auth::requireLogin();
    if (!HelpService::canView()) { http_response_code(404); exit; }
    $file = trim((string)($_GET['file'] ?? ''));
    if (!preg_match('/^[a-z0-9._-]+\.(?:svg|png|jpe?g|webp)$/i', $file)) { http_response_code(404); exit; }
    $assetPath = dirname(__DIR__, 3).'/docs/helpdesk/screenshots/'.$file;
    if (!is_file($assetPath)) { http_response_code(404); exit; }
    $extension = strtolower((string)pathinfo($assetPath, PATHINFO_EXTENSION));
    $contentType = match ($extension) {
        'svg' => 'image/svg+xml; charset=utf-8',
        'png' => 'image/png',
        'jpg', 'jpeg' => 'image/jpeg',
        'webp' => 'image/webp',
        default => '',
    };
    if ($contentType === '') { http_response_code(404); exit; }
    $detectedType = (new finfo(FILEINFO_MIME_TYPE))->file($assetPath) ?: '';
    if (!in_array($detectedType, ['image/svg+xml', 'image/png', 'image/jpeg', 'image/webp'], true)) {
        http_response_code(404);
        exit;
    }
    header('Content-Type: ' . $detectedType . ($detectedType === 'image/svg+xml' ? '; charset=utf-8' : ''));
    header('Cache-Control: private, max-age=3600');
    header('X-Content-Type-Options: nosniff');
    header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; img-src data:");
    readfile($assetPath);
    exit;

};
