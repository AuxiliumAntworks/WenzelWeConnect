<?php
declare(strict_types=1);
$root=dirname(__DIR__);$guard=file_get_contents($root.'/app/Services/OfferEditGuard.php');$view=file_get_contents($root.'/app/Views/offers/edit-locked.php');$controller=file_get_contents($root.'/app/Http/Controller/OfferController.php');if($guard===false||$view===false||$controller===false)throw new RuntimeException('offer edit guard sources missing');
foreach(['status_locked','sent_locked','OfferStatusService::isEditLocked','OfferEditLockService::isSentLocked'] as $needle)if(!str_contains($guard,$needle))throw new RuntimeException('edit guard incomplete: '.$needle);
if(!str_contains($controller,'OfferEditAccess::handleUnlock')||str_contains($guard,'OfferEditAccess::'))throw new RuntimeException('HTTP unlock must stay at the request boundary');
foreach(['Neue Version anlegen','Duplizieren','Trotzdem bearbeiten'] as $needle)if(!str_contains($view,$needle))throw new RuntimeException('edit lock view incomplete: '.$needle);
if(!str_contains($controller,'OfferEditGuard')||!str_contains($controller,"render('offers/edit-locked'"))throw new RuntimeException('offer controller does not use edit guard structure');
echo "offer edit guard test passed\n";
