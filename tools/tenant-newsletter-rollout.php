<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
require dirname(__DIR__).'/app/bootstrap.php';
\App\Core\Env::load(dirname(__DIR__).'/.env');
$options=getopt('',['prepare','activate','actor:','confirm:']);
try{
    $root=dirname(__DIR__);$pdo=\App\Core\Database::pdo();
    // Nutzerentscheidung N1 (26.11.2026): Vorbereitung und Aktivierung nur noch über Migration 561; das Werkzeug zeigt
    // nur noch den Stand an.
    if(isset($options['prepare'])||isset($options['activate']))throw new RuntimeException('Vorbereitung und Aktivierung erfolgen über die Migration 561_tenant_newsletter_activation.sql. Dieses Werkzeug zeigt nur den Stand an.');
    $mutate=isset($options['prepare'])||isset($options['activate']);
    if(isset($options['prepare'],$options['activate']))throw new RuntimeException('Vorbereitung und Aktivierung separat ausführen.');
    if($mutate){
        $actor=filter_var($options['actor']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        $expected=isset($options['prepare'])?'PREPARE_TENANT_NEWSLETTER_V1':'ACTIVATE_TENANT_NEWSLETTER_V1';
        if(!$actor||($options['confirm']??'')!==$expected)throw new RuntimeException('Aktiver Sysadmin über --actor und passende --confirm erforderlich. Siehe _manual/newsletter-versandarten.md.');
        (new \App\Tenancy\TenantNewsletterPolicy($pdo))->authorizeAdministrator($actor);
        $manifest=json_decode(file_get_contents($root.'/_manual/newsletter-versandarten-upload.json'),true,512,JSON_THROW_ON_ERROR);
        foreach($manifest['files'] as $path=>$hash){
            if(!is_file($root.'/'.$path)||!hash_equals($hash,hash_file('sha256',$root.'/'.$path)))throw new RuntimeException('Paket unvollständig oder geändert: '.$path);
        }
        $schema=new \App\Tenancy\TenantNewsletterSchema($pdo,$root);
        if(isset($options['prepare'])){$schema->install();$schema->bind($actor);}
        else $schema->activate($actor);
    }
    $binding=\App\Tenancy\NewsletterTenantScope::binding($pdo);
    $result=['prepared'=>$binding!==null,'active'=>(bool)($binding['is_active']??false),'legacy_tenant_id'=>$binding['legacy_tenant_id']??null,'policies'=>[]];
    if($binding){
        foreach($pdo->query('SELECT id,code FROM app_tenants ORDER BY id')->fetchAll(PDO::FETCH_ASSOC) as $tenant)
            $result['policies'][]=['tenant'=>$tenant]+(new \App\Tenancy\TenantNewsletterPolicy($pdo))->read((int)$tenant['id']);
    }
    echo json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR).PHP_EOL;
}catch(Throwable $e){fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
