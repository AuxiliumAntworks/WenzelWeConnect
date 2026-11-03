<?php

namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use PDO;
use Throwable;
use App\Services\CustomerAddressEditService;

final class CustomerAddressController extends AbstractController
{
    public function delete(): never
    {
        \App\Tenancy\CustomerTenantGuard::require('action.customers.delete');
        \require_login();
        Auth::requirePermission('customers.edit');
        \csrf_check();
        $customerId=(int)($_POST['customer_id'] ?? 0);$addressId=(int)($_POST['id'] ?? 0);
        $returnTo=(string)($_POST['return_to'] ?? 'customer');
        $url=$returnTo==='list' || $customerId<1 ? '/system/customer-addresses' : '/system/customers/show?id='.$customerId.'#customer-tab-panel-addresses';
        try {
            $before=(new \App\Services\CustomerAddressDeleteService(Database::pdo()))->delete($customerId,$addressId);
            \App\Core\Audit::change('customer_address',(string)$addressId,$before,null,(int)\current_user_id(),'customer.address_deleted',['table_name'=>'customer_addresses','record_id'=>$addressId,'customer_id'=>$customerId]);
            $_SESSION['customer_address_delete_flash']=['success'=>true,'message'=>'Adresse gelöscht.'];
        } catch (\DomainException $e) {
            $_SESSION['customer_address_delete_flash']=['success'=>false,'message'=>$e->getMessage()];
            if ($returnTo==='edit' && $customerId>0 && $addressId>0) $url='/system/customer-address/edit?customer_id='.$customerId.'&id='.$addressId;
        } catch (Throwable $e) {
            $reference=\App\Core\ServerErrorMonitor::capture($e);
            $_SESSION['customer_address_delete_flash']=['success'=>false,'message'=>'Die Adresse konnte nicht gelöscht werden. Bitte erneut versuchen.'.($reference ? ' Fehlerreferenz: '.$reference : '')];
        }
        $this->redirect($url);
    }

    public function edit(): string
    {
        if($m=\App\Tenancy\CustomerTenantGuard::denied('action.customers.addresses.edit')){http_response_code(403);return \e($m);}
        return (new CustomerAddressEditService())->handle();
    }

    public function index(): string
    {
        if($m=\App\Tenancy\CustomerTenantGuard::denied('action.customers.view')){http_response_code(403);return \e($m);}
        \require_login();
        Auth::requirePermission('customers.view');
        $pdo = Database::pdo();
        \App\Services\CustomerAddressSchemaService::ensure($pdo);

        if (!\App\Core\DatabaseSchema::cachedTableExists($pdo, 'customers') || !\App\Core\DatabaseSchema::cachedTableExists($pdo, 'customer_addresses')) {
            return $this->render('customer-addresses/index', [
                'addresses' => [],
                'customers' => [],
                'typeLabels' => \App\Services\CustomerAddressService::typeLabels(),
                'tablesUnavailable' => true,
            ]);
        }

        try {
            $stmt = $pdo->query('SELECT ca.*, c.name AS customer_name, c.main_customer_number,
                    cei.source_customer_number AS shippingnet_customer_number,
                    cei.external_address_id AS shippingnet_address_number
                FROM customer_addresses ca
                JOIN customers c ON c.id = ca.customer_id
                LEFT JOIN customer_external_ids cei ON cei.id=(
                    SELECT MAX(cei2.id) FROM customer_external_ids cei2
                    WHERE cei2.customer_address_id=ca.id AND cei2.source="shippingnet" AND cei2.is_active=1
                )
                ORDER BY c.name, ca.address_type, ca.is_default DESC, ca.label, ca.city, ca.id');
            $addresses = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            error_log('Customer addresses page failed: '.$e->getMessage());
            $addresses = [];
        }

        return $this->render('customer-addresses/index', [
            'addresses' => $addresses,
            'customers' => [],
            'typeLabels' => \App\Services\CustomerAddressService::typeLabels(),
            'tablesUnavailable' => false,
        ]);
    }

    public function search(): string
    {
        if($m=\App\Tenancy\CustomerTenantGuard::denied('action.customers.view')){http_response_code(403);return \e($m);}
        \require_login();
        Auth::requirePermission('customers.view');
        $pdo = Database::pdo();
        \App\Services\CustomerAddressSchemaService::ensure($pdo);

        if (!\App\Core\DatabaseSchema::cachedTableExists($pdo, 'customers') || !\App\Core\DatabaseSchema::cachedTableExists($pdo, 'customer_addresses')) {
            return $this->json(['ok' => false, 'items' => []]);
        }

        $q = trim((string)($_GET['q'] ?? ''));
        $customerId = max(0, (int)($_GET['customer_id'] ?? 0));
        try {
            $items = \App\Services\CustomerAddressSearchService::search($pdo, $q, $customerId);
            return $this->json(['ok' => true, 'items' => $items]);
        } catch (Throwable $e) {
            error_log('Customer address search failed: '.$e->getMessage());

            return $this->json(['ok' => false, 'items' => []]);
        }
    }

    /** @param array<string,mixed> $payload */
    private function json(array $payload): string
    {
        header('Content-Type: application/json; charset=utf-8');

        return (string)json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
