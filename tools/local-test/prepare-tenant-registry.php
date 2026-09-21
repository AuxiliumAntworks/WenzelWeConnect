<?php
declare(strict_types=1);
// Installer verifies socket-only instance, synthetic manifest and local-admin identity.
require __DIR__.'/prepare-tenant-foundation.php';
$pdo->exec('INSERT IGNORE INTO tenant_registry_administrators (user_id) VALUES (1)');
echo "Local synthetic administrator granted tenant master-data administration.\n";
