<?php
declare(strict_types=1);

if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__).'/app/bootstrap.php';
\App\Core\Env::load(dirname(__DIR__).'/.env');
try{
    $result=(new \App\Tenancy\TenantOfferApprovalNotification(\App\Core\Database::pdo()))->dispatchPending(50);
    echo json_encode($result,JSON_THROW_ON_ERROR).PHP_EOL;
    exit($result['failed']>0||$result['uncertain']>0?1:0);
}catch(Throwable $error){
    fwrite(STDERR,'Freigabebenachrichtigungen konnten nicht verarbeitet werden: '.\App\Core\ServerErrorMonitor::redact($error->getMessage()).PHP_EOL);exit(1);
}
