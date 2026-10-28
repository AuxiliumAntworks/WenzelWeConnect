<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
use App\Services\{EuropeanHolidaySourceSettings as Sources, EuropeanHolidaySourceValidationException, EuropeanHolidayVerificationService, EuropeanHolidayAiService, AiSettingsService, AiRecognitionCatalog, AiRequestLogService};
function sourceCheck(bool $ok,string $message):void { if (!$ok) throw new RuntimeException($message); }
$defaults=Sources::defaults();
sourceCheck(Sources::validate($defaults)===$defaults && count($defaults)===32,'Default country registry');
foreach (['http://oesterreich.gv.at/','https://oesterreich.gv.at.evil.example/','https://gov.uk/','https://127.0.0.1/','https://user@oesterreich.gv.at/','https://oesterreich.gv.at:443/','https://oesterreich.gv.at/#x','https://oesterreich.gv.at/a/../b','https://oesterreich.gv.at/a/%2e%2e/b','https://oesterreich.gv.at/a%2fb','https://oesterreich.gv.at/%252e%252e/b'] as $bad) {
 try { Sources::validate(array_replace($defaults,['AT'=>[$bad]])); throw new LogicException('Invalid URL accepted: '.$bad); }
 catch (EuropeanHolidaySourceValidationException $e) { sourceCheck(isset($e->errors['AT'][0]),'Field error missing'); }
}
foreach ([null,[],array_diff_key($defaults,['AT'=>true]),array_replace($defaults,['AT'=>array_fill(0,9,'')]) ] as $bad) {
 try { Sources::validate($bad); throw new LogicException('Incomplete/truncated form accepted'); } catch (EuropeanHolidaySourceValidationException) {}
}
$custom=$defaults;$custom['AT']=['https://www.oesterreich.gv.at/en/holidays'];$custom['BE']=[];
sourceCheck(Sources::allows($custom,'AT','https://www.oesterreich.gv.at/en/holidays/2029'),'Child URL rejected');
foreach (['https://www.oesterreich.gv.at/en/holidays-other','https://www.oesterreich.gv.at/en/holidays/../other','https://www.oesterreich.gv.at/en/holidays/%2e%2e/other','https://www.oesterreich.gv.at/en/holidays/%252e%252e/other','https://www.oesterreich.gv.at/en/holidays/a%2fb','https://ris.bka.gv.at/'] as $bad) sourceCheck(!Sources::allows($custom,'AT',$bad),'Configured path/host bypass: '.$bad);
$fetches=0;
$verifier=new EuropeanHolidayVerificationService(function()use(&$fetches):string{$fetches++;return '';},$custom);
$result=$verifier->verify('AT',[['date'=>'2029-01-01','provider_name'=>'New Year','source_url'=>'https://ris.bka.gv.at/']],['rows'=>[['date'=>'2029-01-01','provider_name'=>'New Year']]]);
sourceCheck($result['rejected']===1 && $fetches===0,'Disallowed source fetched');
$called=0;$ai=new EuropeanHolidayAiService(function(array $payload)use(&$called):array{
 $called++;$input=json_decode($payload['input'],true);sourceCheck($input['official_urls']===['https://www.oesterreich.gv.at/en/holidays'] && $input['official_domains']===['www.oesterreich.gv.at'],'Configured research sources lost');
 return ['status'=>'completed','output'=>[['type'=>'web_search_call','status'=>'completed','action'=>['sources'=>[]]],['type'=>'message','content'=>[['type'=>'output_text','text'=>json_encode(['country'=>'AT','year'=>2029,'complete'=>false,'holidays'=>[]])]]]]];
},new AiRequestLogService(static function():void{}));
$config=['enabled'=>true,'api_key'=>'synthetic','model'=>'gpt-4.1-mini','official_sources'=>$custom];
$ai->research('AT',2029,[],$config);sourceCheck($called===1,'Research missing');
sourceCheck($ai->research('BE',2029,[],$config)===[] && $called===1,'Empty sources must prevent AI calls');
$pdo=new PDO('sqlite::memory:');$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE offer_settings (setting_key TEXT PRIMARY KEY, setting_value TEXT, setting_type TEXT, label TEXT, description TEXT, is_active INTEGER, created_at TEXT, updated_at TEXT)');
(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
$_ENV['APP_KEY']=str_repeat('synthetic-',4);
$service=new AiSettingsService($pdo);
function sourceForm(AiSettingsService $service):array {
 $data=$service->data();$profiles=$data['recognitions'];
 foreach ($profiles as &$profile) { foreach ($profile as &$value) { if(is_bool($value))$value=$value?'1':''; } unset($value); } unset($profile);
 return ['revision'=>$data['revision'],'enabled'=>'1','recognition_settings_present'=>'1','holiday_sources_present'=>'1','recognitions'=>$profiles,'key_action'=>'keep'];
}
$input=sourceForm($service);$input['recognitions']['european_holidays']['official_sources']=$custom;$service->save($input);
sourceCheck((new AiSettingsService($pdo))->runtime('european_holidays')['official_sources']===$custom,'Save and reload lost sources');
$before=$pdo->query('SELECT setting_value FROM offer_settings')->fetchColumn();
$invalid=sourceForm($service);$invalid['recognitions']['european_holidays']['official_sources']['AT']=['https://evil.example/'];
try { $service->save($invalid);throw new LogicException('Bad sources saved'); }catch(EuropeanHolidaySourceValidationException){}
sourceCheck($before===$pdo->query('SELECT setting_value FROM offer_settings')->fetchColumn(),'Invalid input changed settings');
$restored=AiSettingsService::formValues($service->data(),$invalid);
sourceCheck($restored['recognitions']['european_holidays']['official_sources']['AT']===['https://evil.example/'],'Invalid field value not preserved');
$old=sourceForm($service);unset($old['holiday_sources_present'],$old['recognitions']['european_holidays']['official_sources']);$service->save($old);
sourceCheck($service->runtime('european_holidays')['official_sources']===$custom,'Older form reset sources');
$old=sourceForm($service);unset($old['holiday_sources_present'],$old['recognitions']['european_holidays']);$service->save($old);
sourceCheck($service->runtime('european_holidays')['official_sources']===$custom,'Older form lost holiday profile');
$version=sourceForm($service);$version['instruction_action']='create:european_holidays';$version['recognitions']['european_holidays']['instructions']='Synthetische Anweisung';
$created=$service->instructionVersion($version);
$service->instructionVersion(['revision'=>$service->data()['revision'],'instruction_action'=>'activate:european_holidays','selected_versions'=>['european_holidays'=>$created['version']]]);
sourceCheck($service->runtime('european_holidays')['official_sources']===$custom,'Activating instruction version reset source settings');
try {$service->save($input);throw new LogicException('Stale settings overwritten');}catch(RuntimeException){}
$empty=sourceForm($service);$empty['recognitions']['european_holidays']['official_sources']['AT']=array_fill(0,8,'');$service->save($empty);
sourceCheck($service->runtime('european_holidays')['official_sources']['AT']===[],'Clearing country sources failed');
echo "PASS: 32 countries, URL/path guards, pre-fetch rejection, research payload, empty sources, save/reload, invalid/stale writes, old forms and instruction versions.\n";
