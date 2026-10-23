<?php
declare(strict_types=1);
$addressBookContext=['is_field_sales'=>true,'available'=>true,'connection'=>['microsoft_email'=>'fixture@example.test']];
$contacts=[['id'=>17,'customer_id'=>8,'customer_name'=>'Testfirma','main_customer_number'=>'K05704','customer_city'=>'Knittelfeld','first_name'=>'Anna','last_name'=>'Test','status'=>'active']];
ob_start();require __DIR__.'/support/customer_contact_list_page.php';$html=ob_get_clean();
$doc=new DOMDocument();@$doc->loadHTML($html);$xpath=new DOMXPath($doc);
$button=$xpath->query('//a[@href="/system/customer-contact/create"]');
if($button->length!==1 || trim($button->item(0)->textContent)!=='Ansprechpartner anlegen')throw new RuntimeException('Create button missing');
$actionButton=$xpath->query('//div[contains(concat(" ", normalize-space(@class), " "), " w-actionbar ")]//div[contains(concat(" ", normalize-space(@class), " "), " w-actions ")]//a[@href="/system/customer-contact/create"]');
if($actionButton->length!==1)throw new RuntimeException('Create button must be inside the action surface');
$search=$xpath->query('//div[contains(concat(" ", normalize-space(@class), " "), " w-actionbar ")]//input[@id="customerContactLiveSearch"]');
if($search->length!==1)throw new RuntimeException('Live search must remain in the action surface');
$form=$xpath->query('//form[@id="customer-contact-create-form"]');
if($form->length!==0)throw new RuntimeException('Create form must be on its own page');
if(strpos($html,'href="/system/customer-contact/create"')>strpos($html,'id="customerContactsTable"'))throw new RuntimeException('Action not above list');
if(str_contains($html,'Adressbuch-Synchronisierung aktiv.') || str_contains($html,'Microsoft-Konto:'))throw new RuntimeException('Permanent synchronization notice must be removed');
if($xpath->query('//form[@action="/system/customer-contacts/address-book-sync-all"]')->length!==1)throw new RuntimeException('Manual synchronization action must remain available');
$bar=$xpath->query('//div[contains(concat(" ",normalize-space(@class)," ")," w-actionbar ")]');
if($bar->length!==1 || $xpath->query('ancestor::div[contains(concat(" ",normalize-space(@class)," ")," uk-card ")]', $bar->item(0))->length)throw new RuntimeException('Action surface must be outside the result card');
if(strpos($html,'class="w-actionbar"')>strpos($html,'id="customerContactPaginationTop"'))throw new RuntimeException('Action surface must precede pagination');
if($xpath->query('.//form[@action="/system/customer-contacts/address-book-sync-all"]',$bar->item(0))->length!==1)throw new RuntimeException('Bulk synchronization belongs in action surface');
if(str_contains($html,'/system/customer-contact/delete') || str_contains($html,'uk-icon="trash"'))throw new RuntimeException('List and live-search renderer must not expose delete action');
if($xpath->query('//tbody[@id="customerContactsBody"]//a[contains(@href,"/system/customer-contact/edit?")]')->length!==1)throw new RuntimeException('Detail access must remain available');
if(str_contains($html,'Ansprechpartner suchen') || str_contains($html,'Livesuche über alle Ansprechpartner in der Datenbank.'))throw new RuntimeException('Obsolete search heading must be removed');
if($xpath->query('//div[@id="customerContactPaginationTop" or @id="customerContactPaginationBottom"]//nav[contains(@class,"wc-pagination__links")]')->length!==2)throw new RuntimeException('Both pagers must use the global component');
foreach (['customerContactPaginationTop', 'customerContactPaginationBottom'] as $id) {
    $pager = $xpath->query('//div[@id="'.$id.'"]')->item(0);
    if ($xpath->query('ancestor::*[contains(concat(" ",normalize-space(@class)," ")," uk-card ") or contains(concat(" ",normalize-space(@class)," ")," wc-card ")]', $pager)->length) throw new RuntimeException('Pagination must be outside the result card');
}
if (!str_contains($html, 'id="customerContactCount" hidden')) throw new RuntimeException('Duplicate count must not add a separate row');
if (strpos($html, 'id="customerContactPaginationTop"') > strpos($html, 'id="customerContactResults"') || strpos($html, 'id="customerContactPaginationBottom"') < strpos($html, 'id="customerContactsTable"')) throw new RuntimeException('Pagination must surround the list');
$companyMeta=$xpath->query('//tbody[@id="customerContactsBody"]//div[@class="w-contact-companymeta"]');
if($companyMeta->length!==1 || trim($companyMeta->item(0)->textContent)!=='K05704 · Knittelfeld')throw new RuntimeException('Company metadata must show number and city without prefix');
if(str_contains($html,'Kundennr.'))throw new RuntimeException('Customer number prefix must also be absent in live search');
echo "customer contact create button tests passed\n";

ob_start();$error='';require __DIR__.'/../app/Views/customer-contacts/create.php';$createHtml=ob_get_clean();
$doc=new DOMDocument();@$doc->loadHTML($createHtml);$xpath=new DOMXPath($doc);
if($xpath->query('//form[@id="customer-contact-create-form" and @method="post" and @action="/system/customer-contact/create"]')->length!==1)throw new RuntimeException('Dedicated create form missing');
foreach(['salutation','last_name','email'] as $field){
    if($xpath->query('//*[@name="'.$field.'" and @required]')->length!==1)throw new RuntimeException('Required field missing: '.$field);
}
if($xpath->query('//input[@name="first_name" and not(@required)]')->length!==1)throw new RuntimeException('First name must be optional');
if(str_contains($createHtml,'Anrede, Vorname, Nachname und E-Mail'))throw new RuntimeException('First name must not be listed as required');
if($xpath->query('//a[@href="/system/customer-contacts"]')->length<1)throw new RuntimeException('Return to contacts missing');
if(str_contains($createHtml,'customerContactsTable') || !str_contains($createHtml,'WenzelCompanyPicker.mount') || !str_contains($createHtml,'data-signature-parse'))throw new RuntimeException('Create page separation or helpers broken');
foreach(['customer','save','email_required','required_fields','birthday'] as $error){
    ob_start();require __DIR__.'/../app/Views/customer-contacts/create.php';$errorHtml=ob_get_clean();
    if(!str_contains($errorHtml,'uk-alert-danger'))throw new RuntimeException('Create error missing: '.$error);
}
echo "customer contact create page tests passed\n";
// Route catalog test: unrelated document rollout must not open a database.
final class ContactCreateRouteDocumentMode { public static function selected(): bool { return false; } }
class_alias(ContactCreateRouteDocumentMode::class, \App\Tenancy\TenantCustomerDocumentMode::class);
$router=require __DIR__.'/../app/Http/routes.php';
$routes=(new ReflectionClass($router))->getProperty('routes')->getValue($router);
foreach(['GET','POST'] as $method){
    $route=$routes[$method]['/system/customer-contact/create']??[];
    if(($route['access']??null)!=='customers.edit')throw new RuntimeException('Create page requires edit permission for '.$method);
}
$tablesUnavailable=true;
ob_start();require __DIR__.'/../app/Views/customer-contacts/create.php';$unavailableHtml=ob_get_clean();
if(str_contains($unavailableHtml,'id="customer-contact-create-form"'))throw new RuntimeException('Unavailable tables must not expose a create form');
echo "customer contact create route and unavailable-state tests passed\n";
