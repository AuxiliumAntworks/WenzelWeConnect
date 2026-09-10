<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
use App\Services\SeaFreightOfferService as Service;
use App\Services\SeaFreightRenderer as Renderer;
function seaCheck(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } }
$transport = ['origin_place'=>'SHENZHEN', 'destination_place'=>'Koper', 'origin_incoterm'=>'FOB', 'destination_incoterm'=>'CFR', 'price'=>'3500'];
$stop = ['relation_type'=>'customs_stop', 'customs_place'=>'  Koper – Zollbüro  ', 'notes'=>'Prüfung <Dokumente>'];
$_POST = ['sea_relations'=>[9=>$transport, 3=>$stop, 12=>array_replace($transport, ['origin_place'=>'Koper', 'destination_place'=>'Nagykanizsa'])]];
$data = Service::dataFromPost();
seaCheck(array_column($data['relations'], 'relation_type') === ['transport','customs_stop','transport'], 'POST order must survive non-contiguous indices.');
seaCheck($data['relations'][1]['customs_place'] === 'Koper – Zollbüro', 'Trim and umlauts.');
$reloaded = Service::effectiveData(json_decode(json_encode($data, JSON_THROW_ON_ERROR), true));
seaCheck($reloaded === $data, 'Stored JSON roundtrip must preserve ordered entries.');
$html = Renderer::pdfHtml($reloaded);
seaCheck(strpos($html, 'SHENZHEN') < strpos($html, 'Zollstopp: Koper – Zollbüro') && strpos($html, 'Zollstopp: Koper – Zollbüro') < strpos($html, 'Nagykanizsa'), 'PDF order.');
seaCheck(str_contains($html, 'Prüfung &lt;Dokumente&gt;'), 'Escape customs notes.');
$plain = Renderer::plain($reloaded);
seaCheck(strpos($plain, 'SHENZHEN') < strpos($plain, 'Zollstopp:') && strpos($plain, 'Zollstopp:') < strpos($plain, 'Nagykanizsa'), 'Plain text order.');
$stopOnly = ['relations'=>[$stop]];
$html = Renderer::pdfHtml($stopOnly);
foreach (['Preis je', 'Container', 'Incoterms', 'FCA', 'DAP', 'EUR'] as $unexpected) { seaCheck(!str_contains($html, $unexpected), 'No transport defaults for customs: '.$unexpected); }
seaCheck(Service::hasBusinessData($stop), 'A customs place alone counts as business data.');
seaCheck(!Service::hasBusinessData(['relation_type'=>'customs_stop', 'price'=>'123']), 'Empty customs place is not business data.');
$form = Renderer::formHtml($stopOnly);
seaCheck(str_contains($form, 'name="sea_relations[0][customs_place]"') && str_contains($form, 'required maxlength="250"'), 'Required customs place editor.');
$_POST = ['sea_relations'=>[['relation_type'=>'customs_stop', 'customs_place'=>'   ']]];
try { Service::dataFromPost(); throw new RuntimeException('Empty customs place accepted.'); }
catch (InvalidArgumentException $exception) { seaCheck(str_contains($exception->getMessage(), 'Relation 1'), 'Actionable validation.'); }
seaCheck(Service::effectiveData(['relations'=>[$transport]])['relations'][0]['relation_type'] === 'transport', 'Legacy relation defaults to transport.');
$costStop = array_replace($stop, ['extras'=>[
    'import_customs'=>['enabled'=>1, 'value'=>'82.50'],
    'customs_outlay'=>['enabled'=>1, 'value'=>'laut Prüfung <Beleg>'],
    'bill_of_lading'=>['value'=>'999.99'],
], 'other_costs'=>"Dokumente & Freigabe EUR 41\nPrüfung <Original>"]);
$_POST = ['sea_relations'=>[4=>$transport, 8=>$costStop], 'sea_block_costs_present'=>1,
    'sea_block_costs'=>['other_costs'=>'Übergreifend EUR 19']];
$costData = Service::dataFromPost();
$costReload = Service::effectiveData(json_decode(json_encode($costData, JSON_THROW_ON_ERROR), true));
seaCheck($costReload === $costData, 'Customs costs survive POST and stored JSON roundtrip.');
$costHtml = Renderer::pdfHtml($costReload);
$costPlain = Renderer::plain($costReload);
foreach ([$costHtml, $costPlain] as $output) {
    seaCheck(substr_count($output, 'EUR 82,50') === 1, 'Customs amount output once.');
    seaCheck(strpos($output, 'Zollstopp:') < strpos($output, 'EUR 82,50') && strpos($output, 'EUR 82,50') < strpos($output, 'Übergreifend'), 'Costs belong to customs stop before independent costs.');
    seaCheck(!str_contains($output, '999,99'), 'Unchecked costs excluded.');
}
seaCheck(str_contains($costHtml, 'laut Prüfung &lt;Beleg&gt;') && str_contains($costHtml, 'Dokumente &amp; Freigabe'), 'Escape customs cost text.');
$costForm = Renderer::formHtml($costReload);
seaCheck(str_contains($costForm, '<details open><summary><strong>Separate Kosten</strong>') && str_contains($costForm, 'name="sea_relations[1][extras][import_customs][value]" value="82.50"'), 'Saved customs costs shown and expanded.');
$_POST = ['sea_relations'=>[$stop]];
$cleared = Service::dataFromPost($costData);
seaCheck(!str_contains(Renderer::pdfHtml($cleared), 'data-sea-separate-costs'), 'Clearing customs costs removes its output.');
seaCheck(str_contains(Renderer::pdfHtml($cleared), 'Übergreifend'), 'Clearing customs costs preserves independent costs.');
echo "sea freight customs stop tests passed\n";
