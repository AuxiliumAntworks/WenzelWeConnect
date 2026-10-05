<?php
// Included only by the guarded disposable MariaDB workflow fixture.
$listRoot=sys_get_temp_dir().'/weconnect-list-mariadb-'.bin2hex(random_bytes(8));mkdir($listRoot.'/storage/branding/logos',0700,true);
$listPath='storage/branding/logos/list-test.svg';
$listBytes='<svg xmlns="http://www.w3.org/2000/svg" width="20" height="10"><path fill="#82bc21" d="M0 0h20L10 10z"/></svg>';
file_put_contents($listRoot.'/'.$listPath,$listBytes);file_put_contents($listRoot.'/storage/branding/logos/wenzel-logo.svg',$listBytes);
$pdo->exec('CREATE TABLE IF NOT EXISTS branding_assets(asset_key VARCHAR(80) PRIMARY KEY,file_path TEXT,is_active TINYINT)');
$pdo->prepare("INSERT INTO branding_assets(asset_key,file_path,is_active) VALUES('main_icon',?,1) ON DUPLICATE KEY UPDATE file_path=VALUES(file_path),is_active=1")->execute([$listPath]);
$listStand=['tenant_id'=>$w,'pdf_settings'=>$settingsCapture($w),'structure'=>['blocks'=>[['content'=>json_encode(['blocks'=>[['type'=>'checklist','data'=>['items'=>[['text'=>'Synthetic list','checked'=>true]]]]]])]]]];
$listService=new App\Tenancy\TenantOfferPdfListIcon();
$listWriter=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;dbname='.$database.';charset=utf8mb4',$user,'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
try{
 $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');$pdo->beginTransaction();
 try{
  $listFirst=$listService->capture($pdo,$listStand,$listRoot);
  $listWriter->exec("UPDATE branding_assets SET is_active=0 WHERE asset_key='main_icon'");
  repairAssert($listService->capture($pdo,$listStand,$listRoot)===$listFirst,'Concurrent main-icon update mixed into PDF stand');
  $foreign=$listStand;$foreign['tenant_id']=$g;$foreign['pdf_settings']=['tenant_id'=>$g,'source'=>'tenant_design'];
  repairAssert($listService->capture($pdo,$foreign,'/missing-no-access')===null,'Foreign tenant read Wenzel branding');
 }finally{$pdo->rollBack();}
 $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');$pdo->beginTransaction();
 try{$listNext=$listService->capture($pdo,$listStand,$listRoot);repairAssert($listNext['source']==='wenzel_public_logo'&&$listFirst['source']==='wenzel_main_icon','Next PDF missed icon selection drift');}finally{$pdo->rollBack();}
 $listStand['list_icon']=$listFirst;repairAssert(str_starts_with($listService->source($listStand),'data:image/svg+xml;base64,'),'Captured icon not usable after transaction');
}finally{
 $listWriter=null;unlink($listRoot.'/'.$listPath);unlink($listRoot.'/storage/branding/logos/wenzel-logo.svg');foreach(['/storage/branding/logos','/storage/branding','/storage',''] as $dir)rmdir($listRoot.$dir);
}
echo "PDF list MariaDB: read-only repeatable capture, concurrent active-icon selection, next snapshot fallback and tenant isolation passed.\n";
