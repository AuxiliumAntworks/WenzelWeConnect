<?php
declare(strict_types=1);

require_once __DIR__.'/../../app/bootstrap.php';

// Loading types use the real FreightLoadingTypeService through the app autoloader.


// Isolate the country/catalog lookup from the production database.
function country_name_for_code(?string $code): string {
    return ['AT' => 'Österreich', 'DE' => 'Deutschland'][(string)$code] ?? (string)$code;
}
