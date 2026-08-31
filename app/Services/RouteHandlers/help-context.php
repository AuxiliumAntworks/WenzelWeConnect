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
use App\Services\UserPreferenceService;
use App\Support\CountryNormalizer;
use App\Help\HelpService;

return static function (): void {
    Auth::requireLogin();
    if (!HelpService::canView()) {
        http_response_code(404);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error'=>'not_available'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $sourcePath = trim((string)($_GET['path'] ?? '/admin'));
    $article = HelpService::contextArticle($sourcePath);
    if (!$article) {
        http_response_code(404);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error'=>'article_missing'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'title'=>(string)$article['title'],
        'html'=>(string)$article['html'],
        'article_url'=>'/admin/help/article?slug='.rawurlencode((string)$article['slug']),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;

};
