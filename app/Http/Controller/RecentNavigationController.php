<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Services\{RecentNavigationService, WorkspaceEntityService};
use App\Tenancy\TenantCustomerRelation;

final class RecentNavigationController extends AbstractController
{
    public function handle(): string { return $this->respond(false); }

    public function leads(): string { return $this->respond(true); }

    private function respond(bool $currentLeads): string
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: private, no-store');
        try {
            Auth::requireLogin();
            Auth::requirePermission('customers.view');
            if (Auth::isViewAsActive() || Auth::isImpersonating()) throw new \RuntimeException('Verlauf im Ansichtswechsel nicht verfügbar.', 403);
            $pdo = Database::pdo();
            $user = Auth::user();
            $context = TenantCustomerRelation::context($pdo);
            $workspace = (string)($context['workspace'] ?? 'legacy');
            if (!is_string($_GET['workspace'] ?? null) || !hash_equals($workspace, $_GET['workspace'])) {
                throw new \RuntimeException('Arbeitsbereich wurde gewechselt. Bitte neu laden.', 409);
            }
            $tenant = $context['tenant'] ?? null;
            $entities = new WorkspaceEntityService($pdo, $user, $tenant, ['customers.view'=>true]);
            if ($currentLeads) {
                return json_encode(['ok'=>true, 'items'=>['lead'=>$entities->rows('lead', currentLeads:true)]], JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
            }
            $history = new RecentNavigationService(fn(string $type, int $id): array => $entities->rows($type, id:$id));
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
                \csrf_check();
                $type = $_POST['type'] ?? null;
                $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
                if (!is_string($type) || !$id) throw new \InvalidArgumentException('Ungültiger Navigationseintrag.');
                $history->remember($_SESSION, (int)$user['id'], $tenant, $type, $id);
            }
            return json_encode(['ok'=>true, 'items'=>$history->items($_SESSION, (int)$user['id'], $tenant)], JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
        } catch (\Throwable $error) {
            $status = $error instanceof \InvalidArgumentException ? 422 : (in_array($error->getCode(), [403,409], true) ? $error->getCode() : 503);
            http_response_code($status);
            if ($status === 503) error_log('Recent navigation: '.$error->getMessage());
            return json_encode(['ok'=>false, 'error'=>$status===503 ? 'Letzte Aufrufe derzeit nicht verfügbar.' : $error->getMessage()], JSON_UNESCAPED_UNICODE);
        }
    }
}
