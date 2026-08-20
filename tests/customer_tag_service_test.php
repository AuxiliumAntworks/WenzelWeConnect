<?php

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

use App\Services\CustomerTagService;

$service = (string)file_get_contents(__DIR__.'/../app/Services/CustomerTagService.php');

if (substr_count($service, ':user,:user') > 0) {
    throw new RuntimeException('Tag-Anlage verwendet denselben nativen PDO-Platzhalter mehrfach.');
}

if (CustomerTagService::plainDescription('{"time":1787134536237,"blocks":[],"version":"2.31.6"}') !== '') {
    throw new RuntimeException('Leeres Editor.js-Dokument wird nicht als leere Beschreibung behandelt.');
}
$editorText = CustomerTagService::plainDescription('{"blocks":[{"type":"paragraph","data":{"text":"Messe &amp; <b>Akquise</b>"}}]}');
if ($editorText !== 'Messe & Akquise') {
    throw new RuntimeException('Editor.js-Beschreibung wird nicht in Klartext umgewandelt.');
}
foreach ([':created_by', ':updated_by', "unset(\$insertParams[':user'])"] as $needle) {
    if (!str_contains($service, $needle)) {
        throw new RuntimeException('Getrennte Benutzer-Platzhalter fehlen: '.$needle);
    }
}

echo "customer tag service test passed\n";
