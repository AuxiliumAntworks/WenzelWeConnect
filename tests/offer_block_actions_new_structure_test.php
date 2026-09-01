<?php
declare(strict_types=1);
$root=dirname(__DIR__);$controller=file_get_contents($root.'/app/Http/Controller/OfferController.php');$legacy=file_get_contents($root.'/public/index.php');$service=file_get_contents($root.'/app/Services/OfferBlockActionService.php');
foreach([$controller,$legacy,$service] as $source){if(!is_string($source)){throw new RuntimeException('offer block action structure source unavailable');}}
$dispatchers=['load_block_group','load_block','ensure_default_blocks','remove_block','clear_blocks','renumber_blocks','move_block','load_block_template'];foreach($dispatchers as $name){if(str_contains($legacy,'function wenzel_offer_'.$name.'_dispatch')){throw new RuntimeException('legacy block action dispatcher remains: '.$name);}}
$calls=['loadGroup()','loadBlock()','ensureDefaults()','remove()','clear()','renumber()','move()','loadTemplate()'];foreach($calls as $call){if(!str_contains($controller,'->'.$call)){throw new RuntimeException('block action controller call missing: '.$call);}}
if(substr_count($service,"Auth::requirePermission('offers.edit')")!==8||substr_count($service,'csrf_check();')<2||!str_contains($service,'OfferStructureService::applyAuto(')||!str_contains($service,"Audit::log('offer.block_template.loaded'")){throw new RuntimeException('offer block action safeguards incomplete');}
echo "offer block actions new structure test passed\n";
