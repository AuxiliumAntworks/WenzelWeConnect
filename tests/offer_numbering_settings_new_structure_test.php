<?php
declare(strict_types=1);
$root=dirname(__DIR__);$controller=file_get_contents($root.'/app/Http/Controller/OfferNumberingController.php');$legacy=file_get_contents($root.'/public/index.php');$service=file_get_contents($root.'/app/Services/OfferNumberingSettingsService.php');$view=file_get_contents($root.'/app/Views/settings/tenant-offer-numbering.php');
foreach([$controller,$legacy,$service,$view] as $source){if(!is_string($source)){throw new RuntimeException('offer numbering settings source unavailable');}}
if(str_contains($legacy,'function wenzel_offer_numbering_settings_dispatch')){throw new RuntimeException('legacy offer numbering dispatcher remains');}
if(!str_contains($controller,"render('settings/tenant-offer-numbering'")||!str_contains($controller,'csrf_check();')||!str_contains($service,'cooperation_number_next')||!str_contains($service,'customer_number_next')||!str_contains($view,'Nummernkreise & Angebots-Grundwerte')){throw new RuntimeException('offer numbering settings integration incomplete');}
echo "offer numbering settings new structure test passed\n";
