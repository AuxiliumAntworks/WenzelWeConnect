<?php
declare(strict_types=1);
namespace App\Services {
    final class VatRegistryService {
        public static array $calls = [];
        public static function check(\PDO $pdo, string $uid, string $country): array {
            self::$calls[] = $uid;
            return ['ok'=>true,'valid'=>true,'uid'=>$uid,'name'=>'Test GmbH','address'=>'Straße 1, 8010 Graz','message'=>'Testregister','company_data_available'=>true];
        }
    }
    final class VatCheckStore { public static function store(mixed ...$args): void {} }
    final class MailDeliveryService {
        public static array $messages=[];
        public static function attachments(mixed ...$args): bool { self::$messages[]=$args; return true; }
    }
}
namespace {
    require __DIR__.'/support/mail_calendar_customer_bootstrap.php';
    use App\Services\{MonthlyVatPlanService as Plans, MonthlyVatScopeService as Scope, MonthlyVatCheckService as Runs, MonthlyVatCountryPolicyService as Policy, VatRegistryService as Registry, MailDeliveryService as Mail};
    $pdo=packageFixture();
    $pdo->createFunction('FIELD',static function($needle,...$values):int{$index=array_search($needle,$values,true);return $index===false?0:$index+1;});
    preg_match_all('/CREATE TABLE IF NOT EXISTS monthly_vat_check_.*?;/s',(string)file_get_contents(__DIR__.'/../_database/migrations/173_monthly_vat_check_reports.sql'),$tables);
    foreach($tables[0] as $sql) $pdo->exec($sql);
    preg_match_all('/ADD COLUMN ([^,;]+)/',(string)file_get_contents(__DIR__.'/../_database/migrations/330_monthly_vat_country_scopes.sql'),$columns);
    foreach($columns[1] as $column) $pdo->exec('ALTER TABLE monthly_vat_check_runs ADD COLUMN '.trim($column));
    $pdo->exec("ALTER TABLE users ADD COLUMN status TEXT DEFAULT 'active'");
    $pdo->exec('DELETE FROM customers');
    $insert=$pdo->prepare("INSERT INTO customers (id,name,uid_number,country_code) VALUES (?,'Test GmbH',?,?)");
    foreach([[1,'ATU12345678','IT'],[2,'DE136695976','IT'],[3,'IT12345678901','AT'],[4,'FR12345678901','FR'],[5,'EL123456789','GR'],[6,'GB123456789','GB'],[7,'XI123456789','GB'],[8,'CHE123456789','CH']] as $row) $insert->execute($row);
    mailSame(true,Scope::ready($pdo),'Migration enables plan snapshots.');
    mailSame(3,count(Plans::load($pdo)),'Initial defaults provide AT, DE and Rest EU.');
    $plan=static fn(string $key,string $name,array $countries,array $users=[],bool $rest=false):array=>['key'=>$key,'name'=>$name,'countries'=>$countries,'rest_eu'=>$rest,'enabled'=>true,'day'=>1,'report_user_ids'=>$users,'extra_emails'=>''];
    $plans=[$plan('at','Österreich',['AT']),$plan('de','Deutschland',['DE']),$plan('it','Italien',['IT'],[7]),$plan('rest','Rest EU',[],[8],true)];
    Plans::save($pdo,$plans);
    mailSame(4,count(Plans::load($pdo)),'Additional plans can be persisted.');
    $rest=Plans::find($pdo,'rest');
    foreach(['AT','DE','IT','GB','XI','CH'] as $code) mailCheck(!in_array($code,$rest['effective_countries'],true),'Rest EU excludes '.$code);
    mailCheck(in_array('FR',$rest['effective_countries'],true)&&in_array('GR',$rest['effective_countries'],true),'Rest EU covers unassigned EU members.');
    $union=[];foreach(Plans::resolved(Plans::load($pdo)) as $row) $union=array_merge($union,$row['effective_countries']);
    mailSame(27,count($union),'All EU countries assigned once.');mailSame(27,count(array_unique($union)),'No overlap.');
    $overlap=$plans;$overlap[]=$plan('italy2','Italien zweiter Termin',['IT']);Plans::save($pdo,$overlap);
    mailSame(5,count(Plans::load($pdo)),'Multiple plans may independently cover the same country.');Plans::save($pdo,$plans);
    $bad=$plans;$bad[2]['countries']=['GB'];mailThrows(fn()=>Plans::save($pdo,$bad),'EU-Länder');
    $bad=$plans;$bad[2]['day']=29;mailThrows(fn()=>Plans::save($pdo,$bad),'Prüftag');
    $bad=$plans;$bad[2]['report_user_ids']=[999];mailThrows(fn()=>Plans::save($pdo,$bad),'Berichtsempfänger');
    $bad=$plans;array_pop($bad);mailThrows(fn()=>Plans::save($pdo,$bad),'genau einen');
    mailSame(4,count(Plans::load($pdo)),'Invalid saves are atomic and preserve configuration.');
    $plans[2]['enabled']=false;Plans::save($pdo,$plans);
    mailCheck(!in_array('IT',Plans::find($pdo,'rest')['effective_countries'],true),'Paused country plan is not silently processed by Rest EU.');
    $plans[2]['enabled']=true;Plans::save($pdo,$plans);

    App\Services\OfferSettingStore::save($pdo,'monthly_vat_check_report_user_ids','[8]');
    App\Services\OfferSettingStore::save($pdo,'monthly_vat_check_report_extra_emails','global@example.test');
    $italy=Runs::startManualRun($pdo,7,'it')['run_id'];
    $restId=Runs::startManualRun($pdo,7,'rest')['run_id'];
    mailCheck($italy!==$restId,'Different plans have independent runs in the same month.');
    mailSame($italy,Runs::startManualRun($pdo,7,'it')['run_id'],'Only same plan is resumed.');
    mailSame(1,Runs::progress($pdo,$italy)['total'],'Italy prefix determines membership, not the company country.');
    mailSame(2,Runs::progress($pdo,$restId)['total'],'Rest EU counts FR and GR only.');
    // Configuration changes do not mutate in-progress country or recipient snapshots.
    $plans[2]['report_user_ids']=[8];$plans[]=$plan('fr','Frankreich',['FR'],[7]);Plans::save($pdo,$plans);
    mailSame(2,Runs::progress($pdo,$restId)['total'],'Existing Rest EU run retains France.');
    mailCheck(!in_array('FR',Plans::find($pdo,'rest')['effective_countries'],true),'Future Rest EU runs exclude the new French plan.');
    mailSame(['IT'],Scope::forRun($pdo,$italy),'Italy run stores its exact country set.');
    $result=Runs::processBatch($pdo,$italy,5);
    mailSame(true,$result['done'],'Italy completes independently.');
    mailSame(['IT12345678901'],Registry::$calls,'Italy run contacts only Italy registry records.');
    mailSame('joerg@example.test',Mail::$messages[0][0],'Italy report goes only to snapshotted user, never global recipients.');
    mailCheck(str_contains(Mail::$messages[0][1],'Italien'),'Report subject identifies plan.');
    mailCheck(str_contains(Mail::$messages[0][2],'Italien'),'Report body identifies plan.');
    Runs::processBatch($pdo,$restId,5);
    mailSame(['IT12345678901','FR12345678901','EL123456789'],Registry::$calls,'Rest EU executes its saved country set including Greek alias.');
    mailSame('ozlem@example.test',Mail::$messages[1][0],'Rest EU has its own recipient.');

    App\Services\OfferSettingStore::save($pdo,'monthly_vat_check_enabled','1');
    $ids=Plans::startDueRuns($pdo);
    mailSame(5,count($ids),'Every due active plan is independently scheduled.');
    mailCheck(in_array($italy,$ids,true),'Completed Italy run prevents only that plan from running again this month.');
    $count=(int)$pdo->query('SELECT COUNT(*) FROM monthly_vat_check_runs')->fetchColumn();
    mailSame($ids,Plans::startDueRuns($pdo),'Repeated scheduler invocation returns the same monthly runs.');
    mailSame($count,(int)$pdo->query('SELECT COUNT(*) FROM monthly_vat_check_runs')->fetchColumn(),'Cron does not duplicate runs.');
    $plans[]=$plan('es','Spanien',['ES'],[7]);$plans[5]['enabled']=false;Plans::save($pdo,$plans);
    mailSame(5,count(Plans::startDueRuns($pdo)),'Disabled plan is not started.');
    if((int)date('j')<28){$plans[5]['enabled']=true;$plans[5]['day']=(int)date('j')+1;Plans::save($pdo,$plans);mailSame(5,count(Plans::startDueRuns($pdo)),'Individual future day is respected.');}
    Policy::save($pdo,['IT']);
    $newItaly=Runs::startManualRun($pdo,7,'it')['run_id'];
    mailSame(0,Runs::progress($pdo,$newItaly)['total'],'Blacklist applies within each plan.');
    $callCount=count(Registry::$calls);Runs::processBatch($pdo,$newItaly,5);mailSame($callCount,count(Registry::$calls),'Empty plan performs no registry requests.');

    // Removing a country plan returns its countries to future Rest EU runs.
    $plans=array_values(array_filter($plans,static fn($row)=>$row['key']!=='it'));Plans::save($pdo,$plans);
    mailCheck(in_array('IT',Plans::find($pdo,'rest')['effective_countries'],true),'Removed plan releases Italy to Rest EU.');
    mailSame(['IT'],Scope::forRun($pdo,$italy),'Historical report remains identifiable after plan removal.');
    mailSame('Italien',Scope::label(Runs::runData($pdo,$italy)),'Historical plan name is preserved.');
    mailThrows(fn()=>Runs::startManualRun($pdo,7,'not-found'),'nicht gefunden');
    echo "monthly VAT plans tests passed\n";
}
