<?php
declare(strict_types=1);
// Database-free fixture with synthetic customer data for form layout and value regression.
require __DIR__.'/../../app/bootstrap.php';
function page_back_action(string $href, string $label='Zurück'): void {
    $GLOBALS['wenzel_page_header_aside_html']=\App\Admin\Ui::button($label,$href,'secondary','arrow-left',['class'=>'wc-page-header__back']);
}
function page_start(string $title, string $subtitle='', bool $compact=false, ?string $kicker=null): void {
    echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
    foreach (['vendor/uikit/uikit.min.css','assets/admin/admin-pro.css','assets/admin/offer-pane.css','assets/design-system/wc-design-system.css','assets/admin/company-picker.css','assets/admin/country-select.css'] as $asset) echo '<link rel="stylesheet" href="/'.$asset.'">';
    echo '</head><body class="wc-design-system"><main class="uk-container w-container"><header class="w-page-hero wc-page-header"><div class="wc-page-header__content"><div class="w-page-kicker wc-page-header__kicker">'.e($kicker ?? 'Kunden').'</div><h1 class="w-page-title wc-page-header__title">'.e($title).'</h1><p class="w-page-subtitle wc-page-header__subtitle">'.e($subtitle).'</p></div><div class="wc-page-header__actions w-page-header-aside">'.$GLOBALS['wenzel_page_header_aside_html'].'</div></header>';
}
function page_end(): void { echo '</main><script src="/assets/admin/offer-pane.js"></script><script src="/vendor/uikit/uikit.min.js"></script><script src="/assets/admin/row-link.js"></script></body></html>'; }
function selected(mixed $a, mixed $b): string { return (string)$a === (string)$b ? ' selected' : ''; }
function checked(bool $value): string { return $value ? ' checked' : ''; }
$id = ($_GET['scenario'] ?? '') === 'new' ? 0 : 42;
$newsletterDeliveryId = 0;
$customer = ['name'=>'Testunternehmen mit langer Firmenbezeichnung und internationalen Niederlassungen GmbH', 'status'=>'active', 'main_customer_number'=>'K00042', 'street'=>'Lange Teststraße 123', 'street_addition'=>'Tor 4 – Warenannahme im hinteren Gebäudetrakt', 'zip'=>'00123', 'city'=>'Testort', 'country_code'=>'AT', 'uid_absence_reason'=>'', 'default_delivery_equipment'=>'ramp', 'default_loading_schedule_json'=>'{"mon":[{"from":"08:00","to":"12:00"},{"from":"13:00","to":"16:30"}]}', 'default_loading_time_from'=>'08:00', 'default_loading_time_to'=>'16:30', 'default_loading_note'=>str_repeat('Freitags nur nach Voranmeldung. ', 6)];
$customer['lvs_prohibited_customer'] = 1;
$customer['svs_prohibited_customer'] = 0;
$customer += ['legal_name'=>'Testunternehmen GmbH', 'uid_number'=>'ATU12345678', 'company_register_number'=>'123456a', 'zvr_number'=>'123456789', 'industry'=>'Transport', 'bmd_debitor_number'=>'000123', 'payment_terms_days'=>'30', 'invoice_cycle'=>'14', 'financial_data_source'=>'Jahresabschluss 2025', 'general_info'=>str_repeat('Unternehmensprofil mit mehreren internationalen Standorten. ', 8), 'financial_data'=>str_repeat('Dokumentierte Finanzdaten mit Quelle und Geschäftsjahr. ', 8)];
if (!$id) $customer['uid_number'] = (string)($_GET['uid'] ?? '');
if (($_GET['scenario'] ?? '') === 'empty') $customer = ['name'=>'', 'status'=>'active'];
$countrySelectHtml='<select class="uk-select" name="country_code"><option value="AT">Österreich</option></select>';
$regionSelectHtml='<select class="uk-select" name="region_id"><option value="">Keine Auswahl</option></select>';
$bookingLinkInstalled=($_GET['booking_schema'] ?? '') !== 'missing';
$customer['time_slot_booking_links_json']=json_encode(isset($_GET['booking_url']) ? [['label'=>'Lager Graz','url'=>(string)$_GET['booking_url']]] : []);
$bookingLinkError=(string)($_GET['booking_error'] ?? '');
if (isset($_GET['document_settings'])) {
    $documentFormSettingsInstalled=true;
    $documentLinks=\App\Services\CustomerTimeSlotBookingLinks::normalize([['label'=>'Lager Graz','url'=>'https://example.test/zeitfenster']]);
    $customer['time_slot_booking_links_json']=json_encode($documentLinks);
    $customer['document_order_internal_to']='docs@example.test, dispo@example.test';
    $customer['document_order_booking_link_id']=$documentLinks[0]['id'];
    $customerDocumentOrderAccess=null;
}
$customerNumberPreview='K00043';
$customerTypeInstalled=true;
$offerDeliveryPreferenceInstalled=($_GET['preference_schema'] ?? '') !== 'missing';
$customer['preferred_offer_delivery']=$_GET['preference'] ?? null;
$customerTypeOptions=\App\Services\CustomerTypeService::TYPES+['virtual_holding'=>'Virtuelle Holding'];
$customer['customer_type_code']=$_GET['type'] ?? (($_GET['scenario'] ?? '') === 'empty' || !$id ? '' : 'company');
$parentCompany=null;
$paymentDiscountTiers=($_GET['scenario'] ?? '') === 'empty' ? [] : [['discount_percent'=>2.0, 'days'=>10], ['discount_percent'=>1.0, 'days'=>20]];
$customerPriceListError='';
$customerDefaultProcessorOptions=$customerDefaultSalesOptions=$numbers=[];
if (($_GET['scenario'] ?? '') !== 'empty') {
    $numbers=['TL'=>'00042'];
    $shippingnetMain=['source_customer_number'=>'00081', 'external_address_id'=>'SN-ADDRESS-0042'];
    $translogicaMain=['external_address_id'=>'TL-ADDRESS-0042'];
}
$canManageSales=($_GET['scenario'] ?? '') !== 'restricted';
if (!empty($_GET['sales_contacts'])) {
    $customer['default_sales_contact_id']=2;
    $customerDefaultSalesOptions=[
        ['id'=>2,'first_name'=>'Anna','last_name'=>'Beispiel','name'=>'Anna Beispiel','email'=>'anna@example.test','phone'=>'+43 123 456','is_sales'=>1],
        ['id'=>8,'first_name'=>'Maximilian','last_name'=>'Mustermann mit langem Familiennamen','name'=>'Maximilian Mustermann mit langem Familiennamen','email'=>'max@example.test','phone'=>'+43 987 654','is_sales'=>1],
    ];
}
$loadSecuringProfile=['text'=>"Antirutschmatten und Kantenschutz verwenden.\n".str_repeat('Lange Anweisung zur Ladungssicherung. ', 8), 'images'=>[]];
$customerPriceLists=$customerPriceListOfferOptions=$customerOrderAddresses=$orderPackageOptions=[];
$customerRequestAccess=$customerOrderAccess=null;
if (($_GET['scenario'] ?? '') === 'populated') {
    $customerRequestAccess=['code'=>'TEST-REQUEST-CODE', 'is_active'=>1, 'expires_at'=>'2027-12-31', 'use_count'=>42];
    $customerOrderAccess=['code'=>'TEST-ORDER-CODE', 'is_active'=>0, 'pickup_address_id'=>0, 'delivery_address_id'=>7, 'use_count'=>5];
    $requestAccessUrl='https://example.test/request?code=TEST-REQUEST-CODE';
    $orderAccessUrl='https://example.test/order?code=TEST-ORDER-CODE';
    $customerOrderAddresses=[['id'=>0,'label'=>'Hauptadresse','street'=>'Lange Teststraße 123','zip'=>'00123','city'=>'Testort','country_code'=>'AT'],['id'=>7,'label'=>str_repeat('Niederlassung ',8),'street'=>str_repeat('Lange Straße ',6),'zip'=>'12345','city'=>'Testort','country_code'=>'DE']];
    $orderPackageOptions=['euro_pallet'=>'Europalette','custom'=>'Sonderformat mit individueller Bezeichnung'];
    $customerPriceLists=[['id'=>11,'name'=>str_repeat('Individuelle Preisliste ',6),'status'=>'draft','source_offer_id'=>21,'offer_number'=>'AN-2026-00021','item_count'=>1,'items'=>[['title'=>str_repeat('Transportleistung ',5),'description'=>str_repeat('Lange fachliche Leistungsbeschreibung. ',6),'unit_price'=>1234.56,'currency'=>'EUR','unit_label'=>'Palette']]],['id'=>12,'name'=>'Aktive Preisliste','status'=>'active','source_offer_id'=>22,'offer_number'=>'AN-2026-00022','item_count'=>0,'items'=>[]]];
    $customerPriceListOfferOptions=[['id'=>21,'offer_number'=>'AN-2026-00021','title'=>str_repeat('Angebot ',12),'status'=>'accepted']];
}
if (isset($paymentFixture) && is_callable($paymentFixture)) extract($paymentFixture($customer));
ob_start();
require __DIR__.'/../../app/Views/customers/form.php';
$html=(string)ob_get_clean();
echo str_replace(['</head>', '</body>'], ['<script src="/assets/admin/company-picker.js"></script></head>', '<script src="/vendor/uikit/uikit-icons.min.js"></script><script src="/assets/admin/country-select.js"></script></body>'], $html);
