<?php
declare(strict_types=1);
require __DIR__.'/support/shippingnet_address_bootstrap.php';
require __DIR__.'/support/shippingnet_notification_fake.php';
use App\Services\ShippingnetAddressCsv;
use App\Services\ShippingnetAddressQueue;
use App\Services\ShippingnetAddressRepository;
use App\Services\ShippingnetAddressSettings;

$pdo=shippingnetAddressFixture();
$root=sys_get_temp_dir().'/sn-queue-'.bin2hex(random_bytes(6));mkdir($root,0700);mkdir($root.'/source',0700);
$queue=new ShippingnetAddressQueue($pdo,$root.'/queue',$root.'/source');
$path=$root.'/source/arbitrary.csv';$file=fopen($path,'wb');fputcsv($file,[...ShippingnetAddressCsv::HEADERS,'HasSalesVolumeSince2022'],';','"','');
for ($i=1;$i<=55;$i++) {
    $data=array_replace(array_fill_keys([...ShippingnetAddressCsv::HEADERS,'HasSalesVolumeSince2022'],''),['ID'=>'A'.$i,'BusinessPartnerNumber'=>$i===1?'001':'NEW'.$i,'AddressName1'=>'Müller Logistik GmbH','AddressLine1'=>'Straße 1','AddressCountryID'=>'AT','AddressPostalCode'=>'8010','AddressCity'=>'Graz','IsCustomer'=>'false','IsSubCarrier'=>'true','HasSalesVolumeSince2022'=>'true']);
    fputcsv($file,array_values($data),';','"','');
}
fclose($file);touch($path,time()-120);$hash=hash_file('sha256',$path);
try {
    $pdo->exec('PRAGMA query_only=ON');$pdo->queries=[];
    $job=$queue->enqueue('preview','arbitrary.csv',7);
    mailSame('queued',$job['status'],'Browser only enqueues');
    mailSame($job['id'],$queue->enqueue('preview','arbitrary.csv',7)['id'],'Pending duplicate suppressed');
    mailSame('completed',$queue->processNext()['status'],'Worker completes simulation');
    mailSame($hash,hash_file('sha256',$path),'Simulation leaves original source intact');
    foreach ($pdo->queries as $sql) mailCheck(!preg_match('/^\s*(INSERT|UPDATE|DELETE|CREATE|ALTER)/i',$sql),'No database writes attempted');
    $pdo->queries=[];$plan=$queue->previewPage($job['id'],2);
    mailSame(55,$plan['total_rows'],'Whole-report totals');mailSame(5,count($plan['rows']),'Only selected 50-row page loaded');
    mailSame(52,$plan['rows'][0]['line'],'Physical row numbers preserved');
    $status=$queue->status($job['id']);mailCheck(!isset($status['decisions'],$status['rows']),'Polling excludes row data');
    mailSame([],$pdo->queries,'Reading cached pages/status does not query database');
    $filtered=$queue->previewPage($job['id'],2,'branch');
    mailSame(54,$filtered['filtered_rows'],'Category count spans the whole preview');mailSame(4,count($filtered['rows']),'Category pagination slices matching rows, not the displayed all-category page');
    mailSame(53,$filtered['rows'][0]['line'],'Filtered page retains physical source line numbers');
    mailSame(1,$filtered['counts']['matched'],'Other category counts retained');
    $empty=$queue->previewPage($job['id'],100,'error');mailSame([],$empty['rows'],'Empty category readable');mailSame(1,$empty['page'],'Empty category clamps page');
    unlink($root.'/queue/'.$job['id'].'/category-index.json');
    mailSame($filtered,$queue->previewPage($job['id'],2,'branch'),'Existing completed previews get a category index without reimporting');
    mailSame([],$pdo->queries,'Category selection and legacy cache upgrade do not query PDO');
    mailThrows(fn()=>$queue->previewPage($job['id'],1,'invalid'),'Unbekannte Ergebniskategorie');
    mailSame('idle',$queue->processNext()['status'],'No replay of completed simulation');
    $lock=fopen($root.'/queue/.worker.lock','c');flock($lock,LOCK_EX);
    mailSame('busy',$queue->processNext()['status'],'Concurrent scheduler exits normally');flock($lock,LOCK_UN);fclose($lock);
    mailThrows(fn()=>$queue->status('../secret'),'Ungültige');
    mailThrows(fn()=>$queue->enqueue('import','arbitrary.csv',7,str_repeat('0',64)),'seit dem Testlauf geändert');
    $changed=$queue->enqueue('preview','arbitrary.csv',7);file_put_contents($path,"\n",FILE_APPEND);
    mailSame('failed',$queue->processNext()['status'],'Changed source fails queued preview');
    $queue->retry($changed['id']);mailSame('failed',$queue->processNext()['status'],'Retry preserves expected hash');
    $pdo->exec('PRAGMA query_only=OFF');
    touch($path,time()-120);clearstatcache(true,$path);
    $import=$queue->enqueue('import','arbitrary.csv',7);
    $result=$queue->processNext();mailSame('completed',$result['status'],'Import processed in worker');
    mailCheck(!is_file($path),'Successful import archives source');
    $count=(int)$pdo->query('SELECT COUNT(*) FROM shippingnet_address_runs')->fetchColumn();mailSame(1,$count,'Exactly one persisted run');
    // Simulate process death after commit/archive, before job status was persisted.
    $import['status']='running';file_put_contents($root.'/queue/'.$import['id'].'.json',json_encode($import));
    $recovered=$queue->processNext();mailSame('completed',$recovered['status'],'Interrupted committed import recovered');
    mailSame($result['run_id'],$recovered['run_id'],'Recovery points to original report');
    mailSame(1,(int)$pdo->query('SELECT COUNT(*) FROM shippingnet_address_runs')->fetchColumn(),'Recovery does not repeat writes');
    $page=(new ShippingnetAddressRepository($pdo))->runPage($result['run_id'],2);
    mailSame(5,count($page['plan']['rows']),'Persisted report paginated in database');mailSame(55,$page['plan']['total_rows'],'Persisted total retained');
    mailSame(1,$page['plan']['counts']['matched'],'Persisted totals cover all pages');
    $filteredRun=(new ShippingnetAddressRepository($pdo))->runPage($result['run_id'],2,'branch');
    mailSame(54,$filteredRun['plan']['filtered_rows'],'Stored run category total');mailSame(4,count($filteredRun['plan']['rows']),'Stored run filtered pagination');
    mailSame([], (new ShippingnetAddressRepository($pdo))->runPage($result['run_id'],99,'manual')['plan']['rows'],'Stored empty category');
    App\Services\OfferSettingStore::save($pdo,'shippingnet_companies_config',json_encode(['recipients'=>'admin@example.test','excluded_prefixes'=>'WENZEL ILV','name_threshold'=>[], 'cron_enabled'=>'false']));
    $settings=ShippingnetAddressSettings::load($pdo);mailSame(['admin@example.test'],$settings['recipients'],'Old scalar recipient config normalized');mailSame(82,$settings['name_threshold'],'Malformed threshold defaults safely');mailSame(false,$settings['cron_enabled'],'String false is not enabled');
    echo "shippingnet address queue tests passed\n";
} finally {
    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $entry) $entry->isDir()?rmdir($entry->getPathname()):unlink($entry->getPathname());rmdir($root);
}
