<?php
declare(strict_types=1);

require_once __DIR__.'/../../app/bootstrap.php';

// Loading types use the real FreightLoadingTypeService through the app autoloader.


// Isolate the country/catalog lookup from the production database.
require_once __DIR__.'/country_catalog_bootstrap.php';
