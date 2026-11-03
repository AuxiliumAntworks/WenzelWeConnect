<?php
declare(strict_types=1);
// Legacy tender creation must never leave a tender without tenant once tenancy exists (finding tender 196, 2026-11-02).
// Reuses the full legacy tender-write fixture (real create path with portal registration).
require __DIR__.'/tender_category_write_test.php';
use App\Services\TenderWriteService;
use App\Core\DatabaseSchema;

$before = TenderWriteService::create($pdo, $input, 7);
$assert(!DatabaseSchema::hasColumn($pdo, 'tenders', 'tenant_id'), 'Fixture starts without tenancy columns');

$pdo->exec('ALTER TABLE tenders ADD COLUMN tenant_id INTEGER NULL');
DatabaseSchema::forget($pdo);
$withoutPrimary = TenderWriteService::create($pdo, $input, 7);
$assert($pdo->query('SELECT tenant_id FROM tenders WHERE id='.$withoutPrimary)->fetchColumn() === null, 'Without legacy owner nothing may be guessed');

$pdo->exec('CREATE TABLE tenant_operation_primary(id INTEGER PRIMARY KEY,tenant_id INTEGER NOT NULL)');
$pdo->exec('INSERT INTO tenant_operation_primary VALUES(1,1)');
DatabaseSchema::forget($pdo);
$id = TenderWriteService::create($pdo, $input, 7);
$assert((int)$pdo->query('SELECT tenant_id FROM tenders WHERE id='.$id)->fetchColumn() === 1, 'Legacy creation must assign the legacy owner');
$assert($pdo->query('SELECT tenant_id FROM tenders WHERE id='.$withoutPrimary)->fetchColumn() === null && $before !== $id, 'Earlier rows stay untouched');
echo "Legacy tender creation: legacy owner assigned when tenancy exists; no guess without owner; schema without tenancy unchanged.\n";
