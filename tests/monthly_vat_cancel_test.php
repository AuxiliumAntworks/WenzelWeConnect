<?php
declare(strict_types=1);
namespace App\Services {
    final class VatRegistryService {
        public static array $calls=[];
        public static ?\Closure $duringCheck=null;
        public static function check(\PDO $pdo,string $uid,string $country):array {
            self::$calls[]=$uid;
            if(self::$duringCheck!==null)(self::$duringCheck)($pdo);
            return ['ok'=>true,'valid'=>true,'uid'=>$uid,'name'=>'Test GmbH','address'=>'Straße 1, 8010 Graz','message'=>'Test','company_data_available'=>true];
        }
    }
    final class VatCheckStore { public static function store(mixed ...$args):void {} }
    final class MailDeliveryService {
        public static int $sent=0;
        public static function attachments(mixed ...$args):bool {self::$sent++;return true;}
    }
}
namespace {
    require __DIR__.'/support/mail_calendar_customer_bootstrap.php';
    use App\Services\{MonthlyVatCheckService as Runs, MonthlyVatPlanService as Plans, MonthlyVatCancellationService as Cancel, VatRegistryService as Registry, MailDeliveryService as Mail};
    $pdo=packageFixture();
    $pdo->createFunction('FIELD',static function($needle,...$values):int{$i=array_search($needle,$values,true);return $i===false?0:$i+1;});
    preg_match_all('/CREATE TABLE IF NOT EXISTS monthly_vat_check_.*?;/s',(string)file_get_contents(__DIR__.'/../_database/migrations/173_monthly_vat_check_reports.sql'),$tables);
    foreach($tables[0] as $sql)$pdo->exec($sql);
    preg_match_all('/ADD COLUMN ([^,;]+)/',(string)file_get_contents(__DIR__.'/../_database/migrations/330_monthly_vat_country_scopes.sql'),$columns);
    foreach($columns[1] as $column)$pdo->exec('ALTER TABLE monthly_vat_check_runs ADD COLUMN '.trim($column));
    $pdo->exec("ALTER TABLE users ADD COLUMN status TEXT DEFAULT 'active'");
    $pdo->exec("UPDATE customers SET uid_number='ATU12345678',country_code='AT' WHERE id=1");
    $pdo->exec("INSERT INTO customers (id,name,uid_number,country_code) VALUES (2,'Test GmbH','ATU87654321','AT')");
    $plans=Plans::load($pdo);foreach($plans as &$plan){$plan['day']=1;$plan['report_user_ids']=[7];}unset($plan);Plans::save($pdo,$plans);
    App\Services\OfferSettingStore::save($pdo,'monthly_vat_check_enabled','1');

    $id=Runs::startManualRun($pdo,7,'at')['run_id'];
    mailSame(true,Cancel::cancel($pdo,$id,7),'Pending run can be cancelled.');
    mailSame(false,Cancel::cancel($pdo,$id,7),'Repeated cancellation is idempotent.');
    mailSame('Abgebrochen',Runs::statusLabel('cancelled'),'User-facing cancellation label.');
    $result=Runs::processBatch($pdo,$id,5);
    mailSame('cancelled',$result['status'],'Cancelled run is terminal.');mailSame(true,$result['done'],'Browser stops polling.');
    mailSame(0,count(Registry::$calls),'Pending cancellation makes no registry request.');mailSame(0,Mail::$sent,'Cancellation sends no automatic report.');
    mailSame($id,Runs::startScheduledRun($pdo,'at'),'Cron must not recreate cancelled plan this month.');
    Plans::startDueRuns($pdo);
    mailSame(1,(int)$pdo->query("SELECT COUNT(*) FROM monthly_vat_check_runs WHERE plan_key='at'")->fetchColumn(),'Scheduler respects monthly cancellation.');

    $next=Runs::startManualRun($pdo,7,'at')['run_id'];
    mailCheck($next!==$id,'Explicit manual start creates a fresh run.');
    Registry::$duringCheck=static function(PDO $pdo)use($next):void{Cancel::cancel($pdo,$next,7);};
    $result=Runs::processBatch($pdo,$next,5);
    mailSame('cancelled',$result['status'],'Cancellation during a register request persists.');
    mailSame(1,count(Registry::$calls),'Worker stops before second company.');
    mailSame(1,$result['checked'],'Result of in-flight request remains available.');
    mailSame(1,(int)$pdo->query('SELECT COUNT(*) FROM monthly_vat_check_rows WHERE run_id='.$next)->fetchColumn(),'No deletion of existing results.');
    mailSame(0,Mail::$sent,'In-flight cancellation sends no completion mail.');
    mailSame(1,Runs::processBatch($pdo,$next,5)['valid'],'Repeated worker does not check more companies.');

    // Late completion and stale progress refreshes must not overwrite cancellation.
    $counts=['checked'=>1,'valid'=>1,'invalid'=>0,'unavailable'=>0,'not_supported'=>0,'warning'=>0,'critical'=>0,'limited'=>0,'errors'=>0];
    $finish=new ReflectionMethod(Runs::class,'finishRun');
    mailSame(false,$finish->invoke(null,$pdo,$next,'completed',$counts,null),'Completion uses compare-and-set and loses to cancellation.');
    mailSame(false,$finish->invoke(null,$pdo,$next,'failed',$counts,'Late error'),'Late failure cannot overwrite cancellation either.');
    $stale=Runs::runData($pdo,$next);$stale['status']='running';
    $refresh=new ReflectionMethod(Runs::class,'refreshCountersAndFinalize');
    mailSame('cancelled',$refresh->invoke(null,$pdo,$stale)['status'],'Stale progress observes persisted cancellation.');

    // A request failing after cancellation must not turn it into a failed run.
    $third=Runs::startManualRun($pdo,7,'at')['run_id'];
    Registry::$duringCheck=static function(PDO $pdo)use($third):void{Cancel::cancel($pdo,$third,7);throw new RuntimeException('Simulated timeout');};
    mailSame('cancelled',Runs::processBatch($pdo,$third,5)['status'],'Cancellation survives an in-flight exception.');
    Registry::$duringCheck=null;
    $fourth=Runs::startManualRun($pdo,7,'at')['run_id'];
    Runs::processBatch($pdo,$fourth,1);
    $saved=(int)$pdo->query('SELECT COUNT(*) FROM monthly_vat_check_rows')->fetchColumn();
    $de=Runs::startManualRun($pdo,7,'de')['run_id'];Runs::processBatch($pdo,$de,5); // Empty completed run.
    $before=(int)$pdo->query("SELECT COUNT(*) FROM monthly_vat_check_runs WHERE status='running'")->fetchColumn();
    mailCheck($before>0,'Queue contains pending and partially processed runs.');
    mailSame($before,Cancel::cancelAll($pdo,7),'Bulk cancellation covers the entire current queue.');
    mailSame(0,Cancel::cancelAll($pdo,7),'Empty queue cancellation is harmless.');
    mailSame($saved,(int)$pdo->query('SELECT COUNT(*) FROM monthly_vat_check_rows')->fetchColumn(),'Bulk cancellation retains all results.');
    mailSame('completed',Runs::runData($pdo,$de)['status'],'Finished reports stay completed.');
    $beforeCalls=count(Registry::$calls);Runs::processRunningRuns($pdo,5,5,5);
    mailSame($beforeCalls,count(Registry::$calls),'Worker ignores cancelled queue.');
    mailThrows(fn()=>Cancel::cancel($pdo,999999,7),'nicht gefunden');
    mailThrows(fn()=>Cancel::cancel($pdo,0,7),'ID fehlt');

    $routes=(string)file_get_contents(__DIR__.'/../app/Http/routes.php');
    mailCheck(str_contains($routes,"->post('/system/settings/monthly-vat-check/cancel', [MonthlyVatCheckActionController::class, 'cancel'], Router::SUPERADMIN)"),'Cancel requires declarative superadmin POST access.');
    $actions=(string)file_get_contents(__DIR__.'/../app/Services/MonthlyVatCheckActionService.php');
    $cancel=substr($actions,strpos($actions,'public function cancel()'),strpos($actions,'public function process()')-strpos($actions,'public function cancel()'));
    mailCheck(str_contains($cancel,'csrf_check()')&&str_contains($cancel,"requireSuperadmin('abbrechen')"),'Cancellation rechecks role and CSRF.');
    echo "monthly VAT cancellation tests passed\n";
}
