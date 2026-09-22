<?php
declare(strict_types=1);
$addressBookContext=['is_field_sales'=>true,'available'=>true,'connection'=>['microsoft_email'=>'fixture@example.test']];
$contacts=[['id'=>17,'customer_id'=>8,'customer_name'=>'Testfirma','main_customer_number'=>'K05704','customer_city'=>'Knittelfeld','first_name'=>'Anna','last_name'=>'Test','status'=>'active']];
ob_start();require __DIR__.'/support/customer_contact_list_page.php';$html=ob_get_clean();
$doc=new DOMDocument();@$doc->loadHTML($html);$xpath=new DOMXPath($doc);
$button=$xpath->query('//a[@href="#customer-contact-create-form"]');
if($button->length!==1 || trim($button->item(0)->textContent)!=='Ansprechpartner anlegen')throw new RuntimeException('Create button missing');
$actionButton=$xpath->query('//div[contains(concat(" ", normalize-space(@class), " "), " w-actionbar ")]//div[contains(concat(" ", normalize-space(@class), " "), " w-actions ")]//a[@href="#customer-contact-create-form"]');
if($actionButton->length!==1)throw new RuntimeException('Create button must be inside the action surface');
$search=$xpath->query('//div[contains(concat(" ", normalize-space(@class), " "), " w-actionbar ")]//input[@id="customerContactLiveSearch"]');
if($search->length!==1)throw new RuntimeException('Live search must remain in the action surface');
$form=$xpath->query('//form[@id="customer-contact-create-form"]');
if($form->length!==1 || $form->item(0)->getAttribute('method')!=='post')throw new RuntimeException('Create target missing');
if(strpos($html,'href="#customer-contact-create-form"')>strpos($html,'id="customerContactsTable"'))throw new RuntimeException('Action not above list');
if($xpath->query('//form[@id="customer-contact-create-form"]//select[@name="salutation" and @required]')->length!==1)throw new RuntimeException('Salutation validation lost');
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
