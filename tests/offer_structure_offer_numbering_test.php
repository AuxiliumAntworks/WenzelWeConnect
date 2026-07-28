<?php
declare(strict_types=1);

$root=dirname(__DIR__);
$index=file_get_contents($root.'/public/index.php');
if($index===false){throw new RuntimeException('public/index.php missing');}

foreach([
    'function offer_structure_number_for_area(string $area): string',
    'offer_structure_rules_schema_ensure($pdo);',
    'offer_structure_rules_normalize_hierarchy($pdo);',
    '$numbers[$parentId] = offer_structure_number_for_area($area);',
    ': offer_structure_number_for_area($childArea);',
    "'number'=>\$number",
] as $needle){
    if(!str_contains($index,$needle)){
        throw new RuntimeException('offer structure is not the numbering source: '.$needle);
    }
}

foreach([
    "\$numbers[\$parentId] = (string)\$mainNo;",
    "\$numbers[\$childId] = \$mainNo.'.'.\$subNo;",
    "'number'=>\$parentNumberByArea[\$parentArea].'.'.\$childCounterByArea[\$parentArea]",
] as $obsolete){
    if(str_contains($index,$obsolete)){
        throw new RuntimeException('obsolete independent offer numbering remains: '.$obsolete);
    }
}

echo "offer structure offer numbering test passed\n";
