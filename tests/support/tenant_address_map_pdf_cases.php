<?php
declare(strict_types=1);
require dirname(__DIR__,2).'/vendor/autoload.php';
use App\Tenancy\{TenantAddressMapReader,TenantAddressMapPdfContext,TenantAddressMapPdfExport,TenantAddressMapFiles,TenantLeadPdfMaps,TenantDesignCatalog};
use App\Services\{AddressMapPdfService,AddressMapSnapshotService};
$checks=[];$assert=static function(bool $ok,string $name)use(&$checks):void{repairAssert($ok,$name);$checks[]=$name;};
$deny=static function(string $name,callable $call)use($assert,$pdo):void{
    try{$call();}catch(DomainException|RuntimeException $error){
        if($error instanceof PDOException)throw $error;
        $assert(!$pdo->inTransaction(),$name);return;
    }throw new RuntimeException('Expected denial: '.$name);
};
$pdo->exec('CREATE TABLE customer_address_maps(id INT PRIMARY KEY,tenant_id INT UNSIGNED NULL,customer_id INT,title VARCHAR(180),rows_json MEDIUMTEXT,image_name VARCHAR(80),created_by INT,created_at DATETIME) ENGINE=InnoDB');
$pdo->exec('CREATE TABLE offer_address_maps(offer_id INT,map_id INT,PRIMARY KEY(offer_id,map_id))');
$pdo->exec('CREATE TABLE lead_address_maps(lead_id BIGINT UNSIGNED,map_id INT,created_by INT,created_at DATETIME,PRIMARY KEY(lead_id,map_id),INDEX(map_id)) ENGINE=InnoDB');
$pdo->exec("INSERT INTO tenant_permission_scopes VALUES($w,'customers',1),($g,'customers',1),($w,'leads',1),($g,'leads',1)");
$pdo->exec("INSERT INTO tenant_role_permissions VALUES($w,1,'customers',2),($g,3,'customers',2),($w,1,'leads',2),($g,3,'leads',2);INSERT INTO tenant_action_policies VALUES($w,'customers',1),($g,'customers',1)");
$pdo->exec("INSERT INTO tenant_role_action_permissions VALUES($w,1,'customers','action.address_map.pdf',1),($g,3,'customers','action.address_map.pdf',1)");
$pdo->exec("INSERT INTO leads(id,tenant_id,customer_id,responsible_user_id,lead_type_code,status_code,subject,source,created_at) VALUES(31,$w,1,1,'call','open','Synthetic lead','manual',NOW()),(32,$g,1,1,'call','open','Other lead','manual',NOW()),(33,$w,1,1,'call','open','Empty lead','manual',NOW())");
$pdo->exec('CREATE TABLE tenant_design_parameter_profiles(scope_id INT PRIMARY KEY,values_json LONGTEXT)');
$pdo->exec('CREATE TABLE tenant_brand_media(scope_id INT,sha256 CHAR(64),mime_type VARCHAR(100),file_name VARCHAR(190),contents LONGBLOB,PRIMARY KEY(scope_id,sha256))');
$pdo->exec('CREATE TABLE tenant_brand_media_legacy_assignment(id INT PRIMARY KEY);INSERT INTO tenant_brand_media_legacy_assignment VALUES(1)');
$pdo->exec('CREATE TABLE tenant_design_parameter_assets(sha256 CHAR(64) PRIMARY KEY,mime_type VARCHAR(100),file_name VARCHAR(190),contents LONGBLOB)');
$pdo->exec('CREATE TABLE tenant_design_parameter_history(scope_id INT,before_values LONGTEXT,after_values LONGTEXT)');
$pdo->exec('CREATE TABLE tenant_design_profiles(scope_id INT PRIMARY KEY,tenant_id INT NULL,values_json LONGTEXT)');
$pdo->exec('CREATE TABLE offer_settings(setting_key VARCHAR(100) PRIMARY KEY,setting_value TEXT,is_active TINYINT)');
// Grundmandant GM-3b-2 (26.11.2026): Wenzel typography comes from its design profile; differing offer_settings must be ignored.
$pdo->exec("INSERT INTO offer_settings VALUES('pdf_font_family','DejaVu Serif',1),('pdf_font_size_base','14',1),('pdf_margin_top_mm','99',1),('pdf_margin_bottom_mm','99',1)");
$wenzelTypography=['pdf_font_family'=>'Montserrat','pdf_font_size_base'=>'10','pdf_margin_top_mm'=>'28','pdf_margin_bottom_mm'=>'22'];
// GM-5 (30.11.2026, Nutzerentscheidung): every tenant reads typography and margins from its design profile; the older
// tenant_design_profiles value (DejaVu Sans 12) must be ignored.
$otherTypography=['pdf_font_family'=>'Helvetica','pdf_font_size_base'=>'11','pdf_margin_top_mm'=>'35','pdf_margin_bottom_mm'=>'25'];
$pdo->prepare('INSERT INTO tenant_design_profiles VALUES(0,NULL,?)')->execute([json_encode(TenantDesignCatalog::defaults())]);
$pdo->prepare('INSERT INTO tenant_design_profiles VALUES(?,?,?)')->execute([$g,$g,json_encode(['pdf_font_family'=>'DejaVu Sans','pdf_font_size_base'=>'12'])]);
$oldEnv=$_ENV;$_ENV['APP_ENV']='local';$_ENV['TENANT_OFFER_READS']='1';$_ENV['TENANT_WORKSPACE_UI']='1';$_ENV['TENANT_DESIGN_PARAMETERS']='1';$_ENV['TENANT_LEAD_WORKFLOWS']='1';
$root='/private/tmp/weconnect-map-pdf-synthetic-'.bin2hex(random_bytes(6));mkdir($root,0700);
$heads=[];
foreach(['base','own','other']as$key){
    $pdf=new Mpdf\Mpdf(['tempDir'=>$root.'/mpdf']);
    $pdf->WriteFixedPosHTML('<b>SYNTHETISCHES BRIEFPAPIER '.$key.'</b>',15,8,180,10);
    $heads[$key]=$pdf->Output('','S');
    $scope=match($key){'base'=>0,'own'=>$w,'other'=>$g};$sha=hash('sha256',$heads[$key]);
    $pdo->prepare('INSERT INTO tenant_brand_media VALUES(?,?,?, ?,?)')->execute([$scope,$sha,'application/pdf','synthetic.pdf',$heads[$key]]);
    $pdo->prepare('INSERT INTO tenant_design_parameter_profiles VALUES(?,?)')->execute([$scope,json_encode(['asset:offer_letterhead_pdf'=>$sha]+($key==='own'?$wenzelTypography:($key==='other'?$otherTypography:[])))]);
}
$ownProfile=json_encode(['asset:offer_letterhead_pdf'=>hash('sha256',$heads['own'])]+$wenzelTypography);
$im=imagecreatetruecolor(1200,720);imagefill($im,0,0,imagecolorallocate($im,230,236,225));
imagestring($im,5,50,50,'SYNTHETISCHE KARTE',imagecolorallocate($im,40,60,90));ob_start();imagepng($im);$png=ob_get_clean();unset($im);
$files=new TenantAddressMapFiles($root);$image=$files->create($w,$png);$foreign=$files->create($g,$png);
$row=['line'=>1,'label'=>'Müller & Söhne','street'=>'Teststraße 1','zip'=>'1010','city'=>'Wien','country_code'=>'AT','status'=>'located','lat'=>48.2,'lng'=>16.3];
$rows=[];for($i=1;$i<=125;++$i){$r=$row;$r['line']=$i;$r['label'].=' Standort '.$i;$rows[]=$r;}
$json=json_encode(['rows'=>$rows]);
$insert=$pdo->prepare('INSERT INTO customer_address_maps VALUES(?,?,?,?,?,?,1,NOW())');
$insert->execute([1,$w,1,'Synthetic card',$json,$image['image_name']]);$insert->execute([2,$g,1,'Other card',$json,$foreign['image_name']]);
$pdo->exec("INSERT INTO lead_address_maps VALUES(31,1,1,NOW()),(32,2,1,NOW())");
$reader=new TenantAddressMapReader($pdo,$root);$lead=new TenantLeadPdfMaps($pdo,$root);
$capture=static fn(int $actor=1,int $tenant=0,int $id=1)=>$reader->exportForPdf($actor,$tenant?:$w,$id,'ignored',[]);
$consume=static function(?array $context,iterable $maps)use($pdo):array{
    repairAssert(!$pdo->inTransaction(),'Rendering occurs inside DB transaction');
    $result=[];foreach($maps as $entry)$result[]=$entry;
    return ['context'=>$context,'maps'=>$result];
};
$leadCapture=static fn(int $actor=1,int $tenant=0,int $id=31)=>$lead->withCaptured($actor,$tenant?:$w,$id,$consume);
$performance=[];
try{
    $first=$capture();
    $assert($first['pdf']['letterhead']===$heads['own'],'own tenant design letterhead used');
    $assert($first['pdf']['settings']['font_family']==='Montserrat'&&$first['pdf']['settings']['margin_top']===28.0,'Wenzel typography and margins from its design profile, offer_settings ignored');
    $pdo->prepare("UPDATE tenant_design_parameter_profiles SET values_json='{}' WHERE scope_id=?")->execute([$w]);
    $assert($capture()['pdf']['letterhead']===$heads['base'],'explicit base-profile inheritance retained');
    $pdo->prepare('UPDATE tenant_design_parameter_profiles SET values_json=? WHERE scope_id=?')->execute([json_encode(['asset:offer_letterhead_pdf'=>'']),$w]);
    $deny('explicitly empty profile has no company/global fallback',$capture);
    $pdo->prepare('UPDATE tenant_design_parameter_profiles SET values_json=? WHERE scope_id=?')->execute([json_encode(['asset:offer_letterhead_pdf'=>hash('sha256',$heads['other'])]),$w]);
    $deny('foreign tenant media hash rejected',$capture);
    $pdo->prepare('UPDATE tenant_design_parameter_profiles SET values_json=? WHERE scope_id=?')->execute([$ownProfile,$w]);
    $other=$capture(1,$g,2);
    $assert($other['pdf']['letterhead']===$heads['other']&&$other['pdf']['settings']['font_family']==='Helvetica'&&$other['pdf']['settings']['font_size_base']===11.0&&$other['pdf']['settings']['margin_top']===35.0&&$other['pdf']['settings']['margin_bottom']===25.0&&$other['pdf']['settings']['margin_left']===15.0,'other tenant uses its own media, typography and margins from its design profile, no Wenzel values, older design table ignored');
    $pdo->prepare('UPDATE tenant_brand_media SET contents=? WHERE scope_id=?')->execute(['%PDF-damaged',$w]);
    $deny('tampered media rejected',$capture);$pdo->prepare('UPDATE tenant_brand_media SET contents=? WHERE scope_id=?')->execute([$heads['own'],$w]);
    $_ENV['TENANT_DESIGN_PARAMETERS']='0';$deny('design technical gate',$capture);$_ENV['TENANT_DESIGN_PARAMETERS']='1';
    $pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'customers','action.address_map.pdf',0)");
    $deny('single export requires own PDF action',$capture);
    $attached=$leadCapture();$assert(count($attached['maps'])===1,'attached lead map does not acquire standalone-tool PDF action');
    $pdo->exec('DELETE FROM tenant_user_action_overrides');
    $assert($attached['context']['letterhead']===$heads['own']&&$attached['maps'][0]['image']===$png,'lead capture preserves image and selected design letterhead');
    $pdo->exec('UPDATE leads SET customer_id=2 WHERE id=31');
    $assert(count($leadCapture()['maps'])===1,'same-tenant historical map retained after lead customer change');$pdo->exec('UPDATE leads SET customer_id=1 WHERE id=31');
    foreach([2,999] as $bad){
        $pdo->exec("UPDATE lead_address_maps SET map_id=$bad WHERE lead_id=31");
        $deny('foreign or missing lead map '.$bad,$leadCapture);
    }$pdo->exec('UPDATE lead_address_maps SET map_id=1 WHERE lead_id=31');
    $deny('foreign parent lead',fn()=>$leadCapture(1,$w,32));
    $pdo->exec('UPDATE customer_address_maps SET tenant_id=NULL WHERE id=1');$deny('unassigned map denied',$leadCapture);$pdo->exec("UPDATE customer_address_maps SET tenant_id=$w WHERE id=1");
    $pdo->prepare('UPDATE customer_address_maps SET image_name=? WHERE id=1')->execute([$foreign['image_name']]);$deny('foreign file directory denied',$leadCapture);$pdo->prepare('UPDATE customer_address_maps SET image_name=? WHERE id=1')->execute([$image['image_name']]);
    $pdo->exec("UPDATE users SET status='locked' WHERE id=1");$deny('locked single exporter',$capture);$deny('locked lead exporter',$leadCapture);$pdo->exec("UPDATE users SET status='active' WHERE id=1");
    $pdo->exec("INSERT INTO roles VALUES(90,'sysadmin','Sysadmin');INSERT INTO user_roles VALUES(3,90)");
    $assert($capture(3)['pdf']['letterhead']===$heads['own']&&count($leadCapture(3)['maps'])===1,'global sysadmin works without membership or grants');
    $pdo->exec("UPDATE users SET status='locked' WHERE id=3");$deny('locked global single exporter',fn()=>$capture(3));$deny('locked global lead exporter',fn()=>$leadCapture(3));$pdo->exec("UPDATE users SET status='active' WHERE id=3");
    $pdo->exec('DELETE FROM user_roles WHERE user_id=3');$deny('global role revocation for single export',fn()=>$capture(3));$deny('global role revocation for lead export',fn()=>$leadCapture(3));
    $pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(1,$w,'leads',0)");$deny('lead data permission revoked',$leadCapture);$pdo->exec('DELETE FROM tenant_user_permission_overrides');
    $pdo->prepare("UPDATE tenant_design_parameter_profiles SET values_json='{}' WHERE scope_id=?")->execute([$w]);$pdo->exec("UPDATE tenant_design_parameter_profiles SET values_json='{}' WHERE scope_id=0");
    $empty=$leadCapture(1,$w,33);$assert($empty===['context'=>null,'maps'=>[]],'lead without maps does not require map letterhead');
    $deny('attached maps require design letterhead',$leadCapture);
    $pdo->prepare('UPDATE tenant_design_parameter_profiles SET values_json=? WHERE scope_id=?')->execute([$ownProfile,$w]);
    $pdo->prepare('UPDATE tenant_design_parameter_profiles SET values_json=? WHERE scope_id=0')->execute([json_encode(['asset:offer_letterhead_pdf'=>hash('sha256',$heads['base'])])]);
    $streams=count(get_resources('stream'));
    $deny('render callback failure cleaned',fn()=>$lead->withCaptured(1,$w,31,static function(){throw new RuntimeException('synthetic renderer failure');}));
    $assert(count(get_resources('stream'))===$streams,'failed render closes private spool');
    $stable=$lead->withCaptured(1,$w,31,static function($context,$maps)use($image,$png):array{
        file_put_contents($image['path'],'changed after capture');
        try{return iterator_to_array($maps);}finally{file_put_contents($image['path'],$png);}
    });
    $assert($stable[0]['image']===$png,'spooled image survives later source replacement');
    $assert(count(get_resources('stream'))===$streams,'successful render closes private spool');
    $streamsBefore=get_resources('stream');$spoolPath=null;
    $lead->withCaptured(1,$w,31,static function($context,$maps)use($streamsBefore,&$spoolPath,$assert):void{
        $newStreams=array_diff_key(get_resources('stream'),$streamsBefore);
        $assert(count($newStreams)===1,'exactly one spool stream regardless of card count');
        $spool=reset($newStreams);$stat=fstat($spool);$spoolPath=stream_get_meta_data($spool)['uri'];
        $assert(($stat['mode']&0777)===0600,'private spool permissions are 0600');
        foreach($maps as $entry){}
    });
    $assert(is_string($spoolPath)&&!file_exists($spoolPath),'private spool file removed after success');
    $pdo->exec('INSERT INTO lead_address_maps VALUES(31,2,1,NOW())');
    $deny('later foreign map aborts whole capture',$leadCapture);
    $assert(count(get_resources('stream'))===$streams,'later capture failure closes already written spool');
    $pdo->exec('DELETE FROM lead_address_maps WHERE lead_id=31 AND map_id=2');
    $pdo->beginTransaction();$retained=false;try{$leadCapture();}catch(LogicException){$retained=$pdo->inTransaction();}finally{$pdo->rollBack();}
    $assert($retained,'caller transaction is retained');
    $_ENV['TENANT_LEAD_WORKFLOWS']='0';$deny('lead technical mode gate',$leadCapture);$_ENV['TENANT_LEAD_WORKFLOWS']='1';
    $writer=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;dbname='.$database.';charset=utf8mb4',$user,'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $writer->exec('SET innodb_lock_wait_timeout=1');$pdo->setAttribute(PDO::ATTR_STATEMENT_CLASS,[AddressMapPdfTestStatement::class,[$pdo]]);
    $blocked=false;$pdo->afterMapLock=static function()use($writer,&$blocked):void{
        try{$writer->exec("UPDATE customer_address_maps SET title='concurrent' WHERE id=1");}catch(PDOException $e){if(($e->errorInfo[1]??0)!==1205)throw $e;$blocked=true;}
    };
    $leadCapture();$assert($blocked,'lead map row stays locked until private image capture completes');
    $lead->withCaptured(1,$w,31,static function($context,$maps)use($writer):void{
        $writer->exec("UPDATE customer_address_maps SET title='after capture' WHERE id=1");foreach($maps as $map){}
    });$assert(true,'writer proceeds during PDF callback after capture commit');
    $pdo->exec("UPDATE customer_address_maps SET title='Synthetic card' WHERE id=1");
    $deny('revocation during lead rendering stops output',fn()=>$lead->withCaptured(1,$w,31,static function($context,$maps)use($pdo):string{$pdo->exec("UPDATE users SET status='locked' WHERE id=1");return 'not delivered';}));
    $pdo->exec("UPDATE users SET status='active' WHERE id=1");
    $exporter=new TenantAddressMapPdfExport($pdo,$root);
    $binary=$exporter->create(1,$w,1,'ignored',[]);
    $assert(str_starts_with($binary,'%PDF-'),'standalone backend renders actual captured PDF');
    $tileCalls=0;
    $loader=static function(array $jobs)use($pdo,&$tileCalls):array{
        repairAssert(!$pdo->inTransaction(),'Tile rendering held a database transaction');++$tileCalls;
        $im=imagecreatetruecolor(256,256);ob_start();imagepng($im);$tile=ob_get_clean();unset($im);
        $tiles=[];foreach($jobs as $job)$tiles[implode('_',$job)]=$tile;return $tiles;
    };
    $unsaved=$exporter->create(1,$w,0,'Unsaved',[$row],0,$loader);
    $assert(str_starts_with($unsaved,'%PDF-')&&$tileCalls>0,'unsaved list exports without customer and renders tiles outside transaction');
    $deny('revocation during tiles stops standalone output',fn()=>$exporter->create(1,$w,0,'Unsaved',[$row],0,static function($jobs)use($loader,$pdo){$tiles=$loader($jobs);$pdo->exec("UPDATE users SET status='locked' WHERE id=1");return $tiles;}));
    $pdo->exec("UPDATE users SET status='active' WHERE id=1");
    $flat=str_repeat('c',48).'.png';file_put_contents($root.'/storage/customer_address_maps/'.$flat,str_pad($png,2*1024*1024,'x'));
    $legacyStorage=new AddressMapSnapshotService($root.'/storage/customer_address_maps');
    foreach([1,101] as $count){
        for($i=3;$i<=$count+1;++$i){$insert->execute([$i,$w,1,'Many '.$i,$json,$image['image_name']]);$pdo->prepare('INSERT INTO lead_address_maps VALUES(31,?,1,NOW())')->execute([$i]);}
        $pdo->prepare('UPDATE customer_address_maps SET image_name=? WHERE tenant_id=?')->execute([$flat,$w]);
        $pdo->record=true;$pdo->queries=0;memory_reset_peak_usage();$memory=memory_get_usage();$start=hrtime(true);
        $oldMaps=$legacyStorage->forLead($pdo,31);$oldCount=0;
        foreach($oldMaps as $oldMap){$oldImage=file_get_contents($legacyStorage->imagePath($oldMap));++$oldCount;unset($oldImage);}
        $pdo->record=false;$performance[]=['variant'=>'legacy_map_read','maps'=>$count,'queries'=>$pdo->queries,'milliseconds'=>round((hrtime(true)-$start)/1e6,3),'peak_additional_bytes'=>memory_get_peak_usage()-$memory,'image_bytes_each'=>2*1024*1024];unset($oldMaps,$oldMap);
        $assert($oldCount===$count,'legacy comparison retains entire map set '.$count);
        $pdo->record=true;$pdo->queries=0;memory_reset_peak_usage();$memory=memory_get_usage();$start=hrtime(true);
        $seen=$lead->withCaptured(1,$w,31,static function($context,$maps):int{$n=0;foreach($maps as $map)++$n;return $n;});
        $pdo->record=false;$performance[]=['variant'=>'authorized_capture_with_design','image_bytes_each'=>2*1024*1024,'maps'=>$count,'queries'=>$pdo->queries,'milliseconds'=>round((hrtime(true)-$start)/1e6,3),'peak_additional_bytes'=>memory_get_peak_usage()-$memory];
        $assert($seen===$count,'complete lead map collection '.$count.' without new quantity cap');
    }
    $plan=$pdo->query('EXPLAIN SELECT a.map_id,m.id,m.tenant_id,m.customer_id,m.title,m.rows_json,m.image_name,c.name customer_name
        FROM lead_address_maps a LEFT JOIN customer_address_maps m ON m.id=a.map_id
        LEFT JOIN customers c ON c.id=m.customer_id
        WHERE a.lead_id=31 ORDER BY a.created_at,m.id LOCK IN SHARE MODE')->fetchAll(PDO::FETCH_ASSOC);
    if($out=getenv('WECONNECT_MAP_PDF_OUTPUT')){
        repairAssert(str_starts_with($out,'/private/tmp/weconnect-address-map-lead-pdf-'),'Isolated PDF output required');
        if(!is_dir($out))mkdir($out,0700,true);
        file_put_contents($out.'/standalone.pdf',$binary);
        file_put_contents($out.'/fixture.json',json_encode(['map'=>$first['map'],'image'=>base64_encode($png),'context'=>['settings'=>$first['pdf']['settings'],'letterhead'=>base64_encode($heads['own'])]],JSON_THROW_ON_ERROR));
    }
    echo json_encode(['count'=>count($checks),'passed'=>$checks,'performance'=>$performance,'lead_map_query_plan'=>$plan,'network_calls'=>0],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)."\n";
}finally{
    if($pdo->inTransaction())$pdo->rollBack();$_ENV=$oldEnv;
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($it as $file){if($file->isDir()&&!$file->isLink())rmdir($file->getPathname());else unlink($file->getPathname());}rmdir($root);
}
