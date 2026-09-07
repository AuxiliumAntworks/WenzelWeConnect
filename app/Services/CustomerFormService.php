<?php
declare(strict_types=1);

namespace App\Services;

use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Database;
use RuntimeException;
use Throwable;

final class CustomerFormService
{
    public function handle(): string
    {
    ob_start();
    try {
    require_login(); Auth::requirePermission('customers.edit'); $pdo=Database::pdo(); $id=(int)($_GET['id'] ?? 0);
    $canManageSales=SalesAssignmentPolicy::canManage();
    $hasCustomerRecovery=!empty($_SESSION['customer_form_recovery']) && is_array($_SESSION['customer_form_recovery']);
    $requestedNewsletterDeliveryId=max(0,(int)($_POST['newsletter_delivery_id'] ?? $_GET['newsletter_delivery_id'] ?? 0));
    $storedNewsletterDeliveryId=max(0,(int)($_SESSION['customer_form_newsletter_delivery_id'] ?? 0));
    $newsletterDeliveryId=$requestedNewsletterDeliveryId>0 && $requestedNewsletterDeliveryId===$storedNewsletterDeliveryId ? $requestedNewsletterDeliveryId : ($hasCustomerRecovery ? $storedNewsletterDeliveryId : 0);
    if (!$hasCustomerRecovery && $requestedNewsletterDeliveryId<1) { unset($_SESSION['customer_form_newsletter_delivery_id']); }
    if ($newsletterDeliveryId>0) { Auth::requirePermission('newsletters.manage'); }
    try { customer_numbering_ensure_defaults($pdo); } catch (Throwable $e) { error_log('Customer numbering init failed: '.$e->getMessage()); }
    try { \App\Services\CustomerPaymentTermsService::ensureDefaults($pdo); } catch (Throwable $e) { error_log('Customer defaults init failed: '.$e->getMessage()); }
    try { \App\Services\OfferContactSchemaService::ensureCustomerDefaults($pdo); } catch (Throwable $e) { error_log('Customer default offer contacts init failed: '.$e->getMessage()); }
    try { \App\Services\CustomerPaymentTermsService::ensureSchema($pdo); } catch (Throwable $e) { error_log('Customer payment terms init failed: '.$e->getMessage()); }
    try { wenzel_customer_company_hierarchy_schema_ensure($pdo); } catch (Throwable $e) { error_log('Customer company hierarchy init failed: '.$e->getMessage()); }
    try { wenzel_customer_request_access_schema_ensure($pdo); } catch (Throwable $e) { error_log('Customer request access edit init failed: '.$e->getMessage()); }
    try { wenzel_customer_addresses_schema_ensure($pdo); } catch (Throwable $e) { error_log('Customer addresses schema init failed: '.$e->getMessage()); }
    try { LoadSecuringService::ensureSchema($pdo); } catch (Throwable $e) { error_log('Customer load securing schema init failed: '.$e->getMessage()); }
    $shippingnetSchemaError = null;
    try { RevenueService::ensureShippingnetAddressSchema($pdo); } catch (Throwable $e) { $shippingnetSchemaError = $e->getMessage(); error_log('Shipping.net customer schema init failed: '.$e->getMessage()); }
    $customer=['main_customer_number'=>'','name'=>'','name_addition'=>'','legal_name'=>'','uid_number'=>'','street'=>'','street_addition'=>'','zip'=>'','city'=>'','country_code'=>'AT','region_id'=>0,'email'=>'','phone'=>'','website'=>'','industry'=>'','company_register_number'=>'','zvr_number'=>'','bmd_debitor_number'=>'','payment_terms_days'=>(string)\App\Services\CustomerPaymentTermsService::defaultDays('customer_default_payment_terms_days', 30),'invoice_cycle'=>(string)\App\Services\CustomerPaymentTermsService::defaultDays('customer_default_invoice_cycle_days', 30),'status'=>'active','general_info'=>'','financial_data'=>'','financial_data_source'=>'','financial_data_updated_at'=>'','internal_note'=>'','cas_notes'=>'','customer_logo_path'=>'','default_processor_contact_id'=>0,'default_sales_contact_id'=>0,'default_delivery_equipment'=>'','default_loading_time_from'=>'','default_loading_time_to'=>'','default_loading_schedule_json'=>'','parent_customer_id'=>0]; $numbers=['TL'=>'']; $shippingnetMain=['id'=>0,'source_customer_number'=>'','external_address_id'=>'','is_active'=>0]; $translogicaMain=['id'=>0,'source_customer_number'=>'','external_address_id'=>'','is_active'=>0];
    $customerRequestAccess = null;
    $customerOrderAccess = null;
    $customerOrderAddresses = [];
    $customerPriceLists = [];
    $customerPriceListOfferOptions = [];
    $customerPriceListError = (string)($_SESSION['customer_price_list_error'] ?? '');
    unset($_SESSION['customer_price_list_error']);
    $loadSecuringProfile = ['text'=>'', 'images'=>[]];
    $paymentDiscountTiers = [];
    if ($id) {
        $stmt=$pdo->prepare('SELECT * FROM customers WHERE id=:id'); $stmt->execute([':id'=>$id]); $customer=$stmt->fetch() ?: $customer;
        if (db_table_exists($pdo, 'customer_system_numbers')) { $stmt=$pdo->prepare("SELECT system_code, customer_number FROM customer_system_numbers WHERE customer_id=:id AND system_code='TL'"); $stmt->execute([':id'=>$id]); foreach($stmt->fetchAll() as $n) $numbers[$n['system_code']]=$n['customer_number']; }
        $shippingnetMain = wenzel_shippingnet_address_numbers($pdo, $id, null);
        $translogicaMain = wenzel_translogica_address_numbers($pdo, $id, null);
        if (trim((string)($translogicaMain['source_customer_number'] ?? '')) !== '') { $numbers['TL'] = (string)$translogicaMain['source_customer_number']; }
        try { $paymentDiscountTiers = \App\Services\CustomerPaymentTermsService::discountTiers($pdo, $id); } catch (Throwable $e) { error_log('Customer payment discount tiers load failed: '.$e->getMessage()); }
        try { $customerRequestAccess = wenzel_customer_request_access_get($pdo, $id); } catch (Throwable $e) { error_log('Customer request access load failed: '.$e->getMessage()); }
        try { $customerOrderAccess = wenzel_customer_request_access_get($pdo, $id, 'order'); } catch (Throwable $e) { error_log('Customer order access load failed: '.$e->getMessage()); }
        try { $customerOrderAddresses = wenzel_customer_request_access_addresses($pdo, $customer); } catch (Throwable $e) { error_log('Customer order addresses load failed: '.$e->getMessage()); }
        try { $customerPriceLists = CustomerPriceListService::forCustomer($pdo, $id); } catch (Throwable $e) { error_log('Customer price lists load failed: '.$e->getMessage()); }
        try { $customerPriceListOfferOptions = CustomerPriceListService::offerOptions($pdo, $id); } catch (Throwable $e) { error_log('Customer price list offers load failed: '.$e->getMessage()); }
        try { $loadSecuringProfile = LoadSecuringService::customerProfile($pdo, $id); } catch (Throwable $e) { error_log('Customer load securing load failed: '.$e->getMessage()); }
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' && !empty($_SESSION['customer_form_recovery']) && is_array($_SESSION['customer_form_recovery'])) {
        $recovery = $_SESSION['customer_form_recovery'];
        unset($_SESSION['customer_form_recovery']);
        if ((int)($recovery['customer_id'] ?? 0) === $id) {
            if (!empty($recovery['customer']) && is_array($recovery['customer'])) { $customer = array_merge($customer, $recovery['customer']); }
            if (array_key_exists('system_TL', $recovery)) { $numbers['TL'] = (string)$recovery['system_TL']; }
            if (array_key_exists('shippingnet_customer_number', $recovery)) { $shippingnetMain['source_customer_number'] = (string)$recovery['shippingnet_customer_number']; }
            if (array_key_exists('shippingnet_address_number', $recovery)) { $shippingnetMain['external_address_id'] = (string)$recovery['shippingnet_address_number']; }
            if (array_key_exists('translogica_address_number', $recovery)) { $translogicaMain['external_address_id'] = (string)$recovery['translogica_address_number']; }
            if (array_key_exists('payment_discount_tiers', $recovery) && is_array($recovery['payment_discount_tiers'])) { $paymentDiscountTiers = $recovery['payment_discount_tiers']; }
        }
    }
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        csrf_check();
        $loadingScheduleJson = wenzel_loading_schedule_from_post($_POST['default_loading_schedule'] ?? []);
        $loadingScheduleFirst = wenzel_loading_schedule_first_window($loadingScheduleJson);
        $postedCustomerNumber = trim((string)($_POST['main_customer_number'] ?? ''));
        $cols = db_table_columns($pdo, 'customers');
        if (!$id && isset($cols['main_customer_number'])) {
            // Wichtig: Das Create-Formular zeigte bisher eine Vorschau im Feld. Wenn der Nummernkreis
            // nicht synchron war oder dieselbe Vorschau mehrfach abgeschickt wurde, führte das zu
            // Duplicate-Key-Fehlern und damit HTTP 500. Bei Neuanlage wird daher serverseitig garantiert
            // eine freie Kundennummer verwendet.
            if ($postedCustomerNumber === '' || customer_number_exists($pdo, $postedCustomerNumber)) {
                $postedCustomerNumber = reserve_unique_customer_number($pdo);
            }
        } elseif ($id && $postedCustomerNumber !== '' && customer_number_exists($pdo, $postedCustomerNumber, $id)) {
            $_SESSION['customer_upload_error'] = 'Diese Hauptkundennummer ist bereits vergeben. Bitte eine andere Nummer verwenden.';
            redirect('/admin/customers/edit?id='.$id.'&error=duplicate-number');
        }
        $nowSql = 'NOW()';
        $customerData = [
            'main_customer_number'=>$postedCustomerNumber,
            'name'=>trim((string)($_POST['name'] ?? '')),
            'name_addition'=>trim((string)($_POST['name_addition'] ?? '')),
            'legal_name'=>trim((string)($_POST['legal_name'] ?? '')),
            'uid_number'=>trim((string)($_POST['uid_number'] ?? '')),
            'street'=>trim((string)($_POST['street'] ?? '')),
            'street_addition'=>trim((string)($_POST['street_addition'] ?? '')),
            'zip'=>trim((string)($_POST['zip'] ?? '')),
            'city'=>trim((string)($_POST['city'] ?? '')),
            'country_code'=>strtoupper(substr(trim((string)($_POST['country_code'] ?? 'AT')),0,2)),
            'region_id'=>wenzel_region_valid_id($pdo, (int)($_POST['region_id'] ?? 0), (string)($_POST['country_code'] ?? 'AT')),
            'email'=>trim((string)($_POST['email'] ?? '')),
            'phone'=>trim((string)($_POST['phone'] ?? '')),
            'website'=>trim((string)($_POST['website'] ?? '')),
            'industry'=>trim((string)($_POST['industry'] ?? '')),
            'company_register_number'=>wenzel_company_register_number_normalize($_POST['company_register_number'] ?? ''),
            'zvr_number'=>wenzel_zvr_number_normalize($_POST['zvr_number'] ?? ''),
            'bmd_debitor_number'=>trim((string)($_POST['bmd_debitor_number'] ?? '')),
            'payment_terms_days'=>((string)($_POST['payment_terms_days'] ?? '') !== '' ? (int)$_POST['payment_terms_days'] : null),
            'invoice_cycle'=>trim((string)($_POST['invoice_cycle'] ?? '')),
            'status'=>(string)($_POST['status'] ?? 'active'),
            'general_info'=>trim((string)($_POST['general_info'] ?? '')),
            'financial_data'=>trim((string)($_POST['financial_data'] ?? '')),
            'financial_data_source'=>trim((string)($_POST['financial_data_source'] ?? '')),
            'internal_note'=>trim((string)($_POST['internal_note'] ?? '')),
            'cas_notes'=>wenzel_cas_notes_plain($_POST['cas_notes'] ?? ''),
            'parent_customer_id'=>(int)($_POST['parent_customer_id'] ?? 0) > 0 ? (int)$_POST['parent_customer_id'] : null,
            'default_processor_contact_id'=>\App\Services\OfferContactRoleService::isValid($pdo, (int)($_POST['default_processor_contact_id'] ?? 0), 'processor') ? (int)$_POST['default_processor_contact_id'] : null,
            'default_sales_contact_id'=>$canManageSales && \App\Services\OfferContactRoleService::isValid($pdo, (int)($_POST['default_sales_contact_id'] ?? 0), 'sales') ? (int)$_POST['default_sales_contact_id'] : null,
            'default_delivery_equipment'=>\App\Services\PublicRequestFormatter::equipmentNormalize((string)($_POST['default_delivery_equipment'] ?? '')),
            'default_loading_time_from'=>$loadingScheduleFirst['from'] ?: null,
            'default_loading_time_to'=>$loadingScheduleFirst['to'] ?: null,
            'default_loading_schedule_json'=>$loadingScheduleJson,
            'source'=>'manual',
            'created_by'=>current_user_id(),
            'updated_by'=>current_user_id(),
        ];
        if (!$canManageSales && $id > 0) { unset($customerData['default_sales_contact_id']); }
        $paymentTermsDaysRaw = trim((string)($_POST['payment_terms_days'] ?? ''));
        if ($paymentTermsDaysRaw !== '' && (!preg_match('/^\d+$/', $paymentTermsDaysRaw) || (int)$paymentTermsDaysRaw > 3650)) {
            $_SESSION['customer_upload_error'] = 'Das Netto-Zahlungsziel muss zwischen 0 und 3650 Tagen liegen.';
            $_SESSION['customer_form_recovery'] = [
                'customer_id'=>$id,
                'customer'=>$customerData,
                'payment_discount_tiers'=>array_map(static fn($days, $percent): array => ['days'=>$days, 'discount_percent'=>$percent], (array)($_POST['payment_discount_days'] ?? []), (array)($_POST['payment_discount_percent'] ?? [])),
            ];
            redirect($id ? '/admin/customers/edit?id='.$id.'&error=payment-terms' : '/admin/customers/create?error=payment-terms');
        }
        try {
            $paymentDiscountTiers = \App\Services\CustomerPaymentTermsService::tiersFromInput(
                (array)($_POST['payment_discount_days'] ?? []),
                (array)($_POST['payment_discount_percent'] ?? []),
                $paymentTermsDaysRaw !== '' ? (int)$paymentTermsDaysRaw : null
            );
        } catch (RuntimeException $paymentTermsException) {
            $_SESSION['customer_upload_error'] = $paymentTermsException->getMessage();
            $_SESSION['customer_form_recovery'] = [
                'customer_id'=>$id,
                'customer'=>$customerData,
                'payment_discount_tiers'=>array_map(static fn($days, $percent): array => ['days'=>$days, 'discount_percent'=>$percent], (array)($_POST['payment_discount_days'] ?? []), (array)($_POST['payment_discount_percent'] ?? [])),
            ];
            redirect($id ? '/admin/customers/edit?id='.$id.'&error=payment-terms' : '/admin/customers/create?error=payment-terms');
        }
        if (($customerData['financial_data'] ?? '') !== '' && ($customerData['financial_data_source'] ?? '') === '') {
            $customerData['financial_data_source'] = 'Manuell';
        }
        if (($customerData['financial_data'] ?? '') !== '' && (string)($customerData['financial_data'] ?? '') !== (string)($customer['financial_data'] ?? '')) {
            $customerData['financial_data_updated_at'] = date('Y-m-d H:i:s');
        }
        try { $uploadedLogo = !empty($_FILES['customer_logo_file']) ? save_customer_logo_upload($_FILES['customer_logo_file']) : null; } catch (Throwable $uploadException) { $_SESSION['customer_upload_error'] = $uploadException->getMessage(); redirect($id ? '/admin/customers/edit?id='.$id.'&error=upload' : '/admin/customers/create?error=upload'); }
        $removeLogo = !empty($_POST['remove_customer_logo']);
        if ($uploadedLogo !== null && isset($cols['customer_logo_path'])) { $customerData['customer_logo_path'] = $uploadedLogo; }
        elseif ($removeLogo && isset($cols['customer_logo_path'])) { $customerData['customer_logo_path'] = null; }
        if (trim((string)$customerData['name']) === '') { $_SESSION['customer_upload_error'] = 'Kundenname ist ein Pflichtfeld.'; redirect($id ? '/admin/customers/edit?id='.$id.'&error=validation' : '/admin/customers/create?error=validation'); }
        $parentValidationError = wenzel_customer_company_parent_validation_error($pdo, $id, (int)($customerData['parent_customer_id'] ?? 0));
        if ($parentValidationError !== null) {
            $_SESSION['customer_upload_error'] = $parentValidationError;
            redirect($id ? '/admin/customers/edit?id='.$id.'&error=company-relationship' : '/admin/customers/create?error=company-relationship');
        }
        $shippingnetCustomerNumberPosted = trim((string)($_POST['shippingnet_customer_number'] ?? ''));
        $shippingnetAddressNumberPosted = trim((string)($_POST['shippingnet_address_number'] ?? ''));
        $translogicaCustomerNumberPosted = trim((string)($_POST['system_TL'] ?? ''));
        $translogicaAddressNumberPosted = trim((string)($_POST['translogica_address_number'] ?? ''));
        if (($shippingnetCustomerNumberPosted !== '' || $shippingnetAddressNumberPosted !== '' || $translogicaCustomerNumberPosted !== '' || $translogicaAddressNumberPosted !== '') && $shippingnetSchemaError !== null) {
            $_SESSION['customer_upload_error'] = 'Die Logistikportal-Nummern konnten wegen eines nicht aktuellen Datenbankstands nicht gespeichert werden. '.$shippingnetSchemaError;
            $_SESSION['customer_form_recovery'] = ['customer_id'=>$id,'customer'=>$customerData,'system_TL'=>$translogicaCustomerNumberPosted,'shippingnet_customer_number'=>$shippingnetCustomerNumberPosted,'shippingnet_address_number'=>$shippingnetAddressNumberPosted,'translogica_address_number'=>$translogicaAddressNumberPosted];
            redirect($id ? '/admin/customers/edit?id='.$id.'&error=shippingnet-schema' : '/admin/customers/create?error=shippingnet-schema');
        }
        if ($shippingnetCustomerNumberPosted !== '') {
            try {
                RevenueService::assertShippingnetCustomerNumberAvailable($pdo, $shippingnetCustomerNumberPosted, $id, null, (int)($shippingnetMain['id'] ?? 0));
            } catch (Throwable $e) {
                $_SESSION['customer_upload_error'] = $e->getMessage();
                redirect($id ? '/admin/customers/edit?id='.$id.'&error=shippingnet-number' : '/admin/customers/create?error=shippingnet-number');
            }
        }
        $uidDuplicate = customer_uid_duplicate_lookup($pdo, (string)($customerData['uid_number'] ?? ''), (string)($customerData['country_code'] ?? ''), $id > 0 ? $id : null);
        if ($uidDuplicate) {
            $_SESSION['customer_duplicate_uid'] = [
                'id' => (int)($uidDuplicate['id'] ?? 0),
                'name' => (string)($uidDuplicate['name'] ?? ''),
                'main_customer_number' => (string)($uidDuplicate['main_customer_number'] ?? ''),
                'uid_number' => (string)($uidDuplicate['uid_number'] ?? ''),
                'uid_normalized' => (string)($uidDuplicate['uid_normalized'] ?? customer_vat_normalize((string)($customerData['uid_number'] ?? ''), (string)($customerData['country_code'] ?? ''))['display']),
            ];
            redirect($id ? '/admin/customers/edit?id='.$id.'&error=duplicate-uid' : '/admin/customers/create?error=duplicate-uid');
        }

        $requestedCustomerId = $id;
        $customerSaveOwnsTransaction = !$pdo->inTransaction();
        try {
            if ($customerSaveOwnsTransaction) { $pdo->beginTransaction(); }
        if ($id) {
            unset($customerData['created_by'], $customerData['source']);
            $sets=[]; $params=[':id'=>$id];
            foreach($customerData as $column=>$value){ if(isset($cols[$column])){ $sets[]='`'.$column.'`=:'.$column; $params[':'.$column]=$value; } }
            if(isset($cols['updated_at'])){ $sets[]='`updated_at`='.$nowSql; }
            if(!$sets){ throw new RuntimeException('Keine passenden Kundenspalten zum Aktualisieren gefunden.'); }
            $pdo->prepare('UPDATE customers SET '.implode(',', $sets).' WHERE id=:id')->execute($params);
            try { Audit::log('customer.updated', current_user_id(), 'customer', (string)$id); } catch (Throwable $auditException) { error_log('Customer audit update failed: '.$auditException->getMessage()); }
        }
        else {
            $insertColumns=[]; $placeholders=[]; $params=[];
            foreach($customerData as $column=>$value){ if(isset($cols[$column])){ $insertColumns[]='`'.$column.'`'; $placeholders[]=':'.$column; $params[':'.$column]=$value; } }
            foreach(['created_at','updated_at'] as $ts){ if(isset($cols[$ts])){ $insertColumns[]='`'.$ts.'`'; $placeholders[]=$nowSql; } }
            if(!$insertColumns || !isset($cols['name'])){ throw new RuntimeException('Kundentabelle ist nicht korrekt vorhanden.'); }
            try {
                $pdo->prepare('INSERT INTO customers ('.implode(',', $insertColumns).') VALUES ('.implode(',', $placeholders).')')->execute($params);
            } catch (Throwable $insertException) {
                // Nur eine tatsächliche Kollision der Hauptkundennummer darf einen zweiten INSERT auslösen.
                // Andere SQL-Fehler würden durch einen Blind-Retry verdeckt und führten bisher erneut zu HTTP 500.
                $insertMessage = mb_strtolower($insertException->getMessage());
                $isNumberDuplicate = isset($cols['main_customer_number'])
                    && (str_contains($insertMessage, 'duplicate') || str_contains($insertMessage, '1062'))
                    && (str_contains($insertMessage, 'main_customer_number') || str_contains($insertMessage, 'customer_number'));
                if ($isNumberDuplicate) {
                    $params[':main_customer_number'] = reserve_unique_customer_number($pdo);
                    $customerData['main_customer_number'] = (string)$params[':main_customer_number'];
                    $pdo->prepare('INSERT INTO customers ('.implode(',', $insertColumns).') VALUES ('.implode(',', $placeholders).')')->execute($params);
                } else {
                    throw $insertException;
                }
            }
            // Die fachliche Insert-ID wird vor dem Audit-Log-Insert im Wrapper gespeichert.
            $id = resolve_created_customer_id($pdo, (int)$pdo->lastInsertIdForTable('customers'), (string)($customerData['main_customer_number'] ?? ''), (string)($customerData['name'] ?? ''));
            if ($id <= 0) {
                throw new RuntimeException('Kunde wurde gespeichert, die neue Kunden-ID konnte aber nicht sicher ermittelt werden.');
            }
            try { Audit::log('customer.created', current_user_id(),'customer',(string)$id); } catch (Throwable $auditException) { error_log('Customer audit create failed: '.$auditException->getMessage()); }
        }
        if ($id > 0 && (db_column_exists('customers','default_processor_contact_id') || db_column_exists('customers','default_sales_contact_id'))) {
            $defaultSets = [];
            $defaultParams = [':id'=>$id];
            $defaultProcessorId = \App\Services\OfferContactRoleService::isValid($pdo, (int)($_POST['default_processor_contact_id'] ?? 0), 'processor') ? (int)$_POST['default_processor_contact_id'] : 0;
            $defaultSalesId = \App\Services\OfferContactRoleService::isValid($pdo, (int)($_POST['default_sales_contact_id'] ?? 0), 'sales') ? (int)$_POST['default_sales_contact_id'] : 0;
            if (db_column_exists('customers','default_processor_contact_id')) { $defaultSets[] = 'default_processor_contact_id=:default_processor_contact_id'; $defaultParams[':default_processor_contact_id'] = $defaultProcessorId > 0 ? $defaultProcessorId : null; }
            if ($canManageSales && db_column_exists('customers','default_sales_contact_id')) { $defaultSets[] = 'default_sales_contact_id=:default_sales_contact_id'; $defaultParams[':default_sales_contact_id'] = $defaultSalesId > 0 ? $defaultSalesId : null; }
            if ($defaultSets) { $pdo->prepare('UPDATE customers SET '.implode(', ', $defaultSets).' WHERE id=:id')->execute($defaultParams); }
        }
        if ($id > 0) {
            wenzel_save_shippingnet_address_numbers($pdo, $id, null, $shippingnetCustomerNumberPosted, $shippingnetAddressNumberPosted, (string)$customerData['name'], current_user_id());
            wenzel_save_translogica_address_numbers($pdo, $id, null, $translogicaCustomerNumberPosted, $translogicaAddressNumberPosted, (string)$customerData['name'], current_user_id());
            \App\Services\CustomerPaymentTermsService::saveDiscountTiers($pdo, $id, $paymentDiscountTiers);
            LoadSecuringService::saveCustomerProfile(
                $pdo,
                $id,
                (string)($_POST['load_securing_requirements'] ?? ''),
                (array)($_FILES['load_securing_images'] ?? []),
                (array)($_POST['remove_load_securing_image_ids'] ?? []),
                (int)(current_user_id() ?: 0)
            );
        }
        if (db_table_exists($pdo, 'customer_system_numbers')) {
            $numCols = db_table_columns($pdo, 'customer_system_numbers');
            foreach(['TL'] as $code){
                $num=trim((string)($_POST['system_'.$code] ?? ''));
                $pdo->prepare('DELETE FROM customer_system_numbers WHERE customer_id=:cid AND system_code=:code')->execute([':cid'=>$id,':code'=>$code]);
                if($num!==''){
                    $nData=['customer_id'=>$id,'system_code'=>$code,'customer_number'=>$num,'created_by'=>current_user_id(),'updated_by'=>current_user_id()];
                    $nCols=[]; $nPh=[]; $nParams=[];
                    foreach($nData as $column=>$value){ if(isset($numCols[$column])){ $nCols[]='`'.$column.'`'; $nPh[]=':'.$column; $nParams[':'.$column]=$value; } }
                    foreach(['created_at','updated_at'] as $ts){ if(isset($numCols[$ts])){ $nCols[]='`'.$ts.'`'; $nPh[]='NOW()'; } }
                    $pdo->prepare('INSERT INTO customer_system_numbers ('.implode(',', $nCols).') VALUES ('.implode(',', $nPh).')')->execute($nParams);
                }
            }
        }
        if ($requestedCustomerId===0 && $newsletterDeliveryId>0 && db_column_exists('newsletter_deliveries','customer_id')) {
            try {
                $link=$pdo->prepare('UPDATE newsletter_deliveries SET customer_id=:customer,customer_linked_at=NOW(),customer_linked_by=:user,updated_at=NOW() WHERE id=:delivery AND customer_id IS NULL');
                $link->execute([':customer'=>$id,':user'=>current_user_id() ?: null,':delivery'=>$newsletterDeliveryId]);
                Audit::log('newsletter.delivery_customer_created',current_user_id(),'newsletter_delivery',(string)$newsletterDeliveryId,['customer_id'=>$id]);
            } catch (Throwable $newsletterLinkException) { error_log('Newsletter delivery customer link failed: '.$newsletterLinkException->getMessage()); }
        }
        if ($customerSaveOwnsTransaction && $pdo->inTransaction()) { $pdo->commit(); }
        if ($requestedCustomerId===0 && $newsletterDeliveryId>0) { unset($_SESSION['customer_form_newsletter_delivery_id']); }
        } catch (Throwable $saveException) {
            if ($customerSaveOwnsTransaction && $pdo->inTransaction()) { $pdo->rollBack(); }
            $errorReference = 'CUSTOMER-'.date('Ymd-His').'-'.substr(bin2hex(random_bytes(4)), 0, 8);
            error_log($errorReference.' customer save failed: '.$saveException->getMessage().' in '.$saveException->getFile().':'.$saveException->getLine());
            $_SESSION['customer_form_recovery'] = [
                'customer_id'=>$requestedCustomerId,
                'customer'=>$customerData,
                'system_TL'=>(string)($_POST['system_TL'] ?? ''),
                'shippingnet_customer_number'=>$shippingnetCustomerNumberPosted,
                'shippingnet_address_number'=>$shippingnetAddressNumberPosted,
                'translogica_address_number'=>$translogicaAddressNumberPosted,
                'payment_discount_tiers'=>$paymentDiscountTiers,
            ];
            $safeMessage = $saveException instanceof RuntimeException ? trim($saveException->getMessage()) : '';
            $allowSpecificMessage = $safeMessage !== '' && (
                str_starts_with($safeMessage, 'Die SN-Kundennummer')
                || str_starts_with($safeMessage, 'Die TL-Kundennummer')
                || str_starts_with($safeMessage, 'Die Shipping.net')
                || str_starts_with($safeMessage, 'Die Umsatz-')
                || str_starts_with($safeMessage, 'Die Tabelle customer_external_ids')
                || str_starts_with($safeMessage, 'Mindestens eine externe')
                || str_starts_with($safeMessage, 'Kunde wurde gespeichert')
            );
            $_SESSION['customer_upload_error'] = ($allowSpecificMessage ? $safeMessage.' ' : 'Das Unternehmen konnte nicht gespeichert werden. ').'Fehlerreferenz: '.$errorReference;
            redirect($requestedCustomerId > 0 ? '/admin/customers/edit?id='.$requestedCustomerId.'&error=save' : '/admin/customers/create?error=save');
        }
        if ($id > 0) {
            redirect('/admin/customers/show?id='.$id.'&saved=1');
        }
        redirect('/admin/customers?saved=1');
    }
    $orderPackageOptions = \App\Services\LoadEquipmentCatalogService::labels(\App\Core\Database::pdo()) + ['crate'=>'Kiste','bundle'=>'Bund','custom'=>'Sonderformat'];
    echo (new \App\Views\ViewRenderer())->render('customers/form', get_defined_vars());
    return (string)ob_get_clean();
    } catch (Throwable $e) {
        ob_end_clean();
        throw $e;
    }
    }
}
