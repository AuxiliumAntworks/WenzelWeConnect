<?php
declare(strict_types=1);
// Konzept Grundmandant, Paket GM-3a (decision GM3-1, 26.11.2026): further tenants no longer receive the legacy owner's values
// from offer_settings – customer letter layout (sender line) from their own design values, no Wenzel letterhead fallback,
// storage types from their warehouse catalog, newsletter signature company/website/logo from their company contacts.
// The legacy owner keeps its previous values. Isolated synthetic database only.
require __DIR__.'/../app/bootstrap.php';
function gm3aCheck(bool $ok,string $why): void {if(!$ok)throw new RuntimeException($why);}
$uid=posix_geteuid();$runtime='/private/tmp/weconnect-mariadb-'.$uid;$web='/private/tmp/weconnect-web-'.$uid;
foreach([$runtime=>'weconnect-local-synthetic-only-v1',$web=>'weconnect-local-web-synthetic-only-v1'] as $path=>$marker){
    gm3aCheck(!is_link($path)&&is_dir($path)&&fileowner($path)===$uid&&trim((string)file_get_contents($path.'/instance-marker'))===$marker,'Only isolated synthetic runtime allowed');
}
$manifest=json_decode((string)file_get_contents($web.'/ready.json'),true);$source=$manifest['database']??'';
gm3aCheck(($manifest['synthetic_only']??false)===true&&preg_match('/^weconnect_web_[a-f0-9]{12}$/D',$source)===1,'Synthetic source required');
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$server=$pdo->query('SELECT @@datadir datadir,@@skip_networking socket_only,@@event_scheduler events')->fetch();
gm3aCheck(realpath($server['datadir'])===realpath($runtime.'/data')&&(int)$server['socket_only']===1&&$server['events']==='OFF','Wrong database instance');
$db='weconnect_gm3a_test_'.bin2hex(random_bytes(6));$pdo->exec('CREATE DATABASE `'.$db.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
try{
    foreach($pdo->query('SHOW TABLES FROM `'.$source.'`')->fetchAll(PDO::FETCH_COLUMN) as $table){
        gm3aCheck(preg_match('/^[a-zA-Z0-9_]+$/D',$table)===1,'Unexpected table name');
        $pdo->exec('CREATE TABLE `'.$db.'`.`'.$table.'` LIKE `'.$source.'`.`'.$table.'`');
        $pdo->exec('INSERT INTO `'.$db.'`.`'.$table.'` SELECT * FROM `'.$source.'`.`'.$table.'`');
    }
    $pdo->exec('USE `'.$db.'`');(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
    $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
    foreach(['grundmandant_gm2_schema.sql','grundmandant_gm3a_schema.sql'] as $fixture)$pdo->exec((string)file_get_contents(__DIR__.'/support/'.$fixture));
    $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
    $_ENV['APP_ENV']='local';$_ENV['TENANT_DESIGN_PARAMETERS']='1';putenv('TENANT_DESIGN_PARAMETERS=1');
    $pdo->exec('INSERT INTO tenant_operation_primary(id,tenant_id) VALUES(1,1)');
    $legacySender='Bestandsmandant GmbH - Musterstrasse 1 - 1000 Musterort';
    $ins=$pdo->prepare("INSERT INTO offer_settings(setting_key,setting_value,setting_type,label,is_active,created_at,updated_at) VALUES(?,?,'text',?,1,NOW(),NOW())");
    $ins->execute(['customer_document_sender_line',$legacySender,'Absender']);
    $ins->execute(['warehouse_logistics_storage_types_text','Blocklager (Altwert)','Lagerarten']);
    $ins->execute(['signature_company_name','Bestandsmandant GmbH','Signatur Firma']);
    $ins->execute(['signature_logo_url','/asset/legacy-logo','Signatur Logo']);
    // GM-5 (29.11.2026): the legacy owner reads its own design value like every tenant (live identical to offer_settings).
    $pdo->prepare('INSERT INTO tenant_design_parameter_profiles(scope_id,values_json,revision) VALUES(1,?,1)')->execute([
        json_encode(['customer_document_sender_line'=>'Bestandsmandant GmbH - Design'],JSON_UNESCAPED_UNICODE)]);
    $pdo->prepare('INSERT INTO tenant_design_parameter_profiles(scope_id,values_json,revision) VALUES(0,?,1),(3,?,1)')->execute([
        json_encode(['customer_document_sender_line'=>''],JSON_UNESCAPED_UNICODE),
        json_encode(['customer_document_sender_line'=>'Mandant Drei GmbH - Weg 3 - 3000 Ort'],JSON_UNESCAPED_UNICODE)]);
    $pdo->exec("INSERT INTO offer_companies(id,name,number_prefix,service_scope,is_default,is_active,created_at,updated_at) VALUES(901,'Mandant Drei GmbH','MD','all',0,1,NOW(),NOW()),(902,'Mandant Zwei GmbH','MZ','all',0,1,NOW(),NOW())");

    // 1. Customer letters: layout and letterhead.
    $layout=new ReflectionMethod(App\Services\CustomerDocumentService::class,'layoutForDocument');
    $legacyDoc=['tenant_id'=>1,'offer_company_id'=>0];
    $tenantDoc=['tenant_id'=>3,'offer_company_id'=>901];
    $tenantNoOwn=['tenant_id'=>2,'offer_company_id'=>902];
    gm3aCheck($layout->invoke(null,$pdo,$legacyDoc)['sender_line']==='Bestandsmandant GmbH - Design','Legacy owner reads its design value (GM-5)');
    gm3aCheck($layout->invoke(null,$pdo,['offer_company_id'=>0])['sender_line']===$legacySender,'Document without tenant unchanged');
    gm3aCheck($layout->invoke(null,$pdo,$tenantDoc)['sender_line']==='Mandant Drei GmbH - Weg 3 - 3000 Ort','Further tenant uses its own sender line');
    gm3aCheck($layout->invoke(null,$pdo,$tenantNoOwn)['sender_line']==='','Further tenant without own value inherits the empty base value, never the legacy owner value');
    gm3aCheck(App\Services\CustomerDocumentService::letterheadPath($pdo,$tenantDoc)==='','Further tenant without company letterhead: no letterhead');
    gm3aCheck(App\Services\CustomerDocumentService::followingPageLetterheadPath($pdo,$tenantDoc)===null,'Further tenant: no following-page letterhead fallback');
    gm3aCheck(App\Services\CustomerDocumentService::documentLetterheadTemplatePath($pdo,$tenantDoc)==='','Further tenant: empty template, the renderer skips SetDocTemplate');
    $legacyLetterhead=null;try{$legacyLetterhead=App\Services\CustomerDocumentService::letterheadPath($pdo,$legacyDoc);}catch(RuntimeException){$legacyLetterhead='exception';}
    gm3aCheck($legacyLetterhead!=='','Legacy owner keeps its letterhead fallback (file or the previous error)');

    // 2. Storage types from the tenant warehouse catalog.
    gm3aCheck(App\Services\TenantWarehouseCatalogReader::contains('warehouse_logistics_storage_types_text'),'Storage types belong to the tenant catalog');
    $catalog=static fn(string $storage): string => json_encode(['locations_json'=>'[]','services_json'=>'[]','module_types_text'=>'','unit_options_text'=>'','storage_types_text'=>$storage,'external_locations_json'=>'[]'],JSON_UNESCAPED_UNICODE);
    $pdo->prepare('INSERT INTO tenant_warehouse_catalogs(tenant_id,values_json,revision) VALUES(1,?,1),(3,?,1)')->execute([$catalog('Blocklager (Altwert)'),$catalog('Regallager Mandant Drei')]);
    gm3aCheck(App\Services\TenantWarehouseCatalogReader::read($pdo,'warehouse_logistics_storage_types_text','',3)==='Regallager Mandant Drei','Further tenant reads its own storage types');
    gm3aCheck(App\Services\TenantWarehouseCatalogReader::read($pdo,'warehouse_logistics_storage_types_text','',1)==='Blocklager (Altwert)','Legacy owner storage types unchanged (same as the previous value)');

    // 3. Newsletter signature of a further tenant from its company contacts.
    $pdo->prepare('INSERT INTO tenant_company_contacts(tenant_id,central_json,branches_json,pdf_title,page_break_mode,revision) VALUES(3,?,?,?,?,1)')
        ->execute([json_encode(['company_name'=>'Mandant Drei GmbH','website'=>'https://mandant-drei.example'],JSON_UNESCAPED_UNICODE),'[]','Firmenkontakt','none']);
    $signature=new ReflectionMethod(App\Services\NewsletterService::class,'signatureValues');
    $further=new App\Services\NewsletterService($pdo,new App\Tenancy\NewsletterTenantScope($pdo,3,1,1));
    $values=$signature->invoke($further,['name'=>'Max Muster','email'=>'max@example.invalid'],0);
    gm3aCheck(($values['company']??null)==='Mandant Drei GmbH'&&($values['website']??null)==='mandant-drei.example'&&($values['logo_url']??null)==='','Further tenant newsletter signature from its company contacts: '.json_encode(array_intersect_key($values,['company'=>1,'website'=>1,'logo_url'=>1])));
    $legacy=new App\Services\NewsletterService($pdo,new App\Tenancy\NewsletterTenantScope($pdo,1,1,1));
    $values=$signature->invoke($legacy,['name'=>'Max Muster','email'=>'max@example.invalid'],0);
    gm3aCheck(($values['company']??null)==='Bestandsmandant GmbH'&&($values['logo_url']??null)==='/asset/legacy-logo','Legacy owner newsletter signature unchanged');

    echo "GM-3a leaks MariaDB: customer letter layout and letterhead per tenant, storage types from the tenant catalog, newsletter signature from tenant company contacts; legacy owner unchanged passed.\n";
}finally{
    try{$pdo->exec('DROP DATABASE IF EXISTS `'.$db.'`');}catch(Throwable){}
}
