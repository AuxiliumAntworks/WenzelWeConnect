<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$controller = (string)file_get_contents($root.'/app/Services/CustomerListService.php');
$view = (string)file_get_contents($root.'/app/Views/customers/index.php');

foreach ([
    '$customerPerPageOptions = [100, 250, 500]',
    "\$input['per_page'] ?? \$customerDefaultLength",
    "'allowed' => \$customerPerPageOptions",
] as $needle) {
    if (!str_contains($controller, $needle)) {
        throw new RuntimeException('Seitengrößen der Kundenliste sind unvollständig: '.$needle);
    }
}

if (!str_contains($view, "\$pagination['per_page'] ?? 100")) {
    throw new RuntimeException('Sortierung der Kundenliste übernimmt die neue Seitengröße nicht.');
}
if (!str_contains($view, '$direction, $pagination)')) {
    throw new RuntimeException('Die Sortier-URL hat keinen Zugriff auf den bereinigten Paginierungszustand.');
}

echo "customer list pagination test passed\n";
