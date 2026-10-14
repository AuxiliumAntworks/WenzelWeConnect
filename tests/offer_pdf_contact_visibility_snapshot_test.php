<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
$pdo=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$pdo->exec("CREATE TABLE offer_templates(id INTEGER PRIMARY KEY,name TEXT);INSERT INTO offer_templates VALUES(1,'Jahresofferte'),(2,'Tagespreisofferte');CREATE TABLE tenant_offer_resources(resource_kind TEXT,resource_id INT,owner_tenant_id INT);INSERT INTO tenant_offer_resources VALUES('template',1,7),('template',2,7);CREATE TABLE tenant_offer_resource_grants(resource_kind TEXT,resource_id INT,tenant_id INT)");
$catalogs=new App\Tenancy\TenantOfferPdfCatalogs($pdo);
$pdo->beginTransaction();
$input=['offer'=>['template_id'=>1,'tenant_id'=>7]];
$before=$catalogs->capture(7,$input);
$pdo->exec('ALTER TABLE offer_templates ADD pdf_contact_blocks_mode TEXT');
if($catalogs->capture(7,$input)!==$before)throw new RuntimeException('Nullable schema changes historical fingerprint');
$pdo->exec("UPDATE offer_templates SET pdf_contact_blocks_mode='hide' WHERE id=2");
$captured=$catalogs->capture(7,['offer'=>['template_id'=>2,'tenant_id'=>7]]);
if($captured['template'][2]['pdf_contact_blocks_mode']!=='hide')throw new RuntimeException('Visibility not captured');
try{$catalogs->capture(8,['offer'=>['template_id'=>2,'tenant_id'=>7]]);throw new RuntimeException('Foreign template accepted');}catch(DomainException){}
echo "PASS: NULL schema preserves existing snapshot/fingerprint; explicit visibility captured with original tenant boundary.\n";
