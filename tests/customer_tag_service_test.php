<?php

declare(strict_types=1);

$service = (string)file_get_contents(__DIR__.'/../app/Services/CustomerTagService.php');

if (substr_count($service, ':user,:user') > 0) {
    throw new RuntimeException('Tag-Anlage verwendet denselben nativen PDO-Platzhalter mehrfach.');
}
foreach ([':created_by', ':updated_by', "unset(\$insertParams[':user'])"] as $needle) {
    if (!str_contains($service, $needle)) {
        throw new RuntimeException('Getrennte Benutzer-Platzhalter fehlen: '.$needle);
    }
}

echo "customer tag service test passed\n";
