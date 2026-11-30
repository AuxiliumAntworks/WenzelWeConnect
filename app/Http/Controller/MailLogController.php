<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Services\MailLogService;
use Throwable;

final class MailLogController extends AbstractController
{
    private function authorize(): bool
    {
        \require_login();
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        if (Auth::isSuperadmin()) { return true; }
        http_response_code(403);
        return false;
    }

    /**
     * Nutzerentscheidung 28.11.2026 (GM-5, alle Mandanten): Ohne aktiven Sysadmin sieht ein Superadmin nur Mails seines
     * Arbeitsmandanten (ohne Arbeitsmandant keine). Der Sysadmin sieht weiterhin alle, auch Einträge ohne Mandant.
     */
    private function onlyTenant(): ?int
    {
        return $this->scope()['tenant'];
    }

    /** ZM-2b (30.11.2026): in the Grundmandant-Kontext „Verwaltung“ the tenant comes from the page tab (own memberships). */
    private function scope(): array
    {
        if (\App\Auth\SysadminAccess::allows(Database::pdo(), (int)\current_user_id())) { return ['tenant'=>null, 'tabs'=>[]]; }
        return \App\Tenancy\TenantBaseContext::pageTenant(Database::pdo(), (int)\current_user_id(), $_GET['tenant'] ?? null);
    }

    public function index(): string
    {
        if (!$this->authorize()) { return 'Das Mail-Log ist ausschließlich für Superadmins verfügbar.'; }
        $scope = $this->scope();
        try { $data = (new MailLogService())->pageData(Database::pdo(), $_GET, $scope['tenant']) + ['error'=>'']; }
        catch (Throwable) { $data = ['error'=>'Mail-Log nicht verfügbar. Datenbank und Migration 365 prüfen; Nachrichtenarchiv und Suchindex gegebenenfalls abgleichen.']; }
        return $this->render('system/mail-log', $data + ['pageTenantTabs'=>$scope['tabs'], 'pageTenant'=>(int)$scope['tenant']]);
    }

    private function entry(): array
    {
        $id = is_string($_GET['id'] ?? null) ? max(0, (int)$_GET['id']) : 0;
        $statement = Database::pdo()->prepare('SELECT log_key,tenant_id FROM mail_logs WHERE id=?');
        $statement->execute([$id]);
        $row = $statement->fetch(\PDO::FETCH_ASSOC) ?: [];
        $key = $row['log_key'] ?? null;
        $scope = $this->scope();
        // Verwaltung (ZM-2b): any tenant of the own active memberships; otherwise the working tenant as before.
        $allowed = $scope['tenant'] === null ? null : ($scope['tabs'] !== [] ? array_keys($scope['tabs']) : [$scope['tenant']]);
        if (!is_string($key) || ($allowed !== null && !in_array((int)($row['tenant_id'] ?? 0), $allowed, true))) { throw new \RuntimeException('Mail-Log nicht gefunden.'); }
        return (new MailLogService())->read($key) + ['id'=>$id];
    }

    public function show(): string
    {
        if (!$this->authorize()) { return 'Das Mail-Log ist ausschließlich für Superadmins verfügbar.'; }
        try { $entry = $this->entry(); }
        catch (Throwable) { http_response_code(404); return 'Mail-Log oder archivierter Inhalt nicht verfügbar.'; }
        return $this->render('system/mail-log-show', ['entry'=>$entry]);
    }

    public function attachment(): string
    {
        if (!$this->authorize()) { return 'Das Mail-Log ist ausschließlich für Superadmins verfügbar.'; }
        try {
            $entry = $this->entry();
            $index = $_GET['attachment'] ?? null;
            if (!is_string($index) || !ctype_digit($index)) { throw new \RuntimeException(); }
            $attachment = $entry['message']['attachments'][(int)$index] ?? null;
            if (!is_array($attachment)) { throw new \RuntimeException(); }
            $name = basename(str_replace('\\', '/', $attachment['name']));
            if ($attachment['content_base64'] === null) {
                $content = json_encode($attachment['graph_attachment'], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
                $name .= '.json';
            } else { $content = base64_decode($attachment['content_base64'], true); }
            if ($content === false) { throw new \RuntimeException(); }
        } catch (Throwable) { http_response_code(404); return 'Anhang nicht verfügbar.'; }
        header('Content-Type: application/octet-stream');
        header("Content-Disposition: attachment; filename=\"mail-attachment\"; filename*=UTF-8''".rawurlencode($name));
        header('Content-Length: '.strlen($content));
        return $content;
    }
}
