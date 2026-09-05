<?php
declare(strict_types=1);

$root=dirname(__DIR__);
$structure=file_get_contents($root.'/app/Services/OfferStructureService.php');
$numbering=file_get_contents($root.'/app/Services/OfferBlockNumberingService.php');
if($structure===false||$numbering===false){throw new RuntimeException('offer structure numbering sources missing');}

foreach([
    'public static function numberForArea(string $area): string',
    'self::rulesSchemaEnsure($pdo);',
    'self::rulesNormalizeHierarchy($pdo);',
    '$numbers[$parentId] = self::numberForArea($area);',
    ': self::numberForArea($childArea);',
    "'number'=>\$number",
] as $needle){
    if(!str_contains($structure."\n".$numbering,$needle)){
        throw new RuntimeException('offer structure is not the numbering source: '.$needle);
    }
}

foreach([
    "\$numbers[\$parentId] = (string)\$mainNo;",
    "\$numbers[\$childId] = \$mainNo.'.'.\$subNo;",
    "'number'=>\$parentNumberByArea[\$parentArea].'.'.\$childCounterByArea[\$parentArea]",
] as $obsolete){
    if(str_contains($structure."\n".$numbering,$obsolete)){
        throw new RuntimeException('obsolete independent offer numbering remains: '.$obsolete);
    }
}

echo "offer structure offer numbering test passed\n";
