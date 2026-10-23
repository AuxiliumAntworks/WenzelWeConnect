<?php
declare(strict_types=1);
ob_start();

// This integration test can connect ONLY to the socket of our synthetic local instance.
require_once dirname(__DIR__).'/app/Database/MigrationRunner.php';
require_once dirname(__DIR__).'/app/Tenancy/TenantAccess.php';


spl_autoload_register(static function(string $class): void {
    if (str_starts_with($class, 'App\\')) {
        $file = dirname(__DIR__).'/app/'.str_replace('\\', '/', substr($class, 4)).'.php';
        if (is_file($file)) { require_once $file; }
    }
});
function e(mixed $value): string { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }

use App\Database\MigrationRunner;
use App\Tenancy\AccessLevel;
use App\Tenancy\TenantPermissionResolver;
foreach (['AccessLevel','PermissionDecision','TenantPermissionResolver','OfferActionCatalog','ActionPermissionDecision','OfferActionPermissionResolver','OfferObjectScope','OfferObjectPermission','TenantOfferReader','TenantPermissionPage','PermissionConflict','OfferScopeSettings'] as $class) {
    require_once dirname(__DIR__).'/app/Tenancy/'.$class.'.php';
}

function repairAssert(bool $condition, string $message): void {
    if (!$condition) { throw new RuntimeException($message); }
}
$uid = posix_geteuid();
$runtime = getenv('WECONNECT_TEST_RUNTIME') ?: '/private/tmp/weconnect-design-mariadb-'.$uid;
repairAssert(in_array($runtime,['/private/tmp/weconnect-design-mariadb-'.$uid,'/private/tmp/weconnect-mariadb-'.$uid.'-offerprice'],true),'Unexpected synthetic runtime');
repairAssert(!is_link($runtime) && is_dir($runtime) && fileowner($runtime)===$uid, 'Local runtime ownership mismatch');
repairAssert(trim((string)file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1', 'Local instance marker missing');
$user = posix_getpwuid($uid)['name'];
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', $user, '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
$server = $pdo->query('SELECT VERSION() version, @@datadir datadir, @@skip_networking socket_only, @@event_scheduler events, @@sql_mode sql_mode')->fetch();
repairAssert(realpath($server['datadir'])===realpath($runtime.'/data') && (int)$server['socket_only']===1 && $server['events']==='OFF', 'Server is not the isolated local instance');
repairAssert(str_starts_with($server['version'],'10.11.'), 'Expected MariaDB 10.11');
$database = 'weconnect_design_test_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo->exec('USE `'.$database.'`');
    $pdo->exec("CREATE TABLE users(id INT UNSIGNED PRIMARY KEY,status VARCHAR(20));INSERT INTO users VALUES(1,'active'),(2,'active'),(3,'locked'),(4,'active');CREATE TABLE roles(id INT UNSIGNED PRIMARY KEY,code VARCHAR(50),name VARCHAR(50));CREATE TABLE user_roles(user_id INT UNSIGNED,role_id INT UNSIGNED);INSERT INTO roles VALUES(1,'sysadmin','SYSADMIN');INSERT INTO user_roles VALUES(4,1)");
    foreach(['tools/local-test/tenant-foundation.sql','_database/migrations/344_tenant_design_patterns.sql','_database/migrations/381_tenant_design_parameters.sql','_database/migrations/386_tenant_brand_media.sql'] as $file)foreach(MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/'.$file)) as $sql)$pdo->exec($sql);
    $pdo->exec('INSERT INTO tenant_brand_media_legacy_assignment(id,legacy_tenant_id,actor_id) VALUES(1,1,4)');
    $pdo->exec("CREATE TABLE design_settings(setting_key VARCHAR(190) PRIMARY KEY,setting_value TEXT,is_active TINYINT DEFAULT 1,updated_at DATETIME DEFAULT CURRENT_TIMESTAMP);CREATE TABLE offer_settings LIKE design_settings;CREATE TABLE branding_assets(asset_key VARCHAR(190) PRIMARY KEY,file_path TEXT,is_active TINYINT DEFAULT 1)");
    $pdo->exec("INSERT INTO design_settings(setting_key,setting_value,is_active) VALUES('color_primary','#82BC21',1),('font_family','Montserrat',1),('admin_brand_title','Wenzel Test',1),('header_logo_height','36',1),('button_height_px','44',1),('seo_noindex_nofollow','1',1);INSERT INTO offer_settings(setting_key,setting_value,is_active) VALUES('customer_portal_footer_text','Bestehender Text',1),('pdf_font_size_offer_terms','7',1);INSERT INTO tenant_design_permissions VALUES(1,0,1),(1,1,1),(1,2,1),(2,1,0),(3,1,1)");
    $s=$pdo->prepare('INSERT INTO tenant_design_profiles(scope_id,tenant_id,values_json) VALUES(?,?,?) ON DUPLICATE KEY UPDATE values_json=VALUES(values_json)');$s->execute([0,null,json_encode(App\Tenancy\TenantDesignCatalog::defaults())]);$s->execute([1,1,'{}']);$s->execute([2,2,json_encode(['color_primary'=>'#123456'])]);
    $fails=static function(callable $fn,string $class):void{try{$fn();}catch(Throwable $e){repairAssert($e instanceof $class,'Unexpected '.$e::class.': '.$e->getMessage());return;}throw new RuntimeException('Expected '.$class);};
    $import=new App\Tenancy\TenantDesignParameterImport($pdo,dirname(__DIR__));$snapshot=$import->capture();
    $fails(fn()=>$import->apply(2,$snapshot['sha256']),DomainException::class);
    $fails(fn()=>$import->apply(4,str_repeat('0',64)),App\Tenancy\PermissionConflict::class);
    $result=$import->apply(4,$snapshot['sha256']);repairAssert(!$result['already_imported'],'Import skipped');
    $service=new App\Tenancy\TenantDesignParameters($pdo);
    $base=$service->load(4,0);$wenzel=$service->load(4,1);repairAssert($base['effective']===$wenzel['effective'],'Wenzel not captured as base');
    repairAssert($service->load(4,2)['effective']['color_primary']==='#123456','Existing other profile changed');
    $save=function(int $actor,int $scope,string $page,array $post)use($service){$service->save($actor,$scope,$service->load($actor,$scope)['version'],$page,$post);};
    require __DIR__.'/support/freight_matrix_pdf_spacing_settings_cases.php';
    $save(4,2,'design',['present'=>['button_height_px'],'own'=>['button_height_px'=>'1'],'button_height_px'=>'52']);
    repairAssert($service->load(4,2)['effective']['button_height_px']==='52','Own value not saved');
    repairAssert($service->load(4,1)['effective']['button_height_px']==='44','Cross-tenant write');
    repairAssert($service->load(4,2)['effective']['color_primary']==='#123456','Non-rendered value removed');
    $save(4,2,'customer-portal',['present'=>['customer_portal_footer_text'],'own'=>['customer_portal_footer_text'=>'1'],'customer_portal_footer_text'=>'']);
    repairAssert($service->load(4,2)['effective']['customer_portal_footer_text']==='','Explicit empty lost');
    $editor=json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'Kunde|{customer.name}<br>Nummer|{document.number}']],['type'=>'list','data'=>['items'=>[['content'=>'A &amp; B','items'=>[]]]]]]],JSON_THROW_ON_ERROR);
    repairAssert(App\Tenancy\TenantDesignParameterText::plain($editor)==="Kunde|{customer.name}\nNummer|{document.number}\nA & B",'Editor rows or variables changed');
    $save(4,2,'design',['present'=>['customer_document_meta_rows'],'own'=>['customer_document_meta_rows'=>'1'],'customer_document_meta_rows'=>$editor]);
    repairAssert($service->load(4,2)['effective']['customer_document_meta_rows']==="Kunde|{customer.name}\nNummer|{document.number}\nA & B",'Editor save/reload changed rows');
    repairAssert(App\Tenancy\TenantDesignParameterText::plain('{"blocks":[]}')==='','Empty editor changed');
    $fails(fn()=>App\Tenancy\TenantDesignParameterText::plain('{"blocks":[{"data":{"items":[42]}}]}'),InvalidArgumentException::class);
    $stale=$service->load(4,2)['version'];
    $save(4,0,'design',['present'=>['button_height_px'],'button_height_px'=>'48']);
    $fails(fn()=>$service->save(4,2,$stale,'design',['present'=>['button_height_px']]),App\Tenancy\PermissionConflict::class);
    $save(4,2,'design',['present'=>['button_height_px']]);repairAssert($service->load(4,2)['effective']['button_height_px']==='48','Inheritance failed');
    $save(4,2,'design',['present'=>['button_height_px'],'own'=>['button_height_px'=>'1'],'button_height_px'=>'48']);
    $save(4,0,'design',['present'=>['button_height_px'],'button_height_px'=>'56']);repairAssert($service->load(4,2)['effective']['button_height_px']==='48','Equal own value inherited accidentally');
    $fails(fn()=>$save(2,1,'design',['present'=>['button_height_px']]),DomainException::class);
    $fails(fn()=>$service->load(2,2),DomainException::class);$fails(fn()=>$service->load(3,1),DomainException::class);
    $fails(fn()=>$save(4,2,'design',['present'=>['button_height_px'],'own'=>['button_height_px'=>'1'],'button_height_px'=>'10000']),InvalidArgumentException::class);
    $fails(fn()=>$save(4,2,'design',['present'=>['customer_portal_footer_label']]),DomainException::class);
    $fails(fn()=>$save(4,2,'customer-portal',['present'=>['customer_portal_footer_website_url'],'own'=>['customer_portal_footer_website_url'=>'1'],'customer_portal_footer_website_url'=>'javascript:alert(1)']),InvalidArgumentException::class);
    $fails(fn()=>$save(4,2,'design-system',['present'=>['spacing_inline_px'],'own'=>['spacing_inline_px'=>'1'],'spacing_inline_px'=>'64']),InvalidArgumentException::class);
    $copy=['scope'=>0,'version'=>$service->load(4,0)['version']];$service->save(4,2,$service->load(4,2)['version'],'design',[],[],$copy);
    $save(4,0,'design',['present'=>['button_height_px'],'button_height_px'=>'60']);repairAssert($service->load(4,2)['effective']['button_height_px']==='56','Copy is not independent');
    $fails(fn()=>$service->save(4,2,$service->load(4,2)['version'],'design',[],[],$copy),App\Tenancy\PermissionConflict::class);
    $historic=(int)$service->load(4,2)['history'][0]['id'];$save(4,2,'design',['present'=>['button_height_px'],'own'=>['button_height_px'=>'1'],'button_height_px'=>'40']);
    $service->save(4,2,$service->load(4,2)['version'],'design',[],[],null,$historic);repairAssert($service->load(4,2)['effective']['button_height_px']==='56','Restore failed');
    $fails(fn()=>$service->save(4,1,$service->load(4,1)['version'],'design',[],[],null,$historic),DomainException::class);
    $before=$service->load(4,2);
    $pdo->exec("CREATE TRIGGER parameter_audit_failure BEFORE INSERT ON tenant_design_parameter_history FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Test audit failure'");
    $fails(fn()=>$save(4,2,'design',['present'=>['button_height_px'],'own'=>['button_height_px'=>'1'],'button_height_px'=>'42']),PDOException::class);repairAssert($service->load(4,2)['version']===$before['version'],'Audit failure did not roll back');$pdo->exec('DROP TRIGGER parameter_audit_failure');
    repairAssert($import->apply(4,$snapshot['sha256'])['already_imported'],'Import not repeat-safe');repairAssert($service->load(4,0)['effective']['button_height_px']==='60','Reimport overwrote edits');
    $assetStore=new App\Tenancy\TenantDesignParameterAssets($pdo);
    $png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/lR8AAAAASUVORK5CYII=');
    $image=$assetStore->store('main_logo',$png,'synthetic.png');
    repairAssert($assetStore->read($image)['contents']===$png,'Image roundtrip failed');
    $fails(fn()=>$assetStore->store('main_logo','text','wrong.png'),DomainException::class);
    $fails(fn()=>$assetStore->store('offer_letterhead_pdf',$png,'wrong.pdf'),DomainException::class);
    $fails(fn()=>$assetStore->store('main_logo','<svg xmlns="http://www.w3.org/2000/svg"><image href="https://example.invalid/x.png"/></svg>','remote.svg'),DomainException::class);
    $svg=$assetStore->store('main_logo','<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script><rect width="1" height="1"/></svg>','safe.svg');
    repairAssert(!str_contains($assetStore->read($svg)['contents'],'script'),'SVG active content retained');
    $beforeGlobal=$service->load(4,2);
    $fails(fn()=>$service->save(4,2,$beforeGlobal['version'],'design',['present'=>['button_height_px'],'own'=>['button_height_px'=>'1'],'button_height_px'=>'42'],[],null,null,fn()=>throw new InvalidArgumentException('synthetic global validation')),InvalidArgumentException::class);
    repairAssert($service->load(4,2)['version']===$beforeGlobal['version'],'Global validation did not roll back tenant change');
    $legacyBefore=$pdo->query("SELECT setting_value FROM design_settings WHERE setting_key='button_height_px'")->fetchColumn();repairAssert($legacyBefore==='44','Operative setting changed');
    $value=App\Tenancy\TenantDesignParameterContext::within(2,$service->load(4,2)['effective'],fn()=>App\Services\SettingsReader::design($pdo,'button_height_px','44'));repairAssert($value==='56','Settings preview not scoped');
    repairAssert(App\Services\SettingsReader::design($pdo,'button_height_px','44')==='44','Preview leaked into runtime');
    try{App\Tenancy\TenantDesignParameterContext::within(2,[],fn()=>throw new RuntimeException('test'));}catch(RuntimeException){}repairAssert(!App\Tenancy\TenantDesignParameterContext::active(),'Context leaked after exception');
    // Card colour: persistence, inherited/equal overrides and a narrowly scoped runtime read.
    $colorPost=static fn(string $color):array=>['present'=>['color_card_circle'],'own'=>['color_card_circle'=>'1'],'color_card_circle'=>$color];
    $save(4,1,'design',['present'=>['color_card_circle']]);
    $save(4,0,'design',$colorPost('#82BC21'));
    $save(4,2,'design',$colorPost('#53b89b'));
    repairAssert($service->load(4,2)['effective']['color_card_circle']==='#53b89b','Colour not saved');
    repairAssert($service->load(4,1)['effective']['color_card_circle']==='#82BC21','Colour crossed tenant boundary');
    $fails(fn()=>$save(4,2,'design',$colorPost('red;}</style>')),InvalidArgumentException::class);
    $fails(fn()=>$save(2,1,'design',$colorPost('#112233')),DomainException::class);
    $fails(fn()=>$save(3,1,'design',$colorPost('#112233')),DomainException::class);
    foreach(['tenant-workspace.sql','tenant-domains.sql','tenant-shared-entry-domains.sql'] as $file)foreach(MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/tools/local-test/'.$file)) as $sql)$pdo->exec($sql);
    $pdo->exec('UPDATE app_tenants SET access_enabled=1');
    $pdo->exec('INSERT INTO tenant_workspace_releases VALUES(1,1),(2,1),(3,1)');
    $pdo->exec("INSERT INTO user_tenant_memberships(user_id,tenant_id,status) VALUES(2,2,'active'),(3,2,'active')");
    $workspace=new App\Tenancy\TenantWorkspace($pdo);$session=[];$state=$workspace->state(4,$session);
    $workspace->select(4,2,$state['revision'],$session);$sessionBefore=$session;
    $circle=new App\Tenancy\TenantCardCircleColor($pdo);
    repairAssert($circle->forWorkspace(4,$session)==='#53B89B','Sysadmin without membership cannot render own circle colour');
    repairAssert($session===$sessionBefore,'Colour rendering mutated workspace');
    $normal=[];repairAssert($circle->forWorkspace(2,$normal)==='#53B89B','Normal workspace member needs no design administration grant to see colour');
    $locked=[];repairAssert($circle->forWorkspace(3,$locked)==='#82BC21','Locked account read profile');
    $save(4,2,'design',['present'=>['color_card_circle']]);
    $save(4,0,'design',$colorPost('#112233'));
    repairAssert($circle->forWorkspace(4,$session)==='#112233','Runtime did not follow base inheritance');
    $save(4,2,'design',$colorPost('#112233'));$save(4,0,'design',$colorPost('#445566'));
    repairAssert($circle->forWorkspace(4,$session)==='#112233','Equal explicit override was lost');
    $save(4,2,'design',['present'=>['color_card_circle']]);
    repairAssert($circle->forWorkspace(4,$session)==='#445566','Reset to base failed');
    $pdo->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=2 AND tenant_id=2");
    repairAssert($circle->forWorkspace(2,$normal)==='#82BC21','Revoked membership retained colour context');
    $pdo->exec('UPDATE tenant_workspace_releases SET is_ready=0 WHERE tenant_id=2');
    repairAssert($circle->forWorkspace(4,$session)==='#82BC21','Sysadmin bypassed technical release');
    $pdo->exec('UPDATE tenant_workspace_releases SET is_ready=1 WHERE tenant_id=2');
    repairAssert((new App\Tenancy\TenantCardCircleColor($pdo,'unknown.example.test'))->forWorkspace(4,$session)==='#82BC21','Unknown domain leaked profile');
    repairAssert(App\Tenancy\TenantCardCircleColor::rgba('#53b89b')==='rgba(83,184,155,.13)','Circle RGBA mismatch');
    repairAssert(App\Tenancy\TenantCardCircleColor::rgba('</style>')==='rgba(130,188,33,.13)','Unsafe CSS colour accepted');
    $preview=App\Tenancy\TenantDesignParameterContext::within(2,$service->load(4,2)['effective'],fn()=>App\Tenancy\TenantDesignParameterContext::layout(['color_card_circle'=>'#82BC21']));
    repairAssert($preview['color_card_circle']==='#445566','Preview circle inheritance missing');
    // Footer storage, live inheritance and immutable PDF capture use the same selected tenant.
    $_ENV['TENANT_DESIGN_PARAMETERS']='1';
    $footerKey='pdf_footer_left_template';
    $footer=json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'<b>Netto</b><br>{{offer_number}} / {{customer_name}}']]]]);
    $footerPost=static fn(string $text):array=>['present'=>[$footerKey],'own'=>[$footerKey=>'1'],$footerKey=>$text];
    $save(4,0,'design',$footerPost('Grundwert<br>{{offer_number}}'));
    $save(4,2,'design',$footerPost($footer));
    $save(4,3,'design',['present'=>[$footerKey]]);
    $stored=$service->load(4,2)['effective'][$footerKey];
    repairAssert(App\Services\PdfFooterTemplateService::plain($stored)==="Netto\n{{offer_number}} / {{customer_name}}",'Footer editor lost line breaks');
    repairAssert(App\Services\TenantPdfFooterTemplateReader::read($pdo,2)===$stored,'Wrong tenant footer read');
    repairAssert(App\Services\TenantPdfFooterTemplateReader::read($pdo,3)==='Grundwert<br>{{offer_number}}','Footer inheritance failed');
    $pdo->beginTransaction();$captured=(new App\Tenancy\TenantOfferPdfSettings())->capture($pdo,2);$pdo->commit();
    $save(4,2,'design',$footerPost('Neuer Stand'));
    repairAssert($captured['footer_template']===$stored,'Captured footer changed');
    $save(4,2,'design',['present'=>[$footerKey]]);
    repairAssert(App\Services\TenantPdfFooterTemplateReader::read($pdo,2)==='Grundwert<br>{{offer_number}}','Reset footer inheritance failed');
    $fails(fn()=>$save(4,2,'design',$footerPost(str_repeat('a',3001))),InvalidArgumentException::class);
    $fails(fn()=>$save(3,2,'design',$footerPost('Locked')),DomainException::class);
    $fails(fn()=>$save(2,2,'design',$footerPost('No grant')),DomainException::class);
    $fails(fn()=>App\Services\TenantPdfFooterTemplateReader::read($pdo,999),DomainException::class);
    $save(4,1,'design',$footerPost('Alle Angaben netto zzgl. USt.<br>{{offer_number}} / {{offer_date}} / {{customer_name}}'));
    require __DIR__.'/support/tenant_customer_logo_cases.php';
    require __DIR__.'/support/pdf_line_style_cases.php';
    $pdo->exec('DELETE FROM user_roles WHERE user_id=4');
    repairAssert($circle->forWorkspace(4,$session)==='#82BC21','Revoked sysadmin retained workspace colour');
    $pdo->exec('DELETE FROM user_roles WHERE user_id=4');$fails(fn()=>$service->load(4,2),DomainException::class);$fails(fn()=>$service->save(4,2,$before['version'],'design',[]),DomainException::class);
    require __DIR__.'/support/tenant_design_parameter_controller_cases.php';
    require __DIR__.'/support/freight_matrix_pdf_spacing_legacy_cases.php';
    echo "OK: import, isolation, copy, inheritance, empty/equal values, conflict, rights, revoke, restore, rollback and runtime separation\n";
    if(getenv('WE_DESIGN_KEEP_FIXTURE')==='1'){
        file_put_contents($runtime.'/fixture-db.txt',$database);
    }
} finally { if(getenv('WE_DESIGN_KEEP_FIXTURE')!=='1')$pdo->exec('DROP DATABASE IF EXISTS `'.$database.'`'); }
