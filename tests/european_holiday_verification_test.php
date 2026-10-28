<?php
declare(strict_types=1);
spl_autoload_register(static function(string $c):void{if(str_starts_with($c,'App\\'))require dirname(__DIR__).'/app/'.str_replace('\\','/',substr($c,4)).'.php';});
use App\Services\EuropeanHolidayVerificationService as Verify;
function check(bool $ok,string $m):void{if(!$ok)throw new RuntimeException($m);}
$calendar=['url'=>'https://nagerholidays.com/api/v4/Holidays/GB/2029','sha256'=>'synthetic','rows'=>[['date'=>'2029-01-01','provider_name'=>"New Year's Day"]]];
$row=['date'=>'2029-01-01','name'=>'Ungeprüfter KI-Name','existing_id'=>0,'provider_name'=>"New Year's Day",'official_name'=>"New Year's Day",'date_text'=>'2029-01-01','evidence_quote'=>"New Year's Day 2029-01-01",'source_url'=>'https://www.gov.uk/bank-holidays.json'];
$calls=0;$verify=new Verify(static function($url)use(&$calls):string{$calls++;return json_encode(['title'=>'New Year’s Day','date'=>'2029-01-01']);});
$r=$verify->verify('GB',[$row],$calendar);check(count($r['rows'])===1&&$r['rows'][0]['name']==="New Year's Day",'Independent source controls new name');check(strlen($r['rows'][0]['primary_sha256'])===64,'Evidence hash');
foreach([['date'=>'2029-01-02'],['provider_name'=>'Regional Day'],['date_text'=>'2030-01-01'],['evidence_quote'=>"Invented New Year's Day 2029-01-01"],['source_url'=>'https://gov.uk.evil.example/day'],['source_url'=>'https://user@gov.uk/day'],['source_url'=>'http://gov.uk/day'],['source_url'=>'https://127.0.0.1/day'],['source_url'=>'https://gov.uk:8443/day'],['source_url'=>'https://example.com/day']] as $change){$r=$verify->verify('GB',[$change+$row],$calendar);check($r['rows']===[],'Unverified row imported: '.json_encode($change));}
check($verify->verify('AT',[$row],$calendar)['rows']===[],'Country-specific primary source');
$before=$calls;$verify->verify('GB',[$row,$row],$calendar);check($calls===$before+1,'Primary page fetched once per job');
$failed=new Verify(static function():string{throw new RuntimeException('unavailable');});check($failed->verify('GB',[$row],$calendar)['rows']===[],'Unavailable source cannot import');
$provider=new Verify(static fn():string=>json_encode([
 ['countryCode'=>'AT','date'=>'2029-01-01','name'=>'National','nationalHoliday'=>true,'subdivisionCodes'=>null,'holidayTypes'=>['Public']],
 ['countryCode'=>'AT','date'=>'2029-01-02','name'=>'Regional','nationalHoliday'=>false,'subdivisionCodes'=>['AT-9'],'holidayTypes'=>['Public']],
 ['countryCode'=>'AT','date'=>'2029-01-03','name'=>'Bank only','nationalHoliday'=>true,'subdivisionCodes'=>null,'holidayTypes'=>['Bank']],
 ['countryCode'=>'AT','date'=>'2029-01-04','name'=>'Inconsistent scope','nationalHoliday'=>true,'subdivisionCodes'=>['AT-9'],'holidayTypes'=>['Public']],
]));check(count($provider->calendar('AT',2029)['rows'])===1,'Only nationwide Public without subdivisions');
foreach ([
 json_encode([['title'=>"New Year's Day",'date'=>'2029-01-02'],['title'=>'Other event','date'=>'2029-01-01']]),
 "<p>New Year's Day</p><p>2029-01-01</p>",
 "<p>New Year's Day 2029-01-01 is not a public holiday</p>",
 "<p>New Year's Day 2029-01-01 is incorrect; correct date 2029-01-02</p>",
] as $badSource) {
 $split=new Verify(static fn():string=>$badSource);
 check($split->verify('GB',[$row],$calendar)['rows']===[],'Unrelated records or conflicting dates cannot prove a holiday');
}
check($verify->verify('GB',[['existing_id'=>7,'name'=>'Invented existing name']+$row],$calendar)['rows']===[],'No misleading source on unrelated existing name');
echo "PASS: independent dates/names/scope, retrieved primary quote, year, country, unavailable source, invented quote, URL/host restrictions, response hash, bounded deduplicated retrieval\n";
