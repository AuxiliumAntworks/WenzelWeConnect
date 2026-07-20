<?php
declare(strict_types=1);

require dirname(__DIR__).'/app/Services/ZoneModelImportService.php';

use App\Services\ZoneModelImportService;

$service=new ZoneModelImportService();
$ranges=$service->parse("PLZ von\tPLZ bis\tZone\n1000\t1999\t1\n2000\t2999\t2",'AT');
if($ranges['errors']||count($ranges['rows'])!==2||count($ranges['zones'])!==2){throw new RuntimeException('range import parsing failed');}
$prefix=$service->parse("PLZ von\tPLZ bis\tZone\n80\t85\t1",'AT');
if($prefix['rows'][0]['from']!=='8000'||$prefix['rows'][0]['to']!=='8599'){throw new RuntimeException('postal prefix expansion failed');}
$single=$service->parse("PLZ;Zone\n01000;1\n02000-02999;2",'DE');
if($single['errors']||$single['rows'][0]['from']!=='01000'||$single['rows'][1]['to']!=='02999'){throw new RuntimeException('postal import parsing failed');}
$overlap=$service->parse("PLZ von,PLZ bis,Zone\n1000,1999,1\n1500,2500,2",'AT');
if(!$overlap['errors']){throw new RuntimeException('cross-zone overlap must be rejected');}
$missingCountry=$service->parse("PLZ,Zone\n1000,1",'');
if(!$missingCountry['errors']){throw new RuntimeException('country is required');}
echo "zone model import service test passed\n";
