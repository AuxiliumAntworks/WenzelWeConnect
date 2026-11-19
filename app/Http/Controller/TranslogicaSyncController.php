<?php

declare(strict_types=1);

namespace App\Http\Controller;

use App\Core\Database;
use App\External\TranslogicaConfig;
use App\Services\TranslogicaSyncComparison;
use App\Services\TranslogicaSyncReportService;
use App\Services\TranslogicaSyncRunService;
use App\Views\TranslogicaViesStatusRenderer;
use Throwable;

/**
 * Einstellungsseite „Translogica-Abgleich“ (Nutzerauftrag 18.11.2026): Testlauf Translogica ↔ WeConnect.
 * Nur aktive globale Sysadmins. Der HTTP-Request liest nie Translogica; das erledigt der Hintergrund-Worker.
 */
final class TranslogicaSyncController extends AbstractController
{
    private const PATH = '/system/settings/translogica-sync';

    public function index(): string
    {
        $this->authorize();
        $error = '';
        $thresholdErrors = [];
        $thresholdInput = null;
        $service = new TranslogicaSyncRunService(Database::pdo());
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            \csrf_check();
            $this->authorize();
            $action = (string)($_POST['action'] ?? 'start');
            if ($action === 'vies_thresholds') {
                $thresholdInput = ['same' => (string)($_POST['same'] ?? ''), 'review' => (string)($_POST['review'] ?? '')];
                try {
                    \App\Services\TranslogicaViesThresholds::save(Database::pdo(), (int)\current_user_id(), $thresholdInput['same'], $thresholdInput['review']);
                    $this->redirect(self::PATH.'?thresholds_saved=1#tlSyncThresholds');
                } catch (\DomainException $e) {
                    $thresholdErrors = json_decode($e->getMessage(), true) ?: ['same' => 'Ungültige Eingabe.'];
                } catch (\RuntimeException $e) {
                    $error = $e->getMessage();
                }
            } elseif ($action === 'report_sender') {
                try {
                    (new TranslogicaSyncReportService(Database::pdo()))->saveSender((int)\current_user_id(), (int)($_POST['mailbox_id'] ?? 0));
                    $this->redirect(self::PATH.'?sender_saved=1#tlSyncReport');
                } catch (\DomainException|\RuntimeException $e) {
                    $error = $e->getMessage();
                }
            } else {
                try {
                    $run = $service->enqueue((int)\current_user_id());
                    \App\Core\Audit::log('translogica.sync_preview_requested', (int)\current_user_id(), 'translogica_sync_run', (string)$run['id'], []);
                    $this->redirect(self::PATH.'?queued='.(int)$run['id']);
                } catch (Throwable $e) {
                    $error = 'Testlauf konnte nicht eingereiht werden. Fehlerreferenz: '.(\App\Core\ServerErrorMonitor::capture($e) ?: 'unbekannt');
                }
            }
        }
        $tenants = $this->tenants();
        $tenantId = (int)($_GET['tenant'] ?? 0);
        if (!isset($tenants[$tenantId])) {
            $tenantId = (int)(array_key_first($tenants) ?? 0);
        }
        $category = (string)($_GET['category'] ?? '');
        if ($category !== '' && !isset(TranslogicaSyncComparison::CATEGORIES[$category])) {
            $category = '';
        }
        $search = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 120);
        $overview = ['latest' => null, 'completed' => null];
        $result = null;
        try {
            $overview = $service->overview();
            if ($overview['completed'] !== null && $tenantId > 0) {
                $result = $service->page((int)$overview['completed']['id'], $tenantId, $category, $search, (int)($_GET['page'] ?? 1), (int)($_GET['per_page'] ?? 50));
            }
        } catch (Throwable $e) {
            $error = 'Ergebnis konnte nicht geladen werden. Fehlerreferenz: '.(\App\Core\ServerErrorMonitor::capture($e) ?: 'unbekannt');
        }
        $viesStatus = null;
        try {
            $viesStatus = (new \App\Services\TranslogicaViesQueue(Database::pdo()))->liveStatus();
        } catch (Throwable $e) {
            \App\Core\ServerErrorMonitor::capture($e);
        }
        $thresholds = \App\Services\TranslogicaViesThresholds::load(Database::pdo());
        // „EU-Land“ der WeConnect-Seite live aus der Länderzuordnung (Nutzerauftrag 19.11.2026), einmal je Seitenaufruf.
        $euCountries = null;
        try {
            $euCountries = \App\Services\CountryEuMembership::codes(Database::pdo()) ?: null; // leer = Länderzuordnung fehlt, nichts markieren
        } catch (Throwable $e) {
            \App\Core\ServerErrorMonitor::capture($e);
        }
        $config = TranslogicaConfig::config();
        $report = ['sender' => null, 'options' => [], 'state' => [], 'recipients' => []];
        try {
            $reportService = new TranslogicaSyncReportService(Database::pdo());
            $report = [
                'sender' => $reportService->senderView(),
                'options' => $reportService->mailboxOptions((int)\current_user_id()),
                'state' => $reportService->state(),
                'recipients' => \App\Services\ImprovementSuggestionNotificationService::sysadminRecipients(Database::pdo()),
            ];
        } catch (Throwable $e) {
            $error = $error !== '' ? $error : 'Wochenreport-Einstellungen konnten nicht geladen werden. Fehlerreferenz: '.(\App\Core\ServerErrorMonitor::capture($e) ?: 'unbekannt');
        }
        return $this->render('settings/translogica-sync', compact('error', 'overview', 'result', 'tenants', 'tenantId', 'category', 'search', 'config', 'report', 'viesStatus', 'thresholds', 'thresholdErrors', 'thresholdInput', 'euCountries'));
    }

    public function status(): string
    {
        $this->authorize();
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        try {
            $status = (new TranslogicaSyncRunService(Database::pdo()))->status((int)($_GET['id'] ?? 0));
        } catch (Throwable) {
            http_response_code(404);
            $status = ['status' => 'unavailable'];
        }
        return json_encode($status, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }

    /** Live-Status VIES und Warteschlange (Nutzerauftrag 19.11.2026); liest nur die Warteschlange, keine VIES-Abfrage. */
    public function viesStatus(): string
    {
        $this->authorize();
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        try {
            $status = (new \App\Services\TranslogicaViesQueue(Database::pdo()))->liveStatus();
        } catch (Throwable $e) {
            \App\Core\ServerErrorMonitor::capture($e);
            $status = null;
        }
        if ($status === null) {
            http_response_code(503);
            return json_encode(['status' => 'unavailable'], JSON_THROW_ON_ERROR);
        }
        return json_encode([
            'status' => 'ok',
            'open' => $status['open'],
            'open_text' => TranslogicaViesStatusRenderer::openText($status),
            'vies_html' => TranslogicaViesStatusRenderer::viesHtml($status),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }

    /** @return array<int,string> Mandanten mit Translogica-Firmenzuordnung (tenant_id => Name) */
    private function tenants(): array
    {
        try {
            $rows = Database::pdo()->query('SELECT t.id, t.name FROM translogica_company_tenants c JOIN app_tenants t ON t.id = c.tenant_id ORDER BY t.id')->fetchAll(\PDO::FETCH_ASSOC);
        } catch (Throwable) {
            return [];
        }
        $tenants = [];
        foreach ($rows as $row) {
            $tenants[(int)$row['id']] = (string)$row['name'];
        }
        return $tenants;
    }

    private function authorize(): void
    {
        \require_login();
        if (!\current_user_is_sysadmin()) {
            http_response_code(403);
            exit('Der Translogica-Abgleich ist nur für Sysadmins verfügbar.');
        }
    }
}
