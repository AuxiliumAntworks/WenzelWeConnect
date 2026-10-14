<?php
declare(strict_types=1);
// Exercise the shared action binding after the established overview/catalog fixtures.
// The unrelated legacy validation reference is deliberately outside this focused runner.
define('TENANT_OFFER_SHOW_SERVICE_GROUPS_TEST', true);
require __DIR__.'/tenant_offer_show_catalog_mariadb_test.php';
