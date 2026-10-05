<?php
declare(strict_types=1);
// Run on the target server after additive migration 381. Default is read-only preview.
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
spl_autoload_register(static function(string $class):void{if(str_starts_with($class,'App\\')){$file=dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php';if(is_file($file))require_once $file;}});
$options=getopt('',['actor:','apply','expected:']);
$actor=filter_var($options['actor']??null,FILTER_VALIDATE_INT);
if(!$actor){fwrite(STDERR,"Verwendung: php tools/tenant-design-parameters.php --actor=SYSADMIN_ID [--apply --expected=SHA256]\n");exit(2);}
App\Core\Env::load(dirname(__DIR__).'/.env');
try{
    $pdo=App\Core\Database::pdo();
    if(!App\Auth\SysadminAccess::allows($pdo,$actor))throw new DomainException('Aktiver globaler Sysadmin erforderlich.');
    $import=new App\Tenancy\TenantDesignParameterImport($pdo,dirname(__DIR__));
    if(isset($options['apply'])){
        $expected=(string)($options['expected']??'');if(!preg_match('/^[a-f0-9]{64}$/D',$expected))throw new DomainException('Prüfsumme der vorherigen Vorschau erforderlich.');
        $result=$import->apply($actor,$expected);
    }else{
        $snapshot=$import->capture();
        $result=['mode'=>'read-only','wenzel_tenant_id'=>$snapshot['wenzel'],'parameters'=>count($snapshot['values']),'media'=>count($snapshot['media']),'sha256'=>$snapshot['sha256'],'note'=>'Keine Daten verändert. Übernahme mit --apply --expected=<sha256>; keine operative Aktivierung.'];
    }
    echo json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)."\n";
}catch(Throwable $e){fwrite(STDERR,$e->getMessage()."\n");exit(1);}
