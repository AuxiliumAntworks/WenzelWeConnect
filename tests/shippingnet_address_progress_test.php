<?php
declare(strict_types=1);
require __DIR__.'/support/shippingnet_address_bootstrap.php';
require __DIR__.'/support/shippingnet_notification_fake.php';
use App\Services\ShippingnetAddressCsv;
use App\Services\ShippingnetAddressImportService;
use App\Services\ShippingnetAddressMatcher;
use App\Services\ShippingnetAddressQueue;
use App\Services\ShippingnetAddressRepository;
use App\Services\ShippingnetAddressSettings;

final class ShippingnetProgressObservedPdo extends PDO
{
    public $observer=null;
    public function query(string $query,?int $fetchMode=null,mixed ...$args):PDOStatement|false {
        if ($this->observer) ($this->observer)($query);
        if (preg_match('/^SHOW TABLES LIKE (.+)$/',$query,$match)) $query="SELECT name FROM sqlite_master WHERE type='table' AND name LIKE ".$match[1];
        return $fetchMode===null ? parent::query($query) : parent::query($query,$fetchMode,...$args);
    }
}
$pdo=shippingnetAddressFixture();
$root=sys_get_temp_dir().'/sn-progress-'.bin2hex(random_bytes(5));mkdir($root,0700);
$file=$root.'/source.csv';$stream=fopen($file,'wb');fputcsv($stream,[...ShippingnetAddressCsv::HEADERS,'HasSalesVolumeSince2022'],';','"','');
$base=array_replace(array_fill_keys([...ShippingnetAddressCsv::HEADERS,'HasSalesVolumeSince2022'],''),['ID'=>'A','BusinessPartnerNumber'=>'001','AddressName1'=>'Müller Logistik GmbH','AddressCountryID'=>'AT','AddressCity'=>'Graz','IsCustomer'=>'true','IsSubCarrier'=>'false','HasSalesVolumeSince2022'=>'true']);
foreach ([$base,array_replace($base,['ID'=>'B','BusinessPartnerNumber'=>'ILV','AddressName1'=>'WENZEL ILV intern']),array_replace($base,['ID'=>'C','BusinessPartnerNumber'=>'NEW','AddressName1'=>'Unknown']),array_replace($base,['ID'=>'D','BusinessPartnerNumber'=>'BAD','AddressCountryID'=>''])] as $row) fputcsv($stream,array_values($row),';','"','');
fclose($stream);touch($file,time()-120);
try {
    $service=new ShippingnetAddressImportService($pdo,$root);$events=[];
    $pdo->exec('PRAGMA query_only=ON');
    $withProgress=$service->preview('source.csv',[],static function(array $value)use(&$events):void {$events[]=$value;});
    mailSame($service->preview('source.csv'),$withProgress,'Progress does not change simulation results');
    mailSame(['reading','loading','matching','checking'],array_values(array_unique(array_column($events,'phase'))),'Actual work phases reported');
    $matching=array_values(array_filter($events,static fn($e)=>$e['phase']==='matching'));
    mailSame([0,1,2,3,4],array_column($matching,'processed'),'Progress includes matched, excluded, manual and invalid rows');
    mailSame([4],array_values(array_unique(array_column($matching,'total'))),'Known total remains stable during matching');
    mailSame(array_count_values(array_column($withProgress['rows'],'status')),end($events)['counts'],'Final counters agree with results');
    foreach ($events as $event) mailCheck(!isset($event['data'],$event['raw']) && !str_contains(json_encode($event),'Müller'),'Progress has counts, not source/company data');
    $state=(new ShippingnetAddressRepository($pdo))->snapshot();
    $state['mappings'][]=['id'=>99,'source_customer_number'=>'SECOND','customer_id'=>1,'customer_address_id'=>null];
    $records=[['line'=>2,'data'=>$base,'error'=>''],['line'=>3,'data'=>array_replace($base,['ID'=>'B','BusinessPartnerNumber'=>'SECOND']),'error'=>'']];
    $conflict=[];$result=ShippingnetAddressMatcher::calculate($records,$state,ShippingnetAddressSettings::load($pdo),[],static function($e)use(&$conflict):void {$conflict[]=$e;});
    mailSame(['error'=>2],end($conflict)['counts'],'Conflict postprocessing corrects provisional matched counters');
    $queue=new ShippingnetAddressQueue($pdo,$root.'/queue',$root);
    $job=$queue->enqueue('preview','source.csv',7);
    $done=$queue->processNext();
    mailSame('completed',$done['status'],'Queued simulation finishes');mailSame('completed',$done['progress']['phase'],'Completed phase recorded');
    mailSame(4,$done['progress']['processed'],'All rows in durable progress');
    mailSame(end($events)['counts'],$done['progress']['counts'],'Durable final counters match report');
    mailCheck(isset($done['elapsed_seconds'],$done['heartbeat_age_seconds']),'Timing returned by status endpoint payload');
    mailCheck(!isset($done['actor'],$done['decisions'],$done['sha256']),'Private job fields not exposed');
    $path=$root.'/queue/'.$job['id'].'.json';$saved=json_decode(file_get_contents($path),true);
    $saved['status']='running';$saved['started_at']=date('Y-m-d H:i:s',time()-65);unset($saved['finished_at']);$saved['progress']['updated_unix']=time()-40;
    file_put_contents($path,json_encode($saved));$live=$queue->status($job['id']);
    mailCheck($live['elapsed_seconds']>=65 && $live['heartbeat_age_seconds']>=40,'Stalled worker remains running with honest elapsed/last-update ages');
    $saved['status']='failed';file_put_contents($path,json_encode($saved));$retried=$queue->retry($job['id']);
    mailCheck(!isset($retried['progress'],$retried['started_at'],$retried['finished_at']),'Retry clears old progress/timestamps');
    mailSame(0,$queue->status($job['id'])['elapsed_seconds'],'Retry does not inherit old duration');
    $observedPdo=new ShippingnetProgressObservedPdo('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
    foreach ($pdo->query("SELECT sql FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'")->fetchAll(PDO::FETCH_COLUMN) as $schema) $observedPdo->exec($schema);
    $observedQueue=new ShippingnetAddressQueue($observedPdo,$root.'/observed-queue',$root);
    $observedJob=$observedQueue->enqueue('preview','source.csv',7);$liveDuringWork=null;
    $observedPdo->observer=static function(string $sql)use($observedQueue,$observedJob,&$liveDuringWork):void {
        if (str_contains($sql,'SELECT id,main_customer_number,external_customer_id')) $liveDuringWork=$observedQueue->status($observedJob['id']);
    };
    $observedPdo->exec('PRAGMA query_only=ON');$observedQueue->processNext();
    mailSame('running',$liveDuringWork['status'],'Status can be read while worker is still calculating');
    mailSame('loading',$liveDuringWork['progress']['phase'],'Phase published to disk before the actual snapshot query');
    mailSame(4,$liveDuringWork['progress']['total'],'Live state already contains actual CSV row count');
    $pdo->exec('PRAGMA query_only=OFF');
    echo "shippingnet address progress tests passed\n";
} finally {
    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $entry) {$entry->isDir()?rmdir($entry->getPathname()):unlink($entry->getPathname());}rmdir($root);
}
