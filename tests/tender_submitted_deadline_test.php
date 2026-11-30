<?php
declare(strict_types=1);
// Nutzerentscheidung 30.11.2026: Ausschreibungsliste zeigt bei „Abgegeben“ Abgabe gegen Frist statt „überfällig“, Ampel/Filter grau.
require dirname(__DIR__).'/vendor/autoload.php';
spl_autoload_register(static function(string $class):void{if(str_starts_with($class,'App\\')){$file=dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php';if(is_file($file))require_once $file;}});
use App\Services\{TenderSubmittedDeadline,TenderSignalFilterService};
function check(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}

$row=['id'=>317,'status_code'=>'submitted','submission_deadline'=>'2026-11-27 09:00:00'];
check(TenderSubmittedDeadline::label($row,'2026-11-27 12:17:57')==='Nach Fristende eingereicht','Late submission');
check(TenderSubmittedDeadline::label($row,'2026-11-27 09:00:00')==='Fristgerecht eingereicht','Submission at deadline');
check(TenderSubmittedDeadline::label($row,'2026-11-26 08:00:00')==='Fristgerecht eingereicht','Early submission');
check(TenderSubmittedDeadline::label($row,null)==='Abgegeben','Legacy without documented submission');
check(TenderSubmittedDeadline::label(['status_code'=>'submitted','submission_deadline'=>null],'2026-11-26 08:00:00')==='Abgegeben','No deadline');
foreach(['draft','approval','won','lost','not_offered','done'] as $status)check(TenderSubmittedDeadline::label(['status_code'=>$status]+$row,'2026-11-26 08:00:00')===null,'Unchanged status '.$status);

$pdo=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$pdo->exec('CREATE TABLE tenders(id INTEGER PRIMARY KEY,tenant_id INT,status_code TEXT,submission_deadline TEXT)');
$pdo->exec('CREATE TABLE tenant_tender_submissions(id INTEGER PRIMARY KEY,tenant_id INT,tender_id INT,submitted_at TEXT)');
$pdo->exec('CREATE TABLE tenant_tender_submission_withdrawals(id INTEGER PRIMARY KEY,submission_id INT)');
$pdo->exec("INSERT INTO tenders VALUES(1,1,'submitted','2026-11-27 09:00:00'),(2,1,'submitted','2026-11-27 09:00:00'),(3,2,'draft','2026-11-27 09:00:00')");
// Tender 1: first submission withdrawn (late), new on time. Tender 2: submission of a different tenant must not count.
$pdo->exec("INSERT INTO tenant_tender_submissions VALUES(1,1,1,'2026-11-28 10:00:00'),(2,1,1,'2026-11-26 10:00:00'),(3,9,2,'2026-11-26 10:00:00')");
$pdo->exec('INSERT INTO tenant_tender_submission_withdrawals VALUES(1,1)');
$rows=$pdo->query('SELECT * FROM tenders')->fetchAll();
$map=TenderSubmittedDeadline::submittedAt($pdo,$rows);
check($map===[1=>'2026-11-26 10:00:00'],'Active submission per tender, tenant-bound: '.json_encode($map));
check(TenderSubmittedDeadline::label($rows[1],$map[2]??null)==='Abgegeben','Foreign tenant submission ignored');

$filter=TenderSignalFilterService::filter('grey',strtotime('2026-11-30 12:00:00'));
check(str_contains($filter['sql'],':signal_submitted')&&($filter['params'][':signal_submitted']??null)==='submitted','Submitted counts as grey in filter');
check(substr_count($filter['sql'],':signal_submitted')===1,'Placeholder used once (native prepares)');
echo "Tender submitted deadline: labels, active tenant-bound submissions and grey filter passed.\n";
