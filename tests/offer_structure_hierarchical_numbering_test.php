<?php
declare(strict_types=1);

$root=dirname(__DIR__);
$legacy=file_get_contents($root.'/public/index.php');
$controller=file_get_contents($root.'/app/Http/Controller/OfferSettingsController.php');
$view=file_get_contents($root.'/app/Views/settings/offer-structure.php');
foreach([$legacy,$controller,$view] as $source){
    if(!is_string($source)){throw new RuntimeException('offer structure numbering source unavailable');}
}

foreach(['function offer_structure_rules_order_base','max(1,$parentOrder)*10+10','function offer_structure_rules_sanitize_hierarchy','offer_structure_rules_sanitize_hierarchy($pdo);','function offer_structure_rules_normalize_hierarchy',"offer_structure_rules_normalize_order(\$pdo,'')",'sort_order<>:sort_order_check'] as $needle){
    if(!str_contains($legacy,$needle)){throw new RuntimeException('hierarchical offer structure numbering incomplete: '.$needle);}
}
if(substr_count($controller,'offer_structure_rules_normalize_hierarchy($pdo)')<2){
    throw new RuntimeException('offer structure hierarchy is not normalized after save and on display');
}
foreach(['Automatische Strukturnummern','Diese Struktur ist die Basis für Vorlagen und Angebote','20 → 210, 220, 230','50 → 510, 520, 530','Neue Bereiche werden anhand von Parent und Position automatisch valide einsortiert','readonly title="Wird automatisch aus der Hierarchie berechnet"'] as $needle){
    if(!str_contains($view,$needle)){throw new RuntimeException('hierarchical numbering UI incomplete: '.$needle);}
}

echo "offer structure hierarchical numbering test passed\n";
