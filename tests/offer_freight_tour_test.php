<?php
declare(strict_types=1);
require __DIR__.'/support/offer_freight_spot_bootstrap.php';
use App\Services\OfferFreightTourService as Tours;
use App\Services\OfferBlockDataService as Data;
use App\Views\OfferFreightSpotRenderer as Renderer;
function tourCheck(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
$stop = ['kind'=>'address','address'=>'Testlager <Süd>, Straße 1, 8010 Graz','country'=>'AT'];
$area = ['kind'=>'area','area'=>'PLZ 80–89','country'=>'DE','address'=>'Alte Adresse'];
$tour = ['title'=>'Verteiltour', 'start_location'=>'Wenzel <Werndorf>', 'end_location'=>'Wenzel Graz', 'rate'=>'85,25','unit'=>'half_hour','loading'=>[$stop,$area],'unloading'=>[$area,$stop],'start_at'=>'2026-09-24T09:00','end_at'=>'2026-09-24T10:01'];
foreach (Tours::FLAGS as $key=>$label) $tour[$key] = '1';
$countries = ['AT'=>'Österreich','DE'=>'Deutschland'];
$save = static fn(array $rows): array => Tours::fromPost(['spot_tours_marker'=>1,'spot_tours'=>$rows], [], $countries);
$saved = $save([$tour]);
tourCheck($saved[0]['rate'] === '85.25' && $saved[0]['loading'][1]['address'] === '', 'Normalize price and discard stale address.');
tourCheck(Tours::quote($saved[0])['total_cents'] === 25575, '61 minutes billed as three half-hours.');
foreach ([['hour','09:00','10:00',1],['hour','09:00','10:01',2],['half_hour','09:00','09:30',1],['half_hour','09:00','09:31',2]] as [$unit,$start,$end,$units]) {
    $row = array_replace($saved[0], ['unit'=>$unit,'start_at'=>'2026-09-24T'.$start,'end_at'=>'2026-09-24T'.$end]);
    tourCheck(Tours::quote($row)['units'] === $units, 'Started-unit boundary '.$unit.' '.$end);
}
foreach ([['2026-09-24T23:59','2026-09-25T00:00',1],['2026-09-24T23:59','2026-09-25T00:01',2],['2026-03-29T00:00','2026-03-30T00:00',1],['2026-10-25T00:00','2026-10-26T00:00',1]] as [$start,$end,$units]) {
    tourCheck(Tours::quote(array_replace($saved[0], ['unit'=>'day','start_at'=>$start,'end_at'=>$end]))['units'] === $units, 'Calendar days including DST and midnight.');
}
foreach ([['start_location'=>''],['end_location'=>'   '],['start_location'=>[]],['loading'=>[]],['unloading'=>[]],['rate'=>'-2'],['rate'=>'1.234'],['rate'=>'abc'],['unit'=>'minute'],['end_at'=>'2026-09-24T09:00'],['start_at'=>'2026-02-30T09:00'],['end_at'=>''],['loading'=>[['kind'=>'area','country'=>'AT','area'=>'']]],['loading'=>[['kind'=>'address','country'=>'XX','address'=>'test']]]] as $invalid) {
    try { $save([array_replace($tour,$invalid)]); throw new RuntimeException('Invalid tour accepted: '.json_encode($invalid)); }
    catch (InvalidArgumentException $expected) {}
}
$block = ['block_code'=>'freight.spot','data_json'=>json_encode(['editor'=>'freight_spot','spot_tours'=>$saved])];
$data = Data::instanceData($block);
tourCheck($data['spot_tours'] === $saved, 'Tour survives JSON and instance load.');
$effective = Data::effectiveInstanceData($block);
tourCheck($effective['spot_tours'] === $saved && str_contains(Renderer::html($effective),'255,75'), 'Effective offer data and PDF path retain tours.');
tourCheck(Tours::fromPost([], $saved, $countries) === $saved, 'Old forms preserve tours.');
tourCheck(Tours::fromPost(['spot_tours_marker'=>1], $saved, $countries) === [], 'Removing all tours persists.');
foreach (['html'=>Renderer::html($data),'plain'=>Renderer::plain($data)] as $format=>$out) {
    foreach (['Verteiltour','Ladestelle 2','Entladestelle 2','PLZ 80–89','255,75','85,25','½ Stunde'] as $text) tourCheck(str_contains($out,$text), $format.' missing '.$text);
    foreach (Tours::FLAGS as $label) tourCheck(str_contains($out,$label.': Ja'), $format.' missing flag '.$label);
    if ($format === 'html') tourCheck(!str_contains($out,'<Süd>') && str_contains($out,'&lt;Süd&gt;'), 'Escape address HTML.');
    tourCheck(!str_contains($out, 'Gesamtpreis Stückgut / LTL'), 'Tour price must not enter flat-rate LTL total.');
}
$tariff = $save([array_replace($tour,['start_at'=>'','end_at'=>'','unit'=>'day'])]);
tourCheck(Tours::quote($tariff[0])['total_cents'] === null, 'Tariff without duration has no total.');
tourCheck(str_contains(Renderer::plain(['spot_tours'=>$tariff]), 'je Kalendertag'), 'Calendar tariff label.');
$withFreight = $data + ['spot_rows'=>[]];
$withFreight['spot_rows'] = [['spot_type'=>'ftl','quantity'=>'1','price'=>'100','loading_unit_label'=>'Trailer','sender_zip'=>'8010','recipient_zip'=>'80331']];
tourCheck(str_contains(Renderer::html($withFreight),'Verteiltour') && str_contains(Renderer::html($withFreight),'Trailer'), 'Mixed FTL and tour output.');
$placeholderData = $data;
$placeholderData['spot_rows'] = [\App\Services\OfferFreightSpotService::emptyRow()];
tourCheck(!str_contains(Renderer::html($placeholderData), 'Fracht LTL'), 'Tour-only offer must not render the technical empty LTL position.');
$negativeFlags = $tour;
foreach (Tours::FLAGS as $key=>$label) $negativeFlags[$key] = '0';
foreach (Tours::FLAGS as $label) tourCheck(str_contains(Renderer::plain(['spot_tours'=>$save([$negativeFlags])]), $label.': Nein'), 'Explicit negative parameters.');
tourCheck(count($save([$tour,$tour])) === 2, 'Independent tours must not be merged.');
echo "Tour service, started units, calendar days, validation, JSON round-trip and quote output passed.\n";

foreach (['html','plain'] as $format) {
    $single = Renderer::$format($data);
    tourCheck(!str_contains($single, 'Tour 1'), 'Single tour must not have a numbered prefix.');
    $multiple = Renderer::$format(['spot_tours'=>[$saved[0],$saved[0]]]);
    tourCheck(str_contains($multiple, 'Tour 1 · Verteiltour') && str_contains($multiple, 'Tour 2 · Verteiltour'), 'Multiple tours retain numbering.');
    tourCheck(str_contains($single, '85,25 EUR') && str_contains($single, '255,75 EUR'), 'Same money format as freight.');
    $prefix = Renderer::$format($data + ['pdf_currency_prefix'=>true]);
    tourCheck(str_contains($prefix, '€ 85,25') && str_contains($prefix, '€ 255,75'), 'Currency prefix is respected.');
}
$html = Renderer::html($data);
tourCheck(str_contains($html, 'Gesamtpreis Tour') && str_contains($html, '<thead>') && str_contains($html, 'border-top:0.9mm solid #82BC21'), 'Structured FTL-style output and price table.');
tourCheck(!str_contains(Renderer::html(['spot_tours'=>$tariff]), 'Gesamtpreis Tour'), 'No invented total without duration.');

foreach (['html','plain'] as $format) {
    $out = Renderer::$format($data);
    tourCheck(str_contains($out, 'Startpunkt') && str_contains($out, 'Endpunkt'), 'Endpoint labels in '.$format);
    tourCheck(str_contains($out, $format === 'html' ? 'Wenzel &lt;Werndorf&gt;' : 'Wenzel <Werndorf>') && str_contains($out, 'Wenzel Graz'), 'Distinct endpoints and escaping in '.$format);
}
$sameDepot = $save([array_replace($tour, ['end_location'=>$tour['start_location']])]);
tourCheck($sameDepot[0]['start_location'] === $sameDepot[0]['end_location'], 'A round tour may return to its start.');
$legacy = $tour;
unset($legacy['start_location'], $legacy['end_location']);
$normalizedLegacy = Tours::normalize([$legacy]);
tourCheck($normalizedLegacy[0]['start_location'] === '' && $normalizedLegacy[0]['end_location'] === '', 'Do not invent locations for existing tours.');
tourCheck(str_contains(Renderer::plain(['spot_tours'=>$normalizedLegacy]), 'Startpunkt: Nicht angegeben'), 'Legacy tours remain readable with missing endpoints marked.');
try { $save([$legacy]); throw new RuntimeException('Legacy tour saved without endpoints.'); }
catch (InvalidArgumentException $expected) { tourCheck(str_contains($expected->getMessage(), 'Startpunkt'), 'Actionable missing endpoint message.'); }

$structured = ['kind'=>'address','country'=>'AT','name'=>'Firma <Süd>','street'=>'Teststraße 1','zip'=>'08010','city'=>'Graz','address'=>'Alte Freitextadresse'];
$structuredTour = $save([array_replace($tour, ['loading'=>[$structured]])]);
tourCheck($structuredTour[0]['loading'][0]['address'] === '' && $structuredTour[0]['loading'][0]['zip'] === '08010', 'Structured fields replace legacy text without losing leading postal zero.');
foreach (['street','zip','city'] as $field) {
    try { $save([array_replace($tour, ['loading'=>[array_replace($structured, [$field=>''])]])]); throw new RuntimeException('Incomplete structured address accepted.'); }
    catch (InvalidArgumentException $expected) { tourCheck(str_contains($expected->getMessage(), 'Straße, PLZ und Ort'), 'Actionable structured-address validation.'); }
}
$structuredHtml = Renderer::html(['spot_tours'=>$structuredTour]);
tourCheck(str_contains($structuredHtml, 'Firma &lt;Süd&gt;') && str_contains($structuredHtml, 'Teststraße 1') && str_contains($structuredHtml, '08010 Graz') && !str_contains($structuredHtml, 'Alte Freitextadresse'), 'Structured PDF address and escaping.');
$asArea = $save([array_replace($tour, ['loading'=>[array_replace($structured, ['kind'=>'area','area'=>'Großraum Graz'])]])]);
foreach (['name','street','zip','city','address'] as $field) tourCheck($asArea[0]['loading'][0][$field] === '', 'Area drops stale address '.$field);
tourCheck(Tours::addressText($saved[0]['loading'][0]) === $stop['address'], 'Legacy free-text address remains readable.');
