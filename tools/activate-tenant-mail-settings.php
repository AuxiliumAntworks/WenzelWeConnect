<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
require dirname(__DIR__).'/app/bootstrap.php';
\App\Core\Env::load(dirname(__DIR__).'/.env');
$apply=in_array('--apply',$argv,true);$actor=0;
foreach($argv as $arg)if(str_starts_with($arg,'--actor='))$actor=(int)substr($arg,8);
try{
    $service=new \App\Services\TenantMailConfigurationActivation(\App\Core\Database::pdo());
    if($apply&&($actor<1||!in_array('--confirm=ACTIVATE_TENANT_MAIL_SETTINGS',$argv,true)))throw new RuntimeException('Aktivierung benötigt --actor und --confirm=ACTIVATE_TENANT_MAIL_SETTINGS.');
    $result=$apply?$service->activate($actor):$service->inspect();
    echo json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR).PHP_EOL;
}catch(Throwable $e){fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
