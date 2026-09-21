<?php
declare(strict_types=1);
require __DIR__.'/prepare-tenant-foundation.php';
$tenants=$pdo->query('SELECT id,code,access_enabled FROM app_tenants ORDER BY id')->fetchAll();
$wenzel=0;
foreach($tenants as $tenant){
    if($tenant['code']==='wenzel')$wenzel=(int)$tenant['id'];
    elseif((int)$tenant['access_enabled']!==0)throw new RuntimeException('Other tenants must remain disabled until all operational paths are isolated.');
}
if(!$wenzel)throw new RuntimeException('Wenzel fixture missing.');
$pdo->beginTransaction();
try {
    $pdo->exec('INSERT IGNORE INTO tenant_workspace_releases(tenant_id,is_ready) SELECT id,0 FROM app_tenants');
    $s=$pdo->prepare('UPDATE tenant_workspace_releases SET is_ready=1 WHERE tenant_id=?');$s->execute([$wenzel]);
    $pdo->commit();
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
$env=$runtime.'/site/.env';$contents=file_get_contents($env);$contents=preg_replace('/^TENANT_WORKSPACE_UI=.*\R?/m','',$contents);file_put_contents($env,rtrim($contents)."\nTENANT_WORKSPACE_UI=1\n");chmod($env,0600);
echo "Local workspace selector ready; only Wenzel operationally released.\n";
