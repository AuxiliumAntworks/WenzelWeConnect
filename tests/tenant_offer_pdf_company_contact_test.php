<?php
declare(strict_types=1);
require __DIR__.'/tenant_offer_pdf_document_test.php';
$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$db->exec('CREATE TABLE tenant_company_contacts(tenant_id INTEGER PRIMARY KEY,central_json TEXT,branches_json TEXT)');
$central=['company_name'=>'Beispiel & Partner GmbH','street'=>'Teststraße 1','zip'=>'1010','city'=>'Wien','country'=>'Österreich','email'=>'zentrale@example.invalid','uid'=>'ATU00000000'];
$branches=[['name'=>'Standort Graz','street'=>'Musterweg 2','zip'=>'8010','city'=>'Graz','phone'=>'+43 000','email'=>'graz@example.invalid']];
$db->exec("CREATE TABLE app_tenants(id INTEGER,code TEXT);INSERT INTO app_tenants VALUES(1,'wenzel'),(2,'other');CREATE TABLE offer_settings(setting_key TEXT,setting_value TEXT,is_active INTEGER)");
$q=$db->prepare('INSERT INTO offer_settings VALUES(?,?,1)');
$q->execute(['wenzel_company_contact_central_json',json_encode($central)]);$q->execute(['wenzel_company_contact_branches_json',json_encode($branches)]);
$sql=file_get_contents(dirname(__DIR__).'/tools/local-test/tenant-company-contacts.sql');
$db->exec(substr($sql,strpos($sql,'INSERT INTO tenant_company_contacts')));
documentAssert((int)$db->query('SELECT COUNT(*) FROM tenant_company_contacts')->fetchColumn()===1,'Legacy contacts copied to multiple tenants');
$block=['id'=>10,'offer_id'=>7,'block_code'=>'wenzel.contact_placeholder','title'=>'Firmenkontakt','sort_order'=>10,'structure_parent_id'=>11];
$adapter=new App\Tenancy\TenantOfferPdfCompanyContact();
$read=static function(int $tenant,array $blocks)use($db,$adapter){$db->beginTransaction();try{return $adapter->capture($db,$tenant,['blocks'=>$blocks]);}finally{$db->rollBack();}};
try{$adapter->capture($db,1,['blocks'=>[$block]]);throw new RuntimeException('Missing transaction accepted');}catch(LogicException){}
documentAssert($read(2,[['block_code'=>'free_text']])===null,'Non-contact block requested profile');
$first=$read(1,[$block]);
try{$read(2,[$block]);throw new RuntimeException('Foreign profile accepted');}catch(DomainException){}
$db->exec("UPDATE tenant_company_contacts SET central_json='{\"company_name\":\"Changed\"}' WHERE tenant_id=1");
documentAssert($first['central']['company_name']===$central['company_name']&&$read(1,[$block])['central']['company_name']==='Changed','Captured contact changed');
$db->exec("UPDATE tenant_company_contacts SET central_json='invalid' WHERE tenant_id=1");
try{$read(1,[$block]);throw new RuntimeException('Malformed stored JSON accepted');}catch(DomainException){}
$company=$stand;$company['company_contact']=$first;
$company['content']['offer_block_instances'][]=['id'=>11,'offer_id'=>7,'block_code'=>'wenzel.contact_group','title'=>'Kontakt','sort_order'=>9,'data_json'=>'{"contact_child_ids":[10]}'];
$company['content']['offer_block_instances'][]=$block;
$company['contact_presentation']=['tenant_id'=>$company['tenant_id'],'offer_id'=>$company['offer_id'],'default'=>['persons'=>[],'booking'=>[],'suppressed'=>['persons'=>true,'booking'=>true]],'blocks'=>[10=>['persons'=>[],'booking'=>[]]]];
$html=$composer->compose($company)['body_html'];
documentAssert(str_contains($html,'Beispiel &amp; Partner GmbH')&&str_contains($html,'Standort Graz'),'Captured company/branch missing');
foreach(['tenant','missing','name','nested','branch','field'] as $case){$bad=$company;
 if($case==='tenant')$bad['company_contact']['tenant_id']=2;
 if($case==='missing')unset($bad['company_contact']);
 if($case==='name')$bad['company_contact']['central']['company_name']='';
 if($case==='nested')$bad['company_contact']['central']['phone']=[];
 if($case==='branch')$bad['company_contact']['branches']=['key'=>[]];
 if($case==='field')$bad['company_contact']['central']['unexpected']='x';
 try{$adapter->render($bad,$block,[]);throw new RuntimeException('Invalid company accepted: '.$case);}catch(DomainException){}
}
$pdf=$renderer->render($sign($company));documentAssert($guard->calls===0,'Company PDF performed live reads');
if($path=getenv('TENANT_COMPANY_TEST_PDF'))file_put_contents($path,$pdf);
echo "Company contacts: tenant isolation, missing profile, immutable capture, validation, branches and zero render reads passed.\n";
