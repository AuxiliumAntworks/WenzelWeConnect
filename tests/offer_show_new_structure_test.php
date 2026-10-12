<?php
declare(strict_types=1);
$root=dirname(__DIR__);$controller=file_get_contents($root.'/app/Http/Controller/OfferController.php');$view=file_get_contents($root.'/app/Views/offers/show.php');$legacy=file_get_contents($root.'/public/index.php');if($controller===false||$view===false||$legacy===false)throw new RuntimeException('offer show sources missing');
if(str_contains($controller,'wenzel_offer_show_page_dispatch')||str_contains($legacy,'wenzel_offer_show_page_dispatch'))throw new RuntimeException('offer show still uses global legacy dispatch');
foreach(['private function offerShow','OfferShowDataService','OfferShowMaintenanceService',"render('offers/show'"] as $needle)if(!str_contains($controller,$needle))throw new RuntimeException('offer show controller incomplete: '.$needle);
foreach(['owner.name owner_name','LEFT JOIN users owner ON owner.id=o.created_by'] as $needle)if(!str_contains(file_get_contents($root.'/app/Services/OfferShowDataService.php'),$needle))throw new RuntimeException('offer owner data missing: '.$needle);
foreach(['offerOwnerInitials','wc-offer-owner-chip','<small>Inhaber</small>','uk-tooltip'] as $needle)if(!str_contains($view,$needle))throw new RuntimeException('offer owner display missing: '.$needle);
foreach(['$offerCustomerHeaderName', "Layout::pageStart('Angebot '.\$o['offer_number']", 'Auth::user(), $offerCustomerHeaderName'] as $needle)if(!str_contains($view,$needle))throw new RuntimeException('offer customer page kicker missing: '.$needle);
if(str_contains($view,'<strong>Anbietendes Unternehmen:</strong>'))throw new RuntimeException('offer company must not be repeated in a separate alert');
$overviewBackAction="page_back_action('/system/offers/', 'Zurück zur Übersicht')";
if(!str_contains($view,$overviewBackAction)||strpos($view,$overviewBackAction)>strpos($view,'Layout::pageStart('))throw new RuntimeException('offer overview back action must be registered before rendering the global page header');
if(!str_contains($view,"require __DIR__.'/customer-delivery-actions.php'"))throw new RuntimeException('Customer delivery partial missing');
$deliveryView=file_get_contents($root.'/app/Views/offers/customer-delivery-actions.php');
foreach(['/system/offers/send-link-mail?id=','/system/offers/send-mail?id=','buttonClass($offerDeliveryPreference','if ($offerCustomerSendAllowed)'] as $needle)if(!str_contains($deliveryView,$needle))throw new RuntimeException('Delivery actions incomplete: '.$needle);
foreach(['try{$maintenance=', 'try{$offerPublicPdfAccessCount=', 'try{$sections='] as $needle)if(!str_contains($controller,$needle))throw new RuntimeException('offer show optional runtime guard missing: '.$needle);
$dataService=file_get_contents($root.'/app/Services/OfferShowDataService.php');$maintenanceService=file_get_contents($root.'/app/Services/OfferShowMaintenanceService.php');if($dataService===false||$maintenanceService===false)throw new RuntimeException('offer show services missing');foreach(['OfferValidationService::checklist','OfferBlockOrderingService::prepareInstances','offer_freight_tariff_lines'] as $needle)if(!str_contains($dataService,$needle))throw new RuntimeException('offer show data service incomplete: '.$needle);foreach(['OfferStructureService::applyAuto','OfferTextTemplateService::applyAutomaticIntro'] as $needle)if(!str_contains($maintenanceService,$needle))throw new RuntimeException('offer show maintenance service incomplete: '.$needle);
foreach(['Angebotsnotizen','Lead-Kommentare','offer-internal-note-modal','offerBlockPickerFilter','Fracht-/Tarifpositionen'] as $needle)if(!str_contains($view.(string)file_get_contents($root.'/app/Views/offers/comments.php'),$needle))throw new RuntimeException('offer show view incomplete: '.$needle);
foreach(['action="/system/offers/create-version"', 'Neue Version anlegen', 'action="/system/offers/duplicate"', 'Duplizieren'] as $needle)if(!str_contains($view,$needle))throw new RuntimeException('offer version action missing from show view: '.$needle);
if(str_contains($view,'Auth::')&&!str_contains($view,'use App\\Auth\\Auth;'))throw new RuntimeException('offer show view uses Auth without importing it');
if(str_contains($view,'Layout::')&&!str_contains($view,'use App\\Admin\\Layout;'))throw new RuntimeException('offer show view uses Layout without importing it');
echo "offer show new structure test passed\n";

$potentialPosition = strpos($view, "require __DIR__.'/sales-potential-summary.php'");
$surfacePosition = strpos($view, '<section class="w-offer-action-surface');
$footerPosition = strpos($view, '$lockHint = $offerBlocksLocked');
if ($potentialPosition === false || $surfacePosition === false || $footerPosition === false || $potentialPosition < $surfacePosition || $potentialPosition > $footerPosition || substr_count($view, "require __DIR__.'/sales-potential-summary.php'") !== 1) throw new RuntimeException('Sales potential must appear once inside the action surface before its footer');

$communicationColumn = strpos($view, 'class="w-offer-communication-column"');
$communicationTitle = strpos($view, '<span>Kommunikation</span>', $communicationColumn ?: 0);
$columnEnd = strpos($view, '// Communication column, including planning below it.');
if ($communicationColumn === false || $communicationTitle === false || $columnEnd === false || $potentialPosition < $communicationTitle || $potentialPosition > $columnEnd) throw new RuntimeException('Planning must be below communication in the same action column');
