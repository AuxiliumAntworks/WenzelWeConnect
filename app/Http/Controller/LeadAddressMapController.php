<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Database;
use App\Services\LeadAddressMapService;
use DomainException;
use Throwable;

final class LeadAddressMapController extends AbstractController
{
    public function index(): string
    {
        \require_login();
        Auth::requirePermission('customers.view');
        Auth::requirePermission('customers.edit');
        try {
            return $this->render('leads/address-map-assign', (new LeadAddressMapService())->selection(Database::pdo(), (int)($_GET['map_id'] ?? 0)));
        } catch (DomainException $e) {
            http_response_code(422);
            return $this->render('leads/address-map-assign', ['error' => $e->getMessage()]);
        }
    }

    public function assign(): void
    {
        \require_login();
        Auth::requirePermission('customers.view');
        Auth::requirePermission('customers.edit');
        \csrf_check();
        $leadId = (int)($_POST['lead_id'] ?? 0);
        $mapId = (int)($_POST['map_id'] ?? 0);
        $remove = ($_POST['action'] ?? '') === 'remove';
        try {
            (new LeadAddressMapService())->assign(Database::pdo(), $leadId, $mapId, (int)\current_user_id(), $remove);
        } catch (Throwable $e) {
            if (!$e instanceof DomainException) error_log('Lead address map assignment failed: '.$e->getMessage());
            \redirect(\App\Tenancy\LeadRequestContext::url('/system/leads/show?id='.$leadId.'&map_error='.rawurlencode($e instanceof DomainException ? $e->getMessage() : 'Die Kartenzuordnung konnte nicht gespeichert werden.').'#lead-documents'));
            return;
        }
        try {
            Audit::log($remove ? 'lead.address_map.removed' : 'lead.address_map.added', \current_user_id(), 'lead', (string)$leadId, ['map_id' => $mapId]);
        } catch (Throwable $e) { error_log('Lead address map audit failed: '.$e->getMessage()); }
        \redirect(\App\Tenancy\LeadRequestContext::url('/system/leads/show?id='.$leadId.'&map_saved=1#lead-documents'));
    }
}
