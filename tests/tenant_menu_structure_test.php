<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/Tenancy/TenantMenuStructure.php';
use App\Tenancy\TenantMenuStructure as Menu;
function menuCheck(bool $ok,string $message):void {if(!$ok)throw new RuntimeException($message);}
$groups=['tools'=>['label'=>'Tools','sections'=>[''=>[['/one','One','grid'],['/two','Two','grid'],['/three','Three','grid']]]]];
$entries=Menu::entries($groups);$ids=array_keys($entries);
$values=Menu::validate([$ids[0]=>['label'=>'Erster','section'=>'Neu','order'=>'20'], $ids[1]=>['label'=>'Zweiter','section'=>'Neu','order'=>'10'], $ids[2]=>['label'=>'Dritter','section'=>'','order'=>'0','hidden'=>'1']],$groups);
$result=Menu::apply($groups,$values);
menuCheck(array_column($result['tools']['sections']['Neu'],1)===['Zweiter','Erster'],'Order, labels or grouping failed');
menuCheck(array_column($result['tools']['sections']['Neu'],0)===['/two','/one'],'Destinations changed');
$filtered=$groups;$filtered['tools']['sections']['']=[['/one','One','grid']];
menuCheck(count(Menu::entries(Menu::apply($filtered,$values)))===1,'Preferences bypassed candidate filtering');
menuCheck(Menu::apply($groups,[])===$groups,'Reset changes defaults');
foreach ([['unknown'=>['label'=>'X','section'=>'','order'=>'1']], [$ids[0]=>['label'=>'X','section'=>'','order'=>'-1']],[$ids[0]=>['label'=>'X','section'=>'','order'=>'1','href'=>'https://evil.invalid']]] as $bad) {
    try{Menu::validate($bad,$groups);throw new RuntimeException('Invalid menu accepted');}catch(InvalidArgumentException){}
}
echo "Tenant menu: labels, grouping, order, hiding, reset and destination boundaries passed.\n";
