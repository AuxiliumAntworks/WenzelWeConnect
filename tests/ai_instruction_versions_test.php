<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
use App\Services\{AiSettingsService,AiRecognitionCatalog};
function versionCheck(bool $ok,string $message): void {if(!$ok)throw new RuntimeException($message);}
function versionFails(callable $fn): void {try{$fn();}catch(RuntimeException){return;}throw new LogicException('Expected failure');}
$pdo=new PDO('sqlite::memory:');$pdo->exec('CREATE TABLE offer_settings(setting_key TEXT PRIMARY KEY,setting_value TEXT,setting_type TEXT,label TEXT,description TEXT,is_active INT,created_at TEXT,updated_at TEXT)');
$_ENV['CONTACT_SIGNATURE_AI_ENABLED']='1';$_ENV['CONTACT_SIGNATURE_OPENAI_API_KEY']='sk-synthetic-secret';
$service=new AiSettingsService($pdo);
$original=$service->runtime('offer_loading');
$create=['revision'=>$service->data()['revision'],'instruction_action'=>'create:offer_loading','version_names'=>['offer_loading'=>'Lademeter deutlicher'],'recognitions'=>['offer_loading'=>['additional_instructions'=>'LDM_VERSION_2','instructions'=>'EIGENE LADEMITTELANWEISUNG','model'=>'do-not-change','use_customer_addresses'=>'','enabled'=>'']],'api_key'=>'must-not-store','key_action'=>'replace'];
$result=$service->instructionVersion($create);
versionCheck($result['version']===2,'Missing automatic original snapshot');
$data=$service->data();$history=$data['instruction_versions']['offer_loading'];
versionCheck(count($history)===2 && $data['active_instruction_versions']['offer_loading']===1,'Draft activated unexpectedly');
versionCheck($original===$service->runtime('offer_loading'),'Draft changed model/key/activation/context/runtime');
versionCheck(!str_contains(json_encode($history),'must-not-store')&&!str_contains(json_encode($history),'synthetic-secret'),'Secret in version history');
versionCheck(str_contains($history[1]['instructions'],'LDM_VERSION_2'),'Snapshot lacks instructions');
versionFails(fn()=>$service->instructionVersion($create)); // stale revision
$activate=['revision'=>$data['revision'],'instruction_action'=>'activate:offer_loading','selected_versions'=>['offer_loading'=>'2']];
$service->instructionVersion($activate);
versionCheck($service->runtime('offer_loading')['additional_instructions']==='LDM_VERSION_2','Version not activated');
$effective=App\Services\OfferLoadingImportAiService::instructions($service->runtime('offer_loading'));
versionCheck(str_contains($effective,'EIGENE LADEMITTELANWEISUNG') && str_contains($effective,'Verbindliche technische Vorgaben'),'Edited full instruction missing or lost mandatory validation rules');
versionCheck($service->runtime('contact_signature')['additional_instructions']==='','Cross-feature activation');
versionCheck($service->data()['instruction_versions']['offer_loading']===$history,'Activation mutated snapshots');
$activate['revision']=$service->data()['revision'];$activate['selected_versions']['offer_loading']='1';$service->instructionVersion($activate);
versionCheck($service->runtime('offer_loading')===$original,'Rollback changed unrelated settings');
$create['revision']=$service->data()['revision'];$create['version_names']['offer_loading']='Third';$create['recognitions']['offer_loading']['additional_instructions']='LDM_VERSION_3';$service->instructionVersion($create);
versionCheck(count($service->data()['instruction_versions']['offer_loading'])===3,'Version overwritten');
$active=$service->data();$profiles=[];
foreach($active['recognitions'] as $id=>$profile){$profiles[$id]=[];foreach($profile as $field=>$value){if(is_bool($value)){if($value)$profiles[$id][$field]='1';}else{$profiles[$id][$field]=$value;}}}
$profiles['offer_loading']['additional_instructions']='LDM_VERSION_4';
$save=['revision'=>$active['revision'],'recognition_settings_present'=>'1','enabled'=>'1','key_action'=>'keep','recognitions'=>$profiles];$service->save($save);
versionCheck($service->data()['active_instruction_versions']['offer_loading']===4,'Normal rule save was not versioned');
versionCheck(array_slice($service->data()['instruction_versions']['offer_loading'],0,2)===$history,'Normal save mutated history');
$save['revision']=$service->data()['revision'];$save['recognitions']['offer_loading']['model']='different-model';$service->save($save);
versionCheck(count($service->data()['instruction_versions']['offer_loading'])===4,'Model change made an instruction version');
$before=$pdo->query('SELECT setting_value FROM offer_settings')->fetchColumn();
foreach ([['instruction_action'=>'activate:contact_signature','selected_versions'=>['contact_signature'=>'2']],['instruction_action'=>'activate:offer_loading','selected_versions'=>['offer_loading'=>999]],['instruction_action'=>'create:unknown'],['version_names'=>['offer_loading'=>str_repeat('a',121)]],['version_names'=>['offer_loading'=>[]]]] as $change){
 $bad=array_replace($create,['revision'=>$service->data()['revision']],$change);versionFails(fn()=>$service->instructionVersion($bad));versionCheck($before===$pdo->query('SELECT setting_value FROM offer_settings')->fetchColumn(),'Invalid version request changed data');
}
$signature=['revision'=>$service->data()['revision'],'instruction_action'=>'create:contact_signature','recognitions'=>['contact_signature'=>['additional_instructions'=>'SIGNATURE_V2']]];
$service->instructionVersion($signature);$service->instructionVersion(['revision'=>$service->data()['revision'],'instruction_action'=>'activate:contact_signature','selected_versions'=>['contact_signature'=>'2']]);
versionCheck(!$service->runtime('contact_signature')['infer_salutation']&&!$service->runtime('contact_signature')['normalize_phone'],'Signature options not versioned');
versionCheck($service->runtime('offer_loading')['additional_instructions']==='LDM_VERSION_4','Signature version changed loading rules');
echo "Instruction versions: inactive creation, immutable snapshots, activation/rollback, isolation, legacy baseline, validation and stale writes passed.\n";
