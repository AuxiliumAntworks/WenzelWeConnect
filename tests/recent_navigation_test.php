<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
use App\Services\RecentNavigationService;
function checkRecent(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
$denied=[];
$service = new RecentNavigationService(static function(string $type,int $id) use (&$denied):array {
    return in_array($id,$denied,true) ? [] : [['id'=>$id,'type'=>$type,'title'=>'Current name '.$id]];
});
$session=[];
foreach ([1,2,3,4,2] as $id) $service->remember($session,7,1,'customer',$id);
checkRecent(array_column($service->items($session,7,1)['customer'],'id')===[2,4,3],'Three most recent distinct companies in order');
$service->remember($session,7,1,'contact',2);
checkRecent(array_column($service->items($session,7,1)['contact'],'id')===[2],'Separate contact list');
foreach ([[8,1],[7,2],[7,null]] as [$actor,$tenant]) checkRecent($service->items($session,$actor,$tenant)===['customer'=>[],'contact'=>[]],'User, tenant and legacy separation');
$denied=[4,9];$service->remember($session,7,1,'customer',9);
checkRecent(array_column($service->items($session,7,1)['customer'],'id')===[2,3],'Access revoked / missing entities removed and denied visits ignored');
checkRecent($session['navigation_recent']['7:1']['customer']===[2,3],'Removed references pruned');
checkRecent(!str_contains(json_encode($session),'Current name'),'Only IDs saved, no stale personal information');
foreach ([['offer',1],['contact',0],['customer',-1]] as [$type,$id]) {
    try {$service->remember($session,7,1,$type,$id);throw new LogicException('Invalid reference accepted');} catch(InvalidArgumentException) {}
}
for($tenant=10;$tenant<30;$tenant++)$service->remember($session,7,$tenant,'customer',1);
checkRecent(count($session['navigation_recent'])===12,'Bounded session history');
$router=require __DIR__.'/../app/Http/routes.php';
$property=new ReflectionProperty($router,'routes');$routes=$property->getValue($router);
foreach(['GET','POST'] as $method)checkRecent(($routes[$method]['/system/navigation/recent']['access']??null)==='customers.view','Registered route requires customer permission');
echo "Recent navigation service and route tests passed\n";
