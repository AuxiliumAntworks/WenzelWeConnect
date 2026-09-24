<?php
declare(strict_types=1);
require __DIR__.'/support/offer_customer_terms_bootstrap.php';
use App\Services\{CustomerPaymentTermsService,OfferPaymentTermsService};
$pdo=$contactPdo;
$pdo->exec('CREATE TABLE app_tenants(id INTEGER PRIMARY KEY,code TEXT)');
$pdo->exec("INSERT INTO app_tenants VALUES(1,'wenzel'),(2,'other')");
$pdo->exec('CREATE TABLE tenant_customer_defaults(tenant_id INTEGER PRIMARY KEY,payment_terms_days INTEGER,invoice_cycle_days INTEGER,revision INTEGER)');
$pdo->exec('INSERT INTO tenant_customer_defaults VALUES(1,14,21,1),(2,45,60,1)');
orderingAssertSame('netto 14 Tage',OfferPaymentTermsService::snapshot($pdo,13)['payment_terms_text'],'Legacy Wenzel offer did not use migrated defaults');
$pdo->query('ALTER TABLE offers ADD COLUMN tenant_id INTEGER');
$pdo->exec('UPDATE offers SET tenant_id=1');
$pdo->exec('UPDATE offers SET tenant_id=2 WHERE id=11');
$pdo->exec('CREATE TABLE customer_tenant_relations(tenant_id INTEGER,customer_id INTEGER,payment_terms_days INTEGER,invoice_cycle TEXT)');
$pdo->exec('CREATE TABLE customer_tenant_discount_tiers(tenant_id INTEGER,customer_id INTEGER,sort_order INTEGER,days INTEGER,discount_percent REAL)');
$one=OfferPaymentTermsService::snapshot($pdo,10);$two=OfferPaymentTermsService::snapshot($pdo,11);
orderingAssertSame('netto 14 Tage',$one['payment_terms_text'],'Offer one did not use own tenant default');
orderingAssertSame('netto 45 Tage',$two['payment_terms_text'],'Offer two did not use own tenant default');
orderingAssertSame('alle 60 Tage',$two['invoice_cycle_text'],'Invoice cycle leaked');
$pdo->exec("INSERT INTO customer_tenant_relations VALUES(2,10,0,'0')");
$two=OfferPaymentTermsService::snapshot($pdo,11);
orderingAssertSame('netto 0 Tage',$two['payment_terms_text'],'Explicit customer zero overridden');
orderingAssertSame('alle 0 Tage',$two['invoice_cycle_text'],'Explicit customer invoice cycle overridden');
orderingAssertSame('netto 14 Tage',OfferPaymentTermsService::snapshot($pdo,10)['payment_terms_text'],'Shared customer leaked commercial terms');
$pdo->exec('UPDATE tenant_customer_defaults SET payment_terms_days=90 WHERE tenant_id=2');
orderingAssertSame('netto 0 Tage',OfferPaymentTermsService::snapshot($pdo,11)['payment_terms_text'],'Default update altered customer terms');
orderingAssertSame(14,CustomerPaymentTermsService::defaultDays('customer_default_payment_terms_days',30,1),'Form default wrong');
$pdo->exec('UPDATE offers SET tenant_id=NULL WHERE id=12');
try {OfferPaymentTermsService::snapshot($pdo,12);throw new RuntimeException('Offer without tenant used foreign defaults');}catch(DomainException){}
// The settings view receives already scoped values and carries its exact signed target.
function page_start(...$args):void{} function page_end():void{} function alert_saved():void{}
$tenants=[['id'=>1,'name'=>'Wenzel'],['id'=>2,'name'=>'Other']];$tenant=2;$tenantName='Other';$paymentTermsDays=45;$invoiceCycleDays=60;$fields=['context'=>'signed','signature'=>'test'];
ob_start();require dirname(__DIR__).'/app/Views/system/customer-defaults.php';$html=ob_get_clean();
contactRoleAssert(str_contains($html,'customer-defaults?tenant=2') && str_contains($html,'name="context" value="signed"') && str_contains($html,'aria-current="page"') && str_contains($html,'Other</a>'),'View lost target binding or label');
contactRoleAssert(substr_count($html,'type="submit"')===1 && !str_contains($html,'w-actionbar') && !str_contains($html,'uk-alert-primary'),'Duplicate actions or explanatory panels returned');
echo "Tenant customer defaults runtime: offer tenant, shared customer isolation, explicit overrides and view passed.\n";
