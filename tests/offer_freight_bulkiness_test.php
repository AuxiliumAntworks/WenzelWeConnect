<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
use App\Services\OfferFreightBulkinessService as Bulk;
function bulkAssert(bool $ok,string $message): void {if(!$ok)throw new RuntimeException($message);}
$rows=Bulk::normalize([['kg'=>'1750','unit'=>'ldm'],['kg'=>'333,500','unit'=>'cbm']]);
bulkAssert($rows===[['kg'=>'1750','unit'=>'ldm'],['kg'=>'333.5','unit'=>'cbm']],'Numeric normalization');
$json=json_encode($rows,JSON_THROW_ON_ERROR);
bulkAssert(Bulk::lines($json)===['1.750 kg je ldm','333,5 kg je cbm'],'Display units/decimals');
bulkAssert(Bulk::decode(null)===[]&&Bulk::decode('[]')===[],'Historical empty data');
foreach([null,'bad',[[ 'kg'=>'0','unit'=>'ldm']], [['kg'=>'-1','unit'=>'cbm']],[['kg'=>'nan','unit'=>'ldm']],[['kg'=>'1e3','unit'=>'ldm']],[['kg'=>'1.1234','unit'=>'ldm']],[['kg'=>'12','unit'=>'kg']],[['kg'=>'','unit'=>'ldm']],[['kg'=>[],'unit'=>'ldm']],[['kg'=>'<script>1</script>','unit'=>'cbm']]] as $bad){try{Bulk::normalize($bad);throw new LogicException('Invalid data accepted');}catch(DomainException){}}
$html=App\Views\OfferFreightBulkinessRenderer::html($json);
bulkAssert(str_contains($html,'Sperrigkeit')&&str_contains($html,'1.750 kg je ldm')&&str_contains($html,'333,5 kg je cbm'),'HTML output');
bulkAssert(App\Views\OfferFreightBulkinessRenderer::html(null)==='','Old output changed');
echo "Bulkiness normalization, units, old data, invalid inputs and HTML passed\n";

$text='bis 1.750 kg / Stellplatz – nach Vereinbarung';
$free=Bulk::normalize([['text'=>$text]]);
bulkAssert($free===[['text'=>$text]] && Bulk::lines(json_encode($free))===[$text],'Free text changed or automatic suffix added');
bulkAssert(Bulk::normalize([['text'=>'0']])===[['text'=>'0']],'Numeric restriction remains');
foreach (['', '   ', str_repeat('a',501), "line\nline", "bad\0text", "\xff", []] as $bad) {
    try { Bulk::normalize([['text'=>$bad]]); throw new LogicException('Invalid free text accepted'); } catch (DomainException) {}
}
$markup='<b>keine automatische Formatierung</b> & Zuschlag';
$html=App\Views\OfferFreightBulkinessRenderer::html(json_encode([['text'=>$markup]]));
bulkAssert(!str_contains($html,'<b>') && str_contains($html,'&lt;b&gt;'),'Free text not escaped');
bulkAssert(count(Bulk::normalize(array_fill(0,100,['text'=>str_repeat('W',500)])))===100,'Bounded maximum rejected');
echo "Free text, limits, no unit suffix, escaping and legacy compatibility passed\n";
