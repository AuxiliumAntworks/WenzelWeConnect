<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
use App\Services\SeaFreightOfferService as Service;
use App\Services\SeaFreightRenderer as Renderer;
function checkBlockCosts(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } }
$old = Service::effectiveData(['relations'=>[
 ['origin_place'=>'Shenzhen','destination_place'=>'Koper','price'=>'3500','extras'=>['bill_of_lading'=>['enabled'=>1,'value'=>'91']]],
 ['relation_type'=>'customs_stop','customs_place'=>'Koper'],
 ['origin_place'=>'Koper','destination_place'=>'Graz','price'=>'1885'],
]]);
checkBlockCosts(!array_filter($old['block_costs']['extras'], fn($v)=>$v['enabled']), 'Old offers have no enabled block costs');
checkBlockCosts(!str_contains(Renderer::pdfHtml($old), 'data-sea-block-costs-pdf'), 'No empty heading');
$_POST=['sea_block_costs_present'=>1,'sea_block_costs'=>['extras'=>[
 'bill_of_lading'=>['enabled'=>1,'value'=>'123.45'], 'cash_advance'=>['enabled'=>1,'value'=>'2.5'],
 'insurance'=>['enabled'=>1,'value'=>'4'], 'customs_outlay'=>['enabled'=>1,'value'=>'nach Prüfung'],
 'unknown'=>['enabled'=>1,'value'=>'forged'],
], 'other_costs'=>"Übergreifende Prüfung EUR 45\nDokumente <Original>"]];
$data=Service::dataFromPost($old);
checkBlockCosts($data['relations']===$old['relations'], 'Independent costs preserve relations');
checkBlockCosts(!isset($data['block_costs']['extras']['unknown']), 'Only snapshot codes accepted');
checkBlockCosts(Service::effectiveData(json_decode(json_encode($data),true))===$data, 'JSON roundtrip');
$html=Renderer::pdfHtml($data); $plain=Renderer::plain($data);
foreach (['EUR 123,45','2,5 %','4 ‰ von Warenwert und Frachtkosten','nach Prüfung'] as $needle) {
 checkBlockCosts(substr_count($html,$needle)===1 && substr_count($plain,$needle)===1, 'Single output: '.$needle);
}
checkBlockCosts(str_contains($html,'EUR 91,00'), 'Relation cost preserved');
checkBlockCosts(str_contains($html,'Dokumente &lt;Original&gt;'), 'Escaping');
checkBlockCosts(strpos($html,'data-sea-block-costs-pdf')>strpos($html,'DAP Graz'), 'Output after relations');
checkBlockCosts(substr_count($plain,'Separate Kosten für den gesamten Baustein')===1, 'Single heading');
checkBlockCosts(str_contains(Renderer::formHtml($data),'data-sea-block-costs><input type="hidden" name="sea_block_costs_present" value="1"><details open>'), 'Reopened selection visible');
$_POST=[];
checkBlockCosts(Service::dataFromPost($data)['block_costs']===$data['block_costs'], 'Missing marker preserves costs');
$_POST=['sea_block_costs_present'=>1]; $cleared=Service::dataFromPost($data);
checkBlockCosts(!array_filter($cleared['block_costs']['extras'],fn($v)=>$v['enabled']) && $cleared['block_costs']['other_costs']==='', 'All costs removable');
checkBlockCosts($cleared['relations']===$data['relations'], 'Clearing preserves relations');
checkBlockCosts(str_contains(Renderer::pdfHtml(['block_costs'=>$data['block_costs']]),'EUR 123,45'), 'Output without business relation');
$bad=Service::effectiveData(['block_costs'=>['extras'=>['bill_of_lading'=>['value'=>[],'enabled'=>[]]],'other_costs'=>[]]]);
checkBlockCosts(!$bad['block_costs']['extras']['bill_of_lading']['enabled'] && $bad['block_costs']['other_costs']==='', 'Malformed values safe');
echo "sea freight block costs tests passed\n";
