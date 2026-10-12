<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
$options=array_slice($argv,1);
if($options===['--help']){echo "Readonly preview: php tools/customer-payment-tenancy.php\nSchema 396: php tools/customer-payment-tenancy.php --schema\nAdopt Wenzel: php tools/customer-payment-tenancy.php --prepare --actor=ID\nActivate after full package verification: php tools/customer-payment-tenancy.php --activate --actor=ID\n";exit;}
$schema=$options===['--schema'];
$prepare=count($options)===2&&in_array($options[0],['--prepare','--activate'],true)&&preg_match('/^--actor=([1-9][0-9]*)$/D',$options[1],$match);
if($options!==[]&&!$schema&&!$prepare){fwrite(STDERR,"Invalid arguments; use --help.\n");exit(2);}
$root=dirname(__DIR__);
spl_autoload_register(static function(string $class)use($root):void{if(str_starts_with($class,'App\\')){$file=$root.'/app/'.str_replace('\\','/',substr($class,4)).'.php';if(is_file($file))require $file;}});
try {
    App\Core\Env::load($root.'/.env'); $pdo=App\Core\Database::pdo();
    $runner=new App\Database\MigrationRunner($pdo,$root.'/_database/migrations');
    $files=['396_tenant_customer_payment_terms.sql'];
    if($schema)$result=$runner->migrateSelected($files);
    elseif($prepare)$result=(new App\Tenancy\CustomerPaymentRollout($pdo))->adopt((int)$match[1],$options[0]==='--activate');
    else {
        $pdo->exec('SET TRANSACTION READ ONLY'); $pdo->beginTransaction();
        $result=['schema'=>$runner->migrateSelected($files,true),'enabled'=>(new App\Tenancy\TenantCustomerPaymentTerms($pdo))->enabled()];
        foreach(['customers','customer_payment_discount_tiers','customer_tenant_relations','customer_tenant_discount_tiers','customer_tenant_audit','tenant_customer_payment_adoption'] as $table) {
            if(App\Core\DatabaseSchema::tableExists($pdo,$table))$result['counts'][$table]=(int)$pdo->query('SELECT COUNT(*) FROM '.$table)->fetchColumn();
        }
        $pdo->rollBack();
    }
    echo json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)."\n";
}catch(Throwable $e){if(isset($pdo)&&$pdo->inTransaction())$pdo->rollBack();fwrite(STDERR,'Zahlungsbedingungen-Umstellung abgebrochen: '.$e->getMessage()."\n");exit(1);}
