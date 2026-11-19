<?php

namespace App\Services;

use App\Admin\Layout;
use App\Core\Database;
use App\Views\ViewRenderer;
use Throwable;

final class PublicRequestService
{
    public function __construct(
        private readonly ViewRenderer $views = new ViewRenderer(),
        private readonly PublicRequestValidationService $validation = new PublicRequestValidationService()
    ) {}

    public function handle(): void
    {
    $path = parse_url((string)($_SERVER['REQUEST_URI'] ?? '/anfrage'), PHP_URL_PATH) ?: '/anfrage';
    header('Cache-Control: private, no-store, no-cache, must-revalidate');
    header('Pragma: no-cache');
    header('Referrer-Policy: no-referrer');
    $pdo = Database::pdo();
    \App\Services\LeadSchemaService::ensure($pdo);
    \App\Services\PublicRequestRepository::ensureSchema($pdo);
    \App\Services\CustomerAccessSchemaService::ensure($pdo);
    \App\Services\CustomerAddressSchemaService::ensure($pdo);
    $publicRequestPath = $path === '/request' ? '/request' : '/anfrage';
    if (isset($_GET['reset_customer'])) {
        \App\Http\CustomerAccessSession::clear($_SESSION);
        redirect($publicRequestPath);
    }
    $hasExplicitAccessCode = array_key_exists('customer_access_code', $_POST) || array_key_exists('code', $_GET);
    $explicitAccessCode = trim((string)($_POST['customer_access_code'] ?? $_GET['code'] ?? ''));
    $accessCodeInput = $hasExplicitAccessCode ? $explicitAccessCode : \App\Http\CustomerAccessSession::code($_SESSION);
    $accessContext = null;
    $accessError = '';
    if ($accessCodeInput !== '') {
        $markAccessUsed = $hasExplicitAccessCode && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET';
        $accessContext = \App\Services\CustomerAccessService::resolve($pdo, $accessCodeInput, $markAccessUsed);
        if ($accessContext) {
            \App\Http\CustomerAccessSession::store($_SESSION, (string)$accessContext['code']);
        } else {
            \App\Http\CustomerAccessSession::clear($_SESSION);
            if ($hasExplicitAccessCode) { $accessError = 'Der Kundencode ist ungültig, deaktiviert oder abgelaufen.'; }
            $accessCodeInput = '';
        }
    } elseif ($hasExplicitAccessCode) {
        \App\Http\CustomerAccessSession::clear($_SESSION);
    }
    $accessCustomerId = (int)($accessContext['customer_id'] ?? 0);
    $accessContacts = is_array($accessContext['contacts'] ?? null) ? $accessContext['contacts'] : [];
    $accessAddresses = is_array($accessContext['addresses'] ?? null) ? $accessContext['addresses'] : [];
    $isOrderAccess = (string)($accessContext['access_type'] ?? 'request') === 'order';
    $orderServiceOptions = \App\Services\PublicRequestFormatter::serviceOptions();
    $orderPackageOptions = \App\Services\LoadEquipmentCatalogService::labels(\App\Core\Database::pdo()) + ['crate'=>'Kiste','bundle'=>'Bund','custom'=>'Sonderformat'];
    $orderAllowedServiceCodes = $isOrderAccess ? \App\Services\CustomerOrderAccessPolicy::allowed($accessContext['allowed_service_types'] ?? null,$orderServiceOptions) : array_keys($orderServiceOptions);
    $orderAllowedPackageCodes = $isOrderAccess ? \App\Services\CustomerOrderAccessPolicy::allowed($accessContext['allowed_package_types'] ?? null,$orderPackageOptions) : array_keys($orderPackageOptions);
    $orderAllowsDangerousGoods = !$isOrderAccess || (int)($accessContext['allow_dangerous_goods'] ?? 1) === 1;
    $orderDefaultStackable = $isOrderAccess ? \App\Services\CustomerOrderAccessPolicy::stackable($accessContext['default_stackable'] ?? null) : null;
    $configuredDeliveryInputMode = (string)($accessContext['delivery_input_mode'] ?? 'time_window');
    $deliveryInputMode = in_array($configuredDeliveryInputMode, ['time_window','price_list','both'], true) ? $configuredDeliveryInputMode : 'time_window';
    $customerPriceList = null;
    $customerPriceListItems = [];
    if ($accessContext && $deliveryInputMode !== 'time_window') {
        $priceSelection = CustomerPriceListService::activeSelection($pdo, (int)($accessContext['price_list_id'] ?? 0), $accessCustomerId);
        if ($priceSelection) { $customerPriceList = $priceSelection['list']; $customerPriceListItems = $priceSelection['items']; }
        else { $deliveryInputMode = 'time_window'; }
    }
    $findAccessAddress = static function(array $addresses, int $addressId): ?array {
        foreach ($addresses as $addressRow) { if ((int)($addressRow['id'] ?? -1) === $addressId) { return $addressRow; } }
        return null;
    };
    $orderPickupAddress = $isOrderAccess ? $findAccessAddress($accessAddresses, (int)($accessContext['pickup_address_id'] ?? -1)) : null;
    $orderDeliveryAddress = $isOrderAccess ? $findAccessAddress($accessAddresses, (int)($accessContext['delivery_address_id'] ?? -1)) : null;
    $accessSelectedContactId = (int)($_POST['customer_contact_id'] ?? 0);
    if ($accessContext && $accessSelectedContactId > 0) {
        $validSelected = false;
        foreach ($accessContacts as $accessContactRow) { if ((int)$accessContactRow['id'] === $accessSelectedContactId) { $validSelected = true; break; } }
        if (!$validSelected) { $accessSelectedContactId = 0; }
    }
    if ($accessContext && $accessSelectedContactId < 1 && ((($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') || $isOrderAccess)) {
        foreach ($accessContacts as $accessContactRow) { if (!empty($accessContactRow['is_primary'])) { $accessSelectedContactId = (int)$accessContactRow['id']; break; } }
        if ($accessSelectedContactId < 1 && count($accessContacts) === 1) { $accessSelectedContactId = (int)$accessContacts[0]['id']; }
    }
    $baseUrl = rtrim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'app_base_url','https://weconnect.wenzel-logistics.com'), '/');
    $logoUrl = '/asset/portal-logo';
    $requestLogoHeight = 88;
    $requestLogoHeightMobile = 58;
    try {
        $st = $pdo->query("SELECT setting_key, setting_value FROM design_settings WHERE setting_key IN ('public_request_logo_height','public_request_logo_height_mobile')");
        foreach (($st ? $st->fetchAll() : []) as $r) {
            if (($r['setting_key'] ?? '') === 'public_request_logo_height') { $requestLogoHeight = max(48, min(180, (int)$r['setting_value'])); }
            if (($r['setting_key'] ?? '') === 'public_request_logo_height_mobile') { $requestLogoHeightMobile = max(36, min(120, (int)$r['setting_value'])); }
        }
    } catch (Throwable) {}
    $publicDesign = Layout::settings();
    $validCssColor = static function(mixed $value, string $fallback): string {
        $value = trim((string)$value);
        return preg_match('/^#[0-9a-fA-F]{6}$/', $value) === 1 ? $value : $fallback;
    };
    $requestPrimary = $validCssColor($publicDesign['color_primary'] ?? '', '#82BC21');
    $requestDark = $validCssColor($publicDesign['color_background_dark'] ?? '', '#111429');
    $requestLight = $validCssColor($publicDesign['color_background_light'] ?? '', '#F5F5F5');
    $requestText = $validCssColor($publicDesign['color_text'] ?? '', '#000000');
    $requestFont = preg_replace('/[^a-zA-Z0-9 _-]/', '', (string)($publicDesign['font_family'] ?? 'Montserrat')) ?: 'Montserrat';
        if (isset($_GET['success'])) {
            $countryOptions = CountryCatalogService::options($pdo, true);
        echo $this->views->render('public-request', get_defined_vars());
            return;
        }
    $errors=[];
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $v=function(string $k,string $default=''): string { return trim((string)($_POST[$k] ?? $default)); };
        if ($v('_website') !== '') { http_response_code(400); exit('Ungültige Anfrage.'); }
        $submittedRequestKind = $v('request_kind');
        $requestKind = in_array($submittedRequestKind, ['request', 'order'], true) ? $submittedRequestKind : '';
        $requestKindLabel = $requestKind !== '' ? \App\Services\PublicRequestFormatter::kindLabel($requestKind) : '';
        $timeWindow=function(string $prefix) use ($v): string {
            $from=$v($prefix.'_time_from');
            $to=$v($prefix.'_time_to');
            $details=$v($prefix.'_time_details');
            $range=($from !== '' && $to !== '') ? $from.'-'.$to : ($from !== '' ? 'ab '.$from : ($to !== '' ? 'bis '.$to : ''));
            return trim($range.($range !== '' && $details !== '' ? ' · ' : '').$details);
        };
        $deliveryAvisoType = PublicRequestTransitTimeService::normalizeAvisoType($v('delivery_aviso_type'), !empty($_POST['delivery_aviso_requested']));
        $deliveryDateMode = $isOrderAccess && in_array($v('delivery_date_mode'), ['regular','specific'], true) ? $v('delivery_date_mode') : ($isOrderAccess ? '' : 'specific');
        $data=[
            'request_kind'=>$requestKind,
            'goods_return'=>(($_POST['goods_return'] ?? '') === '1') ? 1 : 0,
            'customer_id'=>$accessCustomerId > 0 ? $accessCustomerId : null,
            'customer_contact_id'=>$accessSelectedContactId > 0 ? $accessSelectedContactId : null,
            'company_name'=>$v('company_name'),'contact_name'=>$v('contact_name'),'email'=>$v('email'),'phone'=>$v('phone'),'street'=>$v('street'),'zip'=>$v('zip'),'city'=>$v('city'),'country_code'=>$v('country_code','AT'),'uid_number'=>$v('uid_number'),
            'service_type'=>$v('service_type'),'pickup_company'=>$v('pickup_company'),'pickup_street'=>$v('pickup_street'),'pickup_zip'=>$v('pickup_zip'),'pickup_city'=>$v('pickup_city'),'pickup_country'=>$v('pickup_country','AT'),'pickup_equipment'=>$v('pickup_equipment'),'pickup_date'=>$v('pickup_date')?:null,'pickup_time_window'=>$timeWindow('pickup'),
            'delivery_customer_type'=>in_array($v('delivery_customer_type','company'), ['company','private'], true) ? $v('delivery_customer_type','company') : 'company','delivery_company'=>$v('delivery_company'),'delivery_phone'=>$v('delivery_phone'),'delivery_aviso_requested'=>$deliveryAvisoType !== PublicRequestTransitTimeService::AVISO_NONE ? 1 : 0,'delivery_aviso_type'=>$deliveryAvisoType,'delivery_street'=>$v('delivery_street'),'delivery_zip'=>$v('delivery_zip'),'delivery_city'=>$v('delivery_city'),'delivery_country'=>$v('delivery_country','AT'),'delivery_equipment'=>$v('delivery_equipment'),'delivery_date_mode'=>$deliveryDateMode,'delivery_date'=>$deliveryDateMode === 'regular' ? null : ($v('delivery_date')?:null),'delivery_time_window'=>$timeWindow('delivery'),
            'package_count'=>max(1,(int)($_POST['package_count'] ?? 1)),'package_type'=>$v('package_type'),'weight_kg'=>(float)str_replace(',','.',$v('weight_kg','0')),'stackable'=>$v('stackable'),'dangerous_goods'=>!empty($_POST['dangerous_goods'])?1:0,
            'length_cm'=>$v('length_cm')!==''?(float)str_replace(',','.',$v('length_cm')):null,'width_cm'=>$v('width_cm')!==''?(float)str_replace(',','.',$v('width_cm')):null,'height_cm'=>$v('height_cm')!==''?(float)str_replace(',','.',$v('height_cm')):null,'loading_meter'=>$v('loading_meter')!==''?(float)str_replace(',','.',$v('loading_meter')):null,'volume_m3'=>$v('volume_m3')!==''?(float)str_replace(',','.',$v('volume_m3')):null,'goods_value'=>$v('goods_value')!==''?(float)str_replace(',','.',$v('goods_value')):null,
            'goods_description'=>$v('goods_description'),'frequency'=>$v('frequency'),'target_price'=>$v('target_price'),'current_forwarder'=>$v('current_forwarder'),'notes'=>$v('notes'),'privacy_accepted'=>!empty($_POST['privacy_accepted'])?1:0,'phone_contact_requested'=>$requestKind === 'order' ? 0 : (!empty($_POST['phone_contact_requested'])?1:0),
            'remote_ip'=>(string)($_SERVER['REMOTE_ADDR'] ?? ''),'user_agent'=>substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''),0,255),
            'delivery_input_mode'=>$deliveryInputMode,
        ];
        if ($isOrderAccess) {
            $orderContact = null;
            foreach ($accessContacts as $accessContactRow) { if ((int)($accessContactRow['id'] ?? 0) === $accessSelectedContactId) { $orderContact = $accessContactRow; break; } }
            $orderContactName = $orderContact ? trim((string)($orderContact['title'] ?? '').' '.(string)($orderContact['first_name'] ?? '').' '.(string)($orderContact['last_name'] ?? '')) : '';
            $data = array_replace($data, [
                'request_kind'=>'order',
                'company_name'=>(string)($accessContext['name'] ?? ''),
                'contact_name'=>$orderContactName !== '' ? $orderContactName : (string)($accessContext['name'] ?? 'Kunde'),
                'email'=>(string)(($orderContact['email'] ?? '') ?: ($accessContext['email'] ?? '')),
                'phone'=>(string)(($orderContact['phone'] ?? '') ?: ($orderContact['mobile'] ?? '') ?: ($accessContext['phone'] ?? '')),
                'street'=>(string)($accessContext['street'] ?? ''),
                'zip'=>(string)($accessContext['zip'] ?? ''),
                'city'=>(string)($accessContext['city'] ?? ''),
                'country_code'=>(string)($accessContext['country_code'] ?? 'AT'),
                'uid_number'=>(string)($accessContext['uid_number'] ?? ''),
                'pickup_company'=>(string)($orderPickupAddress['name'] ?? ''),
                'pickup_street'=>(string)($orderPickupAddress['street'] ?? ''),
                'pickup_zip'=>(string)($orderPickupAddress['zip'] ?? ''),
                'pickup_city'=>(string)($orderPickupAddress['city'] ?? ''),
                'pickup_country'=>(string)($orderPickupAddress['country_code'] ?? 'AT'),
                'pickup_equipment'=>\App\Services\PublicRequestFormatter::equipmentNormalize((string)($orderPickupAddress['default_delivery_equipment'] ?? '')),
                'pickup_time_from'=>\App\Services\PublicRequestFormatter::quarterTimeNormalize((string)($orderPickupAddress['default_loading_time_from'] ?? '')),
                'pickup_time_to'=>\App\Services\PublicRequestFormatter::quarterTimeNormalize((string)($orderPickupAddress['default_loading_time_to'] ?? '')),
                'delivery_customer_type'=>'company',
                'delivery_company'=>(string)($orderDeliveryAddress['name'] ?? ''),
                'delivery_street'=>(string)($orderDeliveryAddress['street'] ?? ''),
                'delivery_zip'=>(string)($orderDeliveryAddress['zip'] ?? ''),
                'delivery_city'=>(string)($orderDeliveryAddress['city'] ?? ''),
                'delivery_country'=>(string)($orderDeliveryAddress['country_code'] ?? 'AT'),
                'delivery_equipment'=>\App\Services\PublicRequestFormatter::equipmentNormalize((string)($orderDeliveryAddress['default_delivery_equipment'] ?? '')),
                'delivery_time_from'=>\App\Services\PublicRequestFormatter::quarterTimeNormalize((string)($orderDeliveryAddress['default_loading_time_from'] ?? '')),
                'delivery_time_to'=>\App\Services\PublicRequestFormatter::quarterTimeNormalize((string)($orderDeliveryAddress['default_loading_time_to'] ?? '')),
                'privacy_accepted'=>1,
                'phone_contact_requested'=>0,
            ]);
            $requestKind = 'order';
            $requestKindLabel = \App\Services\PublicRequestFormatter::kindLabel('order');
            $data['loading_meter']=null;
            $data['volume_m3']=null;
            if (!$orderAllowsDangerousGoods) { $data['dangerous_goods']=0; }
        }
        $loadItemResult = PublicRequestLoadItemService::normalize($_POST, $orderAllowedPackageCodes, $orderAllowsDangerousGoods, $orderDefaultStackable);
        $errors = array_merge($errors, $loadItemResult['errors']);
        PublicRequestLoadItemService::applyLegacyTotals($data, $loadItemResult['items']);
        $data['selected_services'] = CustomerPriceListService::selectedSnapshots($customerPriceListItems, $_POST['price_list_item_ids'] ?? []);
        if ($customerPriceList) {
            $data['price_list_id'] = (int)$customerPriceList['id'];
            $data['price_list_version'] = (int)$customerPriceList['version_no'];
            $data['selected_service_total'] = array_sum(array_column($data['selected_services'], 'line_total'));
            $data['selected_service_currency'] = (string)$customerPriceList['currency'];
        }
        $errors = array_merge($errors, $this->validation->validate($data, $isOrderAccess, $orderPickupAddress, $orderDeliveryAddress, $orderAllowedServiceCodes, $orderAllowedPackageCodes, $requestKind, $deliveryDateMode, $_POST));
        $driverPhotos = [];
        try {
            $driverPhotos = PublicRequestDriverPhotoService::fromUploads($_FILES['driver_photos'] ?? []);
            $data['driver_photo_names'] = array_column($driverPhotos, 'name');
        } catch (\DomainException $exception) {
            $errors[] = $exception->getMessage();
        } catch (Throwable $exception) {
            error_log('public request photo validation failed: '.$exception->getMessage());
            $errors[] = 'Die Fotos konnten nicht verarbeitet werden. Bitte später erneut versuchen.';
        }
        if(!$errors){
            try{
                $created = PublicRequestRepository::create($pdo, $data, $requestKind, $requestKindLabel, $accessCustomerId, $accessSelectedContactId, $_FILES['attachments'] ?? null, driverPhotos: $driverPhotos);
                $token = $created['token'];
                $leadId = $created['lead_id'];
            }catch(Throwable $e){$errors[]='Die Anfrage konnte nicht gespeichert werden. Bitte später erneut versuchen.';error_log('public request failed: '.$e->getMessage());}
            if(!$errors){
                $internalTo=PublicRequestSettingsService::internalRecipient($requestKind);
                $leadUrl=$baseUrl.'/system/leads/show?id='.(int)($leadId ?? 0);
                $map=['{request.token}'=>$token,'{request.kind}'=>$requestKindLabel,'{lead.url}'=>$leadUrl,'{customer.name}'=>$data['company_name'],'{customer.contact_name}'=>$data['contact_name'],'{customer.email}'=>$data['email'],'{customer.phone}'=>$data['phone'],'{request.service}'=>\App\Services\PublicRequestFormatter::serviceLabel($data['service_type'])];
                $map += MailCompanyVariableService::values($pdo);
                $archiveBcc=trim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'offer_mail_archive_bcc',''));
                if($internalTo!==''){
                    $sub=strtr((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'public_request_internal_subject','Neue {request.kind}: {customer.name}'),$map);
                    $body=\App\Services\PublicRequestMailService::internalHtml($data,$token,$leadUrl);
                    \App\Services\PublicRequestMailService::sendNotification($pdo, (int)($leadId ?? 0), 'internal', $internalTo, $sub, $body, $archiveBcc, (string)$data['email']);
                } else {
                    error_log('public request internal mail skipped for lead '.(int)($leadId ?? 0).': internal recipient is empty');
                }
                if (filter_var((string)$data['email'], FILTER_VALIDATE_EMAIL)) {
                    $custSub=strtr((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'public_request_customer_subject','Ihre {request.kind} bei Wenzel Logistics – {request.token}'),$map);
                    $custBody=\App\Services\PublicRequestMailService::customerHtml($data,$token);
                    \App\Services\PublicRequestMailService::sendNotification($pdo, (int)($leadId ?? 0), 'customer', (string)$data['email'], $custSub, $custBody, $archiveBcc);
                }
                redirect('/anfrage?success='.rawurlencode($token));
            }
        }
    }
        if ($errors && !empty($_FILES['driver_photos']['name'][0])) {
            $errors[] = 'Bitte die Fotos für Fahrerinstruktionen nach der Korrektur erneut auswählen.';
        }
    $accessPrefill = [];
    if ($accessContext) {
        $accessPrefill = [
            'customer_access_code'=>(string)$accessContext['code'],
            'customer_contact_id'=>$accessSelectedContactId,
            'company_name'=>(string)($accessContext['name'] ?? ''),
            'uid_number'=>(string)($accessContext['uid_number'] ?? ''),
            'street'=>(string)($accessContext['street'] ?? ''),
            'zip'=>(string)($accessContext['zip'] ?? ''),
            'city'=>(string)($accessContext['city'] ?? ''),
            'country_code'=>(string)($accessContext['country_code'] ?? 'AT'),
            'phone'=>(string)($accessContext['phone'] ?? ''),
            'email'=>(string)($accessContext['email'] ?? ''),
            'delivery_equipment'=>\App\Services\PublicRequestFormatter::equipmentNormalize((string)($accessContext['default_delivery_equipment'] ?? '')),
        ];
        if ($isOrderAccess && $orderPickupAddress && $orderDeliveryAddress) {
            $accessPrefill = array_replace($accessPrefill, [
                'request_kind'=>'order',
                'pickup_company'=>(string)($orderPickupAddress['name'] ?? ''),
                'pickup_street'=>(string)($orderPickupAddress['street'] ?? ''),
                'pickup_zip'=>(string)($orderPickupAddress['zip'] ?? ''),
                'pickup_city'=>(string)($orderPickupAddress['city'] ?? ''),
                'pickup_country'=>(string)($orderPickupAddress['country_code'] ?? 'AT'),
                'pickup_time_from'=>\App\Services\PublicRequestFormatter::quarterTimeNormalize((string)($orderPickupAddress['default_loading_time_from'] ?? '')),
                'pickup_time_to'=>\App\Services\PublicRequestFormatter::quarterTimeNormalize((string)($orderPickupAddress['default_loading_time_to'] ?? '')),
                'delivery_company'=>(string)($orderDeliveryAddress['name'] ?? ''),
                'delivery_street'=>(string)($orderDeliveryAddress['street'] ?? ''),
                'delivery_zip'=>(string)($orderDeliveryAddress['zip'] ?? ''),
                'delivery_city'=>(string)($orderDeliveryAddress['city'] ?? ''),
                'delivery_country'=>(string)($orderDeliveryAddress['country_code'] ?? 'AT'),
                'delivery_time_from'=>\App\Services\PublicRequestFormatter::quarterTimeNormalize((string)($orderDeliveryAddress['default_loading_time_from'] ?? '')),
                'delivery_time_to'=>\App\Services\PublicRequestFormatter::quarterTimeNormalize((string)($orderDeliveryAddress['default_loading_time_to'] ?? '')),
                'stackable'=>$orderDefaultStackable ?? '',
            ]);
        }
        foreach ($accessContacts as $accessContactRow) {
            if ((int)$accessContactRow['id'] !== $accessSelectedContactId) { continue; }
            $accessPrefill['contact_name'] = trim((string)($accessContactRow['title'] ?? '').' '.(string)($accessContactRow['first_name'] ?? '').' '.(string)($accessContactRow['last_name'] ?? ''));
            $accessPrefill['email'] = (string)($accessContactRow['email'] ?? $accessPrefill['email']);
            $accessPrefill['phone'] = (string)(($accessContactRow['phone'] ?? '') ?: ($accessContactRow['mobile'] ?? $accessPrefill['phone']));
            break;
        }
    }
    $old=array_merge(['request_kind'=>'','delivery_customer_type'=>'company','delivery_date_mode'=>''], $accessPrefill, $_POST ?? []);
    $splitTimeWindow=function(string $prefix) use (&$old): void {
        if (($old[$prefix.'_time_from'] ?? '') !== '' || ($old[$prefix.'_time_to'] ?? '') !== '' || ($old[$prefix.'_time_details'] ?? '') !== '' || trim((string)($old[$prefix.'_time_window'] ?? '')) === '') { return; }
        $window=trim((string)$old[$prefix.'_time_window']);
        $parts=preg_split('/\s*·\s*/u', $window, 2);
        $range=trim((string)($parts[0] ?? ''));
        $old[$prefix.'_time_details']=trim((string)($parts[1] ?? ''));
        if (preg_match('/^(\d{1,2}:\d{2})\s*-\s*(\d{1,2}:\d{2})$/', $range, $m)) { $old[$prefix.'_time_from']=$m[1]; $old[$prefix.'_time_to']=$m[2]; return; }
        if (preg_match('/^ab\s+(\d{1,2}:\d{2})$/i', $range, $m)) { $old[$prefix.'_time_from']=$m[1]; return; }
        if (preg_match('/^bis\s+(\d{1,2}:\d{2})$/i', $range, $m)) { $old[$prefix.'_time_to']=$m[1]; return; }
        $old[$prefix.'_time_details']=trim($window);
    };
    $splitTimeWindow('pickup');
    $splitTimeWindow('delivery');
    $publicPackageTypes = [];
    try {
        if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'freight_pallet_types')) {
            $packageTypeStmt = $pdo->query('SELECT code,name,length_cm,width_cm FROM freight_pallet_types WHERE is_active=1 ORDER BY sort_order,name,code');
            $publicPackageTypes = $packageTypeStmt ? ($packageTypeStmt->fetchAll() ?: []) : [];
        }
    } catch (Throwable) { $publicPackageTypes = []; }
    if (!$publicPackageTypes) {
        $publicPackageTypes = [
            ['code'=>'euro_pallet','name'=>'Europalette 120 × 80 cm','length_cm'=>120,'width_cm'=>80],
            ['code'=>'one_way_pallet','name'=>'Einwegpalette','length_cm'=>null,'width_cm'=>null],
            ['code'=>'half_pallet','name'=>'Eurohalbpalette 80 × 60 cm','length_cm'=>80,'width_cm'=>60],
            ['code'=>'box_pallet','name'=>'Gitterbox','length_cm'=>null,'width_cm'=>null],
            ['code'=>'carton','name'=>'Karton / Paket','length_cm'=>null,'width_cm'=>null],
            ['code'=>'custom','name'=>'Sondermaß','length_cm'=>null,'width_cm'=>null],
        ];
    }
    $knownPublicPackageCodes = array_column($publicPackageTypes, 'code');
    foreach ([['code'=>'crate','name'=>'Kiste','length_cm'=>null,'width_cm'=>null],['code'=>'bundle','name'=>'Bund','length_cm'=>null,'width_cm'=>null],['code'=>'custom','name'=>'Sonderformat','length_cm'=>null,'width_cm'=>null]] as $extraPackageType) {
        if (!in_array($extraPackageType['code'], $knownPublicPackageCodes, true)) { $publicPackageTypes[] = $extraPackageType; }
    }
    if ($isOrderAccess) {
        $publicPackageTypes=array_values(array_filter($publicPackageTypes,static fn(array $row): bool => in_array((string)($row['code'] ?? ''),$orderAllowedPackageCodes,true)));
        if (!$publicPackageTypes) {
            foreach ($orderAllowedPackageCodes as $packageCode) { if (isset($orderPackageOptions[$packageCode])) { $publicPackageTypes[]=['code'=>$packageCode,'name'=>$orderPackageOptions[$packageCode],'length_cm'=>null,'width_cm'=>null]; } }
        }
        $orderServiceOptions=array_intersect_key($orderServiceOptions,array_flip($orderAllowedServiceCodes));
    }
    // Nutzerauftrag 11.11.2026: Lademittel-Auswahlen alphabetisch.
    $publicPackageTypes = \App\Services\LoadUnitOptionOrder::sortRows($publicPackageTypes);
        $countryOptions = CountryCatalogService::options($pdo, true);
        echo $this->views->render('public-request', get_defined_vars());
    }
}
