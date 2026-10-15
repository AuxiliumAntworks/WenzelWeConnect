<?php
declare(strict_types=1);
require __DIR__.'/support/offer_contact_bootstrap.php';
use App\Services\{OfferContactPdfDefaults as Defaults,OfferContactPdfService as Pdf,OfferOrderMailPdfService as Mail,OfferSalesOrderMailService as Sales};
$pdo=$contactPdo;
$pdo->exec('CREATE TABLE offers(id INTEGER PRIMARY KEY,tenant_id INTEGER,template_id INTEGER,contact_pdf_roles_json TEXT)');
$pdo->exec('CREATE TABLE offer_templates(id INTEGER PRIMARY KEY,pdf_contact_defaults_json TEXT,pdf_sales_order_mail_default INTEGER)');
$wanted=['processor'=>1,'sales'=>0,'dispatcher'=>0,'area_lead'=>0,'dispatcher_mail'=>0];
$q=$pdo->prepare('INSERT INTO offer_templates VALUES(?,?,?)');$q->execute([12,json_encode($wanted),1]);$q->execute([11,null,0]);
$pdo->exec('INSERT INTO offers VALUES(1,1,12,NULL),(2,1,11,NULL)');
$pdo->exec('UPDATE wenzel_contact_departments SET order_mail_contact_id=6 WHERE id=10');
$contexts=[['email'=>'contact6@example.test']];$assignments=$pdo->query('SELECT * FROM offer_contact_assignments')->fetchAll();
$prior=Pdf::forPdf($pdo,1,[]);
$form=Defaults::form($pdo,1,['template_id'=>12],$contexts);
orderingAssertSame(['sales'=>0,'processor'=>1,'dispatcher'=>0,'area_lead'=>0],array_replace(['sales'=>1,'processor'=>1,'dispatcher'=>1,'area_lead'=>1],$form['contactPdfRoles']),'Daily role preset');
orderingAssertSame(['contact6@example.test'],$form['hiddenOrderMails'],'Daily department mail deselected');
orderingAssertSame($prior,Pdf::forPdf($pdo,1,[]),'Reading form changed historical PDF');
orderingAssertSame([],Defaults::form($pdo,2,['template_id'=>11],$contexts)['hiddenOrderMails'],'Annual mail changed');
orderingAssertSame(false,Defaults::form($pdo,0,['template_id'=>12],[])['contactDefaultsExplicit'],'New offer explicit');
$post=['offer_contact_pdf_present'=>1,'offer_contact_pdf'=>['processor'=>1],'offer_order_mail_pdf_present'=>1,'offer_order_mail_pdf_seen'=>['contact6@example.test']];
Pdf::save($pdo,1,$post);
$reload=Defaults::form($pdo,1,['template_id'=>12],$contexts);
orderingAssertSame(true,$reload['contactDefaultsExplicit'],'Saved selection not explicit');
foreach(['sales','dispatcher','area_lead'] as $role)orderingAssertSame(0,$reload['contactPdfRoles'][$role],$role.' deselection not saved');
orderingAssertSame(['contact6@example.test'],Mail::stored($pdo,1),'Department mail omission not saved');
$post['offer_contact_pdf']['sales']=1;$post['offer_order_mail_pdf']=['contact6@example.test'];Pdf::save($pdo,1,$post);
$reload=Defaults::form($pdo,1,['template_id'=>12],$contexts);
orderingAssertSame(1,$reload['contactPdfRoles']['sales'],'Explicit exception reset');
orderingAssertSame([],$reload['hiddenOrderMails'],'Explicit mail exception reset');
$pdo->beginTransaction();Pdf::save($pdo,1,['offer_contact_pdf_present'=>1]);$pdo->rollBack();
orderingAssertSame($reload,Defaults::form($pdo,1,['template_id'=>12],$contexts),'Rollback changed defaults');
orderingAssertSame($assignments,$pdo->query('SELECT * FROM offer_contact_assignments')->fetchAll(),'Assignment/recipient changes');
foreach([['sales'=>2],['unexpected'=>0],['sales'=>['x']]] as $bad){try{Defaults::values($bad);throw new RuntimeException('Bad defaults accepted');}catch(InvalidArgumentException){}}
orderingAssertSame(['sales'=>0],Defaults::values(['sales'=>'0','processor'=>'']),'Inherit or disabled normalized incorrectly');
// A failed create preserves the posted PDF selections across a template retry.
$postback=App\Services\OfferCreationTemplatePostback::data($pdo,[],[],['offer_contact_pdf_present'=>1,'offer_contact_pdf'=>['processor'=>1]],true);
orderingAssertSame(true,$postback['contactDefaultsExplicit'],'Postback not protected from defaults');
orderingAssertSame(0,$postback['contactPdfRoles']['sales'],'Postback choice lost');
// Nullable migration must not change an existing captured template fingerprint.
$pdo->exec('CREATE TABLE tenant_offer_resources(resource_kind TEXT,resource_id INTEGER,owner_tenant_id INTEGER);CREATE TABLE tenant_offer_resource_grants(resource_kind TEXT,resource_id INTEGER,tenant_id INTEGER);INSERT INTO tenant_offer_resources VALUES("template",11,1)');
$pdo->beginTransaction();$catalogs=new App\Tenancy\TenantOfferPdfCatalogs($pdo);$captured=$catalogs->capture(1,['offer'=>['template_id'=>11,'tenant_id'=>1]]);
orderingAssertSame(false,array_key_exists('pdf_contact_defaults_json',$captured['template'][11]),'Null default changed fingerprint');$pdo->rollBack();
echo "PASS contact defaults: daily/annual, persistence, manual exceptions, historical output, unchanged assignments, rollback, validation, snapshot.\n";
