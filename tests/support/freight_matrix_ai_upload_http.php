<?php
declare(strict_types=1);
require dirname(__DIR__,2).'/app/bootstrap.php';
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
[$source,$mapping,$basis]=json_decode(file_get_contents(__DIR__.'/../fixtures/freight_matrix_ai.json'),true)['pallet_vp'];
$path=sys_get_temp_dir().'/freight-ai-view-'.bin2hex(random_bytes(8));mkdir($path.'/offers',0700,true);
file_put_contents($path.'/offers/freight-ai-preview.php','<?php echo json_encode(compact("error","result","token","post"),JSON_THROW_ON_ERROR);');
register_shutdown_function(static function()use($path){unlink($path.'/offers/freight-ai-preview.php');rmdir($path.'/offers');rmdir($path);});

$transport=static function($payload)use($mapping,$source){
    $image=($payload['text']['format']['name']??'')==='freight_matrix_screenshot';
    $data=$image?$mapping+['source_grid'=>(new App\Services\FreightMatrixAiGrid($source))->grid,'source_image_complete'=>true]:$mapping;
    return ['status'=>'completed','output'=>[['type'=>'message','content'=>[['type'=>'output_text','text'=>json_encode($data)]]]]];
};
$service=new App\Services\FreightMatrixAiService($transport,['enabled'=>true,'api_key'=>'synthetic','model'=>'test'],new App\Services\AiRequestLogService(static function(){}));
$controller=new App\Http\Controller\FreightMatrixAiImportController(new App\Views\ViewRenderer($path),$service);
header('Content-Type: application/json');
echo $controller->handle($pdo,1,10);
