<?php
declare(strict_types=1);

namespace App\Services;

use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Database;
use Throwable;

final class CustomerActionService
{
    public function checkVat(): void
    {
    require_login(); Auth::requirePermission('customers.edit'); $pdo = Database::pdo();
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { customer_vies_json_response(['ok'=>false,'valid'=>false,'message'=>'Ungültige Anfrage.']); }
    csrf_check();

    $uid = trim((string)($_POST['uid_number'] ?? ''));
    $country = customer_vat_country_code_normalize((string)($_POST['country_code'] ?? ''));
    $customerIdForVatCheck = (int)($_POST['customer_id'] ?? 0);

    try {
        $syntaxCheck = customer_vat_syntax_check($uid, $country);
        if (empty($syntaxCheck['valid'])) {
            customer_vies_json_response([
                'ok' => false,
                'valid' => false,
                'syntax_invalid' => true,
                'uid' => (string)($syntaxCheck['uid'] ?? $uid),
                'message' => (string)($syntaxCheck['message'] ?? 'UID-Nummer kann formal nicht stimmen.'),
            ]);
        }
        $duplicateCustomer = customer_uid_duplicate_lookup($pdo, $uid, $country, $customerIdForVatCheck > 0 ? $customerIdForVatCheck : null);
        if ($duplicateCustomer) {
            $duplicateId = (int)($duplicateCustomer['id'] ?? 0);
            $duplicateName = trim((string)($duplicateCustomer['name'] ?? ''));
            $duplicateNumber = trim((string)($duplicateCustomer['main_customer_number'] ?? ''));
            $duplicateUid = trim((string)($duplicateCustomer['uid_normalized'] ?? $duplicateCustomer['uid_number'] ?? $uid));
            customer_vies_json_response([
                'ok' => false,
                'valid' => false,
                'duplicate' => true,
                'message' => 'UID bereits vorhanden. Firmendaten wurden nicht übernommen.',
                'uid' => $duplicateUid,
                'duplicate_customer' => [
                    'id' => $duplicateId,
                    'name' => $duplicateName,
                    'main_customer_number' => $duplicateNumber,
                    'uid_number' => (string)($duplicateCustomer['uid_number'] ?? ''),
                    'uid_normalized' => $duplicateUid,
                    'url' => $duplicateId > 0 ? '/admin/customers/show?id='.$duplicateId : '',
                ],
            ]);
        }
    } catch (Throwable $e) {
        error_log('Customer VAT duplicate lookup during registry check failed: '.$e->getMessage());
    }

    $customerForVatCompare = [];
    if ($customerIdForVatCheck > 0 && db_table_exists($pdo, 'customers')) {
        $customerStmt = $pdo->prepare('SELECT * FROM customers WHERE id=:id');
        $customerStmt->execute([':id'=>$customerIdForVatCheck]);
        $customerForVatCompare = $customerStmt->fetch() ?: [];
    }
    if (!$customerForVatCompare) {
        $customerForVatCompare = [
            'name' => trim((string)($_POST['customer_name'] ?? '')),
            'legal_name' => trim((string)($_POST['legal_name'] ?? '')),
            'street' => trim((string)($_POST['street'] ?? '')),
            'zip' => trim((string)($_POST['zip'] ?? '')),
            'city' => trim((string)($_POST['city'] ?? '')),
            'country_code' => $country,
        ];
    }

    $result = customer_vat_registry_check($pdo, $uid, $country);
    if (!empty($result['address'])) {
        $result['parsed_address'] = \App\Services\PublicRequestFormatter::parseViesAddress((string)$result['address'], (string)($result['country_code'] ?? $country));
    }
    $comparison = customer_vat_compare_customer_with_vies($customerForVatCompare, $result);
    $result['comparison'] = $comparison;

    try {
        customer_vat_check_store($pdo, $customerIdForVatCheck, $uid, $result, $comparison);
    } catch (Throwable $e) {
        error_log('VAT registry check store failed: '.$e->getMessage());
    }

    try {
        Audit::log('customer.vat_checked', current_user_id(), 'customer', (string)$customerIdForVatCheck, [
            'uid' => $result['uid'] ?? ($result['normalized']['display'] ?? $uid),
            'valid' => $result['valid'] ?? false,
            'ok' => $result['ok'] ?? false,
            'message' => $result['message'] ?? '',
        ]);
    } catch (Throwable $e) {
        error_log('VAT registry audit failed: '.$e->getMessage());
    }

    customer_vies_json_response($result);
    }





    public function generatePriceList(): void
    {
        require_login(); Auth::requirePermission('customers.edit'); Auth::requirePermission('offers.view'); csrf_check();
        $customerId = (int)($_POST['customer_id'] ?? 0);
        try {
            $priceListId = CustomerPriceListService::generateFromOffer(Database::pdo(), $customerId, (int)($_POST['offer_id'] ?? 0), (int)(current_user_id() ?? 0));
            Audit::log('customer.price_list.generated', current_user_id(), 'customer', (string)$customerId, ['price_list_id'=>$priceListId, 'offer_id'=>(int)($_POST['offer_id'] ?? 0)]);
            redirect('/admin/customers/edit?id='.$customerId.'&price_list_generated=1#customer-price-lists');
        } catch (Throwable $e) {
            $_SESSION['customer_price_list_error'] = $e->getMessage();
            redirect('/admin/customers/edit?id='.$customerId.'&price_list_error=generate#customer-price-lists');
        }
    }

    public function activatePriceList(): void
    {
        require_login(); Auth::requirePermission('customers.edit'); Auth::requirePermission('offers.view'); csrf_check();
        $customerId = (int)($_POST['customer_id'] ?? 0);
        try {
            $priceListId = (int)($_POST['price_list_id'] ?? 0);
            CustomerPriceListService::activate(Database::pdo(), $customerId, $priceListId, (int)(current_user_id() ?? 0));
            Audit::log('customer.price_list.activated', current_user_id(), 'customer', (string)$customerId, ['price_list_id'=>$priceListId]);
            redirect('/admin/customers/edit?id='.$customerId.'&price_list_activated=1#customer-price-lists');
        } catch (Throwable $e) {
            $_SESSION['customer_price_list_error'] = $e->getMessage();
            redirect('/admin/customers/edit?id='.$customerId.'&price_list_error=activate#customer-price-lists');
        }
    }

    public function configureFormPriceList(): void
    {
        require_login(); Auth::requirePermission('customers.edit'); csrf_check();
        $customerId=(int)($_POST['customer_id']??0);
        $accessType=(string)($_POST['access_type']??'request')==='order'?'order':'request';
        try {
            CustomerPriceListService::configureAccess(Database::pdo(),$customerId,$accessType,(string)($_POST['delivery_input_mode']??'time_window'),(int)($_POST['price_list_id']??0)?:null);
            Audit::log('customer.form_price_list.configured',current_user_id(),'customer',(string)$customerId,['access_type'=>$accessType,'delivery_input_mode'=>(string)($_POST['delivery_input_mode']??'time_window'),'price_list_id'=>(int)($_POST['price_list_id']??0)?:null]);
            redirect('/admin/customers/edit?id='.$customerId.'&price_list_access_saved=1#customer-price-lists');
        } catch(Throwable $e) {
            $_SESSION['customer_price_list_error']=$e->getMessage();
            redirect('/admin/customers/edit?id='.$customerId.'&price_list_error=access#customer-price-lists');
        }
    }


}
