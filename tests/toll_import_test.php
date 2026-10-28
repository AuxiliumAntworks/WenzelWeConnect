<?php
declare(strict_types=1);
spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'App\\Services\\Toll\\')) {
        require dirname(__DIR__).'/app/Services/Toll/'.substr($class,strlen('App\\Services\\Toll\\')).'.php';
    }
});
use App\Services\Toll\{HtmlDocument, OfficialSourceClient, TariffParser, SourceCatalog, Importer, SnapshotStore};

$count=0;
function check(bool $ok,string $message): void { global $count; $count++; if (!$ok) { throw new RuntimeException($message); } }
function rejects(callable $call,string $message): void { try { $call(); } catch (RuntimeException) { check(true,$message); return; } check(false,$message); }
function fixture(string $name): string {
    $manifest=json_decode(file_get_contents(__DIR__.'/fixtures/toll/manifest.json'),true,512,JSON_THROW_ON_ERROR);
    $body=gzdecode(file_get_contents(__DIR__.'/fixtures/toll/'.$name.'.gz'));
    check(hash('sha256',$body)===$manifest[$name.'.gz']['sha256'],'Fixture integrity '.$name);
    return $body;
}

$sources=SourceCatalog::sources();
$expected=['de'=>[60,'2024-07-01','0.2480'],'at'=>[24,'2026-01-01','0.0587'],'be'=>[132,'2026-07-01','0.1230'],
    'gb'=>[24,'2026-04-01','3.2200'],'nl'=>[48,'2026-09-01','0.2110'],'pl-as'=>[8,'2026-02-01','0.8000'],
    'pl-g'=>[8,'2026-02-01','0.6600'],'tr-1'=>[6,'2026-01-01','59.0000'],'tr-2'=>[6,'2026-07-01','1170.0000'],
    'tr-3'=>[6,'2026-07-01','110.0000'],'tr-4'=>[6,'2026-07-01','1170.0000'],
    'nl-rdw-2026-base'=>[44,'2026-07-01','0.2720'],'nl-rdw-2026-reduced'=>[44,'2026-09-01','0.2110'],
    'nl-rdw-2027'=>[44,'2027-01-01','0.2790']];
$documents=[];
foreach($sources as $id=>$source){
    if(isset($source['url'])) { $documents[$source['url']] ??= fixture((str_starts_with($id,'nl-rdw-') ? 'nl-rdw' : $id).'.html'); }
}
$documents[$sources['pl-as']['index_url']]=fixture('pl.html');
$documents[$sources['tr-1']['index_url']]=fixture('tr-tariffs.html');
foreach(['pl-as','pl-g','tr-1','tr-2','tr-3','tr-4'] as $id){
    $source=$sources[$id];$doc=new HtmlDocument($documents[$source['index_url']]);
    foreach($doc->xpath->query('//a[@href]') as $link){if(preg_match($source['link_pattern'],$link->getAttribute('href'))){
        $url=OfficialSourceClient::resolve($source['index_url'],$link->getAttribute('href'));$documents[$url]=fixture($id.'.pdf');
    }}
}
$requests=0;
$fetch=static function(string $url,array $hosts)use(&$documents,&$requests):array{
    $requests++;if(!isset($documents[$url]))throw new RuntimeException('Missing test document');
    return ['url'=>$url,'body'=>$documents[$url],'sha256'=>hash('sha256',$documents[$url]),'content_type'=>str_ends_with($url,'.pdf')?'application/pdf':'text/html'];
};
$importer=new Importer($fetch);
foreach($sources as $id=>$source){
    $data=$importer->source($source);
    check(count($data['rates'])===$expected[$id][0],$id.' row count');
    check($data['valid_from']===$expected[$id][1],$id.' validity');
    check($data['rates'][0]['amount']===$expected[$id][2],$id.' independently checked sample price');
    check(!$data['calculation_ready'],$id.' must not claim complete route calculation');
    if($id==='nl')check($data['valid_to']==='2026-12-31','NL temporary rates expire');
    if($id==='de')check($data['rates'][41]['amount']==='0.3480','DE Euro 6 heavy truck 34.8 cents');
    if($id==='at')check($data['rates'][14]['amount']==='0.5724','AT truck vs bus separation');
    if($id==='gb')check($data['rates'][11]['amount']==='619.0000','GB annual vs daily separation');
}
check($requests===14,'Only one fetch per shared index and source');

$parser=new TariffParser();
$rdw=$documents[$sources['nl-rdw-2027']['url']];
$periods=['nl-rdw-2026-base'=>['2026-08-31','0.2010','0.0380'],
    'nl-rdw-2026-reduced'=>['2026-12-31','0.1560','0.0300'],
    'nl-rdw-2027'=>['2027-12-31','0.2060','0.0400']];
foreach($periods as $id=>[$end,$euro6,$co2five]){
    $data=$parser->parse($id,$rdw);
    check($data['valid_to']===$end,$id.' exact inclusive expiry');
    $heavy=array_values(array_filter($data['rates'],fn($r)=>$r['dimensions']['weight_band']==='Meer dan 32.000'));
    check($heavy[6]['dimensions']['co2_class']===1&&$heavy[6]['dimensions']['euro_class']==='6'&&$heavy[6]['amount']===$euro6,$id.' heavy Euro 6 calendar rate');
    check($heavy[10]['dimensions']['co2_class']===5&&$heavy[10]['amount']===$co2five,$id.' CO2 class 5 not confused with Euro 5');
}
// Two official publications agree for all 44 common classes; Euro 6+ exists only in Staatscourant.
$legal=$parser->parse('nl',$documents[$sources['nl']['url']])['rates'];
$rdwReduced=$parser->parse('nl-rdw-2026-reduced',$rdw)['rates'];
$legalCommon=array_values(array_filter($legal,fn($r)=>$r['dimensions']['euro_class']!=='6+'));
check(count($legalCommon)===44,'Overlapping classes identified without inventing Euro 6+ RDW rows');
foreach($rdwReduced as $i=>$r){
    check($r['amount']===$legalCommon[$i]['amount']&&$r['dimensions']['co2_class']===$legalCommon[$i]['dimensions']['co2_class']
        &&$r['dimensions']['euro_class']===$legalCommon[$i]['dimensions']['euro_class'],'RDW and legal summary match class '.$i);
}
rejects(fn()=>$parser->parse('nl-rdw-2027',str_replace('Tabellen met bedragen van 2027','Tabellen met bedragen van 2028',$rdw)),'Missing requested year does not fall back to old or future rates');
rejects(fn()=>$parser->parse('nl-rdw-2026-reduced',str_replace('1 september 2026 tot 1 januari 2027','1 september 2026 tot 1 december 2026',$rdw)),'Changed validity interval rejected');
rejects(fn()=>$parser->parse('nl-rdw-2027',str_replace('EURO 6','EURO 7',$rdw)),'Changed Euro column rejected');
rejects(fn()=>$parser->parse('nl-rdw-2027',str_replace('Meer dan 32.000','Meer dan 40.000',$rdw)),'Changed weight band rejected');
rejects(fn()=>$parser->parse('nl-rdw-2027',str_replace('0,206','niet bekend',$rdw)),'Missing future price rejected rather than zeroed');
rejects(fn()=>$parser->parse('nl-rdw-2027',str_replace("bedragen per kilometer in euro's",'bedragen per mijl in dollars',$rdw)),'RDW changed unit rejected');
$rdwDoc=new HtmlDocument($rdw);
$withoutOneTable=$rdwDoc->xpath->query('//table')->item(2);
$withoutOneTable->parentNode->removeChild($withoutOneTable);
rejects(fn()=>$parser->parse('nl-rdw-2027',$withoutOneTable->ownerDocument->saveHTML()),'Partial year table rejected');
$duplicated=new HtmlDocument($rdw);
$duplicateTable=$duplicated->xpath->query('//table')->item(2);
$duplicateTable->parentNode->insertBefore($duplicateTable->cloneNode(true),$duplicateTable);
rejects(fn()=>$parser->parse('nl-rdw-2027',$duplicateTable->ownerDocument->saveHTML()),'Duplicate period table rejected');
$at=$documents[$sources['at']['url']];
rejects(fn()=>$parser->parse('at',str_replace('0,0587','nicht verfügbar',$at)),'Bad prices rejected rather than zeroed');
rejects(fn()=>$parser->parse('at',str_replace('gültig ab','aktuell',$at)),'Missing validity rejected');
rejects(fn()=>$parser->parse('at','<html>Service unavailable</html>'),'Unavailable source not empty success');
$de=$documents[$sources['de']['url']];
rejects(fn()=>$parser->parse('de',str_replace('24,8','24,9',$de)),'Incorrect DE sum rejected');
rejects(fn()=>$parser->parse('gb',str_replace('Euro 6 vehicles','Unknown class',$documents[$sources['gb']['url']])),'Unknown heading rejected');
rejects(fn()=>$parser->parse('gb',str_replace('£','$',$documents[$sources['gb']['url']])),'Changed currency rejected');
rejects(fn()=>TariffParser::amount('-1'),'Negative price rejected');
rejects(fn()=>TariffParser::amount('1,000.50'),'Ambiguous number rejected');
check(TariffParser::amount('34,8',100)==='0.3480','Exact cents conversion');
foreach(['http://www.gov.uk/test','https://www.gov.uk.evil.test/','https://www.gov.uk@evil.test/','https://www.gov.uk:444/','file:///etc/passwd','https://127.0.0.1/'] as $url){
    rejects(fn()=>OfficialSourceClient::validateUrl($url,['www.gov.uk']),'SSRF URL blocked');
}
rejects(fn()=>new HtmlDocument('<!ENTITY x SYSTEM "file:///etc/passwd">'),'Entity declarations rejected');
rejects(fn()=>new HtmlDocument(str_repeat('x',OfficialSourceClient::MAX_BYTES+1)),'Oversized body rejected');

$dir=realpath(sys_get_temp_dir()).'/weconnect-toll-test-'.bin2hex(random_bytes(6));
$store=new SnapshotStore($dir);
rejects(fn()=>new SnapshotStore($dir),'Concurrent run cannot acquire lock');
$report=(new Importer($fetch))->run($sources,$store);
check($report['ok'],'Whole fixture import passes');
check($report['http_requests']===14,'Run request deduplication');
check(count(glob($dir.'/versions/*.json'))===14,'One immutable version per source');
$report=(new Importer($fetch))->run($sources,$store);
check($report['ok']&&count(array_filter($report['sources'],fn($r)=>$r['status']==='unchanged'))===14,'Repeated import is idempotent');
check(count(glob($dir.'/versions/*.json'))===14,'Repeated import does not duplicate versions');
$pointer=file_get_contents($dir.'/latest/at.json');
$documents[$sources['at']['url']]='<html>broken</html>';
$report=(new Importer($fetch))->run(['at'=>$sources['at']],$store);
check(!$report['ok'],'Broken source causes unsuccessful run');
check(file_get_contents($dir.'/latest/at.json')===$pointer,'Broken source preserves previous pointer byte for byte');
$state=json_decode(file_get_contents($dir.'/source-state.json'),true);
check($state['at']['status']==='error'&&$state['de']['status']==='unchanged','Partial run preserves other source states and marks failure');
$documents[$sources['at']['url']]=str_replace('0,0587','0,0588',$at);
$report=(new Importer($fetch))->run(['at'=>$sources['at']],$store);
check($report['ok']&&$report['sources']['at']['status']==='imported','Changed official rate creates new version');
check(count(glob($dir.'/versions/*.json'))===15,'Historical rates retained');
// A malicious link injected into an otherwise trusted index must not be followed.
$documents[$sources['pl-as']['index_url']]='<a href="https://evil.test/a-i-s-en-01022026.pdf">Read</a>';
$report=(new Importer($fetch))->run(['pl-as'=>$sources['pl-as']]);
check(!$report['ok'],'External document host rejected');
check(SourceCatalog::coverage()['FR']['status']==='not_implemented','Missing country never reported toll-free');
$failedRequests=0;
$failed=(new Importer(static function()use(&$failedRequests):array{$failedRequests++;throw new RuntimeException('Source offline');}))->run(array_intersect_key($sources,array_flip(['tr-1','tr-2','tr-3','tr-4'])));
check(!$failed['ok']&&$failedRequests===1&&$failed['http_requests']===1,'Shared offline index is fetched only once per run');
unset($store);
$iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
foreach($iterator as $file){$file->isDir()?rmdir($file->getPathname()):unlink($file->getPathname());}rmdir($dir);
echo "OK: $count checks; official HTML/PDF fixtures, import persistence, repeatability, failures and source restrictions.\n";
