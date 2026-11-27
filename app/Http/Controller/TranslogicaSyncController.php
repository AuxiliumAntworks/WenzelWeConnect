<?php

declare(strict_types=1);

namespace App\Http\Controller;

use App\Core\Database;
use App\External\TranslogicaConfig;
use App\Services\TranslogicaImportService;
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
            } elseif (str_starts_with($action, 'import_') || str_starts_with($action, 'decision')) {
                // Translogica-Import (Paket C, Nutzerentscheidungen 19.11.2026): Läufe, Rücknahme und Entscheidungen je Datensatz.
                $error = $this->importAction($action);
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
        $import = ['ready' => false, 'runs' => [], 'decisions' => [], 'created' => [], 'open' => false, 'open_run' => null, 'open_tenants' => []];
        try {
            $importService = new TranslogicaImportService(Database::pdo());
            if ($importService->ready()) {
                // Nur die letzten 3 Läufe; alle auf eigener Seite (Nutzer 20.11.2026).
                $runs = $importService->runs(3);
                $openRuns = $importService->openRuns();
                $import = ['ready' => true, 'runs' => $runs, 'total_runs' => $importService->countRuns(), 'created' => $importService->importCreatedCustomers(),
                    'open' => $openRuns['count'] > 0, 'open_run' => $openRuns['first_id'], 'open_tenants' => $openRuns['tenants'],
                    'decisions' => $result !== null ? $importService->decisions($tenantId, array_column($result['rows'], 'tl_customer_no')) : []];
            }
        } catch (Throwable $e) {
            $error = $error !== '' ? $error : 'Import-Läufe konnten nicht geladen werden. Fehlerreferenz: '.(\App\Core\ServerErrorMonitor::capture($e) ?: 'unbekannt');
        }
        return $this->render('settings/translogica-sync', compact('error', 'overview', 'result', 'tenants', 'tenantId', 'category', 'search', 'config', 'report', 'viesStatus', 'thresholds', 'thresholdErrors', 'thresholdInput', 'euCountries', 'import'));
    }

    /** Import-Aktionen; gibt eine Fehlermeldung zurück oder leitet weiter. */
    private function importAction(string $action): string
    {
        $pdo = Database::pdo();
        $service = new TranslogicaImportService($pdo);
        $actor = (int)\current_user_id();
        $tenant = (int)($_POST['tenant'] ?? 0);
        $tlNo = mb_substr(trim((string)($_POST['tl_no'] ?? '')), 0, 40);
        $back = (string)($_POST['return'] ?? '');
        $back = str_starts_with($back, self::PATH) && !str_contains($back, "\n") ? $back : self::PATH.'?tenant='.$tenant;
        try {
            if (!$service->ready()) throw new \RuntimeException('Für den Import fehlt Migration 527.');
            if (!\App\Auth\SysadminAccess::allows($pdo, $actor)) throw new \RuntimeException('Nur aktive Sysadmins dürfen importieren.');
            if (!isset($this->tenants()[$tenant]) && $action !== 'import_undo') throw new \RuntimeException('Bitte einen Mandanten wählen.');
            switch ($action) {
                case 'import_start':
                    $mode = (string)($_POST['mode'] ?? '') === 'import' ? 'import' : 'dry';
                    $limitRaw = trim((string)($_POST['limit'] ?? ''));
                    if ($limitRaw !== '' && !preg_match('/^\d{1,5}$/', $limitRaw)) throw new \RuntimeException('Die Anzahl muss eine ganze Zahl sein oder leer bleiben (alle).');
                    $run = $service->enqueue($mode, (string)($_POST['stage'] ?? ''), $tenant, $limitRaw === '' ? null : (int)$limitRaw, $actor);
                    break;
                case 'import_single':
                    $run = $service->enqueue('import', 'single', $tenant, null, $actor, $tlNo);
                    break;
                case 'import_undo':
                    $run = $service->enqueue('undo', '', 0, null, $actor, '', (int)($_POST['run'] ?? 0));
                    break;
                case 'decision':
                    $service->decide($tenant, $tlNo, (string)($_POST['decision'] ?? ''), (int)($_POST['customer_id'] ?? 0) ?: null, $actor);
                    \App\Core\Audit::log('translogica.row_decision', $actor, 'translogica_row', $tenant.':'.$tlNo, ['decision' => (string)($_POST['decision'] ?? ''), 'customer_id' => (int)($_POST['customer_id'] ?? 0) ?: null]);
                    $this->redirect($back.'#tl-'.rawurlencode($tlNo));
                case 'decision_clear':
                    $service->clearDecision($tenant, $tlNo);
                    \App\Core\Audit::log('translogica.row_decision_cleared', $actor, 'translogica_row', $tenant.':'.$tlNo, []);
                    $this->redirect($back.'#tl-'.rawurlencode($tlNo));
                default:
                    throw new \RuntimeException('Unbekannte Aktion.');
            }
            \App\Core\Audit::log('translogica.import_requested', $actor, 'translogica_import_run', (string)$run['id'], ['mode' => $run['mode'], 'stage' => $run['stage'], 'tenant_id' => $run['tenant_id'], 'limit' => $run['row_limit'], 'tl_no' => $run['tl_customer_no'], 'undo_of' => $run['undo_of_run_id']]);
            $ahead = $service->openBefore((int)$run['id']);
            $this->redirect(self::PATH.'?tenant='.((int)$run['tenant_id'] ?: $tenant).'&import_queued='.(int)$run['id'].($ahead > 0 ? '&import_ahead='.$ahead : '').'#tlSyncImport');
        } catch (\RuntimeException $e) {
            return $e->getMessage();
        } catch (Throwable $e) {
            return 'Import-Aktion fehlgeschlagen. Fehlerreferenz: '.(\App\Core\ServerErrorMonitor::capture($e) ?: 'unbekannt');
        }
    }

    /** Alle Import-Läufe als eigene Seite (Nutzer 20.11.2026), seitenweise. */
    public function importRuns(): string
    {
        $this->authorize();
        $service = new TranslogicaImportService(Database::pdo());
        $perPage = in_array((int)($_GET['per_page'] ?? 25), [25, 50, 100], true) ? (int)($_GET['per_page'] ?? 25) : 25;
        $total = $service->countRuns();
        $pages = max(1, (int)ceil($total / $perPage));
        $current = min(max(1, (int)($_GET['page'] ?? 1)), $pages);
        $runs = $service->runs($perPage, ($current - 1) * $perPage);
        $openRuns = $service->openRuns();
        return $this->render('settings/translogica-import-runs', ['runs' => $runs, 'tenants' => $this->tenants(), 'open' => $openRuns['count'] > 0, 'openRun' => $openRuns['first_id'], 'openTenants' => $openRuns['tenants'],
            'page' => ['total' => $total, 'page' => $current, 'pages' => $pages, 'per_page' => $perPage, 'offset' => ($current - 1) * $perPage]]);
    }

    /** Ergebnis eines Import-Laufs als eigene Seite (Nutzer 20.11.2026): Kopfdaten, Filter nach Ergebnis, seitenweise Liste. */
    public function importRun(): string
    {
        $this->authorize();
        $service = new TranslogicaImportService(Database::pdo());
        try {
            $run = $service->run((int)($_GET['id'] ?? 0));
        } catch (\RuntimeException) {
            http_response_code(404);
            return $this->render('settings/translogica-import-run', ['run' => null, 'tenants' => $this->tenants(), 'status' => '', 'page' => [], 'counts' => []]);
        }
        $items = (array)($run['summary']['items'] ?? []);
        unset($run['summary']['items']);
        $counts = [];
        foreach ($items as $item) $counts[(string)$item['status']] = ($counts[(string)$item['status']] ?? 0) + 1;
        $status = (string)($_GET['status'] ?? '');
        if ($status !== '' && !isset($counts[$status])) $status = '';
        if ($status !== '') $items = array_values(array_filter($items, static fn(array $i): bool => (string)$i['status'] === $status));
        $perPage = in_array((int)($_GET['per_page'] ?? 100), [50, 100, 250], true) ? (int)($_GET['per_page'] ?? 100) : 100;
        $pages = max(1, (int)ceil(count($items) / $perPage));
        $current = min(max(1, (int)($_GET['page'] ?? 1)), $pages);
        $page = ['rows' => array_slice($items, ($current - 1) * $perPage, $perPage), 'total' => count($items), 'page' => $current, 'pages' => $pages, 'per_page' => $perPage, 'offset' => ($current - 1) * $perPage];
        return $this->render('settings/translogica-import-run', ['run' => $run, 'tenants' => $this->tenants(), 'status' => $status, 'page' => $page, 'counts' => $counts]);
    }

    /** Status eines Import-Laufs (Seite lädt nach Abschluss neu). */
    public function importStatus(): string
    {
        $this->authorize();
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        try {
            $status = (new TranslogicaImportService(Database::pdo()))->status((int)($_GET['id'] ?? 0));
        } catch (Throwable) {
            http_response_code(404);
            $status = ['status' => 'unavailable'];
        }
        return json_encode($status, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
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
