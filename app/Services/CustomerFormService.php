<?php
declare(strict_types=1);
namespace App\Services;
use PDO;
use Throwable;
use RuntimeException;
use App\Core\Audit;

final class CustomerFormService
{
    public function process(PDO $pdo, int $id, array $query, array $input, array $files, array &$state, string $method, ?int $actorId, bool $canManageSales, bool $canManageNewsletters, array $server, ?array $tenantContext=null, ?array $paymentContext=null): array
    {
    $bookingLinkError=(string)($state['customer_time_slot_booking_error'] ?? '');
    unset($state['customer_time_slot_booking_error']);
    $paymentStore=new \App\Tenancy\TenantCustomerPaymentTerms($pdo);
    if ($paymentContext===null && $paymentStore->enabled()) throw new RuntimeException('Mandantenbezug für Zahlungsbedingungen fehlt.',409);
    $relation=new \App\Tenancy\TenantCustomerRelation($pdo);
    if($tenantContext!==null)LoadSecuringService::ensureSchema($pdo);
    // Bei Neuanlage darf der Ersteller zuordnen; vor Vergabe der neuen ID festhalten.
    $canManageSales = $id === 0 || $canManageSales;
    $hasCustomerRecovery=!empty($state['customer_form_recovery']) && is_array($state['customer_form_recovery']);
    $requestedNewsletterDeliveryId=max(0,(int)($input['newsletter_delivery_id'] ?? $query['newsletter_delivery_id'] ?? 0));
    $storedNewsletterDeliveryId=max(0,(int)($state['customer_form_newsletter_delivery_id'] ?? 0));
    $newsletterDeliveryId=$requestedNewsletterDeliveryId>0 && $requestedNewsletterDeliveryId===$storedNewsletterDeliveryId ? $requestedNewsletterDeliveryId : ($hasCustomerRecovery ? $storedNewsletterDeliveryId : 0);
    if (!$hasCustomerRecovery && $requestedNewsletterDeliveryId<1) { unset($state['customer_form_newsletter_delivery_id']); }
    if ($newsletterDeliveryId>0 && !$canManageNewsletters) { throw new RuntimeException('Keine Berechtigung für Newsletter.', 403); }
    try { \App\Services\CustomerNumberService::ensureDefaults($pdo); } catch (Throwable $e) { error_log('Customer numbering init failed: '.$e->getMessage()); }
    try { \App\Services\CustomerPaymentTermsService::ensureDefaults($pdo); } catch (Throwable $e) { error_log('Customer defaults init failed: '.$e->getMessage()); }
    try { \App\Services\OfferContactSchemaService::ensureCustomerDefaults($pdo); } catch (Throwable $e) { error_log('Customer default offer contacts init failed: '.$e->getMessage()); }
    try { \App\Services\CustomerPaymentTermsService::ensureSchema($pdo); } catch (Throwable $e) { error_log('Customer payment terms init failed: '.$e->getMessage()); }
    try { \App\Services\CustomerHierarchySchemaService::ensure($pdo); } catch (Throwable $e) { error_log('Customer company hierarchy init failed: '.$e->getMessage()); }
    try { \App\Services\CustomerAccessSchemaService::ensure($pdo); } catch (Throwable $e) { error_log('Customer request access edit init failed: '.$e->getMessage()); }
    try { \App\Services\CustomerAddressSchemaService::ensure($pdo); } catch (Throwable $e) { error_log('Customer addresses schema init failed: '.$e->getMessage()); }
    try { LoadSecuringService::ensureSchema($pdo); } catch (Throwable $e) { error_log('Customer load securing schema init failed: '.$e->getMessage()); }
    $shippingnetSchemaError = null;
    $tlTenantNumbers = new TranslogicaTenantNumbers($pdo);
    $tlTenantNumbersEnabled = $tlTenantNumbers->enabled();
    $tlTenants = $tlTenantNumbersEnabled ? $tlTenantNumbers->tenants() : [];
    $tlEditableTenants = $tlTenantNumbersEnabled ? $tlTenantNumbers->editableTenants($tenantContext, (int)($actorId ?? 0)) : [];
    $tlTenantValues = [];
    $billingInstalled = \App\Core\DatabaseSchema::hasColumn($pdo, 'customers', 'is_billing');
    try { CustomerExternalMappingService::ensureShippingnetAddressSchema($pdo); } catch (Throwable $e) { $shippingnetSchemaError = $e->getMessage(); error_log('Shipping.net customer schema init failed: '.$e->getMessage()); }
    $customer=['main_customer_number'=>'','name'=>'','name_addition'=>'','legal_name'=>'','uid_number'=>'','street'=>'','street_addition'=>'','zip'=>'','city'=>'','country_code'=>'AT','region_id'=>0,'email'=>'','phone'=>'','website'=>'','industry'=>'','company_register_number'=>'','zvr_number'=>'','bmd_debitor_number'=>'','payment_terms_days'=>(string)\App\Services\CustomerPaymentTermsService::defaultDays('customer_default_payment_terms_days', 30, $paymentContext['tenant'] ?? $tenantContext['tenant'] ?? null),'invoice_cycle'=>(string)\App\Services\CustomerPaymentTermsService::defaultDays('customer_default_invoice_cycle_days', 30, $paymentContext['tenant'] ?? $tenantContext['tenant'] ?? null),'status'=>'active','general_info'=>'','financial_data'=>'','financial_data_source'=>'','financial_data_updated_at'=>'','internal_note'=>'','cas_notes'=>'','customer_logo_path'=>'','default_processor_contact_id'=>0,'default_sales_contact_id'=>'','default_delivery_equipment'=>'','default_loading_time_from'=>'','default_loading_time_to'=>'','default_loading_schedule_json'=>'','default_loading_note'=>'','time_slot_booking_links_json'=>'','parent_customer_id'=>0]; $numbers=['TL'=>'']; $shippingnetMain=['id'=>0,'source_customer_number'=>'','external_address_id'=>'','is_active'=>0]; $translogicaMain=['id'=>0,'source_customer_number'=>'','external_address_id'=>'','is_active'=>0];
    $customerRequestAccess = null;
    $customerOrderAccess = null;
    $customerDocumentOrderAccess = null;
    $customerOrderAddresses = [];
    $customerPriceLists = [];
    $customerPriceListOfferOptions = [];
    $customerPriceListError = (string)($state['customer_price_list_error'] ?? '');
    unset($state['customer_price_list_error']);
    $loadSecuringProfile = ['text'=>'', 'images'=>[]];
    $paymentDiscountTiers = [];
    if ($id) {
        $stmt=$pdo->prepare('SELECT * FROM customers WHERE id=:id'); $stmt->execute([':id'=>$id]); $customer=$stmt->fetch() ?: $customer;
        if (\App\Core\DatabaseSchema::tableExists($pdo, 'customer_system_numbers')) { $stmt=$pdo->prepare("SELECT system_code, customer_number FROM customer_system_numbers WHERE customer_id=:id AND system_code='TL'"); $stmt->execute([':id'=>$id]); foreach($stmt->fetchAll() as $n) $numbers[$n['system_code']]=$n['customer_number']; }
        $shippingnetMain = \App\Services\CustomerExternalNumberService::shippingnet($pdo, $id, null);
        $translogicaMain = \App\Services\CustomerExternalNumberService::translogica($pdo, $id, null);
        if (trim((string)($translogicaMain['source_customer_number'] ?? '')) !== '') { $numbers['TL'] = (string)$translogicaMain['source_customer_number']; }
        // TL-Nummer je Mandant (Nutzerentscheidung 19.11.2026, Migration 527).
        if ($tlTenantNumbersEnabled) { foreach ($tlTenantNumbers->load($id, null) as $tlTenantId => $tlRow) { $tlTenantValues[$tlTenantId] = $tlRow['source_customer_number']; } }
        if ($paymentContext===null) { try { $paymentDiscountTiers = \App\Services\CustomerPaymentTermsService::discountTiers($pdo, $id); } catch (Throwable $e) { error_log('Customer payment discount tiers load failed: '.$e->getMessage()); } }
        if($tenantContext===null){
        try { $customerRequestAccess = \App\Services\CustomerAccessService::find($pdo, $id); } catch (Throwable $e) { error_log('Customer request access load failed: '.$e->getMessage()); }
        try { $customerOrderAccess = \App\Services\CustomerAccessService::find($pdo, $id, 'order'); } catch (Throwable $e) { error_log('Customer order access load failed: '.$e->getMessage()); }
        if (TransportOrderAccessManagement::available()) $customerDocumentOrderAccess=TransportOrderAccessManagement::find($pdo,$id);
        try { $customerOrderAddresses = \App\Services\CustomerAccessService::addresses($pdo, $customer); } catch (Throwable $e) { error_log('Customer order addresses load failed: '.$e->getMessage()); }
        try { $customerPriceLists = CustomerPriceListService::forCustomer($pdo, $id); } catch (Throwable $e) { error_log('Customer price lists load failed: '.$e->getMessage()); }
        try { $customerPriceListOfferOptions = CustomerPriceListService::offerOptions($pdo, $id); } catch (Throwable $e) { error_log('Customer price list offers load failed: '.$e->getMessage()); }
        }
        try { $loadSecuringProfile = LoadSecuringService::customerProfile($pdo, $id); } catch (Throwable $e) { error_log('Customer load securing load failed: '.$e->getMessage()); }
    }
    if($tenantContext!==null){
        $customer=$relation->overlay($customer+['id'=>$id],$tenantContext['tenant']);
        if(!$customer['tenant_relation_exists']) {
            $customer['status']='active';
            $customer['payment_terms_days']=(string)CustomerPaymentTermsService::defaultDays('customer_default_payment_terms_days',30,$tenantContext['tenant']);
            $customer['invoice_cycle']=(string)CustomerPaymentTermsService::defaultDays('customer_default_invoice_cycle_days',30,$tenantContext['tenant']);
        }
        $paymentDiscountTiers=$relation->tiers($tenantContext['tenant'],$id);
        $canManageSales=$canManageSales || empty($customer['default_sales_contact_id']);
        $customerRequestAccess=null;$customerOrderAccess=null;$customerPriceLists=[];$customerPriceListOfferOptions=[];
    }
    if ($paymentContext!==null) {
        $paymentProfile=$paymentStore->read($paymentContext['tenant'],$id);
        $customer['payment_terms_days']=$paymentProfile['payment_terms_days'];
        $customer['invoice_cycle']=$paymentProfile['invoice_cycle'];
        $paymentDiscountTiers=$paymentProfile['tiers'];
        if ($id===0) {
            $paymentDefaults=(new \App\Tenancy\TenantCustomerDefaults($pdo))->load($paymentContext['tenant']);
            $customer['payment_terms_days']=$paymentDefaults['customer_default_payment_terms_days'];
            $customer['invoice_cycle']=$paymentDefaults['customer_default_invoice_cycle_days'];
        }
    }
    if ($method !== 'POST' && !empty($state['customer_form_recovery']) && is_array($state['customer_form_recovery'])) {
        $recovery = $state['customer_form_recovery'];
        unset($state['customer_form_recovery']);
        if ((int)($recovery['customer_id'] ?? 0) === $id && ($paymentContext===null || (int)($state['customer_payment_recovery_tenant']??0)===$paymentContext['tenant'])) {
            if (!empty($recovery['customer']) && is_array($recovery['customer'])) { if ($id) { unset($recovery['customer']['main_customer_number']); } $customer = array_merge($customer, $recovery['customer']); }
            if (array_key_exists('system_TL', $recovery)) { $numbers['TL'] = (string)$recovery['system_TL']; }
            if (is_array($recovery['tl_numbers'] ?? null)) { foreach ($recovery['tl_numbers'] as $tlTenantId => $tlValue) { $tlTenantValues[(int)$tlTenantId] = (string)$tlValue; } }
            if (array_key_exists('shippingnet_customer_number', $recovery)) { $shippingnetMain['source_customer_number'] = (string)$recovery['shippingnet_customer_number']; }
            if (array_key_exists('shippingnet_address_number', $recovery)) { $shippingnetMain['external_address_id'] = (string)$recovery['shippingnet_address_number']; }
            if (array_key_exists('translogica_address_number', $recovery)) { $translogicaMain['external_address_id'] = (string)$recovery['translogica_address_number']; }
            if (array_key_exists('payment_discount_tiers', $recovery) && is_array($recovery['payment_discount_tiers'])) { $paymentDiscountTiers = $recovery['payment_discount_tiers']; }
        }
    }
    // Translogica-Sperre (Nutzerentscheidung 20.11.2026): Bei verknüpften Unternehmen bleiben Name, Name 2, Straße, PLZ, Ort,
    // Land sowie Zahlungsziel/Skonto des Mandanten mit TL-Nummer serverseitig unverändert, auch bei manipulierten Anfragen.
    $tlLock = $id > 0 ? TranslogicaFieldLock::forCustomer($pdo, $id) : ['linked' => false, 'tenants' => []];
    $tlPaymentTenant = $paymentContext['tenant'] ?? $tenantContext['tenant'] ?? null;
    if ($tlPaymentTenant === null && $tlLock['tenants'] !== []) { try { $tlPaymentTenant = $paymentStore->legacyTenant(); } catch (Throwable $e) { $tlPaymentTenant = null; } }
    $tlPaymentLocked = TranslogicaFieldLock::paymentLocked($tlLock, $tlPaymentTenant === null ? null : (int)$tlPaymentTenant);
    if ($method==='POST') {
        if ($tlLock['linked']) {
            foreach (TranslogicaFieldLock::CUSTOMER_FIELDS as $tlLockedField) $input[$tlLockedField] = (string)($customer[$tlLockedField] ?? '');
        }
        if ($tlPaymentLocked) {
            $input['payment_terms_days'] = ($customer['payment_terms_days'] ?? null) === null ? '' : (string)$customer['payment_terms_days'];
            $input['payment_discount_days'] = array_map(static fn(array $tier): string => (string)$tier['days'], $paymentDiscountTiers);
            $input['payment_discount_percent'] = array_map(static fn(array $tier): string => (string)$tier['discount_percent'], $paymentDiscountTiers);
        }
        // Normalize the selection before any validation recovery so all error paths retain it.
        if (($input['invoice_cycle_mode'] ?? null) === 'order') $input['invoice_cycle'] = 'pro Auftrag';
        $loadingScheduleJson = \App\Services\LoadingScheduleService::fromInput($input['default_loading_schedule'] ?? []);
        $loadingScheduleFirst = \App\Services\LoadingScheduleService::firstWindow($loadingScheduleJson);
        $postedCustomerNumber = $id ? ($customer['main_customer_number'] ?? null) : trim((string)($input['main_customer_number'] ?? ''));
        $cols = \App\Core\DatabaseSchema::columns($pdo, 'customers');
        try {
            $bookingLinkData = CustomerTimeSlotBookingLinks::posted($input, $cols);
            if ($bookingLinkData !== []) $input[CustomerTimeSlotBookingLinks::FIELD] = $bookingLinkData[CustomerTimeSlotBookingLinks::FIELD];
        } catch (\InvalidArgumentException | RuntimeException $error) {
            $state['customer_time_slot_booking_error'] = $error->getMessage();
            if ($paymentContext !== null) $state['customer_payment_recovery_tenant'] = $paymentContext['tenant'];
            $recoveryCustomer = array_replace($customer, array_intersect_key($input, $customer));
            $recoveryCustomer[CustomerTimeSlotBookingLinks::FIELD] = json_encode(is_array($input['booking_links'] ?? null) ? array_slice($input['booking_links'], 0, 20) : [], JSON_INVALID_UTF8_SUBSTITUTE);
            $state['customer_form_recovery'] = self::recovery($id, $recoveryCustomer, $input);
            return ['redirect'=>$id ? '/system/customers/edit?id='.$id.'&error=booking-link#customer-edit-logistics' : '/system/customers/create?error=booking-link#customer-edit-logistics'];
        }
        try {
            $deliveryPreferenceData = CustomerOfferDeliveryPreference::posted($input, $cols);
        } catch (\InvalidArgumentException | RuntimeException $error) {
            $state['customer_upload_error'] = $error->getMessage();
            $state['customer_form_recovery'] = self::recovery($id, array_replace($customer, array_intersect_key($input, $customer)), $input);
            return ['redirect'=>$id ? '/system/customers/edit?id='.$id.'&error=delivery-preference#customer-edit-offers' : '/system/customers/create?error=delivery-preference'];
        }
        foreach (['lvs_prohibited_customer', 'svs_prohibited_customer'] as $insuranceField) {
            if (!array_key_exists($insuranceField, $input)) { continue; }
            $insuranceValue = (string)$input[$insuranceField];
            if (!in_array($insuranceValue, ['0', '1'], true) || !isset($cols[$insuranceField])) {
                $state['customer_upload_error'] = !isset($cols[$insuranceField])
                    ? 'Der Versicherungsstatus konnte nicht gespeichert werden. Bitte zuerst die Kunden-Versicherungsmigration ausführen.'
                    : 'Der Versicherungsstatus muss Ja oder Nein sein.';
                $state['customer_form_recovery'] = self::recovery($id, array_replace($customer, array_intersect_key($input, $customer), array_intersect_key($input, array_flip(['lvs_prohibited_customer', 'svs_prohibited_customer']))), $input);
                return ['redirect'=>$id ? '/system/customers/edit?id='.$id.'&error=insurance-status' : '/system/customers/create?error=insurance-status'];
            }
        }
        if (!$id && isset($cols['main_customer_number'])) {
            // Wichtig: Das Create-Formular zeigte bisher eine Vorschau im Feld. Wenn der Nummernkreis
            // nicht synchron war oder dieselbe Vorschau mehrfach abgeschickt wurde, führte das zu
            // Duplicate-Key-Fehlern und damit HTTP 500. Bei Neuanlage wird daher serverseitig garantiert
            // eine freie Kundennummer verwendet.
            if ($postedCustomerNumber === '' || \App\Services\CustomerNumberService::exists($pdo, $postedCustomerNumber)) {
                $postedCustomerNumber = \App\Services\CustomerNumberService::reserveUnique($pdo);
            }
        }
        $nowSql = 'NOW()';
        $customerData = [
            'main_customer_number'=>$postedCustomerNumber,
            'name'=>trim((string)($input['name'] ?? '')),
            'name_addition'=>trim((string)($input['name_addition'] ?? '')),
            'legal_name'=>trim((string)($input['legal_name'] ?? '')),
            'uid_number'=>trim((string)($input['uid_number'] ?? '')),
            'street'=>trim((string)($input['street'] ?? '')),
            'street_addition'=>trim((string)($input['street_addition'] ?? '')),
            'zip'=>trim((string)($input['zip'] ?? '')),
            'city'=>trim((string)($input['city'] ?? '')),
            'country_code'=>strtoupper(substr(trim((string)($input['country_code'] ?? 'AT')),0,2)),
            'region_id'=>\App\Services\CountryRegionService::validId($pdo, (int)($input['region_id'] ?? 0), (string)($input['country_code'] ?? 'AT')),
            'email'=>trim((string)($input['email'] ?? '')),
            'phone'=>trim((string)($input['phone'] ?? '')),
            'website'=>trim((string)($input['website'] ?? '')),
            'industry'=>trim((string)($input['industry'] ?? '')),
            'company_register_number'=>\App\Services\CustomerProfileService::registerNumber($input['company_register_number'] ?? ''),
            'zvr_number'=>\App\Services\CustomerProfileService::zvrNumber($input['zvr_number'] ?? ''),
            'bmd_debitor_number'=>trim((string)($input['bmd_debitor_number'] ?? '')),
            'payment_terms_days'=>((string)($input['payment_terms_days'] ?? '') !== '' ? (int)$input['payment_terms_days'] : null),
            'invoice_cycle'=>is_string($input['invoice_cycle'] ?? '') ? trim($input['invoice_cycle'] ?? '') : '',
            'status'=>(string)($input['status'] ?? 'active'),
            'general_info'=>trim((string)($input['general_info'] ?? '')),
            'financial_data'=>trim((string)($input['financial_data'] ?? '')),
            'financial_data_source'=>trim((string)($input['financial_data_source'] ?? '')),
            'internal_note'=>trim((string)($input['internal_note'] ?? '')),
            'cas_notes'=>\App\Services\CustomerProfileService::casNotes($input['cas_notes'] ?? ''),
            'parent_customer_id'=>(int)($input['parent_customer_id'] ?? 0) > 0 ? (int)$input['parent_customer_id'] : null,
            'default_processor_contact_id'=>\App\Services\OfferContactRoleService::isValid($pdo, (int)($input['default_processor_contact_id'] ?? 0), 'processor') ? (int)$input['default_processor_contact_id'] : null,
            'default_sales_contact_id'=>$canManageSales && \App\Services\OfferContactRoleService::isValid($pdo, (int)($input['default_sales_contact_id'] ?? 0), 'sales') ? (int)$input['default_sales_contact_id'] : null,
            'default_delivery_equipment'=>\App\Services\PublicRequestFormatter::equipmentNormalize((string)($input['default_delivery_equipment'] ?? '')),
            'default_loading_time_from'=>$loadingScheduleFirst['from'] ?: null,
            'default_loading_time_to'=>$loadingScheduleFirst['to'] ?: null,
            'default_loading_schedule_json'=>$loadingScheduleJson,
            'default_loading_note'=>trim((string)($input['default_loading_note'] ?? '')),
            'source'=>'manual',
            'created_by'=>$actorId,
            'updated_by'=>$actorId,
        ];
        foreach (['lvs_prohibited_customer', 'svs_prohibited_customer'] as $insuranceField) {
            if (array_key_exists($insuranceField, $input) && isset($cols[$insuranceField])) {
                $customerData[$insuranceField] = (int)$input[$insuranceField];
            }
        }
        $customerData += $deliveryPreferenceData + $bookingLinkData;
        // Translogica-Sperre: gespeicherte Werte unverändert übernehmen (auch leer/NULL), siehe oben.
        if ($tlLock['linked']) {
            foreach (TranslogicaFieldLock::CUSTOMER_FIELDS as $tlLockedField) {
                if (array_key_exists($tlLockedField, $customer)) $customerData[$tlLockedField] = $customer[$tlLockedField];
            }
        }
        // Kennzeichen „Hauptadresse ist Rechnungsadresse“ (Nutzerentscheidung 19.11.2026, Migration 527).
        if (isset($cols['is_billing']) && array_key_exists('is_billing_form', $input)) {
            $customerData['is_billing'] = !empty($input['is_billing']) ? 1 : 0;
        }
        $requestedCustomerType = array_key_exists('customer_type_code', $input) ? $input['customer_type_code'] : ($customer['customer_type_code'] ?? null);
        if (!$id && $customerData['uid_number'] !== '') { $requestedCustomerType = 'company'; }
        try {
            CustomerTypeService::requireSchema($pdo);
            $customerData['customer_type_code'] = CustomerTypeService::assignment($requestedCustomerType, $customer['customer_type_code'] ?? null, $pdo);
            if ($customerData['customer_type_code'] === null) {
                throw new \InvalidArgumentException('Kundenart ist ein Pflichtfeld.');
            }
        } catch (\InvalidArgumentException $exception) {
            $customerData['customer_type_code'] = is_string($requestedCustomerType) ? $requestedCustomerType : '';
            $state['customer_upload_error'] = $exception->getMessage();
            $state['customer_form_recovery'] = self::recovery($id, $customerData, $input);
            return ['redirect'=>$id ? '/system/customers/edit?id='.$id.'&error=customer-type' : '/system/customers/create?error=customer-type'];
        }
        $registerType = array_key_exists('customer_type_code', $customerData) ? $customerData['customer_type_code'] : ($customer['customer_type_code'] ?? null);
        $registerVisibility = CustomerRegisterPolicy::visibility($registerType);
        $customerData = CustomerRegisterPolicy::preserveHidden($customerData, $customer, $registerType);
        try {
            $vatRequired = $id === 0 || trim((string)($customer['uid_number'] ?? '')) !== '' || !empty($customer['uid_absence_reason']);
            $reasonInput = $registerVisibility['company'] ? ($input['uid_absence_reason'] ?? ($customer['uid_absence_reason'] ?? null)) : $customerData['uid_absence_reason'];
            $customerData['uid_absence_reason'] = CustomerVatRequirementService::validate($customerData['uid_number'], $reasonInput, $vatRequired);
            if ($customerData['uid_absence_reason'] !== null && !isset($cols['uid_absence_reason'])) {
                throw new RuntimeException('Bitte zuerst Migration 326 für die UID-Ausnahmegründe ausführen.');
            }
        } catch (RuntimeException $exception) {
            $customerData['uid_absence_reason'] = is_string($input['uid_absence_reason'] ?? null) ? $input['uid_absence_reason'] : '';
            $state['customer_upload_error'] = $exception->getMessage();
            $state['customer_form_recovery'] = self::recovery($id, $customerData, $input);
            return ['redirect'=>$id ? '/system/customers/edit?id='.$id.'&error=uid-required' : '/system/customers/create?error=uid-required'];
        }
        if ($id === 0) {
            $addressDuplicates = CustomerAddressDuplicateService::search($pdo, $customerData);
            if (CustomerAddressDuplicateService::hasExact($addressDuplicates)) {
                $state['customer_upload_error'] = 'Die Neuanlage wurde gesperrt: Firmenname und Adresse sind bereits vorhanden. Bitte den Treffer im Bereich Hauptadresse öffnen.';
                $state['customer_address_duplicates'] = $addressDuplicates;
                $state['customer_form_recovery'] = self::recovery($id, $customerData, $input);
                return ['redirect'=>'/system/customers/create?error=duplicate-address'];
            }
        }
        if ($tenantContext===null && !$canManageSales && $id > 0) { unset($customerData['default_sales_contact_id']); }
        if ($id === 0 && !self::validCreationSalesSelection($pdo, $input['default_sales_contact_id'] ?? null)) {
            $state['customer_upload_error'] = 'Bitte wählen Sie einen Kundenbetreuer oder ausdrücklich „Kein Standard-Kundenbetreuer“.';
            $customerData['default_sales_contact_id'] = '';
            $state['customer_form_recovery'] = [
                'customer_id'=>0,
                'customer'=>$customerData+($tenantData??[])+($paymentData??[]),
                'system_TL'=>(string)($input['system_TL'] ?? ''),
                'shippingnet_customer_number'=>(string)($input['shippingnet_customer_number'] ?? ''),
                'shippingnet_address_number'=>(string)($input['shippingnet_address_number'] ?? ''),
                'translogica_address_number'=>(string)($input['translogica_address_number'] ?? ''),
                'payment_discount_tiers'=>array_map(static fn($days, $percent): array => ['days'=>$days, 'discount_percent'=>$percent], (array)($input['payment_discount_days'] ?? []), (array)($input['payment_discount_percent'] ?? [])),
            ];
            return ['redirect'=>'/system/customers/create?error=sales-selection'];
        }

        $paymentTermsDaysRaw = trim((string)($input['payment_terms_days'] ?? ''));
        if ($paymentTermsDaysRaw !== '' && (!preg_match('/^\d+$/', $paymentTermsDaysRaw) || (int)$paymentTermsDaysRaw > 3650)) {
            $state['customer_upload_error'] = 'Das Netto-Zahlungsziel muss zwischen 0 und 3650 Tagen liegen.';
            $state['customer_form_recovery'] = [
                'customer_id'=>$id,
                'customer'=>$customerData+($tenantData??[])+($paymentData??[]),
                'payment_discount_tiers'=>array_map(static fn($days, $percent): array => ['days'=>$days, 'discount_percent'=>$percent], (array)($input['payment_discount_days'] ?? []), (array)($input['payment_discount_percent'] ?? [])),
            ];
            return ['redirect'=>$id ? '/system/customers/edit?id='.$id.'&error=payment-terms' : '/system/customers/create?error=payment-terms'];
        }
        try {
            $customerData['invoice_cycle'] = CustomerPaymentTermsService::invoiceCycleFromInput($input);
            $paymentDiscountTiers = \App\Services\CustomerPaymentTermsService::tiersFromInput(
                (array)($input['payment_discount_days'] ?? []),
                (array)($input['payment_discount_percent'] ?? []),
                $paymentTermsDaysRaw !== '' ? (int)$paymentTermsDaysRaw : null
            );
        } catch (RuntimeException $paymentTermsException) {
            $state['customer_upload_error'] = $paymentTermsException->getMessage();
            $state['customer_form_recovery'] = [
                'customer_id'=>$id,
                'customer'=>$customerData+($tenantData??[])+($paymentData??[]),
                'payment_discount_tiers'=>array_map(static fn($days, $percent): array => ['days'=>$days, 'discount_percent'=>$percent], (array)($input['payment_discount_days'] ?? []), (array)($input['payment_discount_percent'] ?? [])),
            ];
            return ['redirect'=>$id ? '/system/customers/edit?id='.$id.'&error=payment-terms' : '/system/customers/create?error=payment-terms'];
        }
        if (($customerData['financial_data'] ?? '') !== '' && ($customerData['financial_data_source'] ?? '') === '') {
            $customerData['financial_data_source'] = 'Manuell';
        }
        if (($customerData['financial_data'] ?? '') !== '' && (string)($customerData['financial_data'] ?? '') !== (string)($customer['financial_data'] ?? '')) {
            $customerData['financial_data_updated_at'] = date('Y-m-d H:i:s');
        }
        foreach (['name'=>'Kundenbezeichnung', 'legal_name'=>'Rechtlicher Name'] as $field => $label) {
            if ($customerData[$field] === '') {
                $state['customer_upload_error'] = $label.' ist ein Pflichtfeld.';
                $state['customer_form_recovery'] = self::recovery($id, $customerData, $input);
                return ['redirect'=>$id ? '/system/customers/edit?id='.$id.'&error=validation' : '/system/customers/create?error=validation'];
            }
        }
        try { $uploadedLogo = !empty($files['customer_logo_file']) ? (new CustomerContactImageService())->store($files['customer_logo_file'], 'customer-logo') : null; } catch (Throwable $uploadException) { $state['customer_upload_error'] = $uploadException->getMessage(); return ['redirect'=>$id ? '/system/customers/edit?id='.$id.'&error=upload' : '/system/customers/create?error=upload']; }
        $removeLogo = !empty($input['remove_customer_logo']);
        if ($uploadedLogo !== null && isset($cols['customer_logo_path'])) { $customerData['customer_logo_path'] = $uploadedLogo; }
        elseif ($removeLogo && isset($cols['customer_logo_path'])) { $customerData['customer_logo_path'] = null; }
        // Virtuelle Holding ist immer Konzernspitze: nur als Muttergesellschaft wählbar, selbst ohne Muttergesellschaft (Nutzerentscheidung 26.11.2026).
        $parentValidationError = ($customerData['customer_type_code'] ?? null) === 'virtual_holding' && (int)($customerData['parent_customer_id'] ?? 0) > 0
            ? 'Eine Virtuelle Holding kann keine Muttergesellschaft haben. Bitte die Zuordnung zur übergeordneten Gesellschaft entfernen.'
            : \App\Services\CustomerHierarchyService::parentError($pdo, $id, (int)($customerData['parent_customer_id'] ?? 0));
        if ($parentValidationError !== null) {
            $state['customer_upload_error'] = $parentValidationError;
            return ['redirect'=>$id ? '/system/customers/edit?id='.$id.'&error=company-relationship' : '/system/customers/create?error=company-relationship'];
        }
        $shippingnetCustomerNumberPosted = trim((string)($input['shippingnet_customer_number'] ?? ''));
        $shippingnetAddressNumberPosted = trim((string)($input['shippingnet_address_number'] ?? ''));
        $translogicaCustomerNumberPosted = trim((string)($input['system_TL'] ?? ''));
        $translogicaAddressNumberPosted = trim((string)($input['translogica_address_number'] ?? ''));
        if (($shippingnetCustomerNumberPosted !== '' || $shippingnetAddressNumberPosted !== '' || $translogicaCustomerNumberPosted !== '' || $translogicaAddressNumberPosted !== '') && $shippingnetSchemaError !== null) {
            $state['customer_upload_error'] = 'Die Logistikportal-Nummern konnten wegen eines nicht aktuellen Datenbankstands nicht gespeichert werden. '.$shippingnetSchemaError;
            $state['customer_form_recovery'] = ['customer_id'=>$id,'customer'=>$customerData+($tenantData??[])+($paymentData??[]),'system_TL'=>$translogicaCustomerNumberPosted,'shippingnet_customer_number'=>$shippingnetCustomerNumberPosted,'shippingnet_address_number'=>$shippingnetAddressNumberPosted,'translogica_address_number'=>$translogicaAddressNumberPosted];
            return ['redirect'=>$id ? '/system/customers/edit?id='.$id.'&error=shippingnet-schema' : '/system/customers/create?error=shippingnet-schema'];
        }
        if ($shippingnetCustomerNumberPosted !== '') {
            try {
                CustomerExternalMappingService::assertShippingnetCustomerNumberAvailable($pdo, $shippingnetCustomerNumberPosted, $id, null, (int)($shippingnetMain['id'] ?? 0));
            } catch (Throwable $e) {
                $state['customer_upload_error'] = $e->getMessage();
                return ['redirect'=>$id ? '/system/customers/edit?id='.$id.'&error=shippingnet-number' : '/system/customers/create?error=shippingnet-number'];
            }
        }
        $uidDuplicate = \App\Services\VatNumberService::duplicate($pdo, (string)($customerData['uid_number'] ?? ''), (string)($customerData['country_code'] ?? ''), $id > 0 ? $id : null);
        if ($uidDuplicate) {
            $state['customer_form_recovery'] = self::recovery($id, $customerData, $input);
            $state['customer_duplicate_uid'] = [
                'id' => (int)($uidDuplicate['id'] ?? 0),
                'name' => (string)($uidDuplicate['name'] ?? ''),
                'main_customer_number' => (string)($uidDuplicate['main_customer_number'] ?? ''),
                'uid_number' => (string)($uidDuplicate['uid_number'] ?? ''),
                'uid_normalized' => (string)($uidDuplicate['uid_normalized'] ?? \App\Services\VatNumberService::normalize((string)($customerData['uid_number'] ?? ''), (string)($customerData['country_code'] ?? ''))['display']),
            ];
            return ['redirect'=>$id ? '/system/customers/edit?id='.$id.'&error=duplicate-uid' : '/system/customers/create?error=duplicate-uid'];
        }

        $paymentData=['payment_terms_days'=>$customerData['payment_terms_days'],'invoice_cycle'=>$customerData['invoice_cycle']];
        if ($paymentContext!==null) unset($customerData['payment_terms_days'],$customerData['invoice_cycle']);
        $tenantData=[];
        if($tenantContext!==null){
            $tenantData=array_intersect_key($customerData,array_flip(\App\Tenancy\TenantCustomerRelation::FIELDS));
            $customerData=array_diff_key($customerData,array_flip(\App\Tenancy\TenantCustomerRelation::FIELDS));
            if(!$canManageSales && (int)($customer['default_sales_contact_id']??0)>0)unset($tenantData['default_sales_contact_id']);
        }
        $requestedCustomerId = $id;
        $customerSaveOwnsTransaction = !$pdo->inTransaction();
        try {
            if ($customerSaveOwnsTransaction) { if($tenantContext!==null)$pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE'); $pdo->beginTransaction(); }
            if (($deliveryPreferenceData !== [] || $bookingLinkData !== []) && ((int)(\App\Auth\Auth::user()['id'] ?? 0) !== (int)$actorId || !\App\Auth\Auth::can('customers.edit'))) {
                throw new RuntimeException('Keine Berechtigung zum Ändern der Unternehmensstammdaten.', 403);
            }
            if($paymentContext!==null)$paymentStore->checkWrite($paymentContext,$id);
            if($tenantContext!==null)$relation->checkWrite($tenantContext,$id);
        if ($id) {
            unset($customerData['created_by'], $customerData['source']);
            $sets=[]; $params=[':id'=>$id];
            foreach($customerData as $column=>$value){ if($column !== 'main_customer_number' && isset($cols[$column])){ $sets[]='`'.$column.'`=:'.$column; $params[':'.$column]=$value; } }
            if(isset($cols['updated_at'])){ $sets[]='`updated_at`='.$nowSql; }
            if(!$sets){ throw new RuntimeException('Keine passenden Kundenspalten zum Aktualisieren gefunden.'); }
            $masterBefore = \App\Services\CustomerMasterAudit::snapshot($pdo, 'customer', $id);
            if ($tenantContext !== null && \App\Services\CustomerMasterAudit::diff($masterBefore, $customerData)[0] !== []
                && !(new \App\Tenancy\CustomerActionPermissionResolver($pdo))->resolve((int)$tenantContext['actor'], (int)$tenantContext['tenant'], 'action.customers.master.edit')->permissionGranted) {
                throw new RuntimeException('Keine Berechtigung zum Ändern gemeinsamer Stammdaten in diesem Mandanten.', 403);
            }
            $pdo->prepare('UPDATE customers SET '.implode(',', $sets).' WHERE id=:id')->execute($params);
            \App\Services\CustomerMasterAudit::updated($pdo, 'customer', $id, $id, $actorId ?: null, $masterBefore);
            try { Audit::log('customer.updated', $actorId, 'customer', (string)$id); } catch (Throwable $auditException) { error_log('Customer audit update failed: '.$auditException->getMessage()); }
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
                    $params[':main_customer_number'] = \App\Services\CustomerNumberService::reserveUnique($pdo);
                    $customerData['main_customer_number'] = (string)$params[':main_customer_number'];
                    $pdo->prepare('INSERT INTO customers ('.implode(',', $insertColumns).') VALUES ('.implode(',', $placeholders).')')->execute($params);
                } else {
                    throw $insertException;
                }
            }
            // Die fachliche Insert-ID wird vor dem Audit-Log-Insert im Wrapper gespeichert.
            $id = \App\Services\CustomerNumberService::resolveCreated($pdo, (int)$pdo->lastInsertIdForTable('customers'), (string)($customerData['main_customer_number'] ?? ''), (string)($customerData['name'] ?? ''));
            if ($id <= 0) {
                throw new RuntimeException('Kunde wurde gespeichert, die neue Kunden-ID konnte aber nicht sicher ermittelt werden.');
            }
            \App\Services\CustomerMasterAudit::created($pdo, 'customer', $id, $id, $actorId ?: null);
            try { Audit::log('customer.created', $actorId,'customer',(string)$id, ['name'=>$customerData['name'], 'main_customer_number'=>$customerData['main_customer_number']]); } catch (Throwable $auditException) { error_log('Customer audit create failed: '.$auditException->getMessage()); }
        }
        if ($tenantContext===null && !$canManageSales && $id > 0) { CustomerOfferContactService::fillUnassignedSales($pdo, $id, $input); }
        if ($tenantContext===null && $id > 0 && (\App\Core\DatabaseSchema::hasColumn($pdo, 'customers','default_processor_contact_id') || \App\Core\DatabaseSchema::hasColumn($pdo, 'customers','default_sales_contact_id'))) {
            $defaultSets = [];
            $defaultParams = [':id'=>$id];
            $defaultProcessorId = \App\Services\OfferContactRoleService::isValid($pdo, (int)($input['default_processor_contact_id'] ?? 0), 'processor') ? (int)$input['default_processor_contact_id'] : 0;
            $defaultSalesId = \App\Services\OfferContactRoleService::isValid($pdo, (int)($input['default_sales_contact_id'] ?? 0), 'sales') ? (int)$input['default_sales_contact_id'] : 0;
            if (\App\Core\DatabaseSchema::hasColumn($pdo, 'customers','default_processor_contact_id')) { $defaultSets[] = 'default_processor_contact_id=:default_processor_contact_id'; $defaultParams[':default_processor_contact_id'] = $defaultProcessorId > 0 ? $defaultProcessorId : null; }
            if ($canManageSales && \App\Core\DatabaseSchema::hasColumn($pdo, 'customers','default_sales_contact_id')) { $defaultSets[] = 'default_sales_contact_id=:default_sales_contact_id'; $defaultParams[':default_sales_contact_id'] = $defaultSalesId > 0 ? $defaultSalesId : null; }
            if ($defaultSets) { $pdo->prepare('UPDATE customers SET '.implode(', ', $defaultSets).' WHERE id=:id')->execute($defaultParams); }
        }
        if ($id > 0) {
            \App\Services\CustomerExternalNumberService::saveShippingnet($pdo, $id, null, $shippingnetCustomerNumberPosted, $shippingnetAddressNumberPosted, (string)$customerData['name'], $actorId);
            if ($tlTenantNumbersEnabled && is_array($input['tl_numbers'] ?? null)) {
                // Je Mandant; nur die änderbaren Mandanten werden geschrieben (eigener Mandant, Sysadmin alle).
                $tlTenantNumbers->save($id, null, $input['tl_numbers'], $tlEditableTenants, (string)$customerData['name'], (int)$actorId);
            } elseif (!$tlTenantNumbersEnabled) {
                \App\Services\CustomerExternalNumberService::saveTranslogica($pdo, $id, null, $translogicaCustomerNumberPosted, $translogicaAddressNumberPosted, (string)$customerData['name'], $actorId);
            }
            if($tenantContext===null && $paymentContext===null)\App\Services\CustomerPaymentTermsService::saveDiscountTiers($pdo, $id, $paymentDiscountTiers);
            LoadSecuringService::saveCustomerProfile(
                $pdo,
                $id,
                (string)($input['load_securing_requirements'] ?? ''),
                (array)($files['load_securing_images'] ?? []),
                (array)($input['remove_load_securing_image_ids'] ?? []),
                (int)($actorId ?: 0)
            );
        }
        // Alte TL-Systemnummer nur über das bisherige Einzelfeld pflegen; mit TL-Nummern je Mandant bleibt sie unverändert.
        if (\App\Core\DatabaseSchema::tableExists($pdo, 'customer_system_numbers') && array_key_exists('system_TL', $input)) {
            $numCols = \App\Core\DatabaseSchema::columns($pdo, 'customer_system_numbers');
            foreach(['TL'] as $code){
                $num=trim((string)($input['system_'.$code] ?? ''));
                $pdo->prepare('DELETE FROM customer_system_numbers WHERE customer_id=:cid AND system_code=:code')->execute([':cid'=>$id,':code'=>$code]);
                if($num!==''){
                    $nData=['customer_id'=>$id,'system_code'=>$code,'customer_number'=>$num,'created_by'=>$actorId,'updated_by'=>$actorId];
                    $nCols=[]; $nPh=[]; $nParams=[];
                    foreach($nData as $column=>$value){ if(isset($numCols[$column])){ $nCols[]='`'.$column.'`'; $nPh[]=':'.$column; $nParams[':'.$column]=$value; } }
                    foreach(['created_at','updated_at'] as $ts){ if(isset($numCols[$ts])){ $nCols[]='`'.$ts.'`'; $nPh[]='NOW()'; } }
                    $pdo->prepare('INSERT INTO customer_system_numbers ('.implode(',', $nCols).') VALUES ('.implode(',', $nPh).')')->execute($nParams);
                }
            }
        }
        if ($requestedCustomerId===0 && $newsletterDeliveryId>0 && \App\Core\DatabaseSchema::hasColumn($pdo, 'newsletter_deliveries','customer_id')) {
            try {
                $link=$pdo->prepare('UPDATE newsletter_deliveries SET customer_id=:customer,customer_linked_at=NOW(),customer_linked_by=:user,updated_at=NOW() WHERE id=:delivery AND customer_id IS NULL');
                $link->execute([':customer'=>$id,':user'=>$actorId ?: null,':delivery'=>$newsletterDeliveryId]);
                Audit::log('newsletter.delivery_customer_created',$actorId,'newsletter_delivery',(string)$newsletterDeliveryId,['customer_id'=>$id]);
            } catch (Throwable $newsletterLinkException) { error_log('Newsletter delivery customer link failed: '.$newsletterLinkException->getMessage()); }
        }
        if($paymentContext!==null)$paymentStore->save($paymentContext,$id,$paymentData['payment_terms_days'],$paymentData['invoice_cycle'],$paymentDiscountTiers);
        if($tenantContext===null && $id>0)\App\Tenancy\TenantLegacyCustomerMirror::sync($pdo,[$id]);
        if($tenantContext!==null)$relation->save($tenantContext,$id,$tenantData,$paymentDiscountTiers);
        if ($customerSaveOwnsTransaction && $pdo->inTransaction()) { $pdo->commit(); }
        if ($requestedCustomerId===0 && $newsletterDeliveryId>0) { unset($state['customer_form_newsletter_delivery_id']); }
        } catch (Throwable $saveException) {
            if ($customerSaveOwnsTransaction && $pdo->inTransaction()) { $pdo->rollBack(); }
            if ($paymentContext!==null && (int)$saveException->getCode()===409) {
                $state['customer_form_recovery']=self::recovery($requestedCustomerId,$customerData+$tenantData+$paymentData,$input);
                $state['customer_upload_error']=$saveException->getMessage();
                return ['redirect'=>$requestedCustomerId>0?'/system/customers/edit?id='.$requestedCustomerId.'&error=payment-conflict#customer-edit-register':'/system/customers/create?error=payment-conflict#customer-edit-register'];
            }
            if(in_array((int)$saveException->getCode(),[403,404,409],true))throw $saveException;
            $errorReference = 'CUSTOMER-'.date('Ymd-His').'-'.substr(bin2hex(random_bytes(4)), 0, 8);
            error_log($errorReference.' customer save failed: '.$saveException->getMessage().' in '.$saveException->getFile().':'.$saveException->getLine());
            $state['customer_form_recovery'] = [
                'customer_id'=>$requestedCustomerId,
                'customer'=>$customerData+($tenantData??[])+($paymentData??[]),
                'system_TL'=>(string)($input['system_TL'] ?? ''),
                'tl_numbers'=>is_array($input['tl_numbers'] ?? null) ? $input['tl_numbers'] : null,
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
            $state['customer_upload_error'] = ($allowSpecificMessage ? $safeMessage.' ' : 'Das Unternehmen konnte nicht gespeichert werden. ').'Fehlerreferenz: '.$errorReference;
            return ['redirect'=>$requestedCustomerId > 0 ? '/system/customers/edit?id='.$requestedCustomerId.'&error=save' : '/system/customers/create?error=save'];
        }
        if ($id > 0) {
            $tabTargets = ['master'=>'customer-edit-master', 'register'=>'customer-edit-register', 'relationships'=>'customer-company-hierarchy', 'offers'=>'customer-edit-offers', 'logistics'=>'customer-edit-logistics', 'status'=>'customer-edit-status', 'access'=>'customer-edit-access'];
            $tab = is_string($input['customer_form_tab'] ?? null) ? $input['customer_form_tab'] : '';
            $fragment = isset($tabTargets[$tab]) ? '#'.$tabTargets[$tab] : '';
            return ['redirect'=>'/system/customers/edit?id='.$id.'&saved=1'.$fragment];
        }
        return ['redirect'=>'/system/customers?saved=1'];
    }
    $orderPackageOptions = \App\Services\LoadEquipmentCatalogService::labels($pdo) + ['crate'=>'Kiste','bundle'=>'Bund','custom'=>'Sonderformat'];
    $parentCompanyId = (int)($customer['parent_customer_id'] ?? 0);
    $parentCompany = $parentCompanyId > 0 ? CustomerHierarchyService::find($pdo, $parentCompanyId) : [];
    $customerDefaultProcessorOptions = $tenantContext!==null?$relation->contactOptions($tenantContext['tenant'],'processor'):OfferContactRoleService::options($pdo, 'processor');
    $customerDefaultSalesOptions = $tenantContext!==null?$relation->contactOptions($tenantContext['tenant'],'sales'):OfferContactRoleService::options($pdo, 'sales');
    $customerTypeInstalled = CustomerTypeService::installed($pdo) && isset(\App\Core\DatabaseSchema::cachedColumns($pdo, 'customers')['customer_type_code']);
    $customerTypeOptions = CustomerTypeService::options($customer['customer_type_code'] ?? null, $pdo);
    $customerNumberPreview = !$id ? CustomerNumberService::preview($pdo) : '';
    $requestAccessCode = (string)($customerRequestAccess['code'] ?? '');
    $orderAccessCode = (string)($customerOrderAccess['code'] ?? '');
    $requestAccessUrl = $requestAccessCode !== '' ? CustomerAccessUrlService::url($pdo, $server, $requestAccessCode) : '';
    $orderAccessUrl = $orderAccessCode !== '' ? CustomerAccessUrlService::url($pdo, $server, $orderAccessCode) : '';
    $addressDuplicates = is_array($state['customer_address_duplicates'] ?? null) ? $state['customer_address_duplicates'] : [];
    unset($state['customer_address_duplicates']);
    $bookingLinkInstalled=\App\Core\DatabaseSchema::hasColumn($pdo,'customers',CustomerTimeSlotBookingLinks::FIELD);
    $documentFormSettingsInstalled=CustomerDocumentOrderFormSettings::ready($pdo);
    $offerDeliveryPreferenceInstalled=\App\Core\DatabaseSchema::hasColumn($pdo,'customers',CustomerOfferDeliveryPreference::FIELD);
    $data = get_defined_vars();
    $data['canManageSales'] = $canManageSales || ($id > 0 && ($tenantContext!==null?(int)($customer['default_sales_contact_id']??0):SalesAssignmentService::customerSalesId($pdo, $id)) === 0);
    unset($data['pdo'], $data['state'], $data['files'], $data['server']);
    return ['data'=>$data];
    }

    private static function recovery(int $id, array $customer, array $input): array
    {
        return [
            'customer_id'=>$id, 'customer'=>$customer,
            'system_TL'=>(string)($input['system_TL'] ?? ''),
            'shippingnet_customer_number'=>(string)($input['shippingnet_customer_number'] ?? ''),
            'shippingnet_address_number'=>(string)($input['shippingnet_address_number'] ?? ''),
            'translogica_address_number'=>(string)($input['translogica_address_number'] ?? ''),
            'payment_discount_tiers'=>array_map(static fn($days,$percent): array => ['days'=>$days,'discount_percent'=>$percent], (array)($input['payment_discount_days'] ?? []), (array)($input['payment_discount_percent'] ?? [])),
        ];
    }

    public static function validCreationSalesSelection(PDO $pdo, mixed $selection): bool
    {
        if (!is_int($selection) && !is_string($selection)) { return false; }
        if (!preg_match('/^(0|[1-9][0-9]*)$/D', (string)$selection)) { return false; }
        $contactId = filter_var($selection, FILTER_VALIDATE_INT, ['options'=>['min_range'=>0]]);
        if ($contactId === false) { return false; }
        return $contactId === 0 || OfferContactRoleService::isValid($pdo, $contactId, 'sales');
    }

}
