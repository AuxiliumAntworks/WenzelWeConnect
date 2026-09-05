<?php
declare(strict_types=1);
$root=dirname(__DIR__);$service=file_get_contents($root.'/app/Services/OfferContactAssignmentService.php');$controller=file_get_contents($root.'/app/Http/Controller/OfferController.php');if($service===false||$controller===false)throw new RuntimeException('offer contact assignment sources missing');
foreach(['wenzel_offer_customer_contacts_save','processor','sales','dispatcher','OfferContactDefaultService::authorContact','OfferContactAreaService::applyLeadAssignments','self::saveAssignments'] as $needle)if(!str_contains($service,$needle))throw new RuntimeException('contact assignment service incomplete: '.$needle);
if(str_contains($service,"foreach(['processor','sales','dispatcher','mailbox']"))throw new RuntimeException('order mail must not be manually assigned in offer base data');
if(!str_contains($controller,'OfferContactAssignmentService'))throw new RuntimeException('offer controller does not delegate contact assignments');if(str_contains($controller,'$wenzelAssignmentsToSave'))throw new RuntimeException('contact assignment algorithm leaked into controller');
echo "offer contact assignment service test passed\n";
