<?php
declare(strict_types=1);
spl_autoload_register(static function(string $class):void{if(str_starts_with($class,'App\\')){$path=dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php';if(is_file($path))require_once $path;}});
function checkHours(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}

$old=App\Services\WarehouseDeliveryHours::locationsFromJson('[{"name":"Lager Werndorf","order_email":"lager@example.invalid"}]');
checkHours($old[0]['delivery_hours']['mon']===null && $old[0]['order_email']==='lager@example.invalid','Legacy location lost values.');
$hours=['mon'=>[['from'=>'13:00','to'=>'16:00'],['from'=>'07:00','to'=>'12:00']],'tue'=>[],'wed'=>null,'thu'=>null,'fri'=>[['from'=>'08:30','to'=>'12:15']]];
$rows=App\Services\WarehouseDeliveryHours::fromPayload(json_encode([['name'=>'Lager Werndorf','order_email'=>'lager@example.invalid','order_email_name'=>'','delivery_hours'=>$hours]],JSON_THROW_ON_ERROR));
checkHours($rows[0]['delivery_hours']['mon'][0]['from']==='07:00' && $rows[0]['delivery_hours']['tue']===[] && $rows[0]['delivery_hours']['wed']===null,'Day states or chronological order lost.');
foreach([
    ['mon'=>[['from'=>'09:00','to'=>'11:00'],['from'=>'10:00','to'=>'12:00']]],
    ['mon'=>[['from'=>'12:00','to'=>'12:00']]],
    ['sat'=>[]],
] as $bad){try{App\Services\WarehouseDeliveryHours::normalize($bad);throw new RuntimeException('Invalid hours accepted.');}catch(InvalidArgumentException){}}
try{App\Services\WarehouseDeliveryHours::fromPayload('[{"name":"Lager","order_email":"","order_email_name":""},{"name":"lager","order_email":"","order_email_name":""}]');throw new RuntimeException('Duplicate location accepted.');}catch(InvalidArgumentException){}
echo "Warehouse delivery hours: legacy, weekday states, windows and validation passed.\n";
