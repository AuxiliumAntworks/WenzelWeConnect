<?php
declare(strict_types=1);
spl_autoload_register(static function(string $c):void{if(str_starts_with($c,'App\\'))require dirname(__DIR__).'/app/'.str_replace('\\','/',substr($c,4)).'.php';});
use App\Services\{EuropeanHolidayAiService as AI, EuropeanHolidayRefreshService as Refresh, AiRequestLogService};
function check(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
function response(array $changes=[]):array{
 $data=$changes+['country'=>'AT','year'=>2029,'complete'=>true,'holidays'=>[['date'=>'2029-01-01','name'=>'Neujahr','source_url'=>'https://www.oesterreich.gv.at/feiertage','existing_id'=>0,'provider_name'=>"New Year's Day",'official_name'=>"New Year's Day",'date_text'=>'2029-01-01','evidence_quote'=>"New Year's Day 2029-01-01"]]];
 return ['status'=>'completed','output'=>[['type'=>'web_search_call','status'=>'completed','action'=>['sources'=>[['url'=>'https://www.oesterreich.gv.at/feiertage']]]],['type'=>'message','content'=>[['type'=>'output_text','text'=>json_encode($data)]]]]];
}
function rejected(array $r,array $existing=[]):void{try{AI::validate($r,'AT',2029,$existing);}catch(RuntimeException){return;}throw new RuntimeException('Invalid response accepted');}
check(Refresh::years(new DateTimeImmutable('2026-10-27'))===[2026,2027,2028,2029],'Four calendar years');
check(Refresh::years(new DateTimeImmutable('2026-12-31 23:30:00 UTC'))===[2027,2028,2029,2030],'Vienna year boundary');
check(count(AI::validate(response(),'AT',2029,[]))===1,'Valid result');
foreach([['complete'=>'false'],['country'=>'DE'],['year'=>2028]] as $change)rejected(response($change));
$valid=['date'=>'2029-01-01','name'=>'Neujahr','source_url'=>'https://www.oesterreich.gv.at/feiertage','existing_id'=>0,'provider_name'=>"New Year's Day",'official_name'=>"New Year's Day",'date_text'=>'2029-01-01','evidence_quote'=>"New Year's Day 2029-01-01"];
foreach([['date'=>'2029-02-29'],['date'=>'2028-01-01'],['name'=>'<script>bad</script>'],['source_url'=>'https://invented.example/day'],['source_url'=>'javascript:alert(1)'],['existing_id'=>99]] as $change)rejected(response(['holidays'=>[$change+$valid]]));
rejected(response(['holidays'=>[$valid,$valid]]));$r=response();$r['status']='incomplete';rejected($r);$r=response();array_shift($r['output']);rejected($r);
$tracking=response();$tracking['output'][0]['action']['sources'][0]['url'].='?utm_source=openai';
check(count(AI::validate($tracking,'AT',2029,[]))===1,'OpenAI attribution parameter does not invalidate the same official page');
$tracking['output'][0]['action']['sources'][0]['url']='https://www.oesterreich.gv.at/feiertage?year=2028&utm_source=openai';rejected($tracking);
$tracking['output'][0]['action']['sources'][0]['url']='https://www.oesterreich.gv.at/feiertage?utm_source=other';rejected($tracking);
$existing=[['id'=>12,'holiday_date'=>'2029-01-01','holiday_name'=>'Neujahr','is_active'=>0]];
rejected(response(),$existing);
check(count(AI::validate(response(['holidays'=>[['existing_id'=>12]+$valid]]),'AT',2029,$existing))===1,'Stable existing identity');
$log=[];$service=new AI(function($payload,$key,$url):array{check($payload['store']===false&&$payload['tool_choice']==='required','Research required');check($payload['include']===['web_search_call.action.sources'],'Source evidence');check(!str_contains($payload['input'],'api_key'),'No secrets in prompt');check($payload['max_tool_calls']===5,'Bounded searches');check(!isset($payload['tools'][0]['filters']),'gpt-4.1-mini must not send unsupported filters');check(json_decode($payload['input'],true)['official_domains']===App\Services\EuropeanHolidayVerificationService::domains('AT'),'Official domain instructions remain');return response();},new AiRequestLogService(function($row)use(&$log):void{$log[]=$row;}));
$service->research('AT',2029,[],['enabled'=>true,'api_key'=>'synthetic','model'=>'gpt-4.1-mini']);check($log[0]['operation']==='european_holidays'&&$log[0]['status']==='success','Metadata audit');
$other=new AI(function($payload):array{check($payload['tools'][0]['filters']['allowed_domains']===App\Services\EuropeanHolidayVerificationService::domains('AT'),'Other models retain tool-side filters');return response();},new AiRequestLogService(static function(array $row):void{}));
$other->research('AT',2029,[],['enabled'=>true,'api_key'=>'synthetic','model'=>'gpt-5.4-mini']);
echo "PASS: year rollover, source/response/date/name/identity validation, duplicates, incomplete/refusal paths, bounded payload, metadata logging\n";
