<?php
declare(strict_types=1);
// Nutzerentscheidung 10.11.2026: Neue Version übernimmt die Zahlungsbedingungs-Übersteuerung, eine Kopie nicht.
require __DIR__.'/support/offer_foundation_bootstrap.php';
use App\Services\OfferCloneService as Clones;
function db_column_exists(string $table,string $column): bool {return App\Core\DatabaseSchema::hasColumn(App\Core\Database::pdo(),$table,$column);}
$p=foundationFixture();
$p->exec('ALTER TABLE offers ADD COLUMN tenant_id INTEGER NULL');
$p->exec('CREATE TABLE app_tenants(id INTEGER PRIMARY KEY,code TEXT NOT NULL UNIQUE)');
$p->exec("INSERT INTO app_tenants VALUES(1,'wenzel'),(2,'globalmind')");
$p->exec('UPDATE offers SET tenant_id=1');
$p->exec("ALTER TABLE offers ADD COLUMN payment_override_mode TEXT NOT NULL DEFAULT 'customer'");
$p->exec('ALTER TABLE offers ADD COLUMN payment_override_net_days INTEGER NULL');
$p->exec('ALTER TABLE offers ADD COLUMN payment_override_invoice_cycle TEXT NULL');
$p->exec('ALTER TABLE offers ADD COLUMN payment_override_tiers_json TEXT NULL');
App\Core\DatabaseSchema::forget($p);
$p->prepare("UPDATE offers SET payment_override_mode='custom',payment_override_net_days=60,payment_override_invoice_cycle='pro Auftrag',payment_override_tiers_json=? WHERE id=11")
  ->execute(['[{"days":10,"discount_percent":2.0}]']);
$p->noisyInsertId=true;
$cols=['payment_override_mode','payment_override_net_days','payment_override_invoice_cycle','payment_override_tiers_json'];
$version=trashOffer($p,Clones::create($p,11,7));
trashSame(['custom',60,'pro Auftrag','[{"days":10,"discount_percent":2.0}]'],[$version['payment_override_mode'],(int)$version['payment_override_net_days'],$version['payment_override_invoice_cycle'],$version['payment_override_tiers_json']],'Version must keep the payment override');
$copy=trashOffer($p,Clones::create($p,11,7,'duplicate'));
trashSame(['customer',null,null,null],array_map(fn($c)=>$copy[$c],$cols),'Copy must start with the company standard');
$source=trashOffer($p,11);
trashSame('custom',$source['payment_override_mode'],'Source override must stay unchanged');
echo "offer_payment_terms_override_clone_test: OK\n";
