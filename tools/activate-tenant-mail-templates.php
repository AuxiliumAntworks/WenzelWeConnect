<?php
declare(strict_types=1);
use App\Core\{Database,Env};
use App\Services\TenantMailTemplateActivation;
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
$root=dirname(__DIR__);require $root.'/app/bootstrap.php';Env::load($root.'/.env');
$options=getopt('',['apply','actor:','confirm:']);
try{
    $service=new TenantMailTemplateActivation(Database::pdo());
    if(isset($options['apply'])){
        if(($options['confirm']??'')!=='ACTIVATE_TENANT_MAIL_TEMPLATES_V1')throw new RuntimeException('--confirm=ACTIVATE_TENANT_MAIL_TEMPLATES_V1 erforderlich.');
        $result=$service->activate((int)($options['actor']??0));
    }else $result=$service->inspect();
    echo json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR).PHP_EOL;
}catch(Throwable $error){fwrite(STDERR,$error->getMessage().PHP_EOL);exit(1);}
