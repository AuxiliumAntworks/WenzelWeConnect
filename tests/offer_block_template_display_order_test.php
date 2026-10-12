<?php
declare(strict_types=1);

$root=dirname(__DIR__);
$controller=file_get_contents($root.'/app/Http/Controller/OfferBlockTemplateController.php');
$ordering=file_get_contents($root.'/app/Services/OfferBlockOrderingService.php');
$numbering=file_get_contents($root.'/app/Services/OfferBlockNumberingService.php');
$view=file_get_contents($root.'/app/Views/settings/block-templates.php');
$styles=file_get_contents($root.'/public/assets/admin/block-templates.css');
foreach([$controller,$ordering,$numbering,$view,$styles] as $source){
    if(!is_string($source)){throw new RuntimeException('block template ordering source unavailable');}
}

if(!str_contains($controller,'App\\Core\\DatabaseSchema::hasColumn(\\App\\Core\\Database::pdo(), \'offer_blocks\', \'structure_area_key\')')){
    throw new RuntimeException('block template page does not detect the canonical structure column');
}
if(!str_contains($controller,'b.structure_area_key')||!str_contains($controller,'$sectorSelect.$structureSelect')){
    throw new RuntimeException('canonical block structure is not loaded for template display');
}
if(!str_contains($controller,'OfferBlockOrderingService::sortTemplates($blocks)')){
    throw new RuntimeException('block template page does not apply canonical ordering');
}
foreach(['public static function templateStructureRules()','FROM offer_structure_rules ORDER BY sort_order,id','public static function templateStructureOrderMap(?array $rules = null)','$children[$parent][] = $area','foreach (($children[$area] ?? []) as $childArea)','OfferStructureService::area($a)','$orderMap[$areaA]'] as $needle){
    if(!str_contains($ordering,$needle)){throw new RuntimeException('canonical template comparator incomplete: '.$needle);}
}
if(!str_contains($numbering,'$structureRulesByArea[$area]')||!str_contains($numbering,'$areaRule[\'parent_key\']')){
    throw new RuntimeException('template numbering does not use the configured offer-structure parent');
}
if(!str_contains($view,'Die Reihenfolge folgt automatisch derselben Struktur wie im Angebot.')){
    throw new RuntimeException('template ordering guidance is missing');
}
foreach(['.w-block-templates-sticky-root {','overflow-x: clip !important;','.w-block-template-sidebar {','position: sticky;','align-self: start;','height: fit-content;'] as $needle){
    if(!str_contains($styles,$needle)){throw new RuntimeException('template sidebar is not sticky: '.$needle);}
}
if(!str_contains($view,'document.documentElement.classList.add(\'w-block-templates-sticky-root\')')||!str_contains($view,'document.body.classList.add(\'w-block-templates-sticky-root\')')){
    throw new RuntimeException('template page does not remove the blocking root scroll container');
}
foreach(['max-height: calc(100vh - 32px)','overflow-y: auto','scrollbar-gutter: stable'] as $needle){
    if(str_contains($styles,$needle)){throw new RuntimeException('template sidebar must not have its own scroll area: '.$needle);}
}
if(!str_contains($view,'block-templates.css?v=<?=') || !str_contains($view,"hash_file('sha256'")){
    throw new RuntimeException('updated sticky sidebar stylesheet is not cache-busted');
}

echo 'offer block template display order test passed
';
