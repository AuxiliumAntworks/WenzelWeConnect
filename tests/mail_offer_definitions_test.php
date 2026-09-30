<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
use App\Services\{AiSettingsService,MailOfferAiService,AiRecognitionCatalog};
function definitionCheck(bool $ok,string $message): void {if(!$ok)throw new RuntimeException($message);}
$pdo=new PDO('sqlite::memory:');$pdo->exec('CREATE TABLE offer_settings(setting_key TEXT PRIMARY KEY,setting_value TEXT,setting_type TEXT,label TEXT,description TEXT,is_active INT,created_at TEXT,updated_at TEXT)');
$service=new AiSettingsService($pdo);
$original=$service->runtime('mail_offer');
definitionCheck(str_contains($original['definition_ftl'],'maximal 24 t Nutzlast'),'Confirmed payload definition missing');
$profiles=[];foreach($service->data()['recognitions'] as $id=>$profile)foreach($profile as $field=>$value)$profiles[$id][$field]=is_bool($value)?($value?'1':''):$value;
$profiles['mail_offer']['definition_ftl']='FTL_CUSTOM: tatsächliches Gewicht erfragen.';
$profiles['mail_offer']['definition_ltl']='LTL_CUSTOM: Stapelbarkeit erfragen.';
$profiles['mail_offer']['instructions']='CUSTOM ANALYSIS';
$input=['revision'=>$service->data()['revision'],'recognition_settings_present'=>'1','enabled'=>'1','key_action'=>'keep','recognitions'=>$profiles];
$service->save($input);
$profile=$service->runtime('mail_offer');$effective=MailOfferAiService::instructions($profile);
definitionCheck(str_contains($effective,'CUSTOM ANALYSIS')&&str_contains($effective,'FTL_CUSTOM')&&str_contains($effective,'LTL_CUSTOM'),'Definitions missing from actual prompt with custom instructions');
$all=AiRecognitionCatalog::instructions($service->data()['recognitions']);
definitionCheck(!str_contains($all['offer_loading'],'FTL_CUSTOM')&&!str_contains($all['contact_signature'],'FTL_CUSTOM'),'Offer definitions leaked into other recognitions');
$data=$service->data();definitionCheck(count($data['instruction_versions']['mail_offer'])===2,'Definitions not versioned');
$service->instructionVersion(['revision'=>$data['revision'],'instruction_action'=>'activate:mail_offer','selected_versions'=>['mail_offer'=>'1']]);
definitionCheck($service->runtime('mail_offer')['definition_ftl']===$original['definition_ftl'],'Definition rollback failed');
$service->instructionVersion(['revision'=>$service->data()['revision'],'instruction_action'=>'create:mail_offer','recognitions'=>['mail_offer'=>['definition_ftl'=>'DRAFT_FTL']]]);
definitionCheck($service->runtime('mail_offer')['definition_ftl']===$original['definition_ftl'],'Draft definition activated early');
$service->instructionVersion(['revision'=>$service->data()['revision'],'instruction_action'=>'activate:mail_offer','selected_versions'=>['mail_offer'=>'3']]);
definitionCheck($service->runtime('mail_offer')['definition_ftl']==='DRAFT_FTL','Draft activation did not restore definitions');
$before=$service->data()['revision'];$input['revision']=$before;$input['recognitions']['mail_offer']['definition_ftl']=str_repeat('x',6001);
try{$service->save($input);throw new LogicException('Oversized definition accepted');}catch(RuntimeException){}
definitionCheck($service->data()['revision']===$before,'Invalid definition modified saved settings');
$restored=AiSettingsService::formValues($service->data(),$input);
definitionCheck(mb_strlen($restored['recognitions']['mail_offer']['definition_ftl'])===6000,'Definition edit lost after validation');
// Old forms omit new fields: preserve the current definitions, never reset them.
unset($input['recognitions']['mail_offer']['definition_ftl'],$input['recognitions']['mail_offer']['definition_ltl']);$input['revision']=$before;$service->save($input);
definitionCheck($service->runtime('mail_offer')['definition_ftl']==='DRAFT_FTL','Old form erased definition');
echo "Mail offer definitions: payload terminology, prompt integration, profile isolation, version draft/activation/rollback, validation and old-form preservation passed.\n";
