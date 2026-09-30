<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
use App\Services\{AiSettingsService,AiRecognitionCatalog,ContactSignatureAiService,AiRequestLogService};
function editCheck(bool $ok,string $message): void {if(!$ok)throw new RuntimeException($message);}
$pdo=new PDO('sqlite::memory:');$pdo->exec('CREATE TABLE offer_settings(setting_key TEXT PRIMARY KEY,setting_value TEXT,setting_type TEXT,label TEXT,description TEXT,is_active INT,created_at TEXT,updated_at TEXT)');
(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
$_ENV['CONTACT_SIGNATURE_AI_ENABLED']='1';$_ENV['CONTACT_SIGNATURE_OPENAI_API_KEY']='synthetic';
$service=new AiSettingsService($pdo);
$form=static function()use($service):array{
    $data=$service->data();$profiles=[];
    foreach($data['recognitions'] as $id=>$profile){
        foreach($profile as $field=>$value){if(is_bool($value)){if($value)$profiles[$id][$field]='1';}else{$profiles[$id][$field]=$value;}}
        $definition=AiRecognitionCatalog::all()[$id];$profiles[$id]['instructions']=$definition['service']::editableInstructions($profile);
    }
    return ['revision'=>$data['revision'],'enabled'=>'1','recognition_settings_present'=>'1','key_action'=>'keep','recognitions'=>$profiles];
};
$input=$form();unset($input['recognitions']['contact_signature']['infer_salutation']);$service->save($input);
editCheck($service->runtime('contact_signature')['instructions']==='','Unedited default was frozen');
editCheck(str_contains(ContactSignatureAiService::editableInstructions($service->runtime()),'nicht aus dem Namen ableiten'),'Option no longer updates standard instruction');
$input=$form();$input['recognitions']['contact_signature']['instructions']='MEINE BEARBEITETE SIGNATURANWEISUNG';$service->save($input);
$extractor=new ContactSignatureAiService(static function($payload):array{
    editCheck(str_starts_with($payload['instructions'],'MEINE BEARBEITETE SIGNATURANWEISUNG'),'Editable instruction does not reach API');
    editCheck(str_contains($payload['instructions'],'Verbindliche technische Vorgaben'),'Technical safeguards removed');
    return ['status'=>'completed','output'=>[['type'=>'message','content'=>[['type'=>'output_text','text'=>json_encode(array_fill_keys(ContactSignatureAiService::FIELDS,''))]]]]];
},null,new AiRequestLogService(static function(array $row):void{}));
$extractor->extract('synthetische Signatur');
$active=$service->data()['active_instruction_versions']['contact_signature'];
$snapshots=$service->data()['instruction_versions']['contact_signature'];
editCheck(end($snapshots)['editable_instructions']==='MEINE BEARBEITETE SIGNATURANWEISUNG','Edited snapshot missing');
$input=$form();$input['recognitions']['contact_signature']['instructions']='';$service->save($input);
editCheck($service->runtime()['instructions']==='' && !str_contains(ContactSignatureAiService::instructions($service->runtime()),'MEINE BEARBEITETE'),'Clear did not restore standard instruction');
$service->instructionVersion(['revision'=>$service->data()['revision'],'instruction_action'=>'activate:contact_signature','selected_versions'=>['contact_signature'=>(string)$active]]);
editCheck($service->runtime()['instructions']==='MEINE BEARBEITETE SIGNATURANWEISUNG','Activation did not restore editable instruction');
$bad=$form();$bad['recognitions']['contact_signature']['instructions']=str_repeat('x',20001);
try{$service->save($bad);throw new LogicException('Length limit missing');}catch(RuntimeException){}
$redisplay=AiSettingsService::formValues($service->data(),['recognitions'=>['contact_signature'=>['instructions'=>'UNSAVED FULL TEXT']]]);
editCheck($redisplay['recognitions']['contact_signature']['instructions']==='UNSAVED FULL TEXT','Failed POST lost full instruction');
echo "Editable instructions: automatic defaults, direct editing, real payload, snapshots, reset, activation and validation passed.\n";
