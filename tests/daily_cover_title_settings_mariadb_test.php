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
 $dailyMigration=file_get_contents(dirname(__DIR__).'/_database/migrations/423_daily_offer_cover_heading.sql');
 $legacyTop=App\Services\OfferPdfCoverLayout::values(['layout'=>'heading_top']);
 check(App\Services\OfferPdfCoverLayout::headingTopText('Angebot',$legacyTop)==='Angebot' && App\Services\OfferPdfCoverLayout::headingTopNumberFontSize($legacyTop)===20.0,'Existing unspecific heading typography changed');
 $pdo->exec("INSERT INTO offer_templates(id,name,is_active,is_default,pdf_layout_key,updated_at,pdf_cover_layout_json) VALUES(15,'Eigene Tageswerte',1,0,'daily',NOW(),'{\"layout\":\"legacy\",\"number_font_size_pt\":14,\"recipient_gap_mm\":22}'),(16,'Eigenes Layout',1,0,'daily',NOW(),'{\"layout\":\"stacked\",\"left_mm\":27}')");
 $annualBefore=$get(11);$foreignBefore=$get(14);
 $pdo->exec($dailyMigration);
 $daily=App\Services\OfferPdfCoverLayout::forOffer($pdo,['template_id'=>12]);
 check($daily['layout']==='heading_top' && $daily['left_mm']===20.0 && $daily['top_mm']===15.0 && $daily['heading_top_number_font_size_pt']===20.0,'Daily initialization');
 check(App\Services\OfferPdfCoverLayout::forOffer($pdo,['template_id'=>15])['number_font_size_pt']===14.0,'Existing introduction number size lost');
 check(App\Services\OfferPdfCoverLayout::forOffer($pdo,['template_id'=>15])['recipient_gap_mm']===22.0,'Unrelated stored value lost');
 check(App\Services\OfferPdfCoverLayout::forOffer($pdo,['template_id'=>16])['layout']==='stacked','Custom positioned layout overwritten');
 check($get(11)===$annualBefore && $get(14)===$foreignBefore,'Other template changed');
 $daily['left_mm']=26.5;$daily['top_mm']=18;
 $settings->save(2,1,12,'combined',$settings::revision($get(12)),1,$daily);
 $pdo->exec($dailyMigration);
 check(App\Services\OfferPdfCoverLayout::forOffer($pdo,['template_id'=>12])['left_mm']===26.5,'Repetition overwrites custom daily position');
 $settings->save(2,1,12,'combined',$settings::revision($get(12)),2);
 check(App\Services\OfferPdfCoverLayout::forOffer($pdo,['template_id'=>12])['layout']==='heading_top','Old form erases daily mode');
 $pdo->exec("INSERT INTO offer_templates(id,name,is_active,is_default,pdf_layout_key,updated_at,pdf_cover_layout_json) VALUES(17,'Eigene obere Schrift',1,0,'daily',NOW(),'{\"layout\":\"heading_top\",\"heading_top_number_font_size_pt\":18,\"heading_top_case\":\"original\"}')");
 $typographyMigration=file_get_contents(dirname(__DIR__).'/_database/migrations/424_daily_offer_cover_typography.sql');
 $pdo->exec($typographyMigration);
 $newDaily=App\Services\OfferPdfCoverLayout::forOffer($pdo,['template_id'=>12]);
 check($newDaily['heading_top_number_font_size_pt']===12.0 && $newDaily['heading_top_case']==='upper','Daily typography not aligned');
 check(App\Services\OfferPdfCoverLayout::forOffer($pdo,['template_id'=>15])['number_font_size_pt']===14.0,'Introduction typography changed');
 check(App\Services\OfferPdfCoverLayout::forOffer($pdo,['template_id'=>17])['heading_top_number_font_size_pt']===18.0,'Custom top font overwritten');
 check(App\Services\OfferPdfCoverLayout::forOffer($pdo,['template_id'=>17])['heading_top_case']==='original','Custom top case overwritten');
 check($get(11)===$annualBefore && $get(14)===$foreignBefore,'Other template changed by typography migration');
 $pdo->exec($typographyMigration);
 check($newDaily===App\Services\OfferPdfCoverLayout::forOffer($pdo,['template_id'=>12]),'Repeated typography migration changed values');

 $pdo->exec("ALTER TABLE app_tenants ADD code VARCHAR(20);UPDATE app_tenants SET code='wenzel' WHERE id=1;UPDATE app_tenants SET code='other' WHERE id=2");
 $pdo->exec("UPDATE offer_templates SET pdf_layout_key='daily' WHERE id=14");
 $beforeAnnual=$get(11);$beforeForeign=$get(14);$beforeDaily=$get(12);
 $companyMigration=file_get_contents(dirname(__DIR__).'/_database/migrations/425_daily_cover_company_lines.sql');
 $pdo->exec($companyMigration);
 $company=App\Services\OfferPdfCoverLayout::forOffer($pdo,['template_id'=>12]);
 check($company['company_line_1']==='Wenzel Logistics GmbH','Company seed missing');
 check($get(11)===$beforeAnnual && $get(14)===$beforeForeign,'Company migration changes other template/tenant');
 $afterMigration=$get(12);$pdo->exec($companyMigration);check($get(12)===$afterMigration,'Repeated migration modifies company');
 rejects(fn()=>$settings->save(2,1,12,'combined',$settings::revision($beforeDaily),1,$daily),'Pre-migration form overwrites company');
 $settings->save(2,1,12,'combined',$settings::revision($get(12)),1,$daily);
 check(App\Services\OfferPdfCoverLayout::forOffer($pdo,['template_id'=>12])['company_line_1']==='Wenzel Logistics GmbH','Old form erases company');
 $company['company_line_1']='Eigene Firma & Co';$company['company_bottom_mm']='19,5';
 $settings->save(2,1,12,'combined',$settings::revision($get(12)),1,$company);$pdo->exec($companyMigration);
 check(App\Services\OfferPdfCoverLayout::forOffer($pdo,['template_id'=>12])['company_line_1']==='Eigene Firma & Co','Explicit company replaced');
 check(App\Services\OfferPdfCoverLayout::forOffer($pdo,['template_id'=>12])['company_bottom_mm']===19.5,'Stored numeric company value');
 foreach([['company_line_1'=>[]],['company_line_2'=>"Bad\nline"],['company_line_3'=>str_repeat('x',251)],['company_font_size_pt'=>'INF'],['company_font_size_pt'=>true],['company_bottom_mm'=>2]] as $bad) rejects(fn()=>$settings->save(2,1,12,'combined',$settings::revision($get(12)),1,array_replace($company,$bad)),'Invalid company accepted');
 $clear=$company;foreach(App\Services\OfferPdfCoverCompany::LINES as $key)$clear[$key]='';
 $settings->save(2,1,12,'combined',$settings::revision($get(12)),1,$clear);$pdo->exec($companyMigration);
 check(!App\Services\OfferPdfCoverCompany::present(App\Services\OfferPdfCoverLayout::forOffer($pdo,['template_id'=>12])),'Migration reactivates removed company');
 $pdo->exec('INSERT INTO user_roles VALUES(1,1)');
 $settings->save(1,1,14,'combined',$settings::revision($get(14)),1,$company);
 check(App\Services\OfferPdfCoverLayout::forOffer($pdo,['template_id'=>14])['company_line_1']==='Eigene Firma & Co','Global sysadmin company write');
 rejects(fn()=>$settings->save(2,1,14,'combined',$settings::revision($get(14)),1,$company),'Normal user crosses company tenant');
 rejects(fn()=>$settings->save(3,1,12,'combined',$settings::revision($get(12)),1,$company),'Blocked company write');
 $pdo->exec('DELETE FROM user_roles WHERE user_id=1');
 rejects(fn()=>$settings->save(1,1,14,'combined',$settings::revision($get(14)),1,$company),'Revoked sysadmin company write');

 $titleMigration=file_get_contents(dirname(__DIR__).'/_database/migrations/430_daily_cover_title_content_heading.sql');
 $annualBeforeTitle=$get(11);$otherBeforeTitle=$get(14);$dailyBeforeTitle=json_decode($get(12)['pdf_cover_layout_json'],true);
 $pdo->exec($titleMigration);$titleRow=$get(12);$title=App\Services\OfferPdfCoverLayout::values($titleRow['pdf_cover_layout_json']);
 check($title['title_presentation']==='content_heading','Missing requested title mode');
 $newJson=json_decode($titleRow['pdf_cover_layout_json'],true);unset($newJson['title_presentation']);check($newJson===$dailyBeforeTitle,'Migration changes other fields');
 check($get(11)===$annualBeforeTitle && $get(14)===$otherBeforeTitle,'Migration changes other templates');
 $pdo->exec($titleMigration);check($get(12)===$titleRow,'Title migration not repeat safe');
 $title['title_presentation']='legacy';$settings->save(2,1,12,'combined',$settings::revision($get(12)),1,$title);
 $pdo->exec($titleMigration);check(App\Services\OfferPdfCoverLayout::values($get(12)['pdf_cover_layout_json'])['title_presentation']==='legacy','Migration overwrites explicit legacy');
 $title['title_presentation']='content_heading';$settings->save(2,1,12,'combined',$settings::revision($get(12)),1,$title);
 $legacyForm=$title;unset($legacyForm['title_presentation']);$settings->save(2,1,12,'combined',$settings::revision($get(12)),1,$legacyForm);
 check(App\Services\OfferPdfCoverLayout::values($get(12)['pdf_cover_layout_json'])['title_presentation']==='content_heading','Old form removes title mode');
 rejects(fn()=>$settings->save(2,1,11,'combined',$settings::revision($get(11)),1,$title),'Annual title alteration allowed');
 rejects(fn()=>App\Services\OfferPdfCoverLayout::values(['title_presentation'=>'invalid']),'Invalid title mode');
 $company=$title;$company['title_presentation']='legacy';
 $companyBeforeFailure=$get(12);$pdo->exec('RENAME TABLE audit_logs TO audit_logs_hidden');
 try{$settings->save(2,1,12,'combined',$settings::revision($get(12)),1,$company);throw new RuntimeException('Company audit failure ignored');}catch(PDOException){}
 check($get(12)===$companyBeforeFailure,'Company write survives audit failure');$pdo->exec('RENAME TABLE audit_logs_hidden TO audit_logs');
 $beforeAuditFailure=$get(11)['pdf_cover_layout_json'];
 $pdo->exec('DROP TABLE audit_logs');try{$settings->save(2,1,11,'separate',$settings::revision($get(11)),1,array_replace($cover,['left_mm'=>30]));throw new RuntimeException('Audit failure ignored');}catch(PDOException){}
 check($layout::forOffer($pdo,['template_id'=>11])==='inherit','Audit rollback failed');
 check($get(11)['pdf_cover_layout_json']===$beforeAuditFailure,'Geometry audit rollback failed');
 echo "PASS: native MariaDB migration/repetition, saved configurable values, template/tenant boundaries, global Sysadmin, blocked/revoked accounts/roles/membership, stale forms and atomic audit rollback.\n";
}finally{$pdo->exec('DROP DATABASE `'.$db.'`');}
