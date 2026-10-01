<?php
require __DIR__.'/../../vendor/autoload.php';
function e(mixed $v):string{return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
function csrf_field():string{return '<input type="hidden" name="_csrf" value="synthetic">';}
function checked(bool $v):string{return $v?' checked':'';}
function selected(mixed $a,mixed $b):string{return $a==$b?' selected':'';}
function page_start(string $title,string $subtitle=''):void{echo '<!doctype html><html lang="de"><head><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"><script src="/vendor/uikit/uikit.min.js"></script></head><body class="wc-design-system"><main class="uk-container w-container"><h1>'.e($title).'</h1>';}
function page_end():void{echo '</main></body></html>';}
$sysadminCount=1;$salesAssignmentUserData=['canConfigure'=>false];$notificationPreferencesData=['id'=>0];
$id=0;$role=['name'=>'Innendienst','code'=>'sales_internal','description'=>'Synthetische Rollenansicht','offer_approval_required'=>0,'tender_approval_required'=>0];$byCat=[];$rolePerms=[];$approvalPolicyAvailable=true;
if(($_GET['type']??'role')==='user'){
 $u=['username'=>'synthetisch','email'=>'synthetic@example.invalid','first_name'=>'Anna','last_name'=>'Beispiel','status'=>'active'];$formErrors=$loadWarnings=$userColumns=$contactOptions=[];$targetIsDeleted=$hasContactLink=$canBootstrapSysadmin=false;$isSysadmin=true;$isSuperadmin=true;$hasRoles=true;$roles=[['id'=>1,'name'=>'Innendienst']];$userRoles=[1];$canManageSysadminRole=true;
 require __DIR__.'/../../app/Views/users/edit.php';
}else require __DIR__.'/../../app/Views/users/role.php';
