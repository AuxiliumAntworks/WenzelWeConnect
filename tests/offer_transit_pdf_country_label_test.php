<?php

declare(strict_types=1);

$source = file_get_contents(dirname(__DIR__).'/public/index.php');
if ($source === false) {
    throw new RuntimeException('offer PDF source missing');
}

$start = strpos($source, '// Laufzeiten: volle PDF-Breite ohne Tabellenoptik.');
$end = $start === false ? false : strpos($source, "if (\$kind === 'service_options')", $start + 10);
if ($start === false || $end === false || $end <= $start) {
    throw new RuntimeException('transit-time PDF renderer not found');
}

$transitRenderer = substr($source, $start, $end - $start);
if (str_contains($transitRenderer, 'Gültig für:') || str_contains($transitRenderer, 'offer_service_countries_label')) {
    throw new RuntimeException('transit-time PDF still renders a country validity line');
}
if (!str_contains($transitRenderer, 'service-options-transit-clean')
    || !str_contains($transitRenderer, 'offer_service_runtime_label')) {
    throw new RuntimeException('transit-time PDF renderer incomplete');
}

echo "offer transit PDF country label test passed\n";
