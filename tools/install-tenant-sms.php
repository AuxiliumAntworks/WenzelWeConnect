<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
$root=dirname(__DIR__);require $root.'/app/bootstrap.php';
App\Core\Env::load($root.'/.env');
try {
    if(array_diff(array_slice($argv,1),['--apply','--confirm=EMPTY_SMS_TABLES']))throw new InvalidArgumentException('Unbekannte Option.');
    $pdo=App\Core\Database::pdo();
    foreach(['app_tenants','users','roles','user_roles','permissions','role_permissions','user_tenant_memberships','customers','customer_contacts','tenant_workspace_releases'] as $table)
        if(!App\Core\DatabaseSchema::tableExists($pdo,$table))throw new RuntimeException('Voraussetzung fehlt: '.$table);
    if(App\Tenancy\OfferReadMode::enabled()&&!App\Core\DatabaseSchema::tableExists($pdo,'customer_tenant_relations'))throw new RuntimeException('Voraussetzung fehlt: customer_tenant_relations (Kunden-Mandantenmodus aktiv)');
    foreach(['curl','openssl','mbstring','pdo_mysql'] as $ext)if(!extension_loaded($ext))throw new RuntimeException('PHP-Erweiterung fehlt: '.$ext);
    $sql=file_get_contents($root.'/_database/migrations/385_tenant_sms.sql');
    $tables=['tenant_sms_settings','tenant_sms_permissions','tenant_sms_messages','tenant_sms_audit'];$before=[];
    foreach($tables as $table)$before[$table]=App\Core\DatabaseSchema::tableExists($pdo,$table);
    $apply=in_array('--apply',$argv,true);
    if($apply){
        if(!in_array('--confirm=EMPTY_SMS_TABLES',$argv,true))throw new RuntimeException('Zum Anlegen --confirm=EMPTY_SMS_TABLES ergänzen.');
        $lock=$pdo->query("SELECT GET_LOCK('weconnect-tenant-sms-schema',0)")->fetchColumn();
        if((int)$lock!==1)throw new RuntimeException('Schemaeinrichtung läuft bereits.');
        try{foreach(App\Database\MigrationRunner::splitStatements($sql) as $statement)$pdo->exec($statement);}
        finally{$pdo->query("SELECT RELEASE_LOCK('weconnect-tenant-sms-schema')");}
    }
    echo json_encode(['mode'=>$apply?'apply':'preview','schema_sha256'=>hash('sha256',$sql),'tables_before'=>$before,
        'schema_ready'=>App\Services\SmsAccess::ready($pdo),'automatic_grants'=>false,'automatic_activation'=>false],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),PHP_EOL;
}catch(Throwable $e){fwrite(STDERR,'SMS-Schema: '.$e->getMessage().PHP_EOL);exit(1);}
