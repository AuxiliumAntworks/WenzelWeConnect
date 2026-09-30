<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
use App\Services\{AiSettingsService, AiRecognitionCatalog, ContactSignatureAiService, OfferLoadingImportAiService};
function profileCheck(bool $ok,string $message): void { if(!$ok)throw new RuntimeException($message); }
$pdo=new PDO('sqlite::memory:');$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE offer_settings(setting_key TEXT PRIMARY KEY,setting_value TEXT,setting_type TEXT,label TEXT,description TEXT,is_active INTEGER,created_at TEXT,updated_at TEXT)');
(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
$_ENV['CONTACT_SIGNATURE_OPENAI_API_KEY']='synthetic-key';
$legacy=['version'=>1,'enabled'=>true,'model'=>'legacy-model','infer_salutation'=>false,'normalize_phone'=>true,'additional_instructions'=>'SIGNATURE_ONLY','key_source'=>'env','api_key_encrypted'=>''];
$pdo->prepare('INSERT INTO offer_settings(setting_key,setting_value,is_active) VALUES(?,?,1)')->execute([AiSettingsService::SETTING,json_encode($legacy)]);
$service=new AiSettingsService($pdo);$data=$service->data();
profileCheck($service->runtime('contact_signature')['additional_instructions']==='SIGNATURE_ONLY','Legacy rules lost');
profileCheck($service->runtime('offer_loading')['additional_instructions']==='' && $service->runtime('offer_loading')['model']==='legacy-model','Contact rules copied to loading');
profileCheck(ContactSignatureAiService::configured() && OfferLoadingImportAiService::configured(),'Legacy activation lost');
$input=['revision'=>$data['revision'],'enabled'=>'1','recognition_settings_present'=>'1','key_action'=>'keep','recognitions'=>[
    'contact_signature'=>['enabled'=>'1','model'=>'signature-model','instructions'=>'SIGNATURE_BASE','normalize_phone'=>'1','additional_instructions'=>'SIGNATURE_ONLY'],
    'mail_offer'=>['enabled'=>'1','model'=>'mail-model','instructions'=>'MAIL_BASE','additional_instructions'=>'MAIL_ONLY'],
    'offer_loading'=>['enabled'=>'1','model'=>'loading-model','instructions'=>'LOADING_BASE','additional_instructions'=>'LOADING_ONLY'],
]];
$service->save($input);
profileCheck($service->runtime('mail_offer')['model']==='mail-model' && $service->runtime('mail_offer')['instructions']==='MAIL_BASE','Mail analysis profile not independently saved');
$reply=static fn($data)=>['status'=>'completed','output'=>[['type'=>'message','content'=>[['type'=>'output_text','text'=>json_encode($data)]]]]];
$contact=new ContactSignatureAiService(static function($payload,$key)use($reply){
    profileCheck($key==='synthetic-key' && $payload['model']==='signature-model','Wrong signature model/key');
    profileCheck(str_contains($payload['instructions'],'SIGNATURE_BASE') && str_contains($payload['instructions'],'SIGNATURE_ONLY') && !str_contains($payload['instructions'],'LOADING_ONLY'),'Signature prompt cross-contamination');
    return $reply(array_fill_keys(ContactSignatureAiService::FIELDS,''));
}, null, new App\Services\AiRequestLogService(static function(array $row): void {}));
$contact->extract('fiktive Signatur');
$stop=['name'=>'','street'=>'','country'=>'','zip'=>'','city'=>'','customer_address_index'=>null];
$loading=new OfferLoadingImportAiService(static function($payload,$key)use($reply,$stop){
    profileCheck($key==='synthetic-key' && $payload['model']==='loading-model','Wrong loading model/key');
    profileCheck(str_contains($payload['instructions'],'LOADING_BASE') && str_contains($payload['instructions'],'LOADING_ONLY') && !str_contains($payload['instructions'],'SIGNATURE_ONLY'),'Loading prompt cross-contamination');
    $context=json_decode($payload['input'][0]['content'],true);
    profileCheck($context['customer_addresses']===[] && !str_contains(json_encode($payload),'CustomerSecret'),'Disabled customer context leaked');
    return $reply(['rows'=>[],'sender'=>$stop,'recipient'=>$stop,'warning'=>'']);
}, null, new App\Services\AiRequestLogService(static function(array $row): void {}));
$loading->extract('fiktiver Text',['LDM'=>'Lademeter'],[['name'=>'CustomerSecret','city'=>'Zeltweg']]);
$instructions=AiRecognitionCatalog::instructions($service->data()['recognitions']);
profileCheck(str_contains($instructions['offer_loading'],'LOADING_ONLY') && !str_contains($instructions['contact_signature'],'LOADING_ONLY'),'Wrong instruction preview');
$input['revision']=$service->data()['revision'];unset($input['recognitions']['contact_signature']['enabled']);$service->save($input);
profileCheck(!ContactSignatureAiService::configured() && OfferLoadingImportAiService::configured(),'Signature switch affects loading');
$input['revision']=$service->data()['revision'];$input['recognitions']['contact_signature']['enabled']='1';unset($input['recognitions']['offer_loading']['enabled']);$service->save($input);
profileCheck(ContactSignatureAiService::configured() && !OfferLoadingImportAiService::configured(),'Loading switch affects signature');
$input['revision']=$service->data()['revision'];$input['recognitions']['offer_loading']['enabled']='1';unset($input['enabled']);$service->save($input);
profileCheck(!ContactSignatureAiService::configured() && !OfferLoadingImportAiService::configured(),'Master switch does not stop both');
$input['revision']=$service->data()['revision'];$input['enabled']='1';$input['recognitions']['offer_loading']['use_customer_addresses']='1';$service->save($input);
profileCheck(OfferLoadingImportAiService::availability()['use_customer_addresses'],'Context switch lost');
$before=$pdo->query('SELECT setting_value FROM offer_settings')->fetchColumn();
foreach (['model'=>[], 'additional_instructions'=>str_repeat('x',6001), 'instructions'=>str_repeat('x',20001), 'enabled'=>['1']] as $field=>$bad) {
    $invalid=$input;$invalid['revision']=$service->data()['revision'];$invalid['recognitions']['offer_loading'][$field]=$bad;
    try{$service->save($invalid);throw new LogicException('Invalid setting accepted');}catch(RuntimeException){}
    profileCheck($before===$pdo->query('SELECT setting_value FROM offer_settings')->fetchColumn(),'Failed validation changed profiles');
}
try{$service->runtime('unknown');throw new LogicException('Unknown function accepted');}catch(RuntimeException){}
$restored=AiSettingsService::formValues($service->data(),['enabled'=>'1','recognitions'=>['offer_loading'=>['model'=>'retry-model','additional_instructions'=>'<unsafe>','enabled'=>'1','api_key'=>'NEVER_RENDER']]]);
profileCheck($restored['recognitions']['offer_loading']['model']==='retry-model' && !str_contains(json_encode($restored),'NEVER_RENDER'),'Failed form preservation/redaction');
echo "Recognition profiles: legacy adoption, independent models/rules/switches, context privacy, validation and previews passed.\n";
