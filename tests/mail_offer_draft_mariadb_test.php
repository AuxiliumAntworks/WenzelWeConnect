<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';require __DIR__.'/support/mail_offer_fixture.php';
use App\Services\{MailOfferAiService,MailOfferDraftService,MailOfferSourceService};
function draftCheck(bool $ok,string $why): void {if(!$ok)throw new RuntimeException($why);}
function current_user_id(): int {return 1;}
function current_user_is_superadmin(): bool {return false;}
final class MailOfferTestPdo extends PDO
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
$pdo=new MailOfferTestPdo('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$server=$pdo->query('SELECT @@datadir datadir,@@skip_networking socket_only,@@event_scheduler events')->fetch();
draftCheck(realpath($server['datadir'])===realpath($runtime.'/data')&&(int)$server['socket_only']===1&&$server['events']==='OFF','Wrong database instance');
$db='weconnect_mail_offer_test_'.bin2hex(random_bytes(6));$pdo->exec('CREATE DATABASE `'.$db.'` CHARACTER SET utf8mb4');
try{
    // Clone only the isolated synthetic fixture, never a configured/live database.
    foreach($pdo->query('SHOW TABLES FROM `'.$source.'`')->fetchAll(PDO::FETCH_COLUMN) as $table){
        draftCheck(preg_match('/^[a-zA-Z0-9_]+$/D',$table)===1,'Unexpected table name');
        $pdo->exec('CREATE TABLE `'.$db.'`.`'.$table.'` LIKE `'.$source.'`.`'.$table.'`');
        $pdo->exec('INSERT INTO `'.$db.'`.`'.$table.'` SELECT * FROM `'.$source.'`.`'.$table.'`');
    }
    $pdo->exec('USE `'.$db.'`');(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
    $_ENV['APP_ENV']='local';$_ENV['TENANT_OFFER_READS']='0';$_SESSION=['user_id'=>1];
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
    $missing=$review;$missing['block_template_id']=0;
    try{(new MailOfferDraftService())->create($pdo,$missing,$input,1);throw new LogicException('Missing template accepted');}catch(InvalidArgumentException){}
    $pdo->prepare('UPDATE offer_blocks SET is_active=0 WHERE id=?')->execute([$terms]);
    try{(new MailOfferDraftService())->create($pdo,$review,$input,1);throw new LogicException('Incomplete template accepted');}catch(InvalidArgumentException){}
    $pdo->prepare('UPDATE offer_blocks SET is_active=1,default_content=? WHERE id=?')->execute(['Changed template terms',$terms]);
    try{(new MailOfferDraftService())->create($pdo,$review,$input,1);throw new LogicException('Stale template accepted');}catch(InvalidArgumentException){}
    $review['template_fingerprint']=App\Services\MailOfferTemplateService::catalog($pdo)[$templateId]['fingerprint'];
    foreach(App\Services\OfferBlockTemplateService::mandatoryCodes() as $mandatoryCode){
        $s=$pdo->prepare('SELECT id FROM offer_blocks WHERE code=?');$s->execute([$mandatoryCode]);$mandatoryId=(int)$s->fetchColumn();
        if(!$mandatoryId){
            $pdo->prepare("INSERT INTO offer_blocks(category_id,code,name,block_type,config_json,default_data_json,group_code,is_active,created_at,updated_at) VALUES(?,?,'Synthetic mandatory block','custom','{\"editor\":\"logistics_group\"}','{\"editor\":\"logistics_group\"}','logistics_services',0,NOW(),NOW())")->execute([$category,$mandatoryCode]);$mandatoryId=(int)$pdo->lastInsertId();
        }
        $pdo->prepare('UPDATE offer_blocks SET is_active=0 WHERE id=?')->execute([$mandatoryId]);
        try{(new MailOfferDraftService())->create($pdo,$review,$input,1);throw new LogicException('Missing mandatory block accepted');}catch(InvalidArgumentException $e){draftCheck(str_contains($e->getMessage(),'Pflichtbaustein'),'Unexpected missing-mandatory error');}
        $pdo->prepare('UPDATE offer_blocks SET is_active=1 WHERE id=?')->execute([$mandatoryId]);
    }
    $pdo->failBlocks=true;
    try{(new MailOfferDraftService())->create($pdo,$review,$input,1);throw new LogicException('Expected rollback');}catch(PDOException $e){draftCheck(str_contains($e->getMessage(),'Synthetic block'),'Unexpected failure: '.$e->getMessage());}
    draftCheck(!$pdo->inTransaction()&&(int)$pdo->query('SELECT COUNT(*) FROM offers')->fetchColumn()===$before,'Partial offer survived rollback');
    $pdo->failBlocks=false;$id=(new MailOfferDraftService())->create($pdo,$review,$input,1);
    $s=$pdo->prepare('SELECT * FROM offers WHERE id=?');$s->execute([$id]);$offer=$s->fetch();
    draftCheck($offer['status']==='draft'&&(int)$offer['customer_id']===$customer&&(int)$offer['customer_contact_id']===$contact,'Offer identity/status');
    $s=$pdo->prepare('SELECT * FROM offer_block_instances WHERE offer_id=? AND block_id=?');$s->execute([$id,$block['id']]);$instance=$s->fetch();$data=json_decode($instance['data_json'],true);
    draftCheck($instance['edit_status']==='open'&&$data['spot_rows'][0]['quantity']==='2'&&$data['spot_rows'][0]['price']==='','Spot data/status/prices');
    draftCheck($data['spot_rows'][0]['sender_stops'][0]['city']==='Wien','Pickup missing');
    $storedNote=json_decode($offer['internal_note'],true,512,JSON_THROW_ON_ERROR);
    draftCheck($storedNote['blocks'][0]===$noteDocument['blocks'][0],'Editor note content changed');
    draftCheck($offer['internal_note']===$input['internal_note'],'Internal note was changed by AI creation');
    draftCheck(count($storedNote['blocks'])===1,'AI or template text leaked into internal note');
    draftCheck(str_contains($offer['ai_assistant_note'],$review['mail']['text']),'Source mail text lost');
    $s=$pdo->prepare('SELECT content FROM offer_block_instances WHERE offer_id=? AND block_id=?');$s->execute([$id,$terms]);draftCheck($s->fetchColumn()==='Changed template terms','Non-AI template block missing');
    draftCheck(str_contains($offer['ai_assistant_note'],'Synthetic full mail template'),'Template provenance missing');
    $s=$pdo->prepare('SELECT COUNT(*) FROM offer_block_instances WHERE offer_id=? AND block_id=?');$s->execute([$id,$mandatoryId]);draftCheck((int)$s->fetchColumn()===1,'Mandatory template block missing');
    $s=$pdo->prepare('SELECT COUNT(*) FROM offer_customer_contacts WHERE offer_id=? AND customer_contact_id=?');$s->execute([$id,$contact]);draftCheck((int)$s->fetchColumn()===1,'Contact assignment missing');
    // Full form rendering exercises actual catalog/contact dependencies, not only the writer.
    $new=MailOfferDraftService::defaults($pdo,$review);$form=(new App\Services\OfferFormDataService())->load($pdo,0,$new,false);
    draftCheck((bool)$form['offerCompanies']&&(int)$form['customers'][0]['id']===$customer,'Offer form prefill');
    $edit=$input;$edit['ai_assistant_note']='Geprüfte KI-Auswertung';
    (new App\Services\OfferFormSaveService())->save($pdo,$id,$offer,$edit,1);
    $s=$pdo->prepare('SELECT ai_assistant_note,internal_note FROM offers WHERE id=?');$s->execute([$id]);$notes=$s->fetch();
    draftCheck($notes['ai_assistant_note']==='Geprüfte KI-Auswertung'&&$notes['internal_note']===$input['internal_note'],'Separate AI edit affected internal note');
    unset($edit['ai_assistant_note']);
    (new App\Services\OfferFormSaveService())->save($pdo,$id,$offer,$edit,1);
    $s->execute([$id]);draftCheck($s->fetch()['ai_assistant_note']==='Geprüfte KI-Auswertung','Older form erased AI field');
    echo "Mail offer MariaDB: complete template including non-AI blocks, inactive/stale rejection, real form/save/contact/block services, separate AI note, preserved internal note, independent editing/old-form preservation, draft status, open unpriced positions and atomic rollback passed.\n";
}finally{if($pdo->inTransaction())$pdo->rollBack();$pdo->exec('DROP DATABASE `'.$db.'`');}
