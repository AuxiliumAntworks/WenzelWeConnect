<?php
declare(strict_types=1);

$controller = file_get_contents(dirname(__DIR__).'/app/Http/Controller/OfferBlockTemplateController.php');
if (!is_string($controller)) {
    throw new RuntimeException('OfferBlockTemplateController source missing.');
}

foreach ([
    "lastInsertIdForTable('offer_block_template_sets')",
    'WHERE id=:id AND code=:code LIMIT 1',
    'WHERE code=:code LIMIT 1',
    'Die neu angelegte Angebotsvorlage konnte nicht eindeutig bestimmt werden.',
] as $needle) {
    if (!str_contains($controller, $needle)) {
        throw new RuntimeException('Audit-sichere Ermittlung der Vorlagen-ID fehlt: '.$needle);
    }
}

$saveMethodStart = strpos($controller, 'private function saveTemplateSet');
$itemsMethodStart = strpos($controller, 'private function saveTemplateItems');
if ($saveMethodStart === false || $itemsMethodStart === false || $itemsMethodStart <= $saveMethodStart) {
    throw new RuntimeException('Speicherablauf der Angebotsvorlagen wurde nicht gefunden.');
}
$saveMethod = substr($controller, $saveMethodStart, $itemsMethodStart - $saveMethodStart);
if (str_contains($saveMethod, 'return (int)$pdo->lastInsertId();')) {
    throw new RuntimeException('Vorlagen verwenden weiterhin die durch Audit-INSERTs verfälschte PDO-Insert-ID.');
}
if (strpos($saveMethod, "lastInsertIdForTable('offer_block_template_sets')") > strpos($saveMethod, 'WHERE id=:id AND code=:code LIMIT 1')) {
    throw new RuntimeException('Die fachliche Vorlagen-ID muss vor dem Speichern der Positionen verifiziert werden.');
}

echo "offer_block_template_insert_id_test: OK\n";
