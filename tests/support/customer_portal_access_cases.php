<?php
// Runs only inside the existing guarded, randomly named synthetic MariaDB database.
$property=new ReflectionProperty(App\Core\Database::class,'pdo');$previousPdo=$property->getValue();$property->setValue(null,$pdo);
$controllerPackage=dirname(__DIR__,2).'/storage/tender_public_packages/'.$publicRow['storage_path'];
repairAssert(!file_exists($controllerPackage),'Synthetic controller package collision');
if(!is_dir(dirname($controllerPackage)))mkdir(dirname($controllerPackage),0700,true);
copy($root.'/storage/tender_public_packages/'.$publicRow['storage_path'],$controllerPackage);
$oldPost=$_POST;$oldGet=$_GET;$oldServer=$_SERVER;$oldSession=$_SESSION??[];$oldMode=$_ENV['TENANT_TENDER_WORKFLOWS']??null;
try{
 $_ENV['TENANT_TENDER_WORKFLOWS']='1';$_SERVER['HTTP_HOST']='weconnect.wenzel-logistics.com';$_SESSION=[];
 $controller=new App\Http\Controller\TenantTenderPublicLinkController();
 $resume=static function(array $post) use($controller):array{$_POST=$post;http_response_code(200);return json_decode($controller->access(),true,512,JSON_THROW_ON_ERROR);};
 $id=(int)$created['id'];
 repairAssert(!$resume(['link'=>$id,'token'=>''])['ok']&&http_response_code()===404,'No-token fresh session disclosed package');
 repairAssert($resume(['link'=>$id,'token'=>$created['token']])['ok'],'Valid original customer link failed');
 $deadline=$_SESSION['tenant_tender_public_grants'][(string)$id]['until'];
 $again=$resume(['link'=>$id,'token'=>'']);
 repairAssert($again['ok']&&$again['title']===$page['title']&&$again['download_url']==='/portal/tender/download?link='.$id,'Reload failed or package changed');
 repairAssert($_SESSION['tenant_tender_public_grants'][(string)$id]['until']===$deadline,'Reload silently extended grant lifetime');
 repairAssert(!$resume(['link'=>$id+1000000,'token'=>''])['ok'],'Session proof crossed resource');
 $_SERVER['HTTP_HOST']='weconnect.global-mind.at';repairAssert(!$resume(['link'=>$id,'token'=>''])['ok'],'Reload crossed domain');$_SERVER['HTTP_HOST']='weconnect.wenzel-logistics.com';
 $resume(['link'=>$id,'token'=>$created['token']]);
 repairAssert(!$resume(['link'=>$id,'token'=>str_repeat('0',64)])['ok'],'Invalid explicit token fell back to valid session');
 $resume(['link'=>$id,'token'=>$created['token']]);$_SESSION['tenant_tender_public_grants'][(string)$id]['until']=time();
 repairAssert(!$resume(['link'=>$id,'token'=>''])['ok'],'Expired session survived reload');
 $resume(['link'=>$id,'token'=>$created['token']]);
 $pdo->prepare('UPDATE tenant_tender_public_links SET revoked_at=NOW() WHERE id=?')->execute([$id]);
 repairAssert(!$resume(['link'=>$id,'token'=>''])['ok'],'Revoked customer link survived reload');
 $pdo->prepare('UPDATE tenant_tender_public_links SET revoked_at=NULL WHERE id=?')->execute([$id]);
 $resume(['link'=>$id,'token'=>$created['token']]);$_ENV['TENANT_TENDER_WORKFLOWS']='0';
 repairAssert(!$resume(['link'=>$id,'token'=>''])['ok'],'Reload ignored operating switch');
 $_GET=['link'=>$id];http_response_code(200);$failed=$controller->download();
 repairAssert(http_response_code()===404&&str_contains($failed,'Kundenportal')&&!str_starts_with($failed,'PK'),'Disabled download bypassed operating switch or lost portal shell');
 $_ENV['TENANT_TENDER_WORKFLOWS']='1';
 $resume(['link'=>$id,'token'=>$created['token']]);$_GET=['link'=>$id];http_response_code(200);
 repairAssert($controller->download()===$download['bytes'],'Portal download changed approved bytes');
 $events=$pdo->query('SELECT event_code FROM tenant_tender_public_link_accesses WHERE link_id='.$id.' ORDER BY id DESC LIMIT 1')->fetchColumn();
 repairAssert($events==='download','Download proof missing');
}finally{
 unlink($controllerPackage);
 $property->setValue(null,$previousPdo);$_POST=$oldPost;$_GET=$oldGet;$_SERVER=$oldServer;$_SESSION=$oldSession;
 if($oldMode===null)unset($_ENV['TENANT_TENDER_WORKFLOWS']);else $_ENV['TENANT_TENDER_WORKFLOWS']=$oldMode;
 http_response_code(200);
}
echo "Customer portal access: token exchange, reload, fixed lifetime, resource/domain isolation, expiry, invalid token, revocation, operating switch, branded errors and unchanged ZIP passed.\n";
