<?php
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if(is_file(dirname(__DIR__,2).'/public'.$path))return false;
spl_autoload_register(static function(string $class):void {
 if(!str_starts_with($class,'App\\'))return;
 $file=dirname(__DIR__,2).'/app/'.str_replace('\\','/',substr($class,4)).'.php';
 if(is_file($file))require $file;
});
function e(mixed $value):string{return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}

$fixturePdo=new PDO('sqlite:'.sys_get_temp_dir().'/weconnect-warehouse-fields-browser.sqlite');
$fixturePdo->exec('CREATE TABLE IF NOT EXISTS fixture (id INTEGER PRIMARY KEY, data_json TEXT)');
$fixturePdo->exec("INSERT OR IGNORE INTO fixture VALUES (1,'{}')");
$fixtureData=json_decode($fixturePdo->query('SELECT data_json FROM fixture WHERE id=1')->fetchColumn(),true);
if($_SERVER['REQUEST_METHOD']==='POST'){
 $warehouse=App\Services\OfferWarehouseService::dataFromPost($_POST,App\Services\OfferWarehouseService::effectiveData($fixtureData));
 $fixturePdo->prepare('UPDATE fixture SET data_json=? WHERE id=1')->execute([json_encode(['warehouse'=>$warehouse]+$warehouse)]);
 header('Location: /?saved=1');return;
}
require __DIR__.'/warehouse_fields_page.php';
