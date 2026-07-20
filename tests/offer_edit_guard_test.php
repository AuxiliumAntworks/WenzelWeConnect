<?php
declare(strict_types=1);
$root=dirname(__DIR__);$guard=file_get_contents($root.'/app/Services/OfferEditGuard.php');$view=file_get_contents($root.'/app/Views/offers/edit-locked.php');$controller=file_get_contents($root.'/app/Http/Controller/OfferController.php');if($guard===false||$view===false||$controller===false)throw new RuntimeException('offer edit guard sources missing');
foreach(['status_locked','sent_locked','wenzel_offer_status_is_edit_locked','wenzel_offer_sent_edit_is_locked','wenzel_handle_sent_edit_unlock_param'] as $needle)if(!str_contains($guard,$needle))throw new RuntimeException('edit guard incomplete: '.$needle);
foreach(['Neue Version anlegen','Duplizieren','Trotzdem bearbeiten'] as $needle)if(!str_contains($view,$needle))throw new RuntimeException('edit lock view incomplete: '.$needle);
if(!str_contains($controller,'OfferEditGuard')||!str_contains($controller,"render('offers/edit-locked'"))throw new RuntimeException('offer controller does not use edit guard structure');
echo "offer edit guard test passed\n";
