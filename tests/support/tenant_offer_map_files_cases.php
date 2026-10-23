<?php
declare(strict_types=1);
use App\Tenancy\TenantAddressMapFiles;
use App\Tenancy\TenantOfferPdfMaps;

$checks=[];$assert=static function(bool $ok,string $name)use(&$checks):void{repairAssert($ok,$name);$checks[]=$name;};
$deny=static function(string $name,callable $call)use($assert):void{
    try{$call();}catch(DomainException){$assert(true,$name);return;}
    throw new RuntimeException('Expected denial: '.$name);
};
$pdo->exec('CREATE TABLE customer_address_maps(id INT PRIMARY KEY,tenant_id INT UNSIGNED NULL,customer_id INT UNSIGNED,title VARCHAR(180),rows_json LONGTEXT,image_name VARCHAR(80),created_at DATETIME) ENGINE=InnoDB');
$pdo->exec('CREATE TABLE offer_address_maps(offer_id INT UNSIGNED,map_id INT,created_by INT,created_at DATETIME,PRIMARY KEY(offer_id,map_id),INDEX(map_id)) ENGINE=InnoDB');
$pdo->exec("INSERT INTO tenant_permission_scopes VALUES($w,'documents',1);INSERT INTO tenant_role_permissions VALUES($w,1,'documents',2)");
$pdo->exec("INSERT INTO tenant_role_action_permissions VALUES($w,1,'offers','action.offers.cooperation.open',1)");
$pdo->exec('ALTER TABLE offers ADD public_access_token CHAR(48),ADD public_access_enabled TINYINT DEFAULT 0');
$pdo->exec('CREATE TABLE tenant_offer_public_links(tenant_id INT,offer_id INT,token_hash CHAR(64) PRIMARY KEY,is_enabled TINYINT)');
$token=str_repeat('a',48);
$pdo->prepare('UPDATE offers SET public_access_token=?,public_access_enabled=1 WHERE id=1')->execute([$token]);
$pdo->prepare('INSERT INTO tenant_offer_public_links VALUES(?,1,?,1)')->execute([$w,hash('sha256',$token)]);
$oldEnv=$_ENV;$_ENV['APP_ENV']='local';$_ENV['TENANT_OFFER_READS']='1';$_ENV['TENANT_WORKSPACE_UI']='1';$_ENV['TENANT_PUBLIC_OFFER_LINKS']='1';
$root='/private/tmp/weconnect-offer-map-files-'.bin2hex(random_bytes(6));
mkdir($root.'/storage/customer_address_maps',0700,true);
$files=new TenantAddressMapFiles($root);
$im=imagecreatetruecolor(1200,720);imagefill($im,0,0,imagecolorallocate($im,226,236,228));
imageline($im,0,360,1200,360,imagecolorallocate($im,255,255,255));
imagefilledellipse($im,600,360,28,28,imagecolorallocate($im,15,90,130));
ob_start();imagepng($im);$png=ob_get_clean();unset($im);
$name=str_repeat('b',48).'.png';$path=$root.'/storage/customer_address_maps/'.$name;file_put_contents($path,$png);
$row=['line'=>1,'label'=>'Zentrale Müller & Söhne','street'=>'Hauptstraße 123','zip'=>'1010','city'=>'Wien','country_code'=>'AT','status'=>'located','lat'=>48.2,'lng'=>16.3,'message'=>''];
$rows=[];for($i=1;$i<=125;++$i){$copy=$row;$copy['line']=$i;$copy['label'].=' – Standort '.$i;$rows[]=$copy;}
$json=json_encode(['rows'=>$rows,'source'=>['text'=>"Land\tPLZ\tOrt\nAT\t1010\tWien"]],JSON_THROW_ON_ERROR);
$pdo->prepare('INSERT INTO customer_address_maps VALUES(1,?,1,?,?,?,NOW())')->execute([$w,'Synthetische Standortliste',$json,$name]);
$pdo->exec('INSERT INTO offer_address_maps VALUES(1,1,1,NOW())');
$service=new TenantOfferPdfMaps($pdo,$root);
$capture=static function(int $actor=1,?int $tenant=null,string $action='pdf.open',?string $bearer=null,string $host='weconnect.wenzel-logistics.com')use($pdo,$service,$w):array{
    $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');$pdo->beginTransaction();
    try{return $bearer===null?$service->capture($actor,$tenant??$w,1,$action):$service->capturePublic($bearer,$host);}
    finally{$pdo->rollBack();}
};
$new=null;$foreign=null;$performance=[];
try{
    $before=$capture();
    $assert(count($before)===1 && base64_decode($before[0]['image']['content_base64'])===$png,'legacy flat PNG bytes retained');
    $assert($before[0]['rows']===App\Services\AddressMapSnapshotService::normalize($rows),'all 125 rows and source representation retained');
    $assert(!isset($before[0]['image_name'],$before[0]['rows_json']),'private storage paths absent from snapshot');
    $new=$files->create($w,$png);$foreign=$files->create($g,$png);
    $pdo->prepare('UPDATE customer_address_maps SET image_name=? WHERE id=1')->execute([$new['image_name']]);
    $after=$capture();
    $assert($after===$before,'new tenant file yields identical complete captured PDF input');
    $assert($capture(bearer:$token)===$before,'public offer link uses same bound tenant image and content');
    $deny('wrong public host denied',fn()=>$capture(bearer:$token,host:'weconnect.global-mind.at'));
    $pdo->exec('UPDATE tenant_offer_public_links SET is_enabled=0');
    $deny('revoked public token denied',fn()=>$capture(bearer:$token));$pdo->exec('UPDATE tenant_offer_public_links SET is_enabled=1');
    $pdo->exec("UPDATE tenant_offer_public_links SET tenant_id=$g");
    $deny('foreign public link binding denied',fn()=>$capture(bearer:$token));$pdo->exec("UPDATE tenant_offer_public_links SET tenant_id=$w");
    $pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.pdf.open',0)");
    $deny('current action denial respected',fn()=>$capture());$pdo->exec('DELETE FROM tenant_user_action_overrides');
    $pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(1,$w,'documents',0)");
    $deny('current documents denial respected',fn()=>$capture());
    $assert($capture(action:'cooperation.open')===$before,'cooperation keeps existing no-extra-document-grant behavior');
    $pdo->exec('DELETE FROM tenant_user_permission_overrides');
    $pdo->exec("INSERT INTO roles VALUES(90,'sysadmin','Sysadmin');INSERT INTO user_roles VALUES(3,90)");
    $assert($capture(actor:3)===$before,'global sysadmin without membership or grants reads map');
    $pdo->exec("INSERT INTO user_tenant_memberships(user_id,tenant_id,status) VALUES(3,$w,'disabled');INSERT INTO tenant_user_permission_overrides VALUES(3,$w,'documents',0)");
    $assert($capture(actor:3)===$before,'personal deny does not restrict global sysadmin');
    $pdo->exec("UPDATE users SET status='locked' WHERE id=3");
    $deny('locked global sysadmin denied',fn()=>$capture(actor:3));$pdo->exec("UPDATE users SET status='active' WHERE id=3");
    $pdo->exec('DELETE FROM user_roles WHERE user_id=3');
    $deny('revoked global role denied',fn()=>$capture(actor:3));
    $pdo->exec("UPDATE users SET status='locked' WHERE id=1");
    $deny('locked ordinary account denied',fn()=>$capture());$pdo->exec("UPDATE users SET status='active' WHERE id=1");
    $pdo->exec("UPDATE tenant_workspace_releases SET is_ready=0 WHERE tenant_id=$w");
    $deny('technical workspace disabled',fn()=>$capture());$pdo->exec("UPDATE tenant_workspace_releases SET is_ready=1 WHERE tenant_id=$w");
    foreach([$foreign['image_name'],'../'.$name,'tenants/0/'.$name,'tenants/'.$w.'/../'.$name] as $bad){
        $pdo->prepare('UPDATE customer_address_maps SET image_name=? WHERE id=1')->execute([$bad]);
        $deny('invalid or foreign file path '.$bad,fn()=>$capture());
    }
    $pdo->prepare('UPDATE customer_address_maps SET image_name=? WHERE id=1')->execute([$new['image_name']]);
    $pdo->exec("UPDATE customer_address_maps SET tenant_id=$g WHERE id=1");
    $deny('foreign owning row denied',fn()=>$capture());
    $deny('public link cannot read foreign owning row',fn()=>$capture(bearer:$token));
    $pdo->exec('UPDATE customer_address_maps SET tenant_id=NULL WHERE id=1');
    $deny('unassigned owning row denied',fn()=>$capture());$pdo->exec("UPDATE customer_address_maps SET tenant_id=$w,customer_id=2 WHERE id=1");
    $deny('different customer still denied',fn()=>$capture());$pdo->exec('UPDATE customer_address_maps SET customer_id=1 WHERE id=1');
    rename($new['path'],$new['path'].'.hold');symlink($foreign['path'],$new['path']);
    $deny('symlink to another tenant image denied',fn()=>$capture());unlink($new['path']);rename($new['path'].'.hold',$new['path']);
    $tenantDir=dirname($new['path']);rename($tenantDir,$tenantDir.'.hold');symlink($tenantDir.'.hold',$tenantDir);
    $deny('symlinked tenant directory denied',fn()=>$capture());unlink($tenantDir);rename($tenantDir.'.hold',$tenantDir);
    file_put_contents($new['path'],'bad image');
    $deny('invalid PNG denied',fn()=>$capture());file_put_contents($new['path'],$png);
    $large=imagecreatetruecolor(4097,1);ob_start();imagepng($large);$largeBytes=ob_get_clean();unset($large);
    file_put_contents($new['path'],$largeBytes);$deny('existing dimension limit retained',fn()=>$capture());file_put_contents($new['path'],$png);
    $pdo->exec("UPDATE customer_address_maps SET rows_json='broken' WHERE id=1");
    $deny('invalid stored JSON denied',fn()=>$capture());$pdo->prepare('UPDATE customer_address_maps SET rows_json=? WHERE id=1')->execute([$json]);
    $pdo->exec('UPDATE offer_address_maps SET map_id=999');
    $deny('missing map relation denied',fn()=>$capture());$pdo->exec('UPDATE offer_address_maps SET map_id=1');

    // A competing writer cannot commit a replacement while the PDF reads old bytes.
    $writer=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;dbname='.$database.';charset=utf8mb4',$user,'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $writer->exec('SET innodb_lock_wait_timeout=1');
    $pdo->setAttribute(PDO::ATTR_STATEMENT_CLASS,[OfferMapFilesTestStatement::class,[$pdo]]);
    foreach([false,true] as $public){
        $blocked=false;
        $pdo->afterMapLock=static function()use($writer,&$blocked):void{
            try{$writer->exec("UPDATE customer_address_maps SET title='Concurrent replacement' WHERE id=1");}
            catch(PDOException $e){if(($e->errorInfo[1]??0)!==1205)throw $e;$blocked=true;}
        };
        $locked=$public?$capture(bearer:$token):$capture();
        $assert($blocked && $locked===$before,($public?'public':'authenticated').' PDF holds image owner lock while capturing');
    }
    $writer->exec("UPDATE customer_address_maps SET title='Following committed replacement' WHERE id=1");
    $assert($capture()[0]['title']==='Following committed replacement' && $before[0]['title']==='Synthetische Standortliste','next capture sees committed change; previous snapshot remains immutable');
    $pdo->exec("UPDATE customer_address_maps SET title='Synthetische Standortliste' WHERE id=1");

    // Measurement compares an optional, explicitly staged baseline class, never production.
    $baseline=getenv('WECONNECT_MAP_PDF_BASELINE');
    if(is_string($baseline)&&str_starts_with($baseline,'/private/tmp/weconnect-address-map-pdf-')&&is_file($baseline))require $baseline;
    foreach([1,100] as $count){
        for($id=2;$id<=$count;++$id){
            $pdo->prepare('INSERT INTO customer_address_maps VALUES(?,?,1,?,?,?,NOW())')->execute([$id,$w,'Synthetic '.$id,$json,$name]);
            $pdo->prepare('INSERT INTO offer_address_maps VALUES(1,?,1,NOW())')->execute([$id]);
        }
        $pdo->prepare('UPDATE customer_address_maps SET image_name=? WHERE id=1')->execute([$name]);
        foreach(['baseline','current'] as $variant){
            if($variant==='baseline'&&!class_exists(App\Tenancy\BaselineTenantOfferPdfMaps::class))continue;
            $reader=$variant==='baseline'?new App\Tenancy\BaselineTenantOfferPdfMaps($pdo,$root):$service;
            $pdo->record=true;$pdo->queries=0;memory_reset_peak_usage();$memory=memory_get_usage();$start=hrtime(true);
            $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');$pdo->beginTransaction();
            try{$result=$reader->capture(1,$w,1);}finally{$pdo->rollBack();$pdo->record=false;}
            $performance[]=['variant'=>$variant,'maps'=>$count,'queries'=>$pdo->queries,'milliseconds'=>round((hrtime(true)-$start)/1e6,3),'peak_additional_bytes'=>memory_get_peak_usage()-$memory,'image_bytes'=>$count*strlen($png)];
            $assert(count($result)===$count,$variant.' complete capture '.$count.' maps');
            if($variant==='baseline')$expected=$result;
            elseif(isset($expected)){$assert($result===$expected,'baseline and current complete content identical for '.$count.' maps');unset($expected);}
        }
    }
    $pdo->prepare('INSERT INTO customer_address_maps VALUES(101,?,1,?,?,?,NOW())')->execute([$w,'Limit',$json,$name]);$pdo->exec('INSERT INTO offer_address_maps VALUES(1,101,1,NOW())');
    $deny('existing 100-map limit retained',fn()=>$capture());
    $plan=$pdo->query('EXPLAIN SELECT a.map_id,m.id,m.tenant_id,m.customer_id,m.title,m.rows_json,m.image_name FROM offer_address_maps a LEFT JOIN customer_address_maps m ON m.id=a.map_id WHERE a.offer_id=1 ORDER BY a.created_at,a.map_id LIMIT 101 LOCK IN SHARE MODE')->fetchAll();
    $pdo->exec('DELETE FROM offer_address_maps');
    $assert($capture()===[],'unassigned maps excluded');
    if($out=getenv('WECONNECT_MAP_PDF_FIXTURE_OUTPUT')){
        repairAssert(str_starts_with($out,'/private/tmp/weconnect-address-map-pdf-'),'PDF fixture output must be isolated');
        file_put_contents($out,json_encode(['before'=>$before,'after'=>$after],JSON_THROW_ON_ERROR));
    }
    echo json_encode(['count'=>count($checks),'passed'=>$checks,'performance'=>$performance,'plan'=>$plan,'transport_calls'=>0],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)."\n";
}finally{
    if($pdo->inTransaction())$pdo->rollBack();$_ENV=$oldEnv;
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($it as $file){if($file->isDir()&&!$file->isLink())rmdir($file->getPathname());else unlink($file->getPathname());}rmdir($root);
}
