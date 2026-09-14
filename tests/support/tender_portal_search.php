<?php
declare(strict_types=1);
require __DIR__.'/tender_portal_bootstrap.php';
$pdo=portalFixture();
$pdo->exec('ALTER TABLE customers ADD COLUMN main_customer_number TEXT');
$pdo->exec('ALTER TABLE customers ADD COLUMN zip TEXT');
$pdo->exec('ALTER TABLE customers ADD COLUMN city TEXT');
$pdo->exec("UPDATE customers SET main_customer_number='K00130',zip='8200',city='Gleisdorf' WHERE id=1");
echo json_encode(['items'=>(new App\Services\TenderPortalService())->customers($pdo,$argv[1] ?? '')],JSON_THROW_ON_ERROR);
