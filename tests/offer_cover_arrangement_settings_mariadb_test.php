<?php
declare(strict_types=1);
// Nutzerauftrag 09.11.2026: saving the optional cover arrangement per PDF template (annual only).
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
$db='test_cover_arrangement_'.bin2hex(random_bytes(6));$pdo->exec('CREATE DATABASE `'.$db.'`');
function check(bool $condition,string $message):void{if(!$condition)throw new RuntimeException($message);}
function rejects(callable $f,string $message):void{try{$f();}catch(DomainException|InvalidArgumentException|App\Tenancy\PermissionConflict $e){return;}throw new RuntimeException($message);}
use App\Services\OfferPdfCoverLayout as Cover;
try{
 $pdo->exec('USE `'.$db.'`');
 $pdo->exec("CREATE TABLE users(id INT PRIMARY KEY,status VARCHAR(30));CREATE TABLE roles(id INT PRIMARY KEY,code VARCHAR(60),name VARCHAR(60));CREATE TABLE user_roles(user_id INT,role_id INT);CREATE TABLE permissions(id INT PRIMARY KEY,code VARCHAR(60));CREATE TABLE role_permissions(role_id INT,permission_id INT);
 CREATE TABLE app_tenants(id INT PRIMARY KEY,code VARCHAR(40),name VARCHAR(100),access_enabled INT);CREATE TABLE user_tenant_memberships(user_id INT,tenant_id INT,status VARCHAR(30));
 CREATE TABLE tenant_offer_resources(resource_kind VARCHAR(30),resource_id INT,owner_tenant_id INT,PRIMARY KEY(resource_kind,resource_id));
 CREATE TABLE offer_blocks(id INT PRIMARY KEY,code VARCHAR(100),group_code VARCHAR(100),block_type VARCHAR(100)); INSERT INTO offer_blocks VALUES(1,'cover.customer','cover','cover');
 CREATE TABLE offer_templates(id INT PRIMARY KEY,name VARCHAR(100),is_active INT,is_default INT,pdf_layout_key VARCHAR(20),updated_at DATETIME);
 CREATE TABLE audit_logs(user_id INT,event_type VARCHAR(190),entity_type VARCHAR(190),entity_id VARCHAR(190),new_data LONGTEXT,created_at DATETIME);
 INSERT INTO users VALUES(1,'active'),(2,'active'),(3,'blocked');INSERT INTO roles VALUES(1,'sysadmin','sysadmin'),(2,'editor','editor');INSERT INTO user_roles VALUES(1,1),(2,2),(3,1);INSERT INTO permissions VALUES(1,'offers.blocks');INSERT INTO role_permissions VALUES(2,1);
 INSERT INTO app_tenants VALUES(1,'wenzel','Wenzel',1),(3,'wecombi','WeCombi',1);INSERT INTO user_tenant_memberships VALUES(2,3,'active');
 INSERT INTO offer_templates VALUES(2,'Jahresofferte',1,0,'annual',NOW()),(6,'Jahresofferte',1,0,'annual',NOW()),(7,'Tagespreisofferte',1,0,'daily',NOW());
 INSERT INTO tenant_offer_resources VALUES('template',2,1),('template',6,3),('template',7,3)");
 foreach(['417_offer_pdf_template_layout.sql','419_offer_cover_position_layout.sql'] as $file)$pdo->exec(file_get_contents(dirname(__DIR__).'/_database/migrations/'.$file));
 $settings=new App\Services\OfferPdfTemplateSettings($pdo);
 $get=fn(int $id)=>$pdo->query('SELECT * FROM offer_templates WHERE id='.$id)->fetch();
 $base=['layout'=>'stacked','left_mm'=>20,'top_mm'=>15,'title_gap_mm'=>80,'recipient_gap_mm'=>50,'section_style'=>'labeled','customer_logo_gap_mm'=>15,'customer_name_weight'=>'bold','heading_case'=>'upper','number_font_size_pt'=>12,'repeat_heading_pages'=>'all_pages'];
 $settings->save(1,3,6,'separate',$settings::revision($get(6)),1,$base);
 $settings->save(1,1,2,'separate',$settings::revision($get(2)),1,$base);
 $wenzelBefore=$get(2)['pdf_cover_layout_json'];
 $arranged=$base+['heading_position'=>'custom','heading_custom_left_mm'=>'128','heading_custom_top_mm'=>'55','customer_logo_position'=>'top_left','parties_layout'=>'customer_and_company','parties_company_left_mm'=>'120','parties_customer_label'=>'zwischen','parties_company_label'=>'und'];
 // Tenant editor of WeCombi saves its own annual template.
 $settings->save(2,3,6,'separate',$settings::revision($get(6)),1,$arranged);
 $stored=Cover::forOffer($pdo,['template_id'=>6]);
 check($stored['heading_position']==='custom' && $stored['heading_custom_left_mm']===128.0 && $stored['heading_custom_top_mm']===55.0,'Heading position save/reload');
 check($stored['customer_logo_position']==='top_left' && $stored['parties_layout']==='customer_and_company' && $stored['parties_company_left_mm']===120.0,'Logo/parties save/reload');
 check($stored['parties_customer_label']==='zwischen' && $stored['parties_company_label']==='und','Labels save/reload');
 check($get(2)['pdf_cover_layout_json']===$wenzelBefore,'Other tenant template changed');
 // The annual form always posts the new fields; "(bisher)" must keep the stored JSON unchanged.
 $settings->save(1,1,2,'separate',$settings::revision($get(2)),1,$base+['heading_position'=>'top_left','heading_custom_left_mm'=>'128','heading_custom_top_mm'=>'55','customer_logo_position'=>'below_address','parties_layout'=>'customer','parties_company_left_mm'=>'120','parties_customer_label'=>'zwischen','parties_company_label'=>'und']);
 check($get(2)['pdf_cover_layout_json']===$wenzelBefore,'Default arrangement changed stored JSON');
 // Old open form without the new fields keeps them.
 $settings->save(2,3,6,'separate',$settings::revision($get(6)),1,$base);
 check(Cover::forOffer($pdo,['template_id'=>6])['parties_layout']==='customer_and_company','Old form erased arrangement');
 // Explicit rollback to the previous cover.
 $settings->save(2,3,6,'separate',$settings::revision($get(6)),1,array_replace($arranged,['heading_position'=>'top_left','customer_logo_position'=>'below_address','parties_layout'=>'customer']));
 $rolled=Cover::forOffer($pdo,['template_id'=>6]);
 check(!App\Services\OfferPdfCoverArrangement::customHeading($rolled) && !App\Services\OfferPdfCoverArrangement::withCompany($rolled),'Explicit rollback not saved');
 // Annual only, validation, boundaries.
 rejects(fn()=>$settings->save(2,3,7,'combined',$settings::revision($get(7)),1,['layout'=>'heading_top','left_mm'=>20,'top_mm'=>15,'title_gap_mm'=>50,'recipient_gap_mm'=>50,'heading_position'=>'custom']),'Daily accepted arrangement');
 foreach([['heading_position'=>'<script>'],['heading_custom_left_mm'=>'1'],['parties_company_label'=>''],['parties_customer_label'=>str_repeat('x',41)]] as $invalid)
   rejects(fn()=>$settings->save(2,3,6,'separate',$settings::revision($get(6)),1,array_replace($arranged,$invalid)),'Invalid arrangement saved '.json_encode($invalid));
 rejects(fn()=>$settings->save(2,3,2,'separate',$settings::revision($get(2)),1,$arranged),'Foreign tenant template write');
 rejects(fn()=>$settings->save(3,3,6,'separate',$settings::revision($get(6)),1,$arranged),'Blocked account write');
 $stale=$settings::revision($get(6));$settings->save(1,3,6,'separate',$stale,1,$arranged);
 check(Cover::forOffer($pdo,['template_id'=>6])['heading_position']==='custom','Sysadmin without membership');
 rejects(fn()=>$settings->save(2,3,6,'separate',$stale,1,$arranged),'Stale form accepted');
 echo "PASS: cover arrangement save/reload, old form keeps values, rollback, annual-only, validation, tenant boundary, blocked account, sysadmin and stale form.\n";
}finally{$pdo->exec('DROP DATABASE `'.$db.'`');}
