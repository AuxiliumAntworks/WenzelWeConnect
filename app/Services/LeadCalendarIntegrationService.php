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
        $expected = trim((string) offer_setting_value('lead_calendar_cron_key', ''));
        $provided = trim((string) ($_GET['key'] ?? ($_SERVER['HTTP_X_CRON_KEY'] ?? '')));
        if ($provided === '' && !empty($_SERVER['HTTP_AUTHORIZATION']) && preg_match('/^Bearer\s+(.+)$/i', (string) $_SERVER['HTTP_AUTHORIZATION'], $match)) {
            $provided = trim((string) $match[1]);
        }
        if ($expected === '') {
            $this->json(503, ['ok' => false, 'error' => 'cron_key_not_configured', 'hint' => 'Microsoft- und Kalendereinstellungen einmal öffnen und speichern.']);
        }
        if ($provided === '' || !hash_equals($expected, $provided)) {
            $this->json(403, ['ok' => false, 'error' => 'forbidden', 'hint' => 'Der übergebene Cron-Schlüssel stimmt nicht mit dem unter System → Microsoft Login gespeicherten Schlüssel überein.']);
        }
        try {
            $result = wenzel_lead_calendar_auto_run(Database::pdo(), !empty($_GET['force']));
            $this->json(200, ['ok' => true, 'result' => $result, 'time' => date('c')]);
        } catch (Throwable $exception) {
            $this->json(500, ['ok' => false, 'error' => $exception->getMessage()]);
        }
    }

    private function json(int $status, array $payload): never
    {
        http_response_code($status);
        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
        exit;
    }
}
