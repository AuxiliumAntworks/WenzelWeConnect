<?php
declare(strict_types=1);
// Run only against the existing socket-only synthetic instance, never application data.
require dirname(__DIR__).'/vendor/autoload.php';

$uid = posix_geteuid();
$runtime = '/private/tmp/weconnect-mariadb-'.$uid.'-offerprice';
if (is_link($runtime) || !is_dir($runtime) || fileowner($runtime) !== $uid
    || trim((string)file_get_contents($runtime.'/instance-marker')) !== 'weconnect-local-synthetic-only-v1') {
    throw new RuntimeException('Synthetic local instance required');
}
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', posix_getpwuid($uid)['name'], '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$server = $pdo->query('SELECT @@datadir datadir,@@skip_networking socket_only,@@event_scheduler events')->fetch();
if (realpath($server['datadir']) !== realpath($runtime.'/data') || (int)$server['socket_only'] !== 1 || $server['events'] !== 'OFF') {
    throw new RuntimeException('Wrong local server');
}

$db='test_pdf_template_layout_'.bin2hex(random_bytes(6));$pdo->exec('CREATE DATABASE `'.$db.'`');
function check(bool $condition,string $message):void{if(!$condition)throw new RuntimeException($message);}
function rejects(callable $f,string $message):void{try{$f();}catch(DomainException|InvalidArgumentException|App\Tenancy\PermissionConflict $e){return;}throw new RuntimeException($message);}
try{
 $pdo->exec('USE `'.$db.'`');
 $pdo->exec("CREATE TABLE users(id INT PRIMARY KEY,status VARCHAR(30));CREATE TABLE roles(id INT PRIMARY KEY,code VARCHAR(60),name VARCHAR(60));CREATE TABLE user_roles(user_id INT,role_id INT);CREATE TABLE permissions(id INT PRIMARY KEY,code VARCHAR(60));CREATE TABLE role_permissions(role_id INT,permission_id INT);
 CREATE TABLE app_tenants(id INT PRIMARY KEY,name VARCHAR(100),access_enabled INT);CREATE TABLE user_tenant_memberships(user_id INT,tenant_id INT,status VARCHAR(30));
 CREATE TABLE tenant_offer_resources(resource_kind VARCHAR(30),resource_id INT,owner_tenant_id INT,PRIMARY KEY(resource_kind,resource_id));
 CREATE TABLE offer_blocks(id INT PRIMARY KEY,code VARCHAR(100),group_code VARCHAR(100),block_type VARCHAR(100)); INSERT INTO offer_blocks VALUES(1,'cover.customer','cover','cover'),(2,'intro.signature','intro','intro_text'),(3,'freight','freight','freight');
 CREATE TABLE offer_templates(id INT PRIMARY KEY,name VARCHAR(100),is_active INT,is_default INT,pdf_layout_key VARCHAR(20),updated_at DATETIME);
 CREATE TABLE audit_logs(user_id INT,event_type VARCHAR(190),entity_type VARCHAR(190),entity_id VARCHAR(190),new_data LONGTEXT,created_at DATETIME);
 INSERT INTO users VALUES(1,'active'),(2,'active'),(3,'blocked'),(4,'active');INSERT INTO roles VALUES(1,'sysadmin','sysadmin'),(2,'editor','editor');INSERT INTO user_roles VALUES(1,1),(2,2),(3,1);INSERT INTO permissions VALUES(1,'offers.blocks');INSERT INTO role_permissions VALUES(2,1);
 INSERT INTO app_tenants VALUES(1,'Eigen',1),(2,'Fremd',1);INSERT INTO user_tenant_memberships VALUES(2,1,'active');
 INSERT INTO offer_templates VALUES(11,'Jahresofferte',1,0,'annual',NOW()),(12,'Tagespreisofferte',1,0,'daily',NOW()),(13,'Standardangebot',1,1,NULL,NOW()),(14,'Fremde Vorlage',1,0,'foreign',NOW());
 INSERT INTO tenant_offer_resources VALUES('template',11,1),('template',12,1),('template',13,1),('template',14,2)");
 $migration=file_get_contents(dirname(__DIR__).'/_database/migrations/417_offer_pdf_template_layout.sql');$pdo->exec($migration);$pdo->exec($migration);
 $coverMigration=file_get_contents(dirname(__DIR__).'/_database/migrations/419_offer_cover_position_layout.sql');$pdo->exec($coverMigration);$pdo->exec($coverMigration);
 $settings=new App\Services\OfferPdfTemplateSettings($pdo);$layout=App\Services\OfferPdfTemplateLayout::class;
 $get=fn(int $id)=>$pdo->query('SELECT * FROM offer_templates WHERE id='.$id)->fetch();
 check($layout::forOffer($pdo,['template_id'=>11])==='separate','Annual migration configuration');
 check($layout::forOffer($pdo,['template_id'=>12])==='inherit','Daily changed');check($layout::forOffer($pdo,['template_id'=>13])==='inherit','Legacy changed');
 check(count($settings->rows(1,1))===3,'Sysadmin without membership');check(count($settings->rows(2,1))===2,'Owner scope');
 $settings->save(2,1,11,'combined',$settings::revision($get(11)),2);check($layout::forOffer($pdo,['template_id'=>11])==='combined','Stored override ignored');
 $pdo->exec($migration);check($layout::forOffer($pdo,['template_id'=>11])==='combined','Migration resets user setting');
 $revision=$settings::revision($get(11));$settings->save(1,1,11,'inherit',$revision);$pdo->exec($migration);check($layout::forOffer($pdo,['template_id'=>11])==='inherit','Migration resets explicit inherit');
 rejects(fn()=>$settings->save(1,1,11,'separate',$revision),'Stale form accepted');
 foreach([3,4] as $actor){rejects(fn()=>$settings->rows($actor,1),'Unauthorized display');rejects(fn()=>$settings->save($actor,1,11,'separate',$settings::revision($get(11))),'Unauthorized write');}
 rejects(fn()=>$settings->save(2,1,14,'separate',$settings::revision($get(14))),'Foreign template write');
 rejects(fn()=>$settings->save(2,2,14,'separate',$settings::revision($get(14))),'Foreign tenant write');
 rejects(fn()=>$settings->save(1,1,13,'separate',$settings::revision($get(13))),'Legacy template unexpectedly editable');
 rejects(fn()=>$settings->save(2,1,11,'separate',$settings::revision($get(11)),3),'Unrelated block accepted');
 $settings->save(2,1,11,'inherit',$settings::revision($get(11)),1);
 rejects(fn()=>$settings->save(2,1,11,'bogus',$settings::revision($get(11))),'Invalid mode');
 $settings->save(1,1,14,'separate',$settings::revision($get(14)));check($layout::forOffer($pdo,['template_id'=>14])==='separate','Sysadmin foreign without grant');
 $pdo->exec('DELETE FROM user_roles WHERE user_id=1');rejects(fn()=>$settings->save(1,1,11,'separate',$settings::revision($get(11))),'Revoked global role');
 $pdo->exec('DELETE FROM role_permissions');rejects(fn()=>$settings->save(2,1,11,'separate',$settings::revision($get(11))),'Revoked normal permission');$pdo->exec('INSERT INTO role_permissions VALUES(2,1)');
 $pdo->exec("UPDATE user_tenant_memberships SET status='inactive' WHERE user_id=2");rejects(fn()=>$settings->save(2,1,11,'separate',$settings::revision($get(11))),'Revoked membership');$pdo->exec("UPDATE user_tenant_memberships SET status='active'");
 check((int)$pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn()===3,'Audit count');

 $cover=App\Services\OfferPdfCoverLayout::forOffer($pdo,['template_id'=>11]);
 check($cover===['layout'=>'stacked','left_mm'=>20.0,'top_mm'=>15.0,'title_gap_mm'=>50.0,'recipient_gap_mm'=>50.0],'Annual stored geometry');
 check(App\Services\OfferPdfCoverLayout::forOffer($pdo,['template_id'=>12])['layout']==='legacy','Daily cover changed');
 $old=$settings::revision($get(11));$cover['left_mm']=25;$cover['title_gap_mm']=42.5;
 $saved=$settings->save(2,1,11,'inherit',$old,1,$cover);
 check($settings::revision($saved)===$settings::revision($get(11)),'Response revision loses cover settings');
 check(App\Services\OfferPdfCoverLayout::forOffer($pdo,['template_id'=>11])['title_gap_mm']===42.5,'Geometry save/reload');
 $pdo->exec($coverMigration);check(App\Services\OfferPdfCoverLayout::forOffer($pdo,['template_id'=>11])['left_mm']===25.0,'Migration resets geometry');
 rejects(fn()=>$settings->save(2,1,11,'inherit',$old,1,$cover),'Concurrent geometry lost');
 foreach([['left_mm'=>-1],['top_mm'=>'INF'],['recipient_gap_mm'=>[]],['title_gap_mm'=>'5mm'],['layout'=>'<script>']] as $invalid)rejects(fn()=>$settings->save(2,1,11,'inherit',$settings::revision($get(11)),1,array_replace($cover,$invalid)),'Invalid geometry accepted');
 rejects(fn()=>$settings->save(2,1,14,'inherit',$settings::revision($get(14)),1,$cover),'Foreign geometry write');
 rejects(fn()=>$settings->save(3,1,11,'inherit',$settings::revision($get(11)),1,$cover),'Blocked geometry write');
 // Old introduction form sends no cover values: preserve the stored layout.
 $settings->save(2,1,11,'inherit',$settings::revision($get(11)),2);
 check(App\Services\OfferPdfCoverLayout::forOffer($pdo,['template_id'=>11])['left_mm']===25.0,'Intro save erases geometry');

 $typoMigration=file_get_contents(dirname(__DIR__).'/_database/migrations/421_offer_heading_typography.sql');$pdo->exec($typoMigration);$pdo->exec($typoMigration);
 $typography=App\Services\OfferPdfCoverLayout::forOffer($pdo,['template_id'=>11]);
 check($typography['heading_case']==='upper'&&$typography['number_font_size_pt']===12.0,'Typography migration');
 check($typography['left_mm']===25.0&&$typography['title_gap_mm']===42.5,'Migration changes geometry');
 check($get(12)['pdf_cover_layout_json']===null,'Migration changes daily profile');
 $weightMigration=file_get_contents(dirname(__DIR__).'/_database/migrations/422_offer_cover_customer_name_weight.sql');$pdo->exec($weightMigration);$pdo->exec($weightMigration);
 $typography=App\Services\OfferPdfCoverLayout::forOffer($pdo,['template_id'=>11]);
 check($typography['customer_name_weight']==='bold','Annual customer name weight migration');
 check($get(12)['pdf_cover_layout_json']===null,'Weight migration changes daily profile');
 $repeatMigration=file_get_contents(dirname(__DIR__).'/_database/migrations/423_offer_repeat_page_heading.sql');$pdo->exec($repeatMigration);$pdo->exec($repeatMigration);
 $typography=App\Services\OfferPdfCoverLayout::forOffer($pdo,['template_id'=>11]);
 check($typography['repeat_heading_pages']==='all_pages','Annual repeated heading migration');
 check($get(12)['pdf_cover_layout_json']===null,'Repeat migration changes daily profile');
 $pdo->exec("ALTER TABLE app_tenants ADD code VARCHAR(60) NULL; UPDATE app_tenants SET code='wenzel' WHERE id=1; UPDATE app_tenants SET code='other' WHERE id=2");
 $dailyCover=['layout'=>'heading_top','left_mm'=>20,'top_mm'=>15,'heading_top_number_font_size_pt'=>20];
 $pdo->prepare('UPDATE offer_templates SET pdf_cover_layout_json=? WHERE id=12')->execute([json_encode($dailyCover)]);
 $pdo->prepare("INSERT INTO offer_templates(id,name,is_active,is_default,pdf_layout_key,updated_at,pdf_cover_layout_json) VALUES(15,'Eigene Tagesschrift',1,0,'daily',NOW(),?),(16,'Fremde Tagesvorlage',1,0,'daily',NOW(),?)")
    ->execute([json_encode(array_replace($dailyCover,['heading_top_number_font_size_pt'=>18,'heading_top_case'=>'original'])),json_encode($dailyCover)]);
 $pdo->exec("INSERT INTO tenant_offer_resources VALUES('template',15,1),('template',16,2)");
 $dailyRepeatMigration=file_get_contents(dirname(__DIR__).'/_database/migrations/436_daily_offer_repeat_page_heading.sql');
 $pdo->exec($dailyRepeatMigration);$pdo->exec($dailyRepeatMigration);
 $dailyStored=App\Services\OfferPdfCoverLayout::forOffer($pdo,['template_id'=>12]);
 check($dailyStored['repeat_heading_pages']==='all_pages'&&$dailyStored['heading_top_number_font_size_pt']===12.0&&$dailyStored['heading_top_case']==='upper','Daily repeat and default typography migration');
 check(App\Services\OfferPdfCoverLayout::forOffer($pdo,['template_id'=>15])['heading_top_number_font_size_pt']===18.0,'Custom daily typography overwritten');
 check(!array_key_exists('repeat_heading_pages',App\Services\OfferPdfCoverLayout::forOffer($pdo,['template_id'=>16])),'Foreign tenant changed');
 $settings->save(2,1,12,'inherit',$settings::revision($get(12)),1,array_replace($dailyStored,['repeat_heading_pages'=>'cover_only']));
 $pdo->exec($dailyRepeatMigration);
 check(App\Services\OfferPdfCoverLayout::forOffer($pdo,['template_id'=>12])['repeat_heading_pages']==='cover_only','Explicit daily opt-out overwritten');
 $settings->save(2,1,12,'inherit',$settings::revision($get(12)),1,array_replace($dailyStored,['repeat_heading_pages'=>'all_pages']));
 check(App\Services\OfferPdfCoverLayout::forOffer($pdo,['template_id'=>12])['repeat_heading_pages']==='all_pages','Daily repeat setting not persisted');
 $oldDailyForm=array_replace($dailyStored,['layout'=>'legacy']);unset($oldDailyForm['repeat_heading_pages']);
 rejects(fn()=>$settings->save(2,1,12,'inherit',$settings::revision($get(12)),1,$oldDailyForm),'Old daily form retained repetition with incompatible layout');
 rejects(fn()=>$settings->save(2,1,12,'inherit',$settings::revision($get(12)),1,array_replace($cover,['repeat_heading_pages'=>'all_pages'])),'Daily template accepts repeated annual heading');
 $oldRevision=$settings::revision($get(11));
 $settings->save(2,1,11,'inherit',$oldRevision,1,array_replace($typography,['heading_case'=>'original','number_font_size_pt'=>14.5,'customer_name_weight'=>'regular','repeat_heading_pages'=>'cover_only']));
 $pdo->exec($typoMigration);$pdo->exec($weightMigration);$pdo->exec($repeatMigration);$persisted=App\Services\OfferPdfCoverLayout::forOffer($pdo,['template_id'=>11]);
 check($persisted['heading_case']==='original'&&$persisted['number_font_size_pt']===14.5&&$persisted['customer_name_weight']==='regular'&&$persisted['repeat_heading_pages']==='cover_only','Repeat overwrites explicit typography');
 rejects(fn()=>$settings->save(2,1,11,'inherit',$oldRevision,1,$typography),'Stale typography form');
 $settings->save(2,1,11,'inherit',$settings::revision($get(11)),1,$cover);
 $persisted=App\Services\OfferPdfCoverLayout::forOffer($pdo,['template_id'=>11]);
 check($persisted['heading_case']==='original'&&$persisted['number_font_size_pt']===14.5&&$persisted['customer_name_weight']==='regular'&&$persisted['repeat_heading_pages']==='cover_only','Old geometry form erases typography');
 foreach([['heading_case'=>'<script>'],['number_font_size_pt'=>[]],['number_font_size_pt'=>'INF'],['number_font_size_pt'=>31],['number_font_size_pt'=>true],['customer_name_weight'=>'<script>'],['customer_name_weight'=>[]],['repeat_heading_pages'=>'invalid'],['repeat_heading_pages'=>[]]] as $bad) rejects(fn()=>$settings->save(2,1,11,'inherit',$settings::revision($get(11)),1,array_replace($cover,$bad)),'Invalid typography');
 $beforeAuditFailure=$get(11)['pdf_cover_layout_json'];
 $pdo->exec('DROP TABLE audit_logs');try{$settings->save(2,1,11,'separate',$settings::revision($get(11)),1,array_replace($cover,['left_mm'=>30]));throw new RuntimeException('Audit failure ignored');}catch(PDOException){}
 check($layout::forOffer($pdo,['template_id'=>11])==='inherit','Audit rollback failed');
 check($get(11)['pdf_cover_layout_json']===$beforeAuditFailure,'Geometry audit rollback failed');
 echo "PASS: native MariaDB migration/repetition, saved configurable values, template/tenant boundaries, global Sysadmin, blocked/revoked accounts/roles/membership, stale forms and atomic audit rollback.\n";
}finally{$pdo->exec('DROP DATABASE `'.$db.'`');}
