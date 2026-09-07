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

    public function saveDefaultOfferContacts(): void
    {
    require_login(); Auth::requirePermission('customers.edit'); $pdo=Database::pdo();
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { redirect('/admin/customers'); }
    csrf_check();
    \App\Services\OfferContactSchemaService::ensureCustomerDefaults($pdo);
    $customerId = (int)($_POST['customer_id'] ?? 0);
    if ($customerId <= 0) { redirect('/admin/customers'); }
    $stmt = $pdo->prepare('SELECT id FROM customers WHERE id=:id LIMIT 1');
    $stmt->execute([':id'=>$customerId]);
    if (!$stmt->fetchColumn()) { http_response_code(404); exit('Kunde nicht gefunden.'); }
    $processorId = (int)($_POST['default_processor_contact_id'] ?? 0);
    $salesId = (int)($_POST['default_sales_contact_id'] ?? 0);
    if (!\App\Services\OfferContactRoleService::isValid($pdo, $processorId, 'processor')) { $processorId = 0; }
    if (!\App\Services\OfferContactRoleService::isValid($pdo, $salesId, 'sales')) { $salesId = 0; }
    $sets = [];
    $params = [':id'=>$customerId];
    if (db_column_exists('customers','default_processor_contact_id')) { $sets[] = 'default_processor_contact_id=:processor_id'; $params[':processor_id'] = $processorId > 0 ? $processorId : null; }
    if (db_column_exists('customers','default_sales_contact_id')) { $sets[] = 'default_sales_contact_id=:sales_id'; $params[':sales_id'] = $salesId > 0 ? $salesId : null; }
    if (db_column_exists('customers','updated_by')) { $sets[] = 'updated_by=:uid'; $params[':uid'] = current_user_id(); }
    if (db_column_exists('customers','updated_at')) { $sets[] = 'updated_at=NOW()'; }
    if ($sets) {
        $pdo->prepare('UPDATE customers SET '.implode(', ', $sets).' WHERE id=:id')->execute($params);
        try { Audit::log('customer.default_offer_contacts.updated', current_user_id(), 'customer', (string)$customerId, ['processor_contact_id'=>$processorId,'sales_contact_id'=>$salesId]); } catch (Throwable $e) { error_log('Customer default offer contacts audit failed: '.$e->getMessage()); }
    }
    redirect('/admin/customers/show?id='.$customerId.'&saved=1#customer-offer-contact-defaults');
    }

    public function generateRequestAccess(): void
    {
    require_login(); Auth::requirePermission('customers.edit'); csrf_check();
    $customerId=(int)($_POST['customer_id'] ?? 0);
    try {
        $pdo=Database::pdo();
        $check=$pdo->prepare('SELECT id FROM customers WHERE id=:id'); $check->execute([':id'=>$customerId]);
        if(!$check->fetchColumn()){ http_response_code(404); exit('Kunde nicht gefunden.'); }
        $accessType=(string)($_POST['access_type'] ?? 'request') === 'order' ? 'order' : 'request';
        $pickupAddressId=$accessType === 'order' ? $this->validatedRequestAccessAddressId($pdo,$customerId,$_POST['pickup_address_id'] ?? null) : null;
        $deliveryAddressId=$accessType === 'order' ? $this->validatedRequestAccessAddressId($pdo,$customerId,$_POST['delivery_address_id'] ?? null) : null;
        $allowedServiceTypes=$accessType === 'order' ? wenzel_order_access_selected_values($_POST['allowed_service_types'] ?? [],\App\Services\PublicRequestFormatter::serviceOptions()) : null;
        $allowedPackageTypes=$accessType === 'order' ? wenzel_order_access_selected_values($_POST['allowed_package_types'] ?? [],\App\Services\LoadEquipmentCatalogService::labels(\App\Core\Database::pdo())+['crate'=>'Kiste','bundle'=>'Bund','custom'=>'Sonderformat']) : null;
        if ($accessType === 'order' && (!$allowedServiceTypes || !$allowedPackageTypes)) { throw new \RuntimeException('Bitte mindestens eine Leistung und ein Lademittel freigeben.'); }
        $allowDangerousGoods=$accessType !== 'order' || !empty($_POST['allow_dangerous_goods']);
        $defaultStackable=$accessType === 'order' ? wenzel_order_access_stackable_normalize($_POST['default_stackable'] ?? null) : null;
        $access=wenzel_customer_request_access_store($pdo,$customerId,current_user_id(),trim((string)($_POST['expires_at'] ?? '')),$accessType,$pickupAddressId,$deliveryAddressId,$allowedServiceTypes,$allowedPackageTypes,$allowDangerousGoods,$defaultStackable);
        CustomerPriceListService::configureAccess($pdo, $customerId, $accessType, (string)($_POST['delivery_input_mode'] ?? 'time_window'), (int)($_POST['price_list_id'] ?? 0) ?: null);
        Audit::log('customer.request_access.generated',current_user_id(),'customer',(string)$customerId,['access_type'=>$accessType,'expires_at'=>$access['expires_at'] ?? null,'pickup_address_id'=>$pickupAddressId,'delivery_address_id'=>$deliveryAddressId]);
        redirect('/admin/customers/edit?id='.$customerId.'&access_generated=1#customer-request-access');
    } catch (Throwable $e) {
        $ref='REQUEST-ACCESS-'.date('Ymd-His').'-'.substr(bin2hex(random_bytes(4)),0,8);
        error_log($ref.' generate failed: '.$e->getMessage().' in '.$e->getFile().':'.$e->getLine()."\n".$e->getTraceAsString());
        redirect('/admin/customers/edit?id='.$customerId.'&access_error=generate&ref='.rawurlencode($ref).'#customer-request-access');
    }
    }

    public function updateRequestAccess(): void
    {
    require_login(); Auth::requirePermission('customers.edit'); csrf_check();
    $customerId=(int)($_POST['customer_id'] ?? 0);
    try {
        $pdo=Database::pdo();
        wenzel_customer_request_access_schema_ensure($pdo);
        $accessType=(string)($_POST['access_type'] ?? 'request') === 'order' ? 'order' : 'request';
        $active=!empty($_POST['is_active'])?1:0;
        $expires=trim((string)($_POST['expires_at'] ?? ''));
        if($expires!==''){ $ts=strtotime($expires); $expires=$ts?date('Y-m-d 23:59:59',$ts):null; } else { $expires=null; }
        $pickupAddressId=$accessType === 'order' ? $this->validatedRequestAccessAddressId($pdo,$customerId,$_POST['pickup_address_id'] ?? null) : null;
        $deliveryAddressId=$accessType === 'order' ? $this->validatedRequestAccessAddressId($pdo,$customerId,$_POST['delivery_address_id'] ?? null) : null;
        $allowedServiceTypes=$accessType === 'order' ? wenzel_order_access_selected_values($_POST['allowed_service_types'] ?? [],\App\Services\PublicRequestFormatter::serviceOptions()) : null;
        $allowedPackageTypes=$accessType === 'order' ? wenzel_order_access_selected_values($_POST['allowed_package_types'] ?? [],\App\Services\LoadEquipmentCatalogService::labels(\App\Core\Database::pdo())+['crate'=>'Kiste','bundle'=>'Bund','custom'=>'Sonderformat']) : null;
        if ($accessType === 'order' && (!$allowedServiceTypes || !$allowedPackageTypes)) { throw new \RuntimeException('Bitte mindestens eine Leistung und ein Lademittel freigeben.'); }
        $allowDangerousGoods=$accessType !== 'order' || !empty($_POST['allow_dangerous_goods']);
        $defaultStackable=$accessType === 'order' ? wenzel_order_access_stackable_normalize($_POST['default_stackable'] ?? null) : null;
        $st=$pdo->prepare('UPDATE customer_request_access_tokens SET is_active=:active,expires_at=:expires_at,pickup_address_id=:pickup_address_id,delivery_address_id=:delivery_address_id,allowed_service_types=:allowed_service_types,allowed_package_types=:allowed_package_types,allow_dangerous_goods=:allow_dangerous_goods,default_stackable=:default_stackable,updated_by=:updated_by,updated_at=NOW() WHERE customer_id=:customer_id AND access_type=:access_type');
        $st->execute([':active'=>$active,':expires_at'=>$expires,':pickup_address_id'=>$pickupAddressId,':delivery_address_id'=>$deliveryAddressId,':allowed_service_types'=>$allowedServiceTypes===null?null:json_encode($allowedServiceTypes,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),':allowed_package_types'=>$allowedPackageTypes===null?null:json_encode($allowedPackageTypes,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),':allow_dangerous_goods'=>$allowDangerousGoods?1:0,':default_stackable'=>$defaultStackable,':updated_by'=>current_user_id()?:null,':customer_id'=>$customerId,':access_type'=>$accessType]);
        CustomerPriceListService::configureAccess($pdo, $customerId, $accessType, (string)($_POST['delivery_input_mode'] ?? 'time_window'), (int)($_POST['price_list_id'] ?? 0) ?: null);
        Audit::log('customer.request_access.updated',current_user_id(),'customer',(string)$customerId,['access_type'=>$accessType,'is_active'=>$active,'expires_at'=>$expires,'pickup_address_id'=>$pickupAddressId,'delivery_address_id'=>$deliveryAddressId]);
        redirect('/admin/customers/edit?id='.$customerId.'&access_saved=1#customer-request-access');
    } catch (Throwable $e) {
        $ref='REQUEST-ACCESS-'.date('Ymd-His').'-'.substr(bin2hex(random_bytes(4)),0,8);
        error_log($ref.' update failed: '.$e->getMessage().' in '.$e->getFile().':'.$e->getLine()."\n".$e->getTraceAsString());
        redirect('/admin/customers/edit?id='.$customerId.'&access_error=update&ref='.rawurlencode($ref).'#customer-request-access');
    }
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
    private function validatedRequestAccessAddressId(\PDO $pdo, int $customerId, mixed $rawAddressId): int
    {
        $raw = trim((string)$rawAddressId);
        if ($raw === '' || $raw === '-1') { throw new \RuntimeException('Bitte Absender- und Empfängeradresse auswählen.'); }
        $addressId = (int)$raw;
        if ($addressId === 0) { return 0; }
        $statement = $pdo->prepare('SELECT COUNT(*) FROM customer_addresses WHERE id=:id AND customer_id=:customer_id');
        $statement->execute([':id'=>$addressId, ':customer_id'=>$customerId]);
        if ((int)$statement->fetchColumn() < 1) { throw new \RuntimeException('Die gewählte Kundenadresse ist ungültig.'); }
        return $addressId;
    }

}
