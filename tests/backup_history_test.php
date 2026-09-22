<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
use App\Services\BackupReportHistoryService as History;
function check(bool $ok,string $message):void { if(!$ok)throw new RuntimeException($message); }
function e(string $value):string { return htmlspecialchars($value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'); }
$pdo=new PDO('sqlite::memory:');$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
check(History::page($pdo)['rows']===[],'Missing history table handled');
$report=['run'=>'2026-09-16_020000','mode'=>'onedrive','backup_status'=>'success','prefix'=>'202609_16020000','exit_code'=>0,'error_line'=>0];
History::record($pdo,$report);
check(History::page($pdo)['rows'][0]['mail_sent']===null,'Pending mail stored before delivery');
History::record($pdo,$report+['mail_sent'=>true]);
History::record($pdo,['run'=>$report['run'],'mode'=>'onedrive','backup_status'=>'success','mail_sent'=>true],true);
$rows=History::page($pdo)['rows'];
check(count($rows)===1 && $rows[0]['backup_prefix']===$report['prefix'],'Retry deduplicated and legacy seed cannot overwrite details');
History::record($pdo,array_replace($report,['run'=>'2026-08-28_000000','backup_status'=>'failure','exit_code'=>7,'error_line'=>120,'mail_sent'=>false]));
History::record($pdo,array_replace($report,['run'=>'2026-08-27_235959']));
History::record($pdo,array_replace($report,['run'=>'2026-09-17_000000']));
$last=['run'=>'2026-09-15_020000','mode'=>'local','backup_status'=>'success','mail_sent'=>true];
$rows=History::page($pdo,$last)['rows'];
check(count($rows)===4 && $rows[0]['run_id']==='2026-09-17_000000' && $rows[3]['run_id']==='2026-08-27_235959','All dates remain available, including older runs');
check(count(History::page($pdo,$report)['rows'])===4,'Last report not duplicated');
$backupHistory=$rows;ob_start();require dirname(__DIR__).'/app/Views/settings/backup-history.php';$html=ob_get_clean();
foreach(['16.09.2026 02:00:00','Erfolgreich','Fehlgeschlagen','OneDrive','Versand fehlgeschlagen','Exit-Code: 7','Skriptzeile: 120','202609_16020000_backup-report.txt'] as $expected)check(str_contains($html,$expected),'Missing history detail '.$expected);
$backupHistory=[];ob_start();require dirname(__DIR__).'/app/Views/settings/backup-history.php';$html=ob_get_clean();check(str_contains($html,'keine Backup-Protokolle'),'Empty state');
$backupHistoryError='Die Backup-Protokolle konnten nicht geladen werden.';ob_start();require dirname(__DIR__).'/app/Views/settings/backup-history.php';$html=ob_get_clean();check(str_contains($html,'uk-alert-danger')&&!str_contains($html,'keine Backup-Protokolle'),'Read failure not presented as empty history');
$emptyPdo=new PDO('sqlite::memory:');
check(History::page($emptyPdo,$last)['rows'][0]['run_id']===$last['run'],'Legacy last report available before first stored history');
for($i=1;$i<=60;$i++)History::record($pdo,array_replace($report,['run'=>'2025-01-01_'.sprintf('%06d',$i)]));
$page1=History::page($pdo,[],1);$page2=History::page($pdo,[],2);
check($page1['total']===64 && count($page1['rows'])===50 && count($page2['rows'])===14,'Permanent history paginated without deleting old entries');
check(!array_intersect(array_column($page1['rows'],'run_id'),array_column($page2['rows'],'run_id')),'Pages do not overlap');
check(History::page($pdo,[],-1)['page']===1 && History::page($pdo,[],999)['page']===2,'Page bounds');
$routes=file_get_contents(dirname(__DIR__).'/app/Http/routes.php');
check(str_contains($routes,"get('/system/settings/backups/logs', [BackupHistoryController::class, 'index'], Router::SUPERADMIN)"),'History route is superadmin-only');
echo "backup history test passed\n";
