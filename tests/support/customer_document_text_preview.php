<?php
declare(strict_types=1);
$root=dirname(__DIR__,2);$loader=require $root.'/vendor/autoload.php';$loader->setPsr4('App\\',$root.'/app');require $root.'/app/Helpers/helpers.php';
$input=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
try{echo json_encode(['input'=>App\Services\CustomerDocumentActionText::input($input,['customer_name'=>'Kunde Süd & Partner GmbH','document_number'=>'DOC-SYN-21','document_date'=>'2026-10-16'])],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);}
catch(RuntimeException $e){echo json_encode(['error'=>$e->getMessage()],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);}
