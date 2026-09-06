<?php
declare(strict_types=1);
require __DIR__.'/support/offer_freight_pdf_bootstrap.php';

use App\Services\OfferFreightMatrixSchemaService as Schema;

// Run the real DDL through the existing MySQL-to-SQLite test boundary.
$fresh = new ContactTestPdo();
Schema::ensure($fresh);
foreach (['offer_freight_matrices','offer_freight_matrix_rows','offer_freight_matrix_cells','offer_freight_price_adjustments'] as $table) {
    contactRoleAssert(db_table_exists($fresh,$table),'A required matrix table was not initialized.');
}
orderingAssertSame(4,count($fresh->freightSchemaStatements),'Schema initialization attempted unexpected DDL.');
Schema::ensure($fresh);
orderingAssertSame(4,count($fresh->freightSchemaStatements),'Schema readiness repeated DDL on the same connection.');

// An older installation may already have the adjustment table without amounts.
// The ambient application connection has the column; only the passed PDO counts.
$legacy = new ContactTestPdo();
$legacy->exec('CREATE TABLE offer_freight_price_adjustments (id INTEGER PRIMARY KEY,percent_value DECIMAL(10,4))');
$legacy->exec('INSERT INTO offer_freight_price_adjustments VALUES (1,5.5)');
Schema::ensure($legacy);
contactRoleAssert(isset(db_table_columns($legacy,'offer_freight_price_adjustments')['amount_value']),'Legacy schema used the ambient PDO or skipped the amount column.');
orderingAssertSame(5.5,(float)$legacy->query('SELECT percent_value FROM offer_freight_price_adjustments WHERE id=1')->fetchColumn(),'Schema readiness changed an existing adjustment.');
orderingAssertSame(5,count($legacy->freightSchemaStatements),'Legacy schema did not create/check tables and extend the missing column.');
Schema::ensure($legacy);
orderingAssertSame(5,count($legacy->freightSchemaStatements),'Legacy initialization repeated on the same connection.');

// The production DDL retains its MySQL indexes and UTF-8 table encoding.
$ddl = implode("\n",$fresh->freightSchemaStatements);
foreach (['idx_offer_freight_matrices_offer','idx_offer_freight_matrix_cells_line','idx_offer_freight_adjustments_offer','utf8mb4_unicode_ci'] as $required) {
    contactRoleAssert(str_contains($ddl,$required),'Matrix schema contract changed: '.$required);
}
echo "offer freight matrix schema test passed\n";
