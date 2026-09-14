<?php
declare(strict_types=1);
ob_start();require __DIR__.'/support/customer_contact_list_page.php';$html=ob_get_clean();
$doc=new DOMDocument();@$doc->loadHTML($html);$xpath=new DOMXPath($doc);
$button=$xpath->query('//a[@href="#customer-contact-create-form"]');
if($button->length!==1 || trim($button->item(0)->textContent)!=='Ansprechpartner anlegen')throw new RuntimeException('Create button missing');
$form=$xpath->query('//form[@id="customer-contact-create-form"]');
if($form->length!==1 || $form->item(0)->getAttribute('method')!=='post')throw new RuntimeException('Create target missing');
if(strpos($html,'href="#customer-contact-create-form"')>strpos($html,'id="customerContactsTable"'))throw new RuntimeException('Action not above list');
if($xpath->query('//form[@id="customer-contact-create-form"]//select[@name="salutation" and @required]')->length!==1)throw new RuntimeException('Salutation validation lost');
echo "customer contact create button tests passed\n";
