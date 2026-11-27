<?php
declare(strict_types=1);
// Paket C-II-d d4 (decision D6, 25.11.2026): "Angebot aus Mail" in the tenant offer mode. The draft belongs to the working
// tenant (TenantOfferWriter: create right, customer, tenant company, creator, workflow audit), the template blocks are created
// in the same transaction, retries never create a second offer, and failures roll back completely. Isolated synthetic DB only.
require __DIR__.'/../app/bootstrap.php';require __DIR__.'/support/mail_offer_fixture.php';
use App\Services\{MailOfferAiService,MailOfferDraftService,MailOfferSourceService};
function draftCheck(bool $ok,string $why): void {if(!$ok)throw new RuntimeException($why);}
function current_user_id(): int {return 1;}
function current_user_is_superadmin(): bool {return false;}
final class TenantMailOfferTestPdo extends PDO
{
    public bool $failBlocks=false;
    public function lastInsertIdForTable(string $table): string|false {return parent::lastInsertId();}
    public function prepare(string $query,array $options=[]): PDOStatement|false {
        if($this->failBlocks&&str_starts_with($query,'INSERT INTO offer_block_instances'))throw new PDOException('Synthetic block write failure');
        return parent::prepare($query,$options);
    }
}
$uid=posix_geteuid();$runtime='/private/tmp/weconnect-mariadb-'.$uid;$web='/private/tmp/weconnect-web-'.$uid;
foreach([$runtime=>'weconnect-local-synthetic-only-v1',$web=>'weconnect-local-web-synthetic-only-v1'] as $path=>$marker){
    draftCheck(!is_link($path)&&is_dir($path)&&fileowner($path)===$uid&&trim((string)file_get_contents($path.'/instance-marker'))===$marker,'Only isolated synthetic runtime allowed');
}
$manifest=json_decode((string)file_get_contents($web.'/ready.json'),true);$source=$manifest['database']??'';
draftCheck(($manifest['synthetic_only']??false)===true&&preg_match('/^weconnect_web_[a-f0-9]{12}$/D',$source)===1,'Synthetic source required');
$pdo=new TenantMailOfferTestPdo('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$server=$pdo->query('SELECT @@datadir datadir,@@skip_networking socket_only,@@event_scheduler events')->fetch();
draftCheck(realpath($server['datadir'])===realpath($runtime.'/data')&&(int)$server['socket_only']===1&&$server['events']==='OFF','Wrong database instance');
$db='weconnect_tenant_mail_offer_test_'.bin2hex(random_bytes(6));$pdo->exec('CREATE DATABASE `'.$db.'` CHARACTER SET utf8mb4');
try{
    // Clone only the isolated synthetic fixture, never a configured/live database.
    foreach($pdo->query('SHOW TABLES FROM `'.$source.'`')->fetchAll(PDO::FETCH_COLUMN) as $table){
        draftCheck(preg_match('/^[a-zA-Z0-9_]+$/D',$table)===1,'Unexpected table name');
        $pdo->exec('CREATE TABLE `'.$db.'`.`'.$table.'` LIKE `'.$source.'`.`'.$table.'`');
        $pdo->exec('INSERT INTO `'.$db.'`.`'.$table.'` SELECT * FROM `'.$source.'`.`'.$table.'`');
    }
    $pdo->exec('USE `'.$db.'`');(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
    $_ENV['APP_ENV']='local';$_ENV['TENANT_OFFER_READS']='1';$_SESSION=['user_id'=>1];
    $migration=file_get_contents(__DIR__.'/../_database/migrations/359_offer_ai_assistant_note.sql');
    $pdo->exec($migration);$pdo->exec($migration); // repeatable, no existing note migration
    MailOfferDraftService::prepareSchema($pdo);
    $pdo->exec("INSERT INTO customers(name,main_customer_number,email,status,created_at,updated_at) VALUES('Synthetic mail offer customer','MAIL-OFFER-TEST','fixture@example.invalid','active',NOW(),NOW())");$customer=(int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO customer_contacts(customer_id,first_name,last_name,email,status,created_at,updated_at) VALUES(?,'Mail','Fixture','fixture@example.invalid','active',NOW(),NOW())")->execute([$customer]);$contact=(int)$pdo->lastInsertId();
    $pdo->exec("INSERT INTO offer_companies(name,number_prefix,service_scope,is_active,created_at,updated_at) VALUES('Synthetic mail offer company','MAILTEST','all',1,NOW(),NOW())");$company=(int)$pdo->lastInsertId();
    $pdo->exec("INSERT INTO offer_block_categories(code,name,created_at,updated_at) VALUES('mail_test','Synthetic mail test',NOW(),NOW())");$category=(int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO offer_blocks(category_id,code,name,block_type,config_json,default_data_json,group_code,is_active,created_at,updated_at) VALUES(?,'mail.test.spot','Synthetic Spot','custom',?,?,'freight',1,NOW(),NOW())")->execute([$category,'{"editor":"freight_spot"}','{"editor":"freight_spot"}']);
    $catalog=MailOfferSourceService::catalog($pdo);$spots=array_filter($catalog,static fn($b)=>$b['editor']==='freight_spot');
    draftCheck((bool)$spots,'Synthetic fixture requires a spot template');$block=reset($spots);
    $pdo->prepare("INSERT INTO offer_blocks(category_id,code,name,block_type,default_content,config_json,default_data_json,is_active,created_at,updated_at) VALUES(?,'mail.test.terms','Synthetic Conditions','custom','Complete template terms','{\"editor\":\"free_text\"}','{\"editor\":\"free_text\"}',1,NOW(),NOW())")->execute([$category]);$terms=(int)$pdo->lastInsertId();
    $pdo->exec("INSERT INTO offer_block_template_sets(name,code,is_active,created_at,updated_at) VALUES('Synthetic full mail template','mail_test_complete',1,NOW(),NOW())");$templateId=(int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO offer_block_template_items(template_id,block_id,sort_order) VALUES(?,?,10),(?,?,20)')->execute([$templateId,$block['id'],$templateId,$terms]);
    $template=App\Services\MailOfferTemplateService::catalog($pdo)[$templateId];
    $review=mailOfferFixture();$review['selected']=[(int)$block['id']];$review['block_template_id']=$templateId;$review['template_fingerprint']=$template['fingerprint'];$review['analysis']['services'][0]['block_id']=(int)$block['id'];
    $review['analysis']=MailOfferAiService::validate($review['analysis'],$review['mail']['text'],array_values($catalog),['EUR'=>'Europalette']);
    $review['mail']['match']=['customer_id'=>$customer,'contact_id'=>$contact,'label'=>'Synthetic'];
    $input=MailOfferDraftService::defaults($pdo,$review)+['offer_company_id'=>$company,'customer_contacts_present'=>'1','customer_contact_ids'=>[$contact],'customer_contact_email_ids'=>[$contact]];
    draftCheck($input['internal_note']===''&&str_contains($input['ai_assistant_note'],$review['mail']['text']),'AI source must not prefill the internal note');
    // Manually entered internal content remains independently owned by the user.
    $noteDocument=['time'=>1790708533652,'blocks'=>[['id'=>'synthetic-note','type'=>'paragraph','data'=>['text'=>'Operative interne Anweisung &amp; unverändert']]],'version'=>'2.31.6'];
    $input['internal_note']=json_encode($noteDocument,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
    $input['status']='sent'; // The endpoint must always create a draft.
    $before=(int)$pdo->query('SELECT COUNT(*) FROM offers')->fetchColumn();
    // Mandatory blocks of every offer template must exist and be active (same fixture rule as the previous-path test).
    foreach(App\Services\OfferBlockTemplateService::mandatoryCodes() as $mandatoryCode){
        $s=$pdo->prepare('SELECT id FROM offer_blocks WHERE code=?');$s->execute([$mandatoryCode]);$mandatoryId=(int)$s->fetchColumn();
        if(!$mandatoryId){
            $pdo->prepare("INSERT INTO offer_blocks(category_id,code,name,block_type,config_json,default_data_json,group_code,is_active,created_at,updated_at) VALUES(?,?,'Synthetic mandatory block','custom','{\"editor\":\"logistics_group\"}','{\"editor\":\"logistics_group\"}','logistics_services',1,NOW(),NOW())")->execute([$category,$mandatoryCode]);
        }else{$pdo->prepare('UPDATE offer_blocks SET is_active=1 WHERE id=?')->execute([$mandatoryId]);}
    }
    $tenant=3;$tenantCtx=['actor'=>1,'tenant'=>$tenant];
    $pdo->exec("UPDATE app_tenants SET access_enabled=1 WHERE id=$tenant");
    $pdo->exec("INSERT INTO tenant_workspace_releases(tenant_id,is_ready) VALUES($tenant,1) ON DUPLICATE KEY UPDATE is_ready=1");
    $pdo->exec("INSERT INTO user_tenant_memberships(user_id,tenant_id,status) VALUES(1,$tenant,'active') ON DUPLICATE KEY UPDATE status='active'");
    // Generic base setup and the scope/policy switch of the area release (customers, offers), as for a released tenant.
    foreach([1,2] as $_)$pdo->exec((string)file_get_contents(dirname(__DIR__).'/_database/migrations/479_tenant_area_release_audit_setup.sql'));
    $setup=new App\Tenancy\TenantBaseSetup($pdo);$state=$setup->state($tenant);
    if(!$state['complete'])$setup->apply(1,$tenant,'Grundausstattung Testmandant',$state['version']);
    $pdo->exec("UPDATE tenant_permission_scopes SET is_enabled=1 WHERE tenant_id=$tenant AND scope_code IN ('customers','offers')");
    $pdo->exec("UPDATE tenant_action_policies SET is_enabled=1 WHERE tenant_id=$tenant AND scope_code IN ('customers','offers')");
    $pdo->exec("INSERT INTO tenant_number_ranges(tenant_id,kind,prefix,format,next_value) VALUES($tenant,'offers','WC-AN','{prefix}{yy}-{number:5}',1) ON DUPLICATE KEY UPDATE next_value=next_value");
    $pdo->prepare("INSERT INTO tenant_offer_resources(resource_kind,resource_id,owner_tenant_id) VALUES('company',?,?)")->execute([$company,$tenant]);
    $pdo->exec("INSERT INTO offer_companies(name,number_prefix,service_scope,is_active,created_at,updated_at) VALUES('Foreign tenant company','FOREIGN','all',1,NOW(),NOW())");$foreignCompany=(int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO tenant_offer_resources(resource_kind,resource_id,owner_tenant_id) VALUES('company',?,2)")->execute([$foreignCompany]);
    $defaults=MailOfferDraftService::defaults($pdo,$review,$tenant);
    draftCheck((int)$defaults['customer_id']===$customer&&(int)$defaults['customer_contact_id']===$contact,'Tenant defaults keep a customer usable in the tenant');
    $input=$defaults+['offer_company_id'=>$company,'customer_contacts_present'=>'1','customer_contact_ids'=>[$contact],'customer_contact_email_ids'=>[$contact]];
    $input['status']='sent';
    $offers=static fn(): int => (int)$pdo->query('SELECT COUNT(*) FROM offers')->fetchColumn();
    $audits=static fn(): int => (int)$pdo->query('SELECT COUNT(*) FROM tenant_offer_workflow_audit')->fetchColumn();
    $before=$offers();$auditBefore=$audits();
    // Request key is mandatory (idempotent creation).
    try{(new MailOfferDraftService())->create($pdo,$review,$input,1,$tenantCtx);throw new LogicException('Missing request key accepted');}catch(InvalidArgumentException){}
    $review['tenant_request']=bin2hex(random_bytes(16));
    // A company of another tenant is rejected inside the transaction: nothing is written.
    $foreign=$input;$foreign['offer_company_id']=$foreignCompany;
    $accepted=true;try{(new MailOfferDraftService())->create($pdo,$review,$foreign,1,$tenantCtx);}catch(DomainException){$accepted=false;}
    draftCheck(!$accepted,'Foreign company must be rejected');
    draftCheck($offers()===$before&&$audits()===$auditBefore,'Foreign company must not write');
    // Block failure rolls back offer, creator and audit.
    $pdo->failBlocks=true;
    try{(new MailOfferDraftService())->create($pdo,$review,$input,1,$tenantCtx);throw new LogicException('Expected rollback');}catch(PDOException $e){draftCheck(str_contains($e->getMessage(),'Synthetic block'),'Unexpected failure: '.$e->getMessage());}
    draftCheck($offers()===$before&&$audits()===$auditBefore,'Block failure must roll back the tenant draft');
    $pdo->failBlocks=false;
    $id=(new MailOfferDraftService())->create($pdo,$review,$input,1,$tenantCtx);
    $row=$pdo->query('SELECT * FROM offers WHERE id='.(int)$id)->fetch();
    draftCheck((int)$row['tenant_id']===$tenant,'Draft belongs to the working tenant');
    draftCheck($row['status']==='draft','Tenant mail draft stays a draft');
    draftCheck((int)$row['customer_id']===$customer&&(int)$row['offer_company_id']===$company,'Customer and tenant company saved');
    draftCheck(str_starts_with((string)$row['offer_number'],'WC-AN'),'Offer number from the tenant number range: '.$row['offer_number']);
    draftCheck(str_contains((string)$row['ai_assistant_note'],'Angebotsvorlage: Synthetic full mail template'),'AI note with template reference');
    $blocks=$pdo->query('SELECT b.block_code,b.data_json FROM offer_block_instances b WHERE b.offer_id='.(int)$id.' ORDER BY b.sort_order')->fetchAll();
    $codes=array_column($blocks,'block_code');
    draftCheck(in_array('mail.test.spot',$codes,true)&&in_array('mail.test.terms',$codes,true),'Template blocks created: '.implode(',',$codes));
    $spot=array_values(array_filter($blocks,static fn($b)=>$b['block_code']==='mail.test.spot'))[0];
    draftCheck(str_contains((string)$spot['data_json'],'mail_offer_analysis'),'Spot block carries the mail analysis');
    draftCheck((int)$pdo->query('SELECT COUNT(*) FROM tenant_offer_creators WHERE tenant_id='.$tenant.' AND offer_id='.(int)$id.' AND user_id=1')->fetchColumn()===1,'Creator recorded for the tenant');
    $s=$pdo->prepare('SELECT action_code FROM tenant_offer_workflow_audit WHERE tenant_id=? AND offer_id=? AND request_key=?');$s->execute([$tenant,$id,$review['tenant_request']]);
    draftCheck($s->fetchColumn()==='create','Workflow audit with the review request key');
    // Retry with the same review (request key) never creates a second offer.
    $count=$offers();
    try{(new MailOfferDraftService())->create($pdo,$review,$input,1,$tenantCtx);throw new LogicException('Retry created a second offer');}catch(App\Tenancy\PermissionConflict){}
    draftCheck($offers()===$count,'No second offer on retry');
    // An actor without access to the tenant is rejected.
    $pdo->exec("INSERT INTO users(username,email,name,password_hash,status,created_at,updated_at) VALUES('c2d-no-tenant','c2d-no-tenant@example.invalid','Kein Mandant','x','active',NOW(),NOW())");$stranger=(int)$pdo->lastInsertId();
    $review2=$review;$review2['tenant_request']=bin2hex(random_bytes(16));
    $accepted=true;
    try{(new MailOfferDraftService())->create($pdo,$review2,$input,$stranger,['actor'=>$stranger,'tenant'=>$tenant]);}catch(DomainException){$accepted=false;}
    draftCheck(!$accepted,'Actor without tenant access must be rejected');
    draftCheck($offers()===$count,'Rejected actor wrote nothing');
    // A customer blocked for the tenant is not prefilled.
    $pdo->prepare("INSERT INTO customer_tenant_relations(tenant_id,customer_id,status) VALUES(?,?,'blocked')")->execute([$tenant,$customer]);
    $blocked=MailOfferDraftService::defaults($pdo,$review,$tenant);
    draftCheck((int)$blocked['customer_id']===0&&(int)$blocked['customer_contact_id']===0,'Blocked customer is not prefilled');
    // Previous path stays legacy-only.
    $legacy=MailOfferDraftService::defaults($pdo,$review);
    draftCheck((int)$legacy['customer_id']===$customer,'Previous path defaults unchanged');
    echo "Tenant mail offer MariaDB: tenant ownership, template blocks, creator/audit, idempotent retry, foreign company/actor rejection, atomic rollback and tenant defaults passed.\n";
}finally{
    try{$pdo->exec('DROP DATABASE IF EXISTS `'.$db.'`');}catch(Throwable){}
}
