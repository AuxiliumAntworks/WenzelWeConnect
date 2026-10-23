<?php
declare(strict_types=1);
spl_autoload_register(static function(string $class): void {
    if (str_starts_with($class, 'App\\')) { require_once dirname(__DIR__).'/app/'.str_replace('\\', '/', substr($class, 4)).'.php'; }
});
use App\Services\FreightMatrixImportSelection as Selection;
use App\Services\FreightMatrixBundleParser as Bundle;

function parcelCheck(bool $ok, string $message): void {
    if (!$ok) { throw new RuntimeException($message); }
}
$source = file_get_contents(__DIR__.'/fixtures/freight_matrix_parcel_country.tsv');
$flat = "| &#x20;&#x20;&#x20; |\n| --- |\n**Anzahl**\n| &#x20; |\n| --- |\n**komplett Österreich**\n| &#x20; |\n| --- |\npro Paket\n| &#x20; |\n| --- |\n€ 28,00 Preis";
$markdown = "| Anzahl | komplett Österreich |\n| --- | ---: |\n| pro Paket | € 28,00 |";
foreach ([$source, "Tarif für Pakete 262x95,5x2 cm – 15 KG\n".$source, $flat, $markdown, str_replace("\t", ';', $source), str_replace('€ 28,00', '28.00 EUR', $source),
    "\xef\xbb\xbf".str_replace("\n", "\r\n", $source), iconv('UTF-8', 'Windows-1252', $source),
    str_replace('€ ', "€\xc2\xa0", $source), str_replace("\n", "\n\t\t\n", $source)] as $input) {
    foreach ([null, 'PP'] as $basis) {
        $v = Selection::validate($input, $basis);
        parcelCheck($v['ok'], implode('; ', $v['errors']));
        parcelCheck($v['schema'] === Bundle::PARCEL_SCHEMA && $v['country_code'] === 'AT', 'Wrong type/country');
        parcelCheck($v['rows'][0]['prices'] === [1=>28.00] && $v['rows'][0]['pallet_count'] === 1, 'Unit price changed');
        parcelCheck($v['rows'][0]['label'] === 'pro Paket' && $v['rows'][0]['info'] === '', 'Label or manual note changed');
        parcelCheck($v['metadata']['zone_labels'] === [1=>'komplett Österreich'], 'Country label lost');
        parcelCheck(Selection::validate($v['raw'], $basis) === $v, 'Reparse changed tariff');
        $geo = App\Services\ZoneModelService::payloadFromValidation($v, 'Synthetic origin');
        parcelCheck($geo['text_zones'] && $geo['zones'][1]['ranges'] === [], 'Invented postal mapping');
    }
}
foreach (['VP', 'FP', 'GW'] as $basis) { parcelCheck(!Selection::validate($source, $basis)['ok'], 'Wrong basis accepted'); }
foreach ([
    "Tarif für Bunde Inland\n".$source, "Tarif für Pakete nur bei Palettenversand\n".$source,
    str_replace('28,00', '', $source), str_replace('28,00', '28,00,99', $source),
    str_replace('28,00', '28,00 Preis nur gültig in Kombination mit Palettenversand', $source),
    str_replace('28,00', '1e3', $source), str_replace('28,00', '-28,00', $source),
    str_replace('Österreich', 'Deutschland', $source), $source."\npro Paket\t20,00",
    str_replace('€ 28,00', "€ 28,00\t€ 99", $source), str_replace('28,00', '9999999999', $source),
] as $bad) { parcelCheck(!Selection::validate($bad, 'PP')['ok'], 'Malformed tariff accepted'); }
Bundle::assertMatrix(['country_code'=>'AT', 'pallet_type_code'=>'PK'], Bundle::PARCEL_SCHEMA);
Bundle::assertMatrix(['country_code'=>'AT', 'pallet_type_name'=>'Paket'], Bundle::PARCEL_SCHEMA);
foreach ([['country_code'=>'DE','pallet_type_name'=>'Paket'], ['country_code'=>'AT','pallet_type_name'=>'Palette']] as $set) {
    try { Bundle::assertMatrix($set, Bundle::PARCEL_SCHEMA); throw new LogicException('Wrong matrix accepted'); }
    catch (RuntimeException $e) { parcelCheck(!$e instanceof LogicException, $e->getMessage()); }
}
// The AI must prove the unit and Austria column using unchanged source cells.
$aiSource = "Anzahl\tkomplett Österreich\npro Paket\t€ 28,00";
$cell = static fn(int $r, int $c, string $t): array => compact('r','c','t');
$geo = $cell(1,2,'komplett Österreich');
$mapping = [
    'status'=>'ok','abort_reasons'=>[], 'orientation'=>'zones_as_columns','matrix_type'=>'single_unit_price',
    'source_price_meaning'=>'per_package','price_unit'=>'absolute','currency'=>'EUR',
    'table_range'=>['first_row'=>1,'last_row'=>2,'first_col'=>1,'last_col'=>2],
    'zones'=>[['zone_number'=>1,'zone_number_source'=>'sequence','header_cell'=>$geo,'geography'=>'region','geo_cells'=>[$geo],'special'=>null]],
    'tiers'=>[['tier_index'=>1,'kind'=>'single','label_cell'=>$cell(2,1,'pro Paket'),'quantity'=>null,'weight_from_kg'=>null,'weight_to_kg'=>null,'loading_meter'=>null]],
    'prices'=>[['tier_index'=>1,'zone_number'=>1,'cell'=>$cell(2,2,'€ 28,00'),'state'=>'price','value'=>28.00,'ambiguous_number'=>false]],
    'unassigned_numeric_cells'=>[],'notes'=>[],
];
foreach (['region','country'] as $kind) {
    $mapping['zones'][0]['geography']=$kind;
    $v=(new App\Services\FreightMatrixAiValidation(new App\Services\FreightMatrixAiGrid($aiSource)))->validate($mapping,'PP');
    parcelCheck($v['preview']['schema']===Bundle::PARCEL_SCHEMA && $v['preview']['rows'][0]['prices']===[1=>28.00], 'AI price/geography changed');
}
foreach (['FP','VP'] as $basis) {
    try { (new App\Services\FreightMatrixAiValidation(new App\Services\FreightMatrixAiGrid($aiSource)))->validate($mapping,$basis); throw new LogicException('AI accepted wrong basis'); }
    catch(RuntimeException $e) { parcelCheck(!$e instanceof LogicException, $e->getMessage()); }
}
// A numeric title remains an explicit non-imported note outside the mapped tariff.
$titleSource="Tarif für Pakete 262x95,5x2 cm – 15 KG\n".$aiSource;
$titleMap=$mapping;
$titleMap['table_range']['first_row']=2; $titleMap['table_range']['last_row']=3;
$titleMap['zones'][0]['header_cell']['r']++; $titleMap['zones'][0]['geo_cells'][0]['r']++;
$titleMap['tiers'][0]['label_cell']['r']++; $titleMap['prices'][0]['cell']['r']++;
$titleMap['notes']=[['kind'=>'dimension','cell'=>$cell(1,1,'Tarif für Pakete 262x95,5x2 cm – 15 KG'),'text'=>'Maße und Gewicht aus der Überschrift; Eingabe über Frachtfelder.']];
$v=(new App\Services\FreightMatrixAiValidation(new App\Services\FreightMatrixAiGrid($titleSource)))->validate($titleMap,'PP');
parcelCheck($v['preview']['rows'][0]['weight_to_kg']===null && $v['preview']['rows'][0]['prices']===[1=>28.0], 'Title became tariff data');
echo "Parcel country parser: source formats, one unit, Austria, manual notes, invalid inputs and AI source mapping passed.\n";
