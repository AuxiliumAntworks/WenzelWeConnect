<?php
declare(strict_types=1);
$root=dirname(__DIR__);$controller=file_get_contents($root.'/app/Http/Controller/OfferSettingsController.php');$legacy=file_get_contents($root.'/public/index.php');$service=file_get_contents($root.'/app/Services/OfferBlockGroupSettingsService.php');$view=file_get_contents($root.'/app/Views/settings/block-groups.php');
foreach([$controller,$legacy,$service,$view] as $source){if(!is_string($source)){throw new RuntimeException('block group settings structure source unavailable');}}
if(str_contains($legacy,'function wenzel_offer_block_groups_settings_dispatch')){throw new RuntimeException('legacy block group settings dispatcher remains');}
if(!str_contains($controller,'new OfferBlockGroupSettingsService()')||!str_contains($service,'csrf_check();')||!str_contains($service,"lastInsertIdForTable('offer_block_groups')")||!str_contains($view,'Administrierte Kategorien')){throw new RuntimeException('block group settings integration incomplete');}
echo "offer block group settings new structure test passed\n";
