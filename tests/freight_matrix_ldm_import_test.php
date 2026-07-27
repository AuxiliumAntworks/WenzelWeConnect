<?php
declare(strict_types=1);

$source = (string)file_get_contents(dirname(__DIR__).'/public/index.php');

$extractFunction = static function (string $name) use ($source): string {
    $tokens = token_get_all($source);
    foreach ($tokens as $index => $token) {
        if (!is_array($token) || $token[0] !== T_FUNCTION) {
            continue;
        }
        $functionName = '';
        for ($cursor = $index + 1, $count = count($tokens); $cursor < $count; $cursor++) {
            $candidate = $tokens[$cursor];
            if (is_array($candidate) && $candidate[0] === T_STRING) {
                $functionName = $candidate[1];
                break;
            }
            if ($candidate === '(') {
                break;
            }
        }
        if ($functionName !== $name) {
            continue;
        }

        $code = '';
        $depth = 0;
        $bodyStarted = false;
        for ($cursor = $index, $count = count($tokens); $cursor < $count; $cursor++) {
            $part = $tokens[$cursor];
            $text = is_array($part) ? $part[1] : $part;
            $code .= $text;
            if (!is_array($part) && $part === '{') {
                $bodyStarted = true;
                $depth++;
            } elseif (!is_array($part) && $part === '}') {
                $depth--;
                if ($bodyStarted && $depth === 0) {
                    return $code;
                }
            }
        }
    }
    throw new RuntimeException('Function source not found: '.$name);
};

foreach ([
    'wenzel_import_clean_cell',
    'wenzel_import_normalize_plz_ranges',
    'wenzel_import_plz_token_bounds',
    'wenzel_import_parse_plz_cell',
    'wenzel_matrix_import_normalize_text',
    'wenzel_freight_matrix_import_row_number',
    'wenzel_matrix_import_parse_price',
    'wenzel_matrix_import_split_lines',
    'wenzel_matrix_import_detect_delimiter',
    'wenzel_matrix_import_split_cells',
    'wenzel_matrix_import_header_key',
    'wenzel_matrix_import_optional_weight',
    'wenzel_freight_weight_tier_label',
    'wenzel_freight_matrix_price_row_label',
    'wenzel_matrix_import_is_country_zone_header',
    'wenzel_matrix_import_is_plz_row',
    'wenzel_validate_freight_matrix_import_schema',
] as $functionName) {
    eval($extractFunction($functionName));
}

$input = implode("\n", [
    "LDM\tZone 1\tZone 2\tZone 3\tZone 4\tZone 5\tZone 6\tZone 7\tZone 8\tZone 9",
    "\tPlz 86-87\tPlz 80-85\tPlz 10-19\tPlz 90-98\tPlz 40-49\tPlz 20-21\tPlz 57\tPlz 60-63\tPlz 64-69",
    "\t\t\tPlz 22-28\t\tPlz 50-56\tPlz 30-39\tPlz 99\t",
    "\t\t\tPlz 70-75\t\tPlz 88-89\t\t\t",
    "0,5\t€ 100,13\t€ 112,65\t€ 125,16\t€ 150,20\t€ 150,20\t€ 150,20\t€ 175,23\t€ 225,29\t€ 275,36",
    "13,6\t€ 538,21\t€ 593,28\t€ 901,19\t€ 801,06\t€ 951,25\t€ 1.001,32\t€ 1.176,56\t€ 1.642,16\t€ 1.902,52",
]);

$result = wenzel_validate_freight_matrix_import_schema($input);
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
$countryResult = wenzel_validate_freight_matrix_import_schema($countryInput);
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
