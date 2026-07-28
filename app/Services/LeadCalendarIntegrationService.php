<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use Throwable;

final class LeadCalendarIntegrationService
{
    public function webhook(): void
    {
        if (isset($_GET['validationToken'])) {
            header('Content-Type: text/plain; charset=utf-8');
            echo (string) $_GET['validationToken'];
            exit;
        }
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            http_response_code(405);
            exit;
        }
        $payload = json_decode((string) file_get_contents('php://input'), true) ?: [];
        $pdo = Database::pdo();
        wenzel_lead_calendar_schema_ensure($pdo);
        foreach ($payload['value'] ?? [] as $notice) {
            $subscriptionId = (string) ($notice['subscriptionId'] ?? '');
            $clientState = (string) ($notice['clientState'] ?? '');
            if ($subscriptionId === '' || $clientState === '') {
                continue;
            }
            $statement = $pdo->prepare('SELECT * FROM lead_calendar_subscriptions WHERE subscription_id=:sid AND client_state=:state LIMIT 1');
            $statement->execute([':sid' => $subscriptionId, ':state' => $clientState]);
            $subscription = $statement->fetch();
            if (!$subscription) {
                continue;
            }
            $pdo->prepare('UPDATE lead_calendar_subscriptions SET last_notification_at=NOW(),updated_at=NOW() WHERE id=:id')->execute([':id' => $subscription['id']]);
            try {
                wenzel_lead_calendar_apply_delta($pdo, (int) $subscription['user_id'], false);
            } catch (Throwable $ignored) {
            }
        }
        http_response_code(202);
        exit;
    }

    public function cron(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        header('Referrer-Policy: no-referrer');
        $expected = wenzel_system_cron_key();
        $provided = wenzel_cron_provided_key();
        if ($expected === '') {
            $this->json(503, ['ok' => false, 'error' => 'cron_key_not_configured', 'hint' => 'Unter System → Cronjobs einen System-Cron-Schlüssel erzeugen.']);
        }
        if ($provided === '' || !hash_equals($expected, $provided)) {
            $this->json(403, ['ok' => false, 'error' => 'forbidden', 'hint' => 'Der übergebene Schlüssel stimmt nicht mit dem System-Cron-Schlüssel überein.']);
        }
        $deadline = microtime(true) + 30.0;
        $hadGraphDeadline = array_key_exists('wenzel_graph_request_deadline', $GLOBALS);
        $previousGraphDeadline = $GLOBALS['wenzel_graph_request_deadline'] ?? null;
        $GLOBALS['wenzel_graph_request_deadline'] = $deadline;
        try {
            $result = wenzel_lead_calendar_auto_run(Database::pdo(), !empty($_GET['force']), $deadline);
            $status = 200;
            $payload = ['ok' => true, 'result' => $result, 'time' => date('c')];
        } catch (Throwable $exception) {
            $status = 500;
            $payload = ['ok' => false, 'error' => $exception->getMessage()];
        } finally {
            if ($hadGraphDeadline) {
                $GLOBALS['wenzel_graph_request_deadline'] = $previousGraphDeadline;
            } else {
                unset($GLOBALS['wenzel_graph_request_deadline']);
            }
        }
        $this->json($status, $payload);
    }

    private function json(int $status, array $payload): never
    {
        http_response_code($status);
        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
        exit;
    }
}
