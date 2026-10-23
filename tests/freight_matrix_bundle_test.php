<?php
declare(strict_types=1);
spl_autoload_register(static function(string $class): void {
    if (str_starts_with($class, 'App\\')) { require_once dirname(__DIR__).'/app/'.str_replace('\\', '/', substr($class, 4)).'.php'; }
});
use App\Services\FreightMatrixImportSelection as Selection;
use App\Services\FreightMatrixBundleParser as Bundle;

function bundleCheck(bool $ok, string $message): void {
    if (!$ok) { throw new RuntimeException($message); }
}
$source = file_get_contents(__DIR__.'/fixtures/freight_matrix_bundle.tsv');
$flat = "| &#x20;&#x20;&#x20; |\n| --- |\n**Anzahl**\n| &#x20; |\n| --- |\n**komplett Österreich**\n| &#x20; |\n| --- |\npro Bund\n| &#x20; |\n| --- |\n€ 10,34 Preis";
$markdown = "| Anzahl | komplett Österreich |\n| --- | ---: |\n| pro Bund | € 10,34 |";
foreach ([$source, $flat, $markdown, str_replace("\t", ';', $source), str_replace('€ 10,34', '10.34 EUR', $source),
    "\xef\xbb\xbf".str_replace("\n", "\r\n", $source), iconv('UTF-8', 'Windows-1252', $source),
    str_replace('€ ', "€\xc2\xa0", $source), str_replace("\n", "\n\t\t\n", $source)] as $input) {
    foreach ([null, 'FP'] as $basis) {
        $v = Selection::validate($input, $basis);
        bundleCheck($v['ok'], implode('; ', $v['errors']));
        bundleCheck($v['schema'] === Bundle::SCHEMA && $v['country_code'] === 'AT', 'Wrong type/country');
        bundleCheck($v['rows'][0]['prices'] === [1=>10.34] && $v['rows'][0]['pallet_count'] === 1, 'Unit price changed');
        bundleCheck($v['rows'][0]['label'] === 'pro Bund' && $v['rows'][0]['info'] === '', 'Label or manual note changed');
        bundleCheck($v['metadata']['zone_labels'] === [1=>'komplett Österreich'], 'Country label lost');
        bundleCheck(Selection::validate($v['raw'], $basis) === $v, 'Reparse changed tariff');
        $geo = App\Services\ZoneModelService::payloadFromValidation($v, 'Synthetic origin');
        bundleCheck($geo['text_zones'] && $geo['zones'][1]['ranges'] === [], 'Invented postal mapping');
    }
}
foreach (['VP', 'PP', 'GW'] as $basis) { bundleCheck(!Selection::validate($source, $basis)['ok'], 'Wrong basis accepted'); }
foreach ([
    str_replace('10,34', '', $source), str_replace('10,34', '10,34,99', $source),
    str_replace('10,34', '10,34 Preis nur gültig in Kombination mit Palettenversand', $source),
    str_replace('10,34', '1e3', $source), str_replace('10,34', '-10,34', $source),
    str_replace('Österreich', 'Deutschland', $source), $source."\npro Bund\t20,00",
    str_replace('€ 10,34', "€ 10,34\t€ 99", $source), str_replace('10,34', '9999999999', $source),
] as $bad) { bundleCheck(!Selection::validate($bad, 'FP')['ok'], 'Malformed tariff accepted'); }
Bundle::assertMatrix(['country_code'=>'AT', 'pallet_type_code'=>'BUND']);
foreach ([['country_code'=>'DE','pallet_type_name'=>'Bund'], ['country_code'=>'AT','pallet_type_name'=>'Palette']] as $set) {
    try { Bundle::assertMatrix($set); throw new LogicException('Wrong matrix accepted'); }
    catch (RuntimeException $e) { bundleCheck(!$e instanceof LogicException, $e->getMessage()); }
}
// The AI must prove the unit and Austria column using unchanged source cells.
$aiSource = "Anzahl\tkomplett Österreich\npro Bund\t€ 10,34";
$cell = static fn(int $r, int $c, string $t): array => compact('r','c','t');
$geo = $cell(1,2,'komplett Österreich');
$mapping = [
    'status'=>'ok','abort_reasons'=>[], 'orientation'=>'zones_as_columns','matrix_type'=>'single_unit_price',
    'source_price_meaning'=>'per_unit','price_unit'=>'absolute','currency'=>'EUR',
    'table_range'=>['first_row'=>1,'last_row'=>2,'first_col'=>1,'last_col'=>2],
    'zones'=>[['zone_number'=>1,'zone_number_source'=>'sequence','header_cell'=>$geo,'geography'=>'region','geo_cells'=>[$geo],'special'=>null]],
    'tiers'=>[['tier_index'=>1,'kind'=>'single','label_cell'=>$cell(2,1,'pro Bund'),'quantity'=>null,'weight_from_kg'=>null,'weight_to_kg'=>null,'loading_meter'=>null]],
    'prices'=>[['tier_index'=>1,'zone_number'=>1,'cell'=>$cell(2,2,'€ 10,34'),'state'=>'price','value'=>10.34,'ambiguous_number'=>false]],
    'unassigned_numeric_cells'=>[],'notes'=>[],
];
foreach (['region','country'] as $kind) {
    $mapping['zones'][0]['geography']=$kind;
    $v=(new App\Services\FreightMatrixAiValidation(new App\Services\FreightMatrixAiGrid($aiSource)))->validate($mapping,'FP');
    bundleCheck($v['preview']['schema']===Bundle::SCHEMA && $v['preview']['rows'][0]['prices']===[1=>10.34], 'AI price/geography changed');
}
foreach (['PP','VP'] as $basis) {
    try { (new App\Services\FreightMatrixAiValidation(new App\Services\FreightMatrixAiGrid($aiSource)))->validate($mapping,$basis); throw new LogicException('AI accepted wrong basis'); }
    catch(RuntimeException $e) { bundleCheck(!$e instanceof LogicException, $e->getMessage()); }
}
echo "Bundle parser: source formats, one unit, Austria, manual notes, invalid inputs and AI source mapping passed.\n";
