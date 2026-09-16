<?php
declare(strict_types=1);

namespace App\Http\Controller;
use App\Services\LeadCalendarIntegrationService;
use App\Services\GraphClient;

use App\Core\Database;
use Throwable;

final class LeadCalendarIntegrationController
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
        LeadCalendarIntegrationService::notifications($pdo, null, $_SERVER, $payload);
        http_response_code(202);
        exit;
    }

    public function cron(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        header('Referrer-Policy: no-referrer');
        $expected = \App\Services\CronAccessService::key(\App\Core\Database::pdo());
        $provided = \App\Services\CronAccessService::provided($_GET, $_SERVER);
        if ($expected === '') {
            $this->json(503, ['ok' => false, 'error' => 'cron_key_not_configured', 'hint' => 'Unter System → Cronjobs einen System-Cron-Schlüssel erzeugen.']);
        }
        if ($provided === '' || !hash_equals($expected, $provided)) {
            $this->json(403, ['ok' => false, 'error' => 'forbidden', 'hint' => 'Der übergebene Schlüssel stimmt nicht mit dem System-Cron-Schlüssel überein.']);
        }
        $deadline = microtime(true) + 30.0;
        try {
            $result = LeadCalendarIntegrationService::run(Database::pdo(), null, $_SERVER, !empty($_GET['force']), $deadline);
            $status = 200;
            $payload = ['ok'=>true, 'result'=>$result, 'time'=>date('c')];
        } catch (Throwable $exception) {
            $status = 500;
            $payload = ['ok'=>false, 'error'=>$exception->getMessage()];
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
