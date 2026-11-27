<?php
declare(strict_types=1);
// Wenzel-Umschaltung Kunden (26.11.2026): Rückrichtung des Kundenspiegels, see tests/support/tenant_legacy_customer_reverse_mirror_cases.php.
define('TENANT_CUSTOMER_REVERSE_MIRROR_TEST', true);
require __DIR__.'/tenant_customer_relations_mariadb_test.php';
