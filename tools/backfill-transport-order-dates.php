<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
if(in_array('--help',$argv,true)){
    echo "Vorschau: php tools/backfill-transport-order-dates.php --actor=SYSADMIN_ID [--after=0] [--limit=25]\nÜbernehmen: gleicher Aufruf mit --apply. Nur lokale CMR-Auslesung; höchstens 100 Teilaufträge je Lauf.\nFolgebatch mit next_after; fehlerhafte IDs bleiben unverändert. Ohne --apply keine Schreibzugriffe.\n";exit;
}
try {
    $options=[];
    foreach(array_slice($argv,1) as $arg){
        if($arg==='--apply'){$options['apply']=true;continue;}
        if(!preg_match('/^--(actor|after|limit)=([0-9]+)$/D',$arg,$m)||isset($options[$m[1]]))throw new RuntimeException('Ungültige Argumente; siehe --help.');
        $options[$m[1]]=(int)$m[2];
    }
    if(empty($options['actor']))throw new RuntimeException('Tatsächlich handelnde globale Sysadmin-ID erforderlich.');
    $root=dirname(__DIR__);require $root.'/app/bootstrap.php';\App\Core\Env::load($root.'/.env');
    $result=(new \App\Services\TransportOrderDateBackfill(\App\Core\Database::pdo()))->run($options['actor'],$options['after']??0,$options['limit']??25,$options['apply']??false);
    echo json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR).PHP_EOL;
    exit(in_array('error',array_column($result['rows'],'status'),true)?1:0);
}catch(Throwable $error){fwrite(STDERR,$error->getMessage().PHP_EOL);exit(1);}
