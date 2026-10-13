<?php
declare(strict_types=1);

require_once __DIR__.'/../app/Services/OfferFreightRowLabelService.php';
require_once dirname(__DIR__).'/app/Services/ZoneModelService.php';
require_once dirname(__DIR__).'/app/Services/FreightMatrixCatalogService.php';
require_once dirname(__DIR__).'/app/Services/FreightMatrixParser.php';
require_once dirname(__DIR__).'/app/Services/FreightMatrixDestinationParser.php';

require_once dirname(__DIR__).'/app/Services/FreightMatrixParcelParser.php';
require_once dirname(__DIR__).'/app/Services/FreightMatrixCountryParcelParser.php';
require_once dirname(__DIR__).'/app/Services/FreightMatrixPalletWeightParser.php';
require_once dirname(__DIR__).'/app/Services/FreightMatrixPalletTierParser.php';
require_once dirname(__DIR__).'/app/Services/FreightMatrixImportSelection.php';

use App\Services\FreightMatrixParser;

$input = implode("\n", [
    "LDM\tZone 1\tZone 2\tZone 3\tZone 4\tZone 5\tZone 6\tZone 7\tZone 8\tZone 9",
    "\tPlz 86-87\tPlz 80-85\tPlz 10-19\tPlz 90-98\tPlz 40-49\tPlz 20-21\tPlz 57\tPlz 60-63\tPlz 64-69",
    "\t\t\tPlz 22-28\t\tPlz 50-56\tPlz 30-39\tPlz 99\t",
    "\t\t\tPlz 70-75\t\tPlz 88-89\t\t\t",
    "0,5\t€ 100,13\t€ 112,65\t€ 125,16\t€ 150,20\t€ 150,20\t€ 150,20\t€ 175,23\t€ 225,29\t€ 275,36",
    "13,6\t€ 538,21\t€ 593,28\t€ 901,19\t€ 801,06\t€ 951,25\t€ 1.001,32\t€ 1.176,56\t€ 1.642,16\t€ 1.902,52",
]);

$result = FreightMatrixParser::validate($input);
if (empty($result['ok'])) {
    throw new RuntimeException('LDM matrix was not recognized: '.implode(' ', (array)($result['errors'] ?? [])));
}
if (($result['schema'] ?? '') !== 'loading_measure'
    || count((array)($result['metadata']['plz_rows'] ?? [])) !== 3
    || (int)($result['row_count'] ?? 0) !== 2
    || (int)($result['price_count'] ?? 0) !== 18
    || ($result['rows'][0]['label'] ?? '') !== '0,5 LDM'
    || ($result['rows'][1]['label'] ?? '') !== '13,6 LDM'
    || (float)($result['rows'][0]['measure_value'] ?? 0) !== 0.5
) {
    throw new RuntimeException('LDM matrix parsing result is incomplete.');
}

$countryInput = implode("\n", [
    "AT\tZone 1\tZone 2\tZone 3\tZone 4\tZone 5\tZone 6\tZone 7\tZone 8\tZone 9",
    "LDM\tPlz 86-87\tPlz 80-85\tPlz 10-19\tPlz 90-98\tPlz 40-49\tPlz 20-21\tPlz 57\tPlz 60-63\tPlz 64-69",
    "\t\t\tPlz 22-28\t\tPlz 50-56\tPlz 30-39\tPlz 99\t",
    "\t\t\tPlz 70-75\t\tPlz 88-89\t\t\t",
    "0,5\t€ 100,13\t€ 112,65\t€ 125,16\t€ 150,20\t€ 150,20\t€ 150,20\t€ 175,23\t€ 225,29\t€ 275,36",
    "13,6\t€ 538,21\t€ 593,28\t€ 901,19\t€ 801,06\t€ 951,25\t€ 1.001,32\t€ 1.176,56\t€ 1.642,16\t€ 1.902,52",
]);
$countryResult = FreightMatrixParser::validate($countryInput);
if (empty($countryResult['ok'])) {
    throw new RuntimeException('Country/LDM matrix was not recognized: '.implode(' ', (array)($countryResult['errors'] ?? [])));
}
if (($countryResult['country_code'] ?? '') !== 'AT'
    || ($countryResult['schema'] ?? '') !== 'loading_measure'
    || count((array)($countryResult['metadata']['plz_rows'] ?? [])) !== 3
    || ($countryResult['rows'][0]['label'] ?? '') !== '0,5 LDM'
    || ($countryResult['rows'][1]['label'] ?? '') !== '13,6 LDM'
) {
    throw new RuntimeException('Country/LDM matrix parsing result is incomplete.');
}

echo "freight_matrix_ldm_import_test: ok\n";
