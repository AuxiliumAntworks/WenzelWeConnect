<?php
declare(strict_types=1);

$root=dirname(__DIR__);
$dataService=file_get_contents($root.'/app/Services/OfferFormDataService.php');
$saveService=file_get_contents($root.'/app/Services/OfferFormSaveService.php');
$controller=file_get_contents($root.'/app/Http/Controller/OfferController.php');
$view=file_get_contents($root.'/app/Views/offers/form.php');
if($dataService===false||$saveService===false||$controller===false||$view===false)throw new RuntimeException('offer owner sources missing');

foreach(['private function ownerUsers','current_user_is_superadmin()','OfferOwnerCandidates::forOffer($pdo,$offer)'] as $needle)if(!str_contains($dataService,$needle))throw new RuntimeException('owner option safeguard missing: '.$needle);
foreach(['$id>0&&\\App\\Core\\DatabaseSchema::hasColumn($pdo, \'offers\',\'created_by\')&&\\current_user_is_superadmin()','array_key_exists(\'owner_user_id\',$post)','throw new OfferFormValidationException(\'owner_invalid\')','created_by=:owner_user_id'] as $needle)if(!str_contains($saveService,$needle))throw new RuntimeException('owner save safeguard missing: '.$needle);
if(!str_contains($controller,'Audit::log(\'offer.owner_changed\''))throw new RuntimeException('owner change audit missing');
foreach(['name="owner_user_id"','Nur Superadmins können den Datensatzinhaber ändern.','current_user_is_superadmin()','owner_invalid'] as $needle)if(!str_contains($view,$needle))throw new RuntimeException('owner form control missing: '.$needle);

echo 'offer owner change test passed
';
