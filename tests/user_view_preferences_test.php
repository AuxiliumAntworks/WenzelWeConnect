<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
use App\Services\UserViewPreferenceService as Preferences;
use App\Services\PaginationService;
use App\Services\AdminFilterMemoryService;

function verify(bool $condition,string $message):void { if (!$condition) { throw new RuntimeException($message); } }
$runtime='/private/tmp/weconnect-mariadb-'.posix_geteuid().'-viewsettings';
verify(!is_link($runtime) && fileowner($runtime)===posix_geteuid() && trim(file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Synthetic local database required');
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid(posix_geteuid())['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$info=$pdo->query('SELECT @@datadir d,@@skip_networking n,@@event_scheduler e')->fetch();
verify(realpath($info['d'])===realpath($runtime.'/data') && (int)$info['n']===1 && $info['e']==='OFF','Unsafe database');
$db='weconnect_view_test_'.bin2hex(random_bytes(5));
$pdo->exec('CREATE DATABASE '.$db);$pdo->exec('USE '.$db);
try {
    $pdo->exec('CREATE TABLE users(id INT PRIMARY KEY,status VARCHAR(20),role_name VARCHAR(30)) ENGINE=InnoDB');
    $pdo->exec("INSERT INTO users VALUES (1,'active','Sysadmin'),(2,'active','User'),(3,'blocked','Sysadmin')");
    $pdo->exec(file_get_contents(dirname(__DIR__).'/_database/migrations/299_user_preferences.sql'));
    (new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
    $_SESSION=['user_id'=>1];
    verify(PaginationService::state([],120,25)['per_page']===25,'Legacy default 25');
    verify(PaginationService::state([],120,50)['per_page']===50,'Legacy default 50');
    $pdo->exec("INSERT INTO user_preferences VALUES (1,'notifications.offer_sent','0',NOW(),NOW())");
    foreach ([1,2] as $user) {
        foreach ([25,50,100] as $standard) {
            foreach ([100,250,500] as $customers) {
                Preferences::save($pdo,$user,['list_length'=>(string)$standard,'customer_list_length'=>(string)$customers,'user_id'=>3]);
                verify(Preferences::values($pdo,$user)===[Preferences::STANDARD=>$standard,Preferences::CUSTOMERS=>$customers,Preferences::OFFER_TEMPLATE=>''],'Roundtrip selections');
            }
        }
    }
    verify(Preferences::values($pdo,3)===[Preferences::STANDARD=>0,Preferences::CUSTOMERS=>0,Preferences::OFFER_TEMPLATE=>''],'No target from input');
    verify($pdo->query("SELECT preference_value FROM user_preferences WHERE user_id=1 AND preference_key='notifications.offer_sent'")->fetchColumn()==='0','Other preferences preserved');
    verify(PaginationService::state([],301)['per_page']===100,'Saved standard used');
    verify(PaginationService::state(['per_page'=>25,'page'=>99],301)['page']===13,'Explicit length and clamped page');
    verify(PaginationService::state(['per_page'=>500],301)['per_page']===100,'Unsupported length bounded');
    verify(Preferences::defaultLength(100,Preferences::CUSTOMERS)===500,'Customer preference used');
    foreach ([[],['100'],500,'25x',-1,'',null] as $invalid) {
        try { Preferences::save($pdo,1,['list_length'=>$invalid,'customer_list_length'=>'250']);throw new RuntimeException('Invalid accepted'); }
        catch (DomainException) {}
        verify(Preferences::values($pdo,1)[Preferences::CUSTOMERS]===500,'Invalid input no partial write');
    }
    foreach ([0,3,999] as $user) {
        try { Preferences::save($pdo,$user,['list_length'=>'25','customer_list_length'=>'100']);throw new RuntimeException('Inactive accepted'); }
        catch (DomainException) {}
        verify(!$pdo->inTransaction(),'Rollback inactive');
    }
    $pdo->exec("UPDATE users SET role_name='User' WHERE id=1");
    Preferences::save($pdo,1,['list_length'=>'50','customer_list_length'=>'250']);
    verify(Preferences::values($pdo,2)[Preferences::STANDARD]===100,'Other user unaffected; role removal retains ordinary self service');
    $pdo->exec("UPDATE users SET status='blocked' WHERE id=1");
    try { Preferences::save($pdo,1,['list_length'=>'25','customer_list_length'=>'100']);throw new RuntimeException('Revoked account accepted'); } catch (DomainException) {}
    verify(Preferences::values($pdo,1)[Preferences::STANDARD]===0,'Inactive read no preference');
    $pdo->exec("UPDATE users SET status='active' WHERE id=1");
    $session=['admin_filter_memory'=>['/system/customers'=>['query'=>['q'=>'Firma','page'=>'5','per_page'=>'100']],'/system/offers|scope=mine'=>['query'=>['q'=>'Projekt','scope'=>'mine','page'=>'8','per_page'=>'25']]]];
    Preferences::synchronizeMemory($session,[Preferences::STANDARD=>50,Preferences::CUSTOMERS=>250]);
    verify($session['admin_filter_memory']['/system/customers']['query']===['q'=>'Firma'],'Customer filter survives');
    verify($session['admin_filter_memory']['/system/offers|scope=mine']['query']===['q'=>'Projekt','scope'=>'mine'],'Offer scope survives');
    $decision=AdminFilterMemoryService::resolve(['scope'=>'mine'],$session,'GET','/system/offers');
    verify(str_contains($decision['location'],'q=Projekt') && !str_contains($decision['location'],'per_page'),'Restoration uses clean filters');
    $session['admin_filter_memory']['/system/customers']['query']['per_page']='100';
    Preferences::synchronizeMemory($session,[Preferences::STANDARD=>50,Preferences::CUSTOMERS=>250]);
    verify($session['admin_filter_memory']['/system/customers']['query']['per_page']==='100','Explicit choice survives unchanged default');
    Preferences::save($pdo,1,['list_length'=>'0','customer_list_length'=>'0']);
    verify(PaginationService::state([],120,50)['per_page']===50,'Reset restores per-area default');
    $choices=[['id'=>41,'pdf_layout_key'=>'annual','is_active'=>1],['id'=>42,'pdf_layout_key'=>'daily','is_active'=>1]];
    foreach (['annual','daily',''] as $choice) {
        Preferences::save($pdo,1,['list_length'=>'50','customer_list_length'=>'250','offer_pdf_template'=>$choice,'user_id'=>2]);
        verify(Preferences::values($pdo,1)[Preferences::OFFER_TEMPLATE]===$choice,'PDF preference persisted');
        $offer=['template_id'=>1];Preferences::applyOfferDefault($pdo,1,0,'GET',$offer,$choices);
        verify($offer['template_id']===match($choice){'annual'=>41,'daily'=>42,default=>1},'PDF default maps actual available id');
        foreach ([[7,'GET'],[0,'POST'],[7,'POST']] as [$id,$method]) {
            $offer=['template_id'=>73];Preferences::applyOfferDefault($pdo,1,$id,$method,$offer,$choices);
            verify($offer['template_id']===73,'Existing/posted selection overwritten');
        }
    }
    Preferences::save($pdo,1,['list_length'=>'50','customer_list_length'=>'250','offer_pdf_template'=>'daily']);
    Preferences::save($pdo,1,['list_length'=>'25','customer_list_length'=>'100']);
    verify(Preferences::values($pdo,1)[Preferences::OFFER_TEMPLATE]==='daily','Old open settings form erased preference');
    verify(Preferences::values($pdo,2)[Preferences::OFFER_TEMPLATE]==='','Other account changed');
    foreach ([['annual'],null,'year',42] as $invalid) {
        $before=Preferences::values($pdo,1);
        try {Preferences::save($pdo,1,['list_length'=>'100','customer_list_length'=>'500','offer_pdf_template'=>$invalid]);throw new RuntimeException('Invalid offer choice accepted');}catch(DomainException){}
        verify(Preferences::values($pdo,1)===$before,'Invalid offer choice partially saved list settings');
    }
    foreach ([[],[$choices[0]],[array_replace($choices[1],['is_active'=>0])]] as $available) {
        $offer=['template_id'=>1];Preferences::applyOfferDefault($pdo,1,0,'GET',$offer,$available);
        verify($offer['template_id']===1,'Unavailable/inactive/foreign template preselected');
    }
    $session=['view_list_defaults'=>[Preferences::STANDARD=>25,Preferences::CUSTOMERS=>100,Preferences::OFFER_TEMPLATE=>'annual'],'admin_filter_memory'=>['/system/offers'=>['query'=>['q'=>'kept','page'=>'7','per_page'=>'50']]]];
    $before=$session['admin_filter_memory'];Preferences::synchronizeMemory($session,Preferences::values($pdo,1));
    verify($before===$session['admin_filter_memory'],'Offer default reset list filters');
    $pdo->exec("UPDATE users SET status='blocked' WHERE id=1");
    $offer=['template_id'=>1];Preferences::applyOfferDefault($pdo,1,0,'GET',$offer,$choices);verify($offer['template_id']===1,'Blocked account default applied');
    $pdo->exec("UPDATE users SET status='active' WHERE id=1");
    $pdo->exec('DROP TABLE user_preferences');
    (new ReflectionProperty(Preferences::class,'requestValues'))->setValue(null,[]);
    verify(PaginationService::state([],120,25)['per_page']===25,'Missing schema preserves lists');
    $offer=['template_id'=>1];Preferences::applyOfferDefault($pdo,1,0,'GET',$offer,$choices);verify($offer['template_id']===1,'Missing preference schema blocks offer entry');
    echo "Offer defaults and user view preferences: persistence, isolation, active account, validation, pagination and filter memory passed.\n";
} finally { $pdo->exec('DROP DATABASE '.$db); }
