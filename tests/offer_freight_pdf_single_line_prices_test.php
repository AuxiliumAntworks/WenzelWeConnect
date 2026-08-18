<?php
declare(strict_types=1);

$source = file_get_contents(dirname(__DIR__).'/public/index.php');
if (!is_string($source)) {
    throw new RuntimeException('public/index.php unavailable');
}

foreach ([
    '$zoneCount >= 9 ? 12.0',
    '$zoneCount >= 9 ? 8.2',
    '$zoneCount >= 9 ? 0.55',
    'white-space:nowrap;overflow-wrap:normal;word-wrap:normal',
    '$compactCellStyle.$singleLineValueStyle',
] as $needle) {
    if (!str_contains($source, $needle)) {
        throw new RuntimeException('single-line freight price layout missing: '.$needle);
    }
}

echo "offer freight PDF single-line price test passed\n";
