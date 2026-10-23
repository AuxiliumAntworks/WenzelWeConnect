<?php
declare(strict_types=1);
$fixture=__DIR__.'/support/customer_form_sections_page.php';
// The fixture reads GET values; invoke it with a small isolated wrapper.
$script='$_ENV["TRANSPORT_DOCUMENT_ORDERS_ENABLED"]="1";parse_str("document_settings=1",$_GET);require '.var_export($fixture,true).';';
$html=shell_exec(PHP_BINARY.' -r '.escapeshellarg($script));
if (!is_string($html) || $html==='') throw new RuntimeException('Customer form fixture did not render');
$dom=Dom\HTMLDocument::createFromString($html,LIBXML_NOERROR|Dom\HTML_NO_DEFAULT_NS);
$xpath=new Dom\XPath($dom);
$check=static function(bool $ok,string $message): void {if(!$ok)throw new RuntimeException($message);};
$section=$xpath->query('//*[@id="customer-document-order-access"]')->item(0);
$check($section!==null,'Document order access section missing');
$check($xpath->query('//*[@id="customer-document-order-access"]//form[@id="customerDocumentOrderSettingsForm"]')->length===1,'One customer settings form required');
$recipient=$xpath->query('//*[@name="document_order_internal_to"]')->item(0);
$booking=$xpath->query('//*[@name="document_order_booking_link_id"]')->item(0);
$check($recipient?->getAttribute('value')==='docs@example.test, dispo@example.test','Stored customer recipients missing');
$check($booking!==null && $xpath->query('//*[@name="document_order_booking_link_id"]/option[@selected]')->length===1,'Stored booking link not selected');
$check($xpath->query('//*[@id="customer-document-order-access"]//input[@name="version"]')->length===1,'Settings version missing');
$check($xpath->query('//*[contains(concat(" ",normalize-space(@class)," ")," wc-page-header__back ")]')->length===1,'Header back action missing or duplicated');
echo "Customer document order settings view: recipients, booking choice, version and header back action passed.\n";
