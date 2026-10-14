<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
use App\Services\AiSettingsService as Settings;
function keyCheck(bool $ok,string $why):void{if(!$ok)throw new RuntimeException($why);}
$_ENV['CONTACT_SIGNATURE_OPENAI_API_KEY']='legacy-synthetic-key';
$_ENV['OPENAI_APIKEY']=' new-synthetic-key ';
$_ENV['APP_KEY']=str_repeat('test-only-',5);
$pdo=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$pdo->exec('CREATE TABLE offer_settings(setting_key TEXT PRIMARY KEY,setting_value TEXT,setting_type TEXT,label TEXT,description TEXT,is_active INTEGER,created_at TEXT,updated_at TEXT)');
$s=new Settings($pdo);
foreach(['contact_signature','offer_loading','freight_matrix','mail_offer'] as $id)keyCheck($s->runtime($id)['api_key']==='new-synthetic-key','Shared environment key not selected');
keyCheck($s->data()['env_key_present']&&$s->data()['key_configured'],'Missing environment key indication');
keyCheck(!str_contains(json_encode($s->data()),'synthetic-key'),'Key in public data');
$_ENV['OPENAI_APIKEY']=' ';
keyCheck($s->runtime()['api_key']==='legacy-synthetic-key','Legacy fallback removed');
$_ENV['OPENAI_APIKEY']='new-synthetic-key';
$s->save(['revision'=>$s->data()['revision'],'enabled'=>'1','model'=>'gpt-4.1-mini','key_action'=>'replace','api_key'=>'sk-'.str_repeat('synthetic',5)]);
keyCheck($s->runtime()['api_key']==='sk-'.str_repeat('synthetic',5),'Stored key overridden by environment');
keyCheck(!str_contains(json_encode($s->data()),'synthetic'),'Stored key leaked');
$s->save(['revision'=>$s->data()['revision'],'enabled'=>'1','model'=>'gpt-4.1-mini','key_action'=>'remove']);
keyCheck($s->runtime()['api_key']==='','Removed key reactivated by environment');
$s->save(['revision'=>$s->data()['revision'],'enabled'=>'1','model'=>'gpt-4.1-mini','key_action'=>'env']);
keyCheck($s->runtime()['api_key']==='new-synthetic-key','Explicit environment switch failed');
echo "Shared AI environment key: OPENAI_APIKEY precedence, legacy fallback, independent profiles, stored/disabled access and secret-free view data passed\n";
