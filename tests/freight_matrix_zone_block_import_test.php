<?php
declare(strict_types=1);
spl_autoload_register(static function(string $class): void {
    if (str_starts_with($class, 'App\\')) { require_once dirname(__DIR__).'/app/'.str_replace('\\', '/', substr($class, 4)).'.php'; }
});
use App\Services\FreightMatrixParser as Parser;
use App\Services\ZoneModelService;

function blockAssert(bool $ok, string $message): void {
    if (!$ok) { throw new RuntimeException($message); }
}
function blockInput(array $zones = [1,2,3,4,5,6,7,7], string $delimiter = "\t"): string {
    $postal = ['25/26/27/28/70/71/72/73/74','75/82/86/30/31/32/34/1/21/22/23','20/33/35/36/37/38/39/80/18/83/84/85','87/88/89/91/93/94','40/41/42/43/44/45/46/47/48/49','50/51/52/53/54/55/56/57/90/92/95/96/97/98/99','60/61/62/63/64/65/66','67/68/69'];
    $lines = [];
    foreach ($zones as $index => $zone) {
        $lines[] = implode($delimiter, ['Zone '.$zone.': ', $postal[$index]]);
        $lines[] = implode($delimiter, ['Palettenanzahl (max 680kg Gewicht pro PAL) =', '', '', '', '1', '2', '33']);
        $lines[] = implode($delimiter, ['Frachtpreis:', '', '', '', (string)(85+$index), '96', '1.450,00 €']);
        $lines[] = $delimiter.$delimiter.' ';
    }
    return implode("\r\n", $lines);
}
foreach (["\t", ';'] as $delimiter) {
    $input = blockInput(delimiter: $delimiter);
    $result = Parser::validate($input);
    blockAssert($result['ok'], implode('; ', $result['errors']));
    blockAssert($result['zone_numbers'] === range(1,8) && $result['row_count'] === 3 && $result['price_count'] === 24, 'Matrix dimensions or zone correction lost.');
    blockAssert(array_column($result['rows'], 'pallet_count') === [1,2,33], 'Pallet counts became columns.');
    blockAssert($result['rows'][1]['prices'][1] === 96.0 && $result['rows'][2]['prices'][8] === 1450.0, 'Shipment source prices were recalculated.');
    blockAssert($result['rows'][0]['weight_to_kg'] === null && $result['metadata']['gewicht'] === '680 kg pro Palette', 'Per-pallet weight became a shipment weight tier.');
    blockAssert($result['metadata']['preis'] === 'Sendungspreise; unverändert je Sendung', 'Misleading conversion metadata.');
    blockAssert($result === Parser::validate($result['raw']), 'Preview-to-save roundtrip changed or divided prices twice.');
    $result['country_code'] = 'AT';
    $payload = ZoneModelService::payloadFromValidation($result, 'Teststandort');
    blockAssert($payload['zones'][8]['ranges'] === ZoneModelService::parsePostalCodeCell('67-69'), 'Last PLZ block was merged into zone 7.');
    blockAssert($payload['zones'][7]['ranges'] === ZoneModelService::parsePostalCodeCell('60-66'), 'Zone 7 PLZ changed.');
    blockAssert(in_array(['from'=>'1','to'=>'1','label'=>'PLZ 1'], $payload['zones'][2]['ranges'], true), 'One-digit postal prefix lost.');
}
$input = blockInput();
$withCountry = Parser::validate("Land\tAT\n".$input);
blockAssert($withCountry['ok'] && $withCountry['country_code'] === 'AT', 'Explicit country lost.');
foreach ([
    str_replace('Frachtpreis:', 'Missing:', $input),
    str_replace("\t96\t", "\t\t", $input),
    str_replace("\t96\t", "\t#VALUE!\t", $input),
    str_replace("\t1\t2\t33", "\t1\t1\t33", $input),
    blockInput([1,1]),
    str_replace('67/68/69', '70/71', $input),
    $input."\nFrachtpreis:\t999",
] as $invalid) {
    blockAssert(!Parser::validate($invalid)['ok'], 'Ambiguous/incomplete block accepted.');
}
$zero = Parser::validate(str_replace("\t96\t", "\t0\t", $input));
blockAssert($zero['ok'] && $zero['rows'][1]['prices'][1] === 0.0, 'Zero price lost.');
$normal = Parser::validate("AT\tZone 1\tZone 2\nPLZ\t10-19\t20-29\n1\t85\t88\n2\t48\t50,5");
blockAssert($normal['ok'] && $normal['schema'] === 'simple_country_zones' && $normal['rows'][1]['prices'][1] === 48.0, 'Existing matrix changed.');
$legacy = Parser::validate("Zonen\tAT\t1\t2\n1\tVP\t85\t88\n2\tVP\t96\t101");
blockAssert($legacy['ok'] && $legacy['rows'][1]['prices'][1] === 96.0, 'Legacy source VP was implicitly divided.');
echo "freight_matrix_zone_block_import_test: ok\n";
