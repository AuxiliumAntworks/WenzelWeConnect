<?php
declare(strict_types=1);
/*
 * Nutzerauftrag 09.11.2026 (Konzept Frachtmatrix-Vereinheitlichung, Schritt 6): Controller im neuen
 * Importablauf (Schalter an, E11) und unveränderter bisheriger Ablauf (Schalter aus). Feste KI-Antworten.
 */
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
$source=(string)file_get_contents(__DIR__.'/fixtures/freight_matrix_sections_synthetic.tsv');
$layout=['status'=>'ok','abort_reasons'=>[],'zones'=>[['header'=>null,'cells'=>['R1C2','R2C2']],['header'=>null,'cells'=>['R1C3','R2C3']],['header'=>null,'cells'=>['R1C4']]],
 'rows'=>[['label'=>['R4C1'],'hint'=>null],['label'=>['R5C1'],'hint'=>null]],'prices'=>[['R4C2','R4C3','R4C4'],['R5C2','R5C3','R5C4']],'ignored'=>[['cells'=>'R6C1:R8C4','reason'=>'Abschnitt Euro Paletten']]];
$path=sys_get_temp_dir().'/freight-ai-layout-view-'.bin2hex(random_bytes(8));mkdir($path.'/offers',0700,true);
file_put_contents($path.'/offers/freight-ai-preview.php','<?php echo json_encode(compact("error","result","token","post"),JSON_THROW_ON_ERROR);');
register_shutdown_function(static function()use($path){unlink($path.'/offers/freight-ai-preview.php');rmdir($path.'/offers');rmdir($path);});
$names=[];
$transport=static function($payload)use(&$names,$layout){$names[]=$payload['text']['format']['name'];$input=json_decode($payload['input'][0]['content'],true);controllerCheck(($input['selected_zone_kind']??'')==='postal','Zone kind missing from AI context');return ['status'=>'completed','output'=>[['type'=>'message','content'=>[['type'=>'output_text','text'=>json_encode($layout)]]]]];};
$service=new App\Services\FreightMatrixAiService($transport,['enabled'=>true,'api_key'=>'synthetic','model'=>'test'],new App\Services\AiRequestLogService(static function(){}));
$controller=new App\Http\Controller\FreightMatrixAiImportController(new App\Views\ViewRenderer($path),$service,true);
$base=['freight_ai_action'=>'recognize','matrix_import_price_basis'=>'PP','matrix_import_zone_kind'=>'postal','excel_matrix_data'=>$source,'freight_destination_country'=>'DE','freight_sender_country'=>'AT','freight_sender_zip'=>'8502','freight_sender_city'=>'Synthetischer Ort','freight_load_unit_code'=>'EUP'];
$before=Draft::snapshot($pdo,1,10);
$_POST=$base;$response=json_decode($controller->handle($pdo,1,10),true);
controllerCheck($names===['freight_matrix_layout']&&$response['error']===''&&($response['result']['price_contract_version']??null)===3&&$response['result']['preview']['ok'],'Layout flow not used: '.json_encode([$names,$response['error']]));
controllerCheck($response['result']['preview']['schema']==='parcel_weight_zones'&&$response['result']['preview']['country_code']==='DE','Wrong layout preview');
$draft=Draft::get($response['token'],1,10);
controllerCheck($draft['zone_kind']==='postal'&&$draft['layout']===$layout&&$draft['post']['matrix_import_zone_kind']==='postal'&&!isset($draft['canonical']),'Draft lacks layout context');
controllerCheck(($_SESSION['freight_import_draft_1_10']['matrix_import_zone_kind']??null)==='postal','Zone kind not kept for the form');
controllerCheck(Draft::snapshot($pdo,1,10)===$before,'Recognition changed offer');
foreach(['', 'plz', ['postal']] as $kind){$_POST=array_replace($base,['matrix_import_zone_kind'=>$kind]);$out=json_decode($controller->handle($pdo,1,10),true);controllerCheck($out['error']!==''&&count($names)===1,'Missing zone kind called provider');}
// Schalter aus: bisheriger Ablauf, unabhängig von einer mitgesendeten Zonenangabe.
$oldNames=[];
[$oldSource,$mapping,$oldBasis]=json_decode(file_get_contents(__DIR__.'/fixtures/freight_matrix_ai.json'),true)['pallet_vp'];
$oldTransport=static function($payload)use(&$oldNames,$mapping){$oldNames[]=$payload['text']['format']['name'];return ['status'=>'completed','output'=>[['type'=>'message','content'=>[['type'=>'output_text','text'=>json_encode($mapping)]]]]];};
$oldController=new App\Http\Controller\FreightMatrixAiImportController(new App\Views\ViewRenderer($path),new App\Services\FreightMatrixAiService($oldTransport,['enabled'=>true,'api_key'=>'synthetic','model'=>'test'],new App\Services\AiRequestLogService(static function(){})),false);
$_POST=array_replace($base,['matrix_import_price_basis'=>$oldBasis,'excel_matrix_data'=>$oldSource,'matrix_import_zone_kind'=>'']);
$old=json_decode($oldController->handle($pdo,1,10),true);
controllerCheck($oldNames===['freight_matrix_import']&&$old['error']===''&&($old['result']['price_contract_version']??null)===2&&isset($old['result']['canonical']),'Switch off must keep the previous flow');
// Preisanzeige der Vorschau im neuen Ablauf.
$vp=App\Services\FreightMatrixAiPricePreview::build(['price_contract_version'=>3,'preview'=>['schema'=>'simple_country_zones','zone_numbers'=>[1],'rows'=>[['pallet_count'=>2,'prices'=>[1=>90.0]]]]],'VP');
controllerCheck($vp['switchable']&&$vp['prices'][0][1]===['unit'=>45.0,'shipment'=>90.0],'Layout price display');
$weights=App\Services\FreightMatrixAiPricePreview::build(['price_contract_version'=>3,'preview'=>$response['result']['preview']],'PP');
controllerCheck(!$weights['switchable']&&$weights['prices'][1][3]===['unit'=>19.3,'shipment'=>19.3],'Weight preview must stay unchanged');
(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,null);
echo "AI layout controller: switch on uses layout recognition with zone kind and stores a reviewable draft without writes; missing zone kind rejected before the provider; switch off keeps the previous flow; preview price display passed\n";
