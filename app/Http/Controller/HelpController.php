<?php
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Help\HelpService;
use App\Help\HelpPageService;
use App\Help\HelpAssetService;
use App\Help\BudgetHelpService;

final class HelpController extends AbstractController
{
    public function context(): void
    {
        Auth::requireLogin();
        header('Content-Type: application/json; charset=utf-8');
        $path = trim((string)($_GET['path'] ?? '/system'));
        // Nutzerauftrag 18.11.2026: auf Budgetseiten das bearbeitbare Hilfedokument Budgetplanung (für alle mit Budgetzugriff).
        if (BudgetHelpService::isBudgetPath($path) && ($budget = BudgetHelpService::article()) !== null) {
            echo json_encode(['title'=>(string)$budget['title'], 'html'=>(string)$budget['html'], 'article_url'=>'/system/help/article?slug='.rawurlencode(BudgetHelpService::SLUG), 'edit_url'=>(string)$budget['edit_url']], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            return;
        }
        if (!HelpService::canView()) { http_response_code(404); echo json_encode(['error'=>'not_available']); return; }
        $article = HelpService::contextArticle($path);
        if (!$article) { http_response_code(404); echo json_encode(['error'=>'article_missing']); return; }
        echo json_encode(['title'=>(string)$article['title'], 'html'=>(string)$article['html'], 'article_url'=>'/system/help/article?slug='.rawurlencode((string)$article['slug'])], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
    public function asset(): void
    {
        Auth::requireLogin();
        if (!HelpService::canView()) { http_response_code(404); return; }
        $asset = HelpAssetService::resolve(dirname(__DIR__, 3).'/docs/helpdesk/screenshots', trim((string)($_GET['file'] ?? '')));
        if (!$asset) { http_response_code(404); return; }
        header('Content-Type: '.$asset['type']);
        header('Cache-Control: private, max-age=3600');
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; img-src data:");
        readfile($asset['path']);
    }
    public function article(): void
    {
        Auth::requireLogin();
        if (!HelpService::canOpenCenter()) { http_response_code(404); echo 'Hilfe nicht verfügbar.'; return; }
        $data = HelpPageService::article(trim((string)($_GET['slug'] ?? '')));
        if (!$data) { http_response_code(404); echo 'Hilfethema nicht gefunden.'; return; }
        echo $this->render('help/article', $data);
    }
    public function index(): void
    {
        Auth::requireLogin();
        if (!HelpService::canOpenCenter()) { http_response_code(404); echo 'Hilfe nicht verfügbar.'; return; }
        echo $this->render('help/index', HelpPageService::index(trim((string)($_GET['q'] ?? ''))));
    }
}
