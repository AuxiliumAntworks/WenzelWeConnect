<?php
declare(strict_types=1);
if(PHP_SAPI !== 'cli') { http_response_code(403);exit; }
if(in_array('--help',$argv,true)) {
    echo "Lesendes Inventar: php tools/lead-tenant-backfill.php\nEin Stapel: php tools/lead-tenant-backfill.php --through-id=BESTANDSGRENZE --batch=100 --apply\nBESTANDSGRENZE durch die überprüfte aktuelle ID aus dem Inventar ersetzen; keine historische Beispiel-ID verwenden. Der Aufruf aktiviert keine Mandantenpfade.\n";
    exit;
}
require dirname(__DIR__).'/app/bootstrap.php';
\App\Core\Env::load(dirname(__DIR__).'/.env');
try {
    $options=getopt('', ['through-id:','batch:','apply']);
    $pdo=\App\Core\Database::pdo();
    $ownership=new \App\Tenancy\LeadTenantOwnership($pdo);
    $through=isset($options['through-id'])?filter_var($options['through-id'],FILTER_VALIDATE_INT):(int)$pdo->query('SELECT COALESCE(MAX(id),0) FROM leads')->fetchColumn();
    $batch=isset($options['batch'])?filter_var($options['batch'],FILTER_VALIDATE_INT):100;
    if($through===false || $batch===false)throw new InvalidArgumentException('Ungültige Bestandsgrenze oder Stapelgröße.');
    $result=['before'=>$ownership->inventory($through)];
    if(isset($options['apply'])) {
        if(!isset($options['through-id']))throw new InvalidArgumentException('--apply benötigt eine ausdrücklich gewählte Bestandsgrenze --through-id.');
        $pdo->exec('SET SESSION innodb_lock_wait_timeout=5');
        $result['batch']=$ownership->backfill($through,$batch);
        $result['after']=$ownership->inventory($through);
    }
    echo json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)."\n";
} catch(Throwable $error) {
    fwrite(STDERR,'Lead-Zuordnung abgebrochen: '.$error->getMessage()."\n");exit(1);
}
