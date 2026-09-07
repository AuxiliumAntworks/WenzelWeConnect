<?php
declare(strict_types=1);
$root=dirname(__DIR__);$controller=file_get_contents($root.'/app/Http/Controller/OfferController.php');$legacy=file_get_contents($root.'/public/index.php');$clone=file_get_contents($root.'/app/Services/OfferCloneService.php');$service=file_get_contents($root.'/app/Services/OfferLifecycleActionService.php');
foreach([$controller,$legacy,$service] as $source){if(!is_string($source)){throw new RuntimeException('offer lifecycle structure source unavailable');}}
foreach(['status_update','clone','hide','restore','comment_create','note_create'] as $name){if(str_contains($legacy,'function wenzel_offer_'.$name.'_dispatch')){throw new RuntimeException('legacy lifecycle dispatcher remains: '.$name);}}
foreach(['hide()','restore()','createComment()','createNote()'] as $call){if(!str_contains($controller,'->'.$call)){throw new RuntimeException('lifecycle controller call missing: '.$call);}}
if(substr_count($controller,'->cloneOffer(')!==2||substr_count($service,'csrf_check();')<4||!str_contains((string)file_get_contents($root.'/app/Services/OfferStatusTransitionService.php'),"Audit::log('offer.status.changed'")||!str_contains($controller,'OfferCloneService::create(')){throw new RuntimeException('offer lifecycle action behavior incomplete');}
if(!str_contains($clone,'id=:root_offer_id OR version_root_id=:family_root_id')||!str_contains($clone,"[':root_offer_id'=>\$rootId, ':family_root_id'=>\$rootId]")){throw new RuntimeException('offer version family query must use unique native PDO placeholders');}
echo "offer lifecycle actions new structure test passed\n";
