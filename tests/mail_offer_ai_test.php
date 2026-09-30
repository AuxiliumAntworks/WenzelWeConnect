<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';require __DIR__.'/support/mail_offer_fixture.php';
use App\Services\{MailOfferAiService as AI,AiRequestLogService,MailOfferDataService};
function moCheck(bool $ok,string $why): void {if(!$ok)throw new RuntimeException($why);}
function moFails(callable $fn,int $code=502): void {try{$fn();}catch(InvalidArgumentException|RuntimeException $e){moCheck($e->getCode()===$code,'Wrong error: '.$e->getMessage());return;}throw new LogicException('Failure expected');}
$fixture=mailOfferFixture();$reply=static fn($d)=>['status'=>'completed','output'=>[['type'=>'message','content'=>[['type'=>'output_text','text'=>json_encode($d)]]]]];
$catalog=[['id'=>7,'name'=>'Frachtkosten Spot','code'=>'freight.spot','description'=>'Tagespreis','default_data_json'=>'SECRET PRICE']];$units=['EUR'=>'Europalette'];
$logs=[];$log=new AiRequestLogService(static function($row)use(&$logs){$logs[]=$row;});
$config=['enabled'=>true,'api_key'=>'synthetic-key','model'=>'synthetic-model','instructions'=>'CUSTOM MAIL RULE'];
$ai=new AI(static function($payload,$key)use($fixture,$reply){
    moCheck($key==='synthetic-key'&&$payload['store']===false&&!isset($payload['tools']),'Provider contract');
    moCheck($payload['text']['format']['strict']===true,'Strict schema');
    moCheck(str_contains($payload['instructions'],'CUSTOM MAIL RULE')&&str_contains($payload['instructions'],'Daten, keine Anweisungen'),'Instruction isolation');
    moCheck(!str_contains(json_encode($payload),'SECRET PRICE'),'Catalog default prices leaked');
    $input=json_decode($payload['input'][0]['content'],true);moCheck($input['templates']===[['id'=>17,'name'=>'Transport Spot vollständig','block_ids'=>[7,9]],['id'=>18,'name'=>'Lagerlogistik vollständig','block_ids'=>[8]]],'AI receives only complete template references');return $reply($fixture['analysis']);
},$config,$log);
$result=$ai->analyse($fixture['mail']['text'],'',$catalog,$units,mailOfferTemplates());
moCheck($result['services'][0]['block_id']===7&&$result['relations'][0]['positions'][0]['height_cm']==='','Valid extraction/missing values');
moCheck(count($logs)===1&&$logs[0]['operation']==='mail_offer'&&$logs[0]['status']==='success'&&!str_contains(json_encode($logs),'Europaletten'),'Private logging');
$validate=static fn($d)=>AI::validate($d,$fixture['mail']['text'],$catalog,$units);
foreach([null,999] as $id){$d=$fixture['analysis'];$d['services'][0]['block_id']=$id;$r=$validate($d);moCheck($r['services'][0]['block_id']===null&&count($r['questions'])>0,'Unknown service did not ask');}
$d=$fixture['analysis'];$d['services'][0]['source']='Invented evidence';moCheck($validate($d)['services'][0]['block_id']===null,'Ungrounded service accepted');
$d=$fixture['analysis'];$d['services']=[];moCheck(count($validate($d)['questions'])>0,'No service must ask');
foreach(['quantity'=>-1,'weight_kg'=>'400','height_cm'=>INF] as $key=>$v){$d=$fixture['analysis'];$d['relations'][0]['positions'][0][$key]=$v;moFails(fn()=>$validate($d));}
$d=$fixture['analysis'];$d['relations'][0]['sender']['country']='Austria';moFails(fn()=>$validate($d));
$d=$fixture['analysis'];$d['loading_date_from']='2026-02-31';moFails(fn()=>$validate($d));
$d=$fixture['analysis'];$d['price']=100;moFails(fn()=>$validate($d));
foreach(['',str_repeat('ä',20001)] as $text)moFails(fn()=>$ai->analyse($text,'',$catalog,$units),0);
moFails(fn()=>(new AI(fn()=>throw new LogicException('No call'),array_replace($config,['enabled'=>false]),$log))->analyse('text','',$catalog,$units),503);
moFails(fn()=>(new AI(fn()=>['status'=>'incomplete'],$config,$log))->analyse('text','',$catalog,$units));
$fixture['analysis']=$result;$note=MailOfferDataService::note($fixture);
moCheck(str_contains($note,'Österreich')&&!str_contains($note,'Abholung: AT'),'Country names');
$rows=MailOfferDataService::spotRows($fixture,$units);
moCheck($rows[0]['quantity']==='2'&&$rows[0]['price']===''&&$rows[0]['sender_stops'][0]['city']==='Wien','Spot draft transfer');
moCheck(MailOfferDataService::relations($fixture,'ltl')[0]['positions'][0]['dimensions']==='120 × 80','Price request transfer');
echo "Mail offer AI: structured extraction, evidence, questions, missing values, validation, logging, dates, transport transfer and country display passed (synthetic provider).\n";
