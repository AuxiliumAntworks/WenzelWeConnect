<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Help\BudgetHelpService;
use App\Services\{BudgetAccess,BudgetConflict};

/** Hilfedokument Budgetplanung pflegen (Nutzerauftrag 18.11.2026): Bearbeiten, Bild-Upload, Bildauslieferung. */
final class BudgetHelpController extends AbstractController
{
    public function edit(): void
    {
        $access = $this->manager();
        $document = BudgetHelpService::forRequest()->load($access->tenant);
        $this->form($access, $document['body_html'], $document['revision'], $document);
    }

    public function save(): void
    {
        $this->post();
        $access = $this->manager();
        $html = is_string($_POST['body_html'] ?? null) ? $_POST['body_html'] : '';
        $revision = (int)($_POST['revision'] ?? -1);
        $service = BudgetHelpService::forRequest();
        try {
            $result = $service->save($access, $html, $revision, (string)($_POST['draft'] ?? ''));
        } catch (BudgetConflict $e) {
            http_response_code(409);
            $this->form($access, $html, $revision, $service->load($access->tenant), $e->getMessage(), (string)($_POST['draft'] ?? ''));
            return;
        } catch (\InvalidArgumentException|\DomainException $e) {
            http_response_code(422);
            $this->form($access, $html, $revision, $service->load($access->tenant), $e->getMessage(), (string)($_POST['draft'] ?? ''));
            return;
        }
        $_SESSION['budget_help_flash'] = $result['changed'] ? 'Hilfe gespeichert.' : 'Keine Änderungen.';
        $this->redirect('/system/controlling/budget/help/edit'.self::returnQuery(), 303);
    }

    public function upload(): string
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: private, no-store');
        try {
            if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') throw new \InvalidArgumentException('POST erforderlich.');
            \csrf_check();
            $access = BudgetHelpService::access();
            if ($access === null || !$access->canManage()) { http_response_code(403); return json_encode(['ok' => false, 'error' => 'Keine Berechtigung.'], JSON_THROW_ON_ERROR); }
            $file = $_FILES['image'] ?? [];
            if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_string($file['tmp_name'] ?? null) || !is_uploaded_file($file['tmp_name']) || filesize($file['tmp_name']) > BudgetHelpService::MAX_IMAGE_BYTES) throw new \InvalidArgumentException('Ungültiger Bild-Upload (maximal 8 MB).');
            $id = BudgetHelpService::forRequest()->upload($access, (string)($_POST['draft'] ?? ''), (string)file_get_contents($file['tmp_name']));
            return json_encode(['ok' => true, 'id' => $id, 'url' => '/system/controlling/budget/help/image?id='.$id], JSON_THROW_ON_ERROR);
        } catch (\InvalidArgumentException|\DomainException $e) {
            http_response_code($e instanceof \DomainException ? 403 : 422);
            return json_encode(['ok' => false, 'error' => $e->getMessage()], JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            http_response_code(500);
            return json_encode(['ok' => false, 'error' => 'Bild konnte nicht gespeichert werden.'], JSON_THROW_ON_ERROR);
        }
    }

    public function image(): string
    {
        Auth::requireLogin();
        $access = BudgetHelpService::access();
        $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
        try {
            if ($access === null || !$id || $id < 1) throw new \DomainException('Bild nicht verfügbar.');
            $image = BudgetHelpService::forRequest()->image($access, $id);
        } catch (\DomainException) {
            http_response_code(404);
            header('Cache-Control: private, no-store');
            return 'Bild nicht verfügbar.';
        }
        header('Content-Type: '.$image['mime']);
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        header('Content-Length: '.strlen($image['bytes']));
        return $image['bytes'];
    }

    private function form(BudgetAccess $access, string $html, int $revision, array $document, string $error = '', string $draft = ''): void
    {
        $flash = is_string($_SESSION['budget_help_flash'] ?? null) ? $_SESSION['budget_help_flash'] : '';
        unset($_SESSION['budget_help_flash']);
        echo $this->render('budget/help-edit', [
            'html' => $html, 'revision' => $revision, 'document' => $document, 'error' => $error, 'flash' => $flash,
            'draft' => preg_match('/^[a-f0-9]{32}$/D', $draft) ? $draft : bin2hex(random_bytes(16)),
            'variables' => BudgetHelpService::variables(), 'back' => self::backTarget(), 'returnQuery' => self::returnQuery(),
        ]);
    }

    /** Where the editor was opened from: budget settings or the help article (default). */
    private static function backTarget(): array
    {
        return self::from() === 'settings'
            ? ['/system/settings/budget#budget-help', 'Zurück zu den Budget-Einstellungen']
            : ['/system/help/article?slug='.rawurlencode(BudgetHelpService::SLUG), 'Zurück zur Hilfe'];
    }

    private static function from(): string
    {
        $from = $_POST['from'] ?? $_GET['from'] ?? '';
        return $from === 'settings' ? 'settings' : 'help';
    }

    private static function returnQuery(): string { return self::from() === 'settings' ? '?from=settings' : ''; }

    private function manager(): BudgetAccess
    {
        Auth::requireLogin();
        $access = BudgetHelpService::access();
        if ($access === null) $this->deny(404);
        if (!$access->canManage()) $this->deny(403);
        return $access;
    }

    private function post(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') { http_response_code(405); header('Allow: POST'); exit('Method Not Allowed'); }
        \csrf_check();
    }

    private function deny(int $status): never
    {
        http_response_code($status);
        exit($status === 404 ? 'Nicht gefunden.' : 'Zugriff verweigert.');
    }
}
