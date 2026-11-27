<?php
declare(strict_types=1);
// Nutzerentscheidung 25.11.2026: Zusatztext-Übersteuerung wie Zahlungsübersteuerung – neue Version übernimmt, Kopie nicht.
require __DIR__.'/support/offer_foundation_bootstrap.php';
use App\Services\OfferCloneService as Clones;
function db_column_exists(string $table,string $column): bool {return App\Core\DatabaseSchema::hasColumn(App\Core\Database::pdo(),$table,$column);}
$p=foundationFixture();
$p->exec('ALTER TABLE offers ADD COLUMN tenant_id INTEGER NULL');
$p->exec('CREATE TABLE app_tenants(id INTEGER PRIMARY KEY,code TEXT NOT NULL UNIQUE)');
$p->exec("INSERT INTO app_tenants VALUES(1,'wenzel'),(2,'globalmind')");
$p->exec('UPDATE offers SET tenant_id=1');
foreach (["payment_override_mode TEXT NOT NULL DEFAULT 'customer'",'payment_override_net_days INTEGER NULL','payment_override_invoice_cycle TEXT NULL','payment_override_tiers_json TEXT NULL',"payment_note_mode TEXT NOT NULL DEFAULT 'tenant'",'payment_note_text TEXT NULL'] as $column) $p->exec('ALTER TABLE offers ADD COLUMN '.$column);
App\Core\DatabaseSchema::forget($p);
$p->exec("UPDATE offers SET payment_note_mode='custom',payment_note_text='Rechnung per Post' WHERE id=11");
$p->noisyInsertId=true;
$version=trashOffer($p,Clones::create($p,11,7));
trashSame(['custom','Rechnung per Post'],[$version['payment_note_mode'],$version['payment_note_text']],'Version must keep the note override');
$copy=trashOffer($p,Clones::create($p,11,7,'duplicate'));
trashSame(['tenant',null],[$copy['payment_note_mode'],$copy['payment_note_text']],'Copy must start with the tenant standard');
trashSame('Rechnung per Post',trashOffer($p,11)['payment_note_text'],'Source must stay unchanged');
echo "offer_payment_note_override_clone_test: OK\n";
