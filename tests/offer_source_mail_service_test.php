<?php
declare(strict_types=1);
$root=dirname(__DIR__);$service=file_get_contents($root.'/app/Services/OfferSourceMailService.php');$controller=file_get_contents($root.'/app/Http/Controller/OfferController.php');if($service===false||$controller===false)throw new RuntimeException('offer source mail sources missing');
foreach(['\App\Services\M365SelectionService::selection','\App\Services\M365ConnectionTokenService::accessToken','\App\Services\GraphClient::raw','App\Services\OfferSourceMailStorageService::store','offer.source_mail.saved','sha256'] as $needle)if(!str_contains($service,$needle))throw new RuntimeException('source mail service incomplete: '.$needle);
if(!str_contains($controller,'OfferSourceMailService'))throw new RuntimeException('offer controller does not delegate source mail persistence');if(str_contains($controller,'$mailMime'))throw new RuntimeException('source mail download leaked into controller');
echo "offer source mail service test passed\n";
