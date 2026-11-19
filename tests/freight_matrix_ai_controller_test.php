<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
use App\Services\{FreightMatrixAiDraft as Draft,FreightMatrixAiValidation,FreightMatrixAiGrid};
function controllerCheck(bool $ok,string $why):void{if(!$ok)throw new RuntimeException($why);}
function controllerReject(callable $f,string $why):void{try{$f();}catch(RuntimeException|DomainException){return;}throw new LogicException('Accepted '.$why);}
session_start();$_SESSION=['user_id'=>1];
$pdo=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
$pdo->exec("CREATE TABLE users(id INTEGER PRIMARY KEY,status TEXT);INSERT INTO users VALUES(1,'active'),(2,'active'),(3,'active'),(4,'blocked')");
$pdo->exec("CREATE TABLE roles(id INTEGER PRIMARY KEY,code TEXT,name TEXT);INSERT INTO roles VALUES(1,'sysadmin','Sysadmin'),(2,'user','User')");
$pdo->exec('CREATE TABLE user_roles(user_id INTEGER,role_id INTEGER);INSERT INTO user_roles VALUES(1,1),(2,2),(4,1)');
$pdo->exec("CREATE TABLE permissions(id INTEGER,code TEXT);INSERT INTO permissions VALUES(1,'offers.edit')");
$pdo->exec('CREATE TABLE role_permissions(role_id INTEGER,permission_id INTEGER);INSERT INTO role_permissions VALUES(2,1)');
$pdo->exec("CREATE TABLE offers(id INTEGER PRIMARY KEY,tenant_id INTEGER,status TEXT);INSERT INTO offers VALUES(1,1,'draft'),(2,2,'draft')");
$pdo->exec("CREATE TABLE offer_block_instances(id INTEGER PRIMARY KEY,offer_id INTEGER,data_json TEXT);INSERT INTO offer_block_instances VALUES(10,1,'{}'),(20,2,'{}')");
$pdo->exec('CREATE TABLE offer_freight_tariff_lines(id INTEGER PRIMARY KEY,offer_id INTEGER,block_instance_id INTEGER,net_price REAL);INSERT INTO offer_freight_tariff_lines VALUES(1,1,10,100)');

$pdo->exec("CREATE TABLE freight_pallet_types(code TEXT,name TEXT,is_active INTEGER);INSERT INTO freight_pallet_types VALUES('EUP','Europalette',1),('OLD','Alt',0)");
[$source,$mapping,$basis]=json_decode(file_get_contents(__DIR__.'/fixtures/freight_matrix_ai.json'),true)['pallet_vp'];
$path=sys_get_temp_dir().'/freight-ai-view-'.bin2hex(random_bytes(8));mkdir($path.'/offers',0700,true);
file_put_contents($path.'/offers/freight-ai-preview.php','<?php echo json_encode(compact("error","result","token","post"),JSON_THROW_ON_ERROR);');
register_shutdown_function(static function()use($path){unlink($path.'/offers/freight-ai-preview.php');rmdir($path.'/offers');rmdir($path);});
$calls=0;
$transport=static function($payload)use(&$calls,$mapping){controllerCheck(json_decode($payload['input'][0]['content'],true)['selected_matrix']['country_code']==='DE','Selected destination missing from AI context');$calls++;return ['status'=>'completed','output'=>[['type'=>'message','content'=>[['type'=>'output_text','text'=>json_encode($mapping)]]]]];};
$service=new App\Services\FreightMatrixAiService($transport,['enabled'=>true,'api_key'=>'synthetic','model'=>'test'],new App\Services\AiRequestLogService(static function(){}));
$controller=new App\Http\Controller\FreightMatrixAiImportController(new App\Views\ViewRenderer($path),$service);
$base=['freight_ai_action'=>'recognize','matrix_import_price_basis'=>$basis,'excel_matrix_data'=>$source,'freight_destination_country'=>'DE','freight_sender_country'=>'AT','freight_sender_zip'=>'8502','freight_sender_city'=>'Synthetischer Ort','freight_load_unit_code'=>'EUP'];
$before=Draft::snapshot($pdo,1,10);
$_POST=$base;
$response=json_decode($controller->handle($pdo,1,10),true);
controllerCheck($calls===1&&$response['error']===''&&$response['result']['preview']['ok']&&strlen($response['token'])===48,'recognition did not create preview');
controllerCheck(Draft::snapshot($pdo,1,10)===$before,'recognition changed offer');
controllerCheck($response['result']['preview']['country_code']==='DE'&&$response['post']['freight_sender_country']==='AT'&&Draft::get($response['token'],1,10)['post']['freight_destination_country']==='DE','Destination, sender or draft context lost');
controllerCheck($_SESSION['freight_import_draft_1_10']['excel_matrix_data']===$source,'source not preserved');
// Nutzerentscheidung 12.11.2026: Absender-PLZ/-Ort freiwillig.
$_POST=array_replace($base,['freight_sender_zip'=>'','freight_sender_city'=>'']);$out=json_decode($controller->handle($pdo,1,10),true);controllerCheck($out['error']===''&&$calls===2,'empty sender zip/city rejected');$calls=1;
$tests=[['freight_destination_country'=>''],['freight_destination_country'=>['DE']],['freight_ai_action'=>'unknown'],['freight_sender_country'=>''],['freight_load_unit_code'=>'OLD'],['matrix_import_price_basis'=>''],['excel_matrix_data'=>['invalid']],['freight_sender_city'=>str_repeat('a',501)],['freight_ai_action'=>'confirm','freight_ai_token'=>'invalid']];
foreach($tests as $case){$_POST=array_replace($base,$case);$out=json_decode($controller->handle($pdo,1,10),true);controllerCheck($out['error']!==''&&$calls===1,'invalid request called provider or succeeded');}
$_POST=$base;$_FILES=['freight_ai_file'=>['error'=>UPLOAD_ERR_OK,'tmp_name'=>'/etc/passwd','name'=>'matrix.csv']];
$out=json_decode($controller->handle($pdo,1,10),true);controllerCheck(str_contains($out['error'],'entweder')&&$calls===1,'ambiguous input accepted');
$_POST['excel_matrix_data']='';$out=json_decode($controller->handle($pdo,1,10),true);controllerCheck($out['error']!==''&&$calls===1,'untrusted file accepted');unset($_FILES);
$_POST=$base;$_SESSION['freight_matrix_ai_attempts']=array_fill(0,5,time());
$out=json_decode($controller->handle($pdo,1,10),true);controllerCheck(str_contains($out['error'],'fünf')&&$calls===1,'rate limit failed');
controllerCheck(Draft::snapshot($pdo,1,10)===$before,'rejected requests changed offer');
(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,null);
echo "AI controller: preview without writes, preserved source, invalid action/context/upload/token and rate limiting passed\n";
