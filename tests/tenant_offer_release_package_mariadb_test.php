<?php
declare(strict_types=1);

// Reuses the existing socket-only, synthetic-instance guards and full workflow cases.
// No production connection, customer mail or historical approval adoption.
define('TENANT_OFFER_RELEASE_PACKAGE_TEST', true);
require __DIR__.'/tenant_offer_workflow_mariadb_test.php';
echo "Staged offer package: tracked one-time migration, preserved legacy data and full workflow passed.\n";
