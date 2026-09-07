<?php
declare(strict_types=1);
$root=dirname(__DIR__);$service=file_get_contents($root.'/app/Services/OfferFormSaveService.php');$controller=file_get_contents($root.'/app/Http/Controller/OfferController.php');
if($service===false||$controller===false)throw new RuntimeException('offer form save sources missing');
foreach(['customer_required','customer_invalid','contact_invalid','address_invalid','lastInsertIdForTable','OfferNumberService::reserve','UPDATE offers','INSERT INTO offers'] as $needle)if(!str_contains($service,$needle))throw new RuntimeException('offer form save service incomplete: '.$needle);
if(!str_contains($controller,'csrf_check()'))throw new RuntimeException('offer form POST requires CSRF validation');
if(!str_contains($controller,'OfferFormSaveService'))throw new RuntimeException('controller must delegate persistence to service');
if(substr_count($controller,'INSERT INTO offers')!==0)throw new RuntimeException('offer persistence duplicated in controller');
echo "offer form save service test passed\n";
