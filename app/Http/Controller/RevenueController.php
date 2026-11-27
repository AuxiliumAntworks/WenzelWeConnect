<?php
namespace App\Http\Controller;
use App\Auth\Auth;
use App\Core\Database;
use App\Services\RevenueReportingService;
use App\Services\RevenuePageService;
use App\Services\CustomerExternalMappingService;
use App\Services\TranslogicaRevenueSync;
use App\Tenancy\TenantRevenueAccess;
use App\Views\RevenueRenderer;
use RuntimeException;
use Throwable;

final class RevenueController extends AbstractController
{
    private function ready(): bool
    {
        Auth::requireLogin();
        if (RevenueReportingService::isReady(Database::pdo())) { return true; }
        Auth::requirePermission('revenue.view');
        echo $this->render('revenue/not-installed', ['user'=>Auth::user()]);
        return false;
    }
    /** Tenant scope of the request (TenantRevenueAccess); null after a 403 answer. */
    private function tenantScope(): ?array
    {
        $pdo = Database::pdo();
        $scope = TenantRevenueAccess::current($pdo);
        if (TenantRevenueAccess::allows($pdo, $scope)) { return $scope; }
        http_response_code(403);
        echo \e(TenantRevenueAccess::DENIED);
        return null;
    }
    private function page(string $method, string $view, string $permission): void
    {
        if (!$this->ready()) { return; }
        Auth::requirePermission($permission);
        $scope = $this->tenantScope();
        if ($scope === null) { return; }
        $data = RevenuePageService::$method(Database::pdo(), $_GET, $scope);
        if ($data === null) { http_response_code(404); RevenueRenderer::notFound(Auth::user()); return; }
        $flash = [];
        if (!empty($_SESSION['revenue_flash'])) { $flash['success'] = (string)$_SESSION['revenue_flash']; }
        if (!empty($_SESSION['revenue_error'])) { $flash['danger'] = (string)$_SESSION['revenue_error']; }
        unset($_SESSION['revenue_flash'], $_SESSION['revenue_error']);
        echo $this->render('revenue/'.$view, $data + ['user'=>Auth::user(), 'query'=>$_GET, 'flash'=>$flash]);
    }
    public function overview(): void { $this->page('overview', 'overview', 'revenue.view'); }
    public function bookings(): void { $this->page('bookings', 'bookings', 'revenue.view'); }
    public function bookingShow(): void { $this->page('bookingShow', 'booking-show', 'revenue.view'); }
    public function customerMappings(): void { $this->page('customerMappings', 'customer-mappings', 'revenue.manage'); }
    public function mappings(): void { $this->page('mappings', 'mappings', 'revenue.manage'); }
    public function mappingEdit(): void { $this->page('mappingEdit', 'mapping-edit', 'revenue.manage'); }
    public function checkFile(): void { $this->page('checkFile', 'check-file', 'revenue.view'); }
    public function customerSearch(): void
    {
        Auth::requireLogin(); Auth::requirePermission('revenue.view');
        if ($this->tenantScope() === null) { return; }
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(RevenuePageService::customerSearch(Database::pdo(), $_GET), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
    public function customerAddresses(): void
    {
        Auth::requireLogin(); Auth::requirePermission('revenue.view');
        if ($this->tenantScope() === null) { return; }
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(RevenuePageService::customerAddresses(Database::pdo(), $_GET), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
    public function mappingSave(): void
    {
        Auth::requireLogin();
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') { http_response_code(405); header('Allow: POST'); echo 'Method Not Allowed'; return; }
        \csrf_check();
        if (!$this->ready()) { return; }
        $pdo = Database::pdo();

        Auth::requirePermission('revenue.manage');
        if ($this->tenantScope() === null) { return; }
        try{CustomerExternalMappingService::saveMapping($pdo,(string)($_POST['source']??''),(string)($_POST['external_address_id']??''),(int)($_POST['customer_id']??0),((int)($_POST['customer_address_id']??0)>0?(int)$_POST['customer_address_id']:null),(string)($_POST['source_customer_number']??''),(string)($_POST['source_customer_name']??''),(int)(Auth::user()['id']??0));$_SESSION['revenue_flash']='Zuordnung gespeichert. ';}
        catch(Throwable $e){$_SESSION['revenue_error']=$e->getMessage();}
        \redirect('/system/revenue/mappings');
        }
    public function customerMappingSave(): void
    {
        Auth::requireLogin();
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') { http_response_code(405); header('Allow: POST'); echo 'Method Not Allowed'; return; }
        \csrf_check();
        if (!$this->ready()) { return; }
        $pdo = Database::pdo();

        Auth::requirePermission('revenue.manage');
        if ($this->tenantScope() === null) { return; }
        $customerId = max(0, (int)($_POST['customer_id'] ?? 0));
        try {
            $customer = RevenuePageService::customerById($pdo, $customerId);
            if (!$customer) { throw new RuntimeException('Unternehmen nicht gefunden.'); }
            CustomerExternalMappingService::saveMapping(
                $pdo,
                (string)($_POST['source'] ?? ''),
                trim((string)($_POST['external_address_id'] ?? '')),
                $customerId,
                ((int)($_POST['customer_address_id'] ?? 0) > 0 ? (int)$_POST['customer_address_id'] : null),
                trim((string)($_POST['source_customer_number'] ?? '')),
                '',
                (int)(Auth::user()['id'] ?? 0),
                false
            );
            $_SESSION['revenue_flash'] = 'Externe Kunden-/Adressnummer gespeichert.';
        } catch (Throwable $e) {
            $_SESSION['revenue_error'] = $e->getMessage();
        }

        \redirect('/system/revenue/customer-mappings?customer_id='.$customerId);
        }
    public function customerMappingDisable(): void
    {
        Auth::requireLogin();
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') { http_response_code(405); header('Allow: POST'); echo 'Method Not Allowed'; return; }
        \csrf_check();
        if (!$this->ready()) { return; }
        $pdo = Database::pdo();

        Auth::requirePermission('revenue.manage');
        if ($this->tenantScope() === null) { return; }
        $customerId = max(0, (int)($_POST['customer_id'] ?? 0));
        try {
            CustomerExternalMappingService::disableMapping($pdo, (int)($_POST['id'] ?? 0), $customerId, (int)(Auth::user()['id'] ?? 0));
            $_SESSION['revenue_flash'] = 'Externe Zuordnung deaktiviert. Buchungen mit diesem Umsatzschlüssel sind wieder offen zur Zuordnung.';
        } catch (Throwable $e) {
            $_SESSION['revenue_error'] = $e->getMessage();
        }

        \redirect('/system/revenue/customer-mappings?customer_id='.$customerId);
        }

    /**
     * „Umsätze einlesen“ auf der Unternehmensseite (Nutzerentscheidung 20.11.2026): legt einen Einzellauf des
     * Translogica-Umsatzimports an (alle TL-Adressen des Unternehmens, alle Mandanten). Ausführung im Worker.
     */
    public function translogicaRead(): void
    {
        Auth::requireLogin();
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') { http_response_code(405); header('Allow: POST'); echo 'Method Not Allowed'; return; }
        \csrf_check();
        if (!$this->ready()) { return; }
        Auth::requirePermission('revenue.manage');
        if ($this->tenantScope() === null) { return; }
        $pdo = Database::pdo();
        $customerId = max(0, (int)($_POST['customer_id'] ?? 0));
        $exists = $pdo->prepare('SELECT id FROM customers WHERE id = ?');
        $exists->execute([$customerId]);
        if ($customerId <= 0 || $exists->fetchColumn() === false) { http_response_code(404); echo 'Unternehmen nicht gefunden.'; return; }
        $sync = new TranslogicaRevenueSync($pdo);
        if (!TranslogicaRevenueSync::enabled() || !$sync->ready()) { http_response_code(409); echo 'Der Translogica-Umsatzimport ist nicht aktiviert.'; return; }
        $actor = (int)(Auth::user()['id'] ?? 0);
        $run = $sync->enqueue('customer', $customerId, $actor);
        \App\Core\Audit::log('revenue.translogica_read_requested', $actor, 'customer', (string)$customerId, ['run_id' => (int)($run['id'] ?? 0), 'reused' => (bool)($run['reused'] ?? false)]);
        \redirect('/system/customers/show?id='.$customerId.'#customer-tab-revenue');
    }
}
