<?php
declare(strict_types=1);
require __DIR__.'/tenant_offer_pdf_matrices_test.php';
$bulk=$stand;$json='[{"kg":"1750","unit":"ldm"},{"kg":"333.5","unit":"cbm"}]';
$bulk['content']['offer_freight_matrices'][0]['bulkiness_rules_json']=$json;
$html=$renderer->render($bulk)[3]['html'];
matrixAssert(str_contains($html,'1.750 kg je ldm')&&str_contains($html,'333,5 kg je cbm'),'Saved bulkiness missing');
matrixAssert(strpos($html,'Sperrigkeit')>strpos($html,'</table>'),'Bulkiness not below matrix');
$changed=$bulk;$changed['catalogs']['bulkiness_rules_json']='unrelated';
matrixAssert($renderer->render($changed)===$renderer->render($bulk),'Live catalog changed stored bulkiness');
$bulk['content']['offer_freight_matrices'][0]['bulkiness_rules_json']=null;
matrixAssert($renderer->render($bulk)===$renderer->render($stand),'Historical PDF changed');
$bulk['content']['offer_freight_matrices'][0]['bulkiness_rules_json']='[{"kg":"1","unit":"<script>"}]';
try{$renderer->render($bulk);throw new LogicException('Invalid saved rules accepted');}catch(DomainException){}
matrixAssert($guard->calls===0,'Bulkiness PDF used live data');
echo "Bulkiness immutable PDF, old output, isolated metadata and invalid stored values passed\n";

$bulk['content']['offer_freight_matrices'][0]['bulkiness_rules_json']='[{"text":"nach Vereinbarung / Stellplatz"}]';
$html=$renderer->render($bulk)[3]['html'];
matrixAssert(str_contains($html,'nach Vereinbarung / Stellplatz') && !str_contains($html,'kg je'),'Snapshot text changed');
matrixAssert($guard->calls===0,'Free text accessed live catalog');
