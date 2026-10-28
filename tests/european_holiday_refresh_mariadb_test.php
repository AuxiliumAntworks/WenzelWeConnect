<?php
declare(strict_types=1);
spl_autoload_register(static function(string $c):void{if(str_starts_with($c,'App\\'))require dirname(__DIR__).'/app/'.str_replace('\\','/',substr($c,4)).'.php';});
function holidayTestDb():PDO {
 $runtime=getenv('WECONNECT_HOLIDAY_TEST_DB') ?: '/private/tmp/weconnect-holidays-20261027/db';
 if(is_link($runtime)||fileowner($runtime)!==posix_geteuid())throw new RuntimeException('Unsafe test directory');
 $connection=in_array('--audited',$GLOBALS['argv']??[],true)?App\Core\AuditedPDO::class:PDO::class;
 $p=new $connection('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid(posix_geteuid())['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
 $server=$p->query('SELECT @@datadir path,@@skip_networking isolated,@@event_scheduler events')->fetch();
 if(realpath($server['path'])!==realpath($runtime.'/data')||(int)$server['isolated']!==1||$server['events']!=='OFF')throw new RuntimeException('Wrong server');
 return $p;
}
use App\Services\{EuropeanHolidayService as Holidays, EuropeanHolidayAiService as AI, EuropeanHolidayRefreshService as Refresh, AiRequestLogService, EuropeanHolidayVerificationService as Verify};
function check(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
$p=holidayTestDb();$db='holidays_test_'.bin2hex(random_bytes(6));$p->exec('CREATE DATABASE '.$db);$p->exec('USE '.$db);(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$p);
try {
 $p->exec(file_get_contents(dirname(__DIR__).'/_database/migrations/195_european_holidays.sql'));
 $refresh=new Refresh($p);check($refresh->run()['status']==='migration_required','Missing migration');
 $schema=file_get_contents(dirname(__DIR__).'/_database/migrations/468_european_holiday_ai.sql');$p->exec($schema);$p->exec($schema);
 check($refresh->run(null,['enabled'=>false])['status']==='disabled','Disabled configuration');
 $calls=0;$throw=false;$concurrent=false;$settings=['enabled'=>true,'api_key'=>'synthetic','model'=>'gpt-4.1-mini'];
 $ai=new AI(function($payload)use(&$calls,&$throw,&$concurrent,$p):array{
  $calls++;check(!$p->inTransaction(),'HTTP outside transaction');if($throw)throw new RuntimeException('synthetic secret must not leak');
  $input=json_decode($payload['input'],true);$country=$input['country'];$year=$input['year'];$old=$input['existing'][0]??null;
  $domains=Verify::domains($country);
  $row=['date'=>$year.'-01-01','name'=>$old['name']??'Neujahr','existing_id'=>$old['id']??0,'source_url'=>'https://'.$domains[0].'/holidays','provider_name'=>"New Year's Day",'official_name'=>"New Year's Day",'date_text'=>$year.'-01-01','evidence_quote'=>"New Year's Day ".$year.'-01-01'];
  if($concurrent)$p->exec("UPDATE european_holidays SET holiday_name='Parallel geändert' WHERE country_code='AT'");
  return ['status'=>'completed','output'=>[['type'=>'web_search_call','status'=>'completed','action'=>['sources'=>[['url'=>$row['source_url']]]]],['type'=>'message','content'=>[['type'=>'output_text','text'=>json_encode(['country'=>$country,'year'=>$year,'complete'=>true,'holidays'=>[$row]])]]]]];
 },new AiRequestLogService(static function($r):void{}));
 $verification=new Verify(static function(string $url):string {
  if(str_contains($url,'nagerholidays.com')) { preg_match('~/([A-Z]{2})/(\d{4})$~',$url,$m); return json_encode([['countryCode'=>$m[1],'date'=>$m[2].'-01-01','name'=>"New Year's Day",'localName'=>'Neujahr','nationalHoliday'=>true,'subdivisionCodes'=>null,'holidayTypes'=>['Public']]]); }
  return "<p>New Year's Day 2026-01-01</p><p>New Year's Day 2030-01-01</p>";
 });
 $refresh=new Refresh($p,$ai,$verification);$now=new DateTimeImmutable('2026-10-27 12:00:00 UTC');
 $p->exec("INSERT INTO european_holidays(holiday_year,holiday_date,country_code,country_name,holiday_name,holiday_type,is_active,created_at,updated_at) VALUES(2026,'2026-01-01','AT','Österreich','Neujahr','national',0,NOW(),NOW()),(2025,'2025-01-01','AT','Österreich','Historischer Feiertag','national',1,NOW(),NOW())");
 $before=$p->query('SELECT * FROM european_holidays ORDER BY id')->fetchAll();
 $result=$refresh->run($now,$settings);check($result['country']==='AT'&&$result['inserted']===0,'Existing identity preserved');
 check($before===$p->query('SELECT * FROM european_holidays ORDER BY id')->fetchAll(),'No reactivation or rewrite');
 $second=$refresh->run($now,$settings);check($second['country']==='BE'&&$second['inserted']===1,'Progress to next country');
 check(count(Holidays::list($p,2026,'BE','New'))===1,'Native prepared search');check(Holidays::list($p,2029)===[],'Future filter is not ignored');
 check(Holidays::years($p)===[2025,2026,2027,2028,2029],'History and horizon');
 $readBefore=(int)$p->query('SELECT COUNT(*) FROM european_holidays')->fetchColumn();Holidays::upcoming($p);Holidays::countries($p);Holidays::list($p);check((int)$p->query('SELECT COUNT(*) FROM european_holidays')->fetchColumn()===$readBefore&&$calls===2,'Reads never populate or call AI');
 $sources=Holidays::sources($p,Holidays::list($p));check(count($sources)===1,'Inactive sources hidden');
 $insertedId=(int)$p->query("SELECT id FROM european_holidays WHERE country_code='BE' AND holiday_year=2026")->fetchColumn();
 check(isset($sources[$insertedId])&&$sources[$insertedId]['country_code']==='BE','Evidence must reference the inserted holiday ID, including with AuditedPDO');
 $throw=true;$failed=$refresh->run($now,$settings);check($failed['status']==='error'&&!str_contains(json_encode($failed),'secret'),'Safe error');
 $throw=false;$next=$refresh->run($now,$settings);check($next['country']!==$failed['country'],'Failure does not starve queue');
 // Missing official evidence must produce zero inserts and remain explicitly unverified.
 $unverified=new Refresh($p,$ai,new Verify(static function(string $url):string {
  if(str_contains($url,'nagerholidays.com')){preg_match('~/([A-Z]{2})/(\d{4})$~',$url,$m);return json_encode([['countryCode'=>$m[1],'date'=>$m[2].'-01-01','name'=>"New Year's Day",'nationalHoliday'=>true,'subdivisionCodes'=>null,'holidayTypes'=>['Public']]]);}
  return '<p>No published calendar for this year.</p>';
 }));
 $count=(int)$p->query('SELECT COUNT(*) FROM european_holidays')->fetchColumn();
 $missing=$unverified->run($now,$settings);check($missing['status']==='unverified'&&$missing['inserted']===0&&$missing['rejected']===1,'Missing evidence stays unverified');
 check((int)$p->query('SELECT COUNT(*) FROM european_holidays')->fetchColumn()===$count,'Unverified holiday never imported');
 // Transactional audit failure must leave calendar and source tables untouched.
 $p->exec("CREATE TRIGGER fail_holiday_audit BEFORE INSERT ON european_holiday_ai_runs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic'");
 $count=(int)$p->query('SELECT COUNT(*) FROM european_holidays')->fetchColumn();$failed=$refresh->run($now,$settings);check($failed['status']==='error','Audit failure reported');check((int)$p->query('SELECT COUNT(*) FROM european_holidays')->fetchColumn()===$count,'Atomic rollback');$p->exec('DROP TRIGGER fail_holiday_audit');
 // Reserve all current horizon jobs, then verify idempotent no-op and yearly extension.
 $put=$p->prepare("INSERT INTO european_holiday_ai_state(country_code,holiday_year,next_attempt_at,status,checked_at) VALUES(?,?,'2027-02-01','ok','2026-10-27') ON DUPLICATE KEY UPDATE next_attempt_at='2027-02-01',checked_at='2026-10-27'");
 foreach(Refresh::years($now) as $y)foreach(Holidays::countryNames() as $c=>$n)$put->execute([$c,$y]);
 $called=$calls;check($refresh->run($now,$settings)['status']==='current'&&$calls===$called,'No repeated AI work');
 $yearResult=$refresh->run(new DateTimeImmutable('2027-01-01'),$settings);check($yearResult['year']===2030,'New year automatically queued');
 // Concurrent worker exclusion on a distinct connection.
 $other=holidayTestDb();$other->exec('USE '.$db);$lock='european_holiday_ai_'.substr(hash('sha256',$db),0,32);$other->prepare('SELECT GET_LOCK(?,0)')->execute([$lock]);
 check($refresh->run($now,$settings)['status']==='busy','Concurrent job excluded');$other->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]);
 // Revalidation detects edits made while researching; no imported evidence is committed.
 $p->exec("UPDATE european_holiday_ai_state SET next_attempt_at='2020-01-01',checked_at=NULL WHERE country_code='AT' AND holiday_year=2026");$concurrent=true;
 check($refresh->run($now,$settings)['status']==='error','Concurrent calendar edit rejected');
 $plan=$p->query("EXPLAIN SELECT id,holiday_date,holiday_name,is_active FROM european_holidays WHERE country_code='AT' AND holiday_year=2026 ORDER BY holiday_date,id")->fetch();check($plan['key']==='idx_european_holiday_country_year','Bounded indexed country/year lookup');
 echo "PASS: MariaDB repeatable migration, disabled/missing schema, existing/inactive/history preservation, native filters, sources, read-only UI, incremental queue, retry, atomic evidence, annual rollover, parallel lock, concurrent edit, indexed lookup\n";
}finally{$p->exec('DROP DATABASE '.$db);}
