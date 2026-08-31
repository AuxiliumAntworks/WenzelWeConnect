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
    require_login();
    if (!current_user_is_sysadmin()) { http_response_code(403); exit('Die Verbesserungsvorschläge sind nur für Sysadmins verfügbar.'); }
    $pdo = Database::pdo();
    $id = (int)($_GET['id'] ?? 0);
    $stmt = $pdo->prepare('SELECT screenshot_path, screenshot_mime FROM improvement_suggestions WHERE id=:id LIMIT 1');
    $stmt->execute([':id'=>$id]);
    $row = $stmt->fetch() ?: [];
    $relativePath = trim((string)($row['screenshot_path'] ?? ''));
    $mime = trim((string)($row['screenshot_mime'] ?? ''));
    if ($relativePath === '' || !str_starts_with($relativePath, 'storage/improvement_suggestions/')) { http_response_code(404); exit('Screenshot nicht gefunden.'); }
    $baseDir = realpath(dirname(__DIR__, 3).'/storage/improvement_suggestions');
    $file = realpath(dirname(__DIR__, 3).'/'.$relativePath);
    if ($baseDir === false || $file === false || !str_starts_with($file, $baseDir.DIRECTORY_SEPARATOR) || !is_file($file)) { http_response_code(404); exit('Screenshot nicht gefunden.'); }
    if (!in_array($mime, ['image/png','image/jpeg','image/webp'], true)) { $mime = 'application/octet-stream'; }
    header('Content-Type: '.$mime);
    header('Content-Length: '.(string)filesize($file));
    header('Content-Disposition: inline; filename="verbesserung-'.$id.'.'.pathinfo($file, PATHINFO_EXTENSION).'"');
    header('Cache-Control: private, no-store, max-age=0');
    readfile($file);
    exit;

};
