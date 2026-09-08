<?php
declare(strict_types=1);
$root=dirname(__DIR__);$service=file_get_contents($root.'/app/Services/OfferMailPrefillService.php');$controller=file_get_contents($root.'/app/Http/Controller/OfferController.php');if($service===false||$controller===false)throw new RuntimeException('mail prefill sources missing');
foreach(['\App\Services\M365SelectionService::selection','\App\Services\GraphClient::request','\\App\\Services\\GraphMailMessageService::addressParts','\\App\\Services\\LeadMailCustomerService::matchSender','\\App\\Services\\LeadMailMessageService::plainText','internal_note'] as $needle)if(!str_contains($service,$needle))throw new RuntimeException('mail prefill service incomplete: '.$needle);
if(!str_contains($controller,'OfferMailPrefillService'))throw new RuntimeException('offer controller does not delegate mail prefill');if(str_contains($controller,'$mailBodyContent')||str_contains($controller,'$mailMatch'))throw new RuntimeException('mail parsing leaked into controller');
echo "offer mail prefill service test passed\n";
