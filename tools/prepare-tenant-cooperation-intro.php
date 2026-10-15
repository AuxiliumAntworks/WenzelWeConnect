<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
$options=array_slice($argv,1);
$usage="Verwendung:\n  php tools/prepare-tenant-cooperation-intro.php --schema-preview\n  php tools/prepare-tenant-cooperation-intro.php --schema-apply --confirm=INSTALL_TENANT_COOPERATION_INTRO_SCHEMA\n  php tools/prepare-tenant-cooperation-intro.php --seed-preview\n  php tools/prepare-tenant-cooperation-intro.php --seed-apply --actor=<aktive-Sysadmin-ID> --expected=<Prüfwert>\n";
if($options===['--help']){echo $usage;exit;}
$mode=$options[0]??'';
$schemaApply=$options===['--schema-apply','--confirm=INSTALL_TENANT_COOPERATION_INTRO_SCHEMA'];
$seedApply=$mode==='--seed-apply'&&count($options)===3
    &&preg_match('/^--actor=([1-9][0-9]*)$/D',$options[1],$actorMatch)
    &&preg_match('/^--expected=([a-f0-9]{64})$/D',$options[2],$versionMatch);
if(!in_array($options,[['--schema-preview'],['--seed-preview']],true)&&!$schemaApply&&!$seedApply){fwrite(STDERR,$usage);exit(2);}
$root=dirname(__DIR__);
spl_autoload_register(static function(string $class)use($root):void{
    if(str_starts_with($class,'App\\')){$path=$root.'/app/'.str_replace('\\','/',substr($class,4)).'.php';if(is_file($path))require_once $path;}
});
try{
    App\Core\Env::load($root.'/.env');
    date_default_timezone_set((string)App\Core\Env::get('APP_TIMEZONE','Europe/Vienna'));
    $pdo=App\Core\Database::pdo();
    $pdo->exec('SET SESSION lock_wait_timeout=5');
    $pdo->exec('SET SESSION innodb_lock_wait_timeout=5');
    $runner=new App\Database\MigrationRunner($pdo,$root.'/_database/migrations');
    $name='449_tenant_cooperation_intro_settings.sql';
    if($mode==='--schema-preview'){
        $status=$runner->selectedStatus([$name]);
        $result=['mode'=>'schema_preview','pending'=>array_map(static fn($row)=>['migration'=>$row['migration'],'sha256'=>$row['checksum']],$status['pending']),'applied'=>$status['applied']];
    }elseif($schemaApply){
        $result=['mode'=>'schema_apply','executed'=>$runner->migrateSelected([$name])];
    }else{
        foreach(['tenant_cooperation_intro_settings','tenant_cooperation_intro_audit'] as $table)
            if(!App\Core\DatabaseSchema::tableExists($pdo,$table))throw new RuntimeException('KV-Einleitungsschema fehlt: '.$table);
        $service=new App\Tenancy\TenantCooperationIntroSettings($pdo);
        if($seedApply)$changed=$service->seedWenzel((int)$actorMatch[1],$versionMatch[1]);
        $snapshot=$service->inspectWenzelSeed();
        $result=['mode'=>$seedApply?'seed_apply':'seed_preview','changed'=>$changed??false,'tenant_id'=>$snapshot['tenant_id'],'source'=>$snapshot['source'],'template_bytes'=>strlen($snapshot['template']),'template_sha256'=>hash('sha256',$snapshot['template']),'version'=>$snapshot['version']];
    }
    echo json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)."\n";
}catch(Throwable $error){fwrite(STDERR,'KV-Einleitungsvorbereitung abgebrochen: '.$error->getMessage()."\n");exit(1);}
