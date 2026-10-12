<?php
declare(strict_types=1);
require __DIR__.'/support/offer_customer_terms_bootstrap.php';
use App\Services\OfferPaymentTermsService as Terms;
$pdo=$contactPdo;
$pdo->query('ALTER TABLE offers ADD COLUMN tenant_id INTEGER');
$pdo->exec('UPDATE offers SET tenant_id=1');$pdo->exec('UPDATE offers SET tenant_id=2 WHERE id=11');
$pdo->exec('CREATE TABLE app_tenants(id INTEGER PRIMARY KEY,code TEXT,name TEXT)');
$pdo->exec("INSERT INTO app_tenants VALUES(1,'wenzel','Wenzel'),(2,'globalmind','Global Mind')");
$pdo->exec('CREATE TABLE tenant_customer_defaults(tenant_id INTEGER PRIMARY KEY,payment_terms_days INTEGER,invoice_cycle_days INTEGER,revision INTEGER,use_base INTEGER)');
$pdo->exec('INSERT INTO tenant_customer_defaults VALUES(1,30,14,1,0),(2,60,90,1,0)');
$pdo->exec('CREATE TABLE tenant_customer_payment_rollout(id INTEGER PRIMARY KEY,enabled INTEGER)');
$pdo->exec('INSERT INTO tenant_customer_payment_rollout VALUES(1,0)');
$pdo->exec('CREATE TABLE customer_tenant_relations(tenant_id INTEGER,customer_id INTEGER,payment_terms_days INTEGER,invoice_cycle TEXT,revision INTEGER DEFAULT 0,PRIMARY KEY(tenant_id,customer_id))');
$pdo->exec('CREATE TABLE customer_tenant_discount_tiers(tenant_id INTEGER,customer_id INTEGER,sort_order INTEGER,days INTEGER,discount_percent REAL)');
try{Terms::snapshot($pdo,10);throw new LogicException('Unadopted schema must not supply defaults');}catch(DomainException){}
$pdo->exec("INSERT INTO customer_tenant_relations VALUES(1,10,21,'14',0),(2,10,45,'60',0)");
$pdo->exec('INSERT INTO customer_tenant_discount_tiers VALUES(1,10,10,7,2),(2,10,10,14,3)');
$pdo->exec('UPDATE tenant_customer_payment_rollout SET enabled=1');
orderingAssertSame('2 % Skonto in 7 Tagen, netto 21 Tage',Terms::snapshot($pdo,10)['payment_terms_text'],'Wenzel actual offer owner');
orderingAssertSame('3 % Skonto in 14 Tagen, netto 45 Tage',Terms::snapshot($pdo,11)['payment_terms_text'],'Same customer, different offer owner');
orderingAssertSame('alle 60 Tage',Terms::snapshot($pdo,11)['invoice_cycle_text'],'Second tenant cycle');
$pdo->exec("UPDATE customers SET payment_terms_days=999,invoice_cycle='foreign legacy'");
orderingAssertSame('2 % Skonto in 7 Tagen, netto 21 Tage',Terms::snapshot($pdo,10)['payment_terms_text'],'No global customer fallback');
$pdo->exec('DELETE FROM customer_tenant_relations WHERE tenant_id=2');$pdo->exec('DELETE FROM customer_tenant_discount_tiers WHERE tenant_id=2');
orderingAssertSame('netto 60 Tage',Terms::snapshot($pdo,11)['payment_terms_text'],'Absent second tenant profile uses own defaults');
orderingAssertSame('alle 90 Tage',Terms::snapshot($pdo,11)['invoice_cycle_text'],'Absent cycle own defaults');
$pdo->exec('UPDATE customer_tenant_relations SET payment_terms_days=NULL WHERE tenant_id=1');
orderingAssertSame('2 % Skonto in 7 Tagen',Terms::snapshot($pdo,10)['payment_terms_text'],'Discount-only no net default');
$pdo->exec('DELETE FROM customer_tenant_discount_tiers WHERE tenant_id=1');
$pdo->exec("UPDATE customer_tenant_relations SET payment_terms_days=0,invoice_cycle='nach Vereinbarung' WHERE tenant_id=1");
orderingAssertSame('netto 0 Tage',Terms::snapshot($pdo,10)['payment_terms_text'],'Explicit zero preserved');
orderingAssertSame('nach Vereinbarung',Terms::snapshot($pdo,10)['invoice_cycle_text'],'Free-text cycle preserved');
logisticsTestBlock(4500,'freight.spot',[],0,12);$pdo->exec('UPDATE offer_block_instances SET block_id=45 WHERE id=4500');
contactRoleAssert(Terms::snapshot($pdo,12)['daily_price']&&Terms::snapshot($pdo,12)['invoice_cycle_text']==='','Daily-price semantics retained');
foreach(['offer.payment_terms_content','offer.customer_payment_terms','customer.payment_terms','customer.invoice_cycle'] as $key)orderingAssertSame(Terms::placeholderMap($pdo,10)['{'.$key.'}'],Terms::placeholderMap($pdo,10)['{{'.$key.'}}'],'Both placeholder forms resolve');
$pdo->exec('UPDATE offers SET tenant_id=NULL WHERE id=10');
try{Terms::snapshot($pdo,10);throw new LogicException('Missing offer owner must fail');}catch(DomainException){}
echo "PASS active offer payment resolution: offer owner, shared customer isolation, tenant defaults, discount-only/zero/free text, daily price and aliases.\n";
