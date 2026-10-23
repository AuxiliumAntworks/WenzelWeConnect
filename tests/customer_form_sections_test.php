<?php
declare(strict_types=1);
set_error_handler(static function(int $severity, string $message): never { throw new RuntimeException($message); });
ob_start(); require __DIR__.'/support/customer_form_sections_page.php'; $html=(string)ob_get_clean();
restore_error_handler();
$dom=Dom\HTMLDocument::createFromString($html, LIBXML_NOERROR | Dom\HTML_NO_DEFAULT_NS); $xpath=new Dom\XPath($dom);
$source=$xpath->query('//*[@id="customerEditSectionSource"]')->item(0);
$sections=[]; $key='';
foreach ($source->childNodes as $node) {
    if (!$node instanceof Dom\Element) continue;
    if ($node->hasAttribute('data-section-key')) $key=$node->getAttribute('data-section-key');
    if ($key !== '') $sections[$key]=($sections[$key] ?? '').$dom->saveHtml($node);
}
$check=static function(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); };
$check(!isset($sections['address']) && !isset($sections['load-securing']) && !isset($sections['logistics-portals']), 'Old standalone groups remain');
$check(str_contains($sections['register'], 'data-section-title="Finanzen"'), 'Finance section title incorrect');
$check(str_contains($sections['logistics'], 'data-section-title="Logistik"'), 'Logistics section title incorrect');
$check(!isset($sections['profile']) && !isset($sections['payment-terms']) && isset($sections['register']), 'Profile and register must share one section');
foreach (['uid_number','uid_absence_reason','company_register_number','zvr_number','industry','bmd_debitor_number','financial_data_source','general_info','financial_data','payment_terms_days','invoice_cycle'] as $name) {
    $check(str_contains($sections['register'], 'name="'.$name.'"'), 'Merged field missing: '.$name);
    $check($xpath->query('//*[@name="'.$name.'"]')->length===1, 'Duplicate merged field: '.$name);
}
foreach (['payment_discount_percent[]','payment_discount_days[]'] as $name) {
    $check(str_contains($sections['register'], 'name="'.$name.'"'), 'Discount field missing from merged section: '.$name);
    $check($xpath->query('//*[@name="'.$name.'"]')->length===2, 'Discount tiers lost or duplicated');
}
foreach (['street','street_addition','zip','city','country_code','region_id','email','phone','website'] as $name) {
    $check(str_contains($sections['master'], 'name="'.$name.'"'), 'Address field missing in master: '.$name);
}
foreach (['shippingnet_customer_number','shippingnet_address_number','system_TL','translogica_address_number','default_delivery_equipment','booking_links_present','default_loading_time_from','default_loading_time_to','default_loading_note','load_securing_requirements','load_securing_images[]'] as $name) {
    $check(str_contains($sections['logistics'], 'name="'.$name.'"'), 'Logistics field missing: '.$name);
    $check($xpath->query('//*[@name="'.$name.'"]')->length===1, 'Duplicate or missing field: '.$name);
}
foreach (['default_loading_schedule[mon][from][]','default_loading_schedule[mon][to][]'] as $name) {
    $check($xpath->query('//*[@name="'.$name.'"]')->length===2, 'Multiple time windows lost');
}
$check(str_contains($sections['logistics'], 'id="customer-load-securing"'), 'Load securing deep link lost');
$check(str_contains($sections['logistics'], 'Pro Werktag können mehrere Zeitfenster'), 'Loading time explanation lost');
$check(str_contains($sections['logistics'], 'Freitags nur nach Voranmeldung.'), 'Loading note lost');
$check(str_contains($sections['logistics'], 'Antirutschmatten und Kantenschutz'), 'Load securing text lost');
$check($xpath->query('//select[@name="default_delivery_equipment"]/option[@selected]')->item(0)?->getAttribute('value')==='ramp', 'Equipment selection lost');
$check(preg_match('/customer-form-tabs\.js\?v=[a-f0-9]{12}/', $html) === 1 && str_contains($html, 'wc-form-grid'), 'Shared layout missing');
echo "Customer form sections: placement, values, multiple windows and deep link passed\n";
