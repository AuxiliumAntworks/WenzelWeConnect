<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
use App\Services\{OfferAddressAiService as Service, AiRequestLogService, AiSettingsService, AiRecognitionCatalog};
function check(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
function fails(callable $call, int $code): void { try {$call();} catch (Throwable $e) {check($e->getCode()===$code, 'Unexpected failure: '.$e->getMessage());return;} throw new RuntimeException('Expected failure'); }
$settings=['enabled'=>true,'model'=>'synthetic-model','api_key'=>'synthetic-key','api_region'=>'eu','instructions'=>'','additional_instructions'=>'Keep suffixes'];
$reply=static fn($data)=>['status'=>'completed','output'=>[['type'=>'message','content'=>[['type'=>'output_text','text'=>json_encode($data)]]]]];
$address=['name'=>'Muster & Söhne','street'=>'Musterstraße 12a','country'=>'DE','zip'=>'01234','city'=>'Musterstadt'];
$logs=[];$logger=new AiRequestLogService(static function($row)use(&$logs){$logs[]=$row;});
$calls=0;
$transport=static function($payload,$key,$url)use(&$calls,$reply,$address){
 $calls++;
 check($url==='https://eu.api.openai.com/v1/responses' && $key==='synthetic-key','Region/key');
 check($payload['store']===false && $payload['text']['format']['strict']===true,'Strict nonpersistent request');
 check($payload['input']===[['role'=>'user','content'=>'SYNTHETIC_ADDRESS_TEXT']],'Only explicit text');
 check($payload['text']['format']['schema']['required']===Service::FIELDS,'Schema');
 check(str_contains($payload['instructions'],'Datenquelle') && str_contains($payload['instructions'],'Keep suffixes'),'Instructions');
 return $reply($address);
};
$service=new Service($transport,$settings,$logger);
check($service->extract(' SYNTHETIC_ADDRESS_TEXT ')===$address,'Extract address');
check($calls===1 && $logs[0]['operation']==='offer_address','Log operation');
check(!str_contains(json_encode($logs),'SYNTHETIC_ADDRESS_TEXT') && !str_contains(json_encode($logs),'synthetic-key') && !str_contains(json_encode($logs),'Musterstraße'),'No content or secrets in logs');
foreach (['',str_repeat('a',12001),"\xff"] as $text) fails(fn()=>$service->extract($text),0);
check($calls===1,'Invalid text called provider');
fails(fn()=>(new Service($transport,array_replace($settings,['enabled'=>false]),$logger))->extract('Text'),503);
fails(fn()=>(new Service($transport,array_replace($settings,['api_region'=>'bad']),$logger))->extract('Text'),0);
foreach ([['status'=>'incomplete'],['status'=>'completed','output'=>[]],$reply(['name'=>'x']),$reply($address+['id'=>42]),$reply(array_replace($address,['zip'=>1234])),$reply(array_replace($address,['street'=>str_repeat('x',256)])),$reply(array_replace($address,['country'=>'Germany']))] as $bad) {
 fails(fn()=>(new Service(static fn()=>$bad,$settings,$logger))->extract('Text'),502);
}
$empty=array_fill_keys(Service::FIELDS,'');
check((new Service(static fn()=>$reply($empty),$settings,$logger))->extract('Ambiguous')===$empty,'Unknown remains empty');
// Independent profile uses the existing settings store and survives older settings forms.
$pdo=new PDO('sqlite::memory:');$pdo->exec('CREATE TABLE offer_settings(setting_key TEXT PRIMARY KEY,setting_value TEXT,setting_type TEXT,label TEXT,description TEXT,is_active INTEGER,created_at TEXT,updated_at TEXT)');
(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
$_ENV['CONTACT_SIGNATURE_OPENAI_API_KEY']='synthetic-key';
$_ENV['CONTACT_SIGNATURE_AI_ENABLED']='1';
$config=new AiSettingsService($pdo);$data=$config->data();
check(isset($data['recognitions']['offer_address']),'Profile missing');
check(isset(AiRecognitionCatalog::instructions($data['recognitions'])['offer_address']),'Settings instructions missing');
$profiles=[];foreach($data['recognitions'] as $id=>$profile){$profiles[$id]=['enabled'=>'1','model'=>$profile['model']];}
$profiles['offer_address']=['enabled'=>'1','model'=>'address-model','instructions'=>'ADDRESS_ONLY'];
$config->save(['revision'=>$data['revision'],'enabled'=>'1','key_action'=>'keep','recognition_settings_present'=>'1','recognitions'=>$profiles]);
check($config->runtime('offer_address')['model']==='address-model','Profile not persisted');
check($config->runtime('offer_address')['instructions']==='ADDRESS_ONLY','Instructions lost');
check($config->runtime('contact_signature')['instructions']==='','Profile contaminated');
$old=$profiles;unset($old['offer_address']);$config->save(['revision'=>$config->data()['revision'],'enabled'=>'1','key_action'=>'keep','recognition_settings_present'=>'1','recognitions'=>$old]);
check($config->runtime('offer_address')['instructions']==='ADDRESS_ONLY','Older open form changed address profile');
echo "Address AI service: extraction, malformed responses, limits, region, privacy and independent settings passed.\n";
