<?php
declare(strict_types=1);
use App\Services\PublicOfferAssetService;

$_ENV['APP_ENV']='local';
$_SERVER['HTTP_HOST']='weconnect.wenzel-logistics.com';
$pdo->exec("CREATE TABLE wenzel_contact_departments(id INT PRIMARY KEY,name VARCHAR(100))");
$pdo->exec("CREATE TABLE wenzel_contacts(id INT PRIMARY KEY,name VARCHAR(100),department_id INT,is_active INT,sort_order INT,photo_path VARCHAR(255))");
$pdo->exec("CREATE TABLE offer_contact_assignments(offer_id INT,contact_id INT,assignment_role VARCHAR(40),show_on_pdf INT,show_on_offer INT)");
$pdo->exec("CREATE TABLE tenant_internal_contacts(tenant_id INT,contact_id INT,PRIMARY KEY(tenant_id,contact_id))");
$pdo->exec("INSERT INTO wenzel_contacts VALUES(11,'Processor',NULL,1,10,''),(12,'Sales',NULL,1,20,''),(13,'Other processor',NULL,1,30,''),(14,'Dispatcher',NULL,1,40,''),(15,'Other tenant',NULL,1,5,'')");
$pdo->exec("INSERT INTO offer_contact_assignments VALUES(1,11,'processor',1,1),(1,12,'sales',1,1),(1,13,'processor',1,1),(1,14,'dispatcher',1,1),(2,15,'processor',1,1)");
$pdo->exec("INSERT INTO tenant_internal_contacts VALUES(1,11),(1,12),(1,13),(1,14),(2,15)");
$root=dirname(__DIR__,2);$directory=$root.'/storage/contacts/portal-test-'.bin2hex(random_bytes(6));
mkdir($directory,0700,true);
$bytes=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jM1sAAAAASUVORK5CYII=');
file_put_contents($directory.'/photo.png',$bytes);
$relative=substr($directory,strlen($root)+1).'/photo.png';
$pdo->prepare('UPDATE wenzel_contacts SET photo_path=?')->execute([$relative]);
$read=static fn(int $id=11)=>PublicOfferAssetService::photo($pdo,$token,$id,$root);
$dump=static function()use($pdo):string{
    $rows=[];foreach($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $table)$rows[$table]=$pdo->query('SELECT * FROM `'.$table.'`')->fetchAll();
    return serialize($rows);
};
$check=static function(bool $allowed,string $message,int $id=11)use($pdo,$read,$dump,$bytes):void{
    $before=$dump();$asset=$read($id);
    repairAssert(($asset!==null)===$allowed,$message);
    if($allowed)repairAssert($asset['mime']==='image/png'&&file_get_contents($asset['path'])===$bytes,'Image bytes or type changed');
    repairAssert(!$pdo->inTransaction()&&$before===$dump(),'Photo read mutated database or left transaction open: '.$message);
};
$serverProcess=null;
try{
    try{$pdo->exec('UPDATE offers SET tenant_id=2');throw new RuntimeException('Cross-tenant binding change accepted');}catch(PDOException $error){repairAssert($error->getCode()==='23000','Unexpected FK error');}
    $check(true,'Assigned processor');$check(true,'Assigned sales',12);
    foreach([0,13,14,15,999] as $id)$check(false,'Non-visible, wrong-role, foreign or missing contact',$id);
    foreach([
        ["UPDATE tenant_offer_public_links SET is_enabled=0","UPDATE tenant_offer_public_links SET is_enabled=1"],
        ["UPDATE offers SET public_access_enabled=0","UPDATE offers SET public_access_enabled=1"],
        ["UPDATE offers SET hidden_at=NOW()","UPDATE offers SET hidden_at=NULL"],
        ["UPDATE app_tenants SET access_enabled=0 WHERE id=1","UPDATE app_tenants SET access_enabled=1 WHERE id=1"],
        ["UPDATE tenant_workspace_releases SET is_ready=0 WHERE tenant_id=1","UPDATE tenant_workspace_releases SET is_ready=1 WHERE tenant_id=1"],
        ["DELETE FROM tenant_internal_contacts WHERE tenant_id=1 AND contact_id=11","INSERT INTO tenant_internal_contacts VALUES(1,11)"],
        ["UPDATE wenzel_contacts SET is_active=0 WHERE id=11","UPDATE wenzel_contacts SET is_active=1 WHERE id=11"],
        ["UPDATE offer_contact_assignments SET show_on_pdf=0 WHERE contact_id=11","UPDATE offer_contact_assignments SET show_on_pdf=1 WHERE contact_id=11"],
    ] as [$deny,$restore]){$pdo->exec($deny);$check(false,$deny);$pdo->exec($restore);$check(true,'Restore: '.$restore);}
    $pdo->exec('UPDATE offer_contact_assignments SET show_on_pdf=NULL WHERE contact_id=11');$check(true,'Legacy show_on_offer fallback');
    $pdo->exec('UPDATE offer_contact_assignments SET show_on_offer=0 WHERE contact_id=11');$check(false,'Legacy visibility disabled');
    $pdo->exec('UPDATE offer_contact_assignments SET show_on_pdf=1,show_on_offer=1 WHERE contact_id=11');
    foreach(['weconnect.global-mind.at','unrelated.example','weconnect.wenzel-logistics.com.evil.test'] as $host){$_SERVER['HTTP_HOST']=$host;$check(false,'Foreign host');}
    $_SERVER['HTTP_HOST']='weconnect.wenzel-logistics.com';
    foreach(['TENANT_PUBLIC_OFFER_LINKS'] as $flag){$_ENV[$flag]='0';$check(false,'Disabled feature');$_ENV[$flag]='1';}
    foreach(['',strtoupper($token),$token.'x',str_repeat('a',48)] as $bad)repairAssert(PublicOfferAssetService::photo($pdo,$bad,11,$root)===null,'Invalid or foreign token accepted');
    $pdo->prepare('UPDATE offers SET public_access_token=?')->execute([str_repeat('b',48)]);$check(false,'Rotated token');$pdo->prepare('UPDATE offers SET public_access_token=?')->execute([$token]);
    $pdo->exec('UPDATE offers SET customer_id=2');$check(true,'Shared company stays shared');$pdo->exec('UPDATE offers SET customer_id=1');
    $pdo->beginTransaction();repairAssert($read()===null&&$pdo->inTransaction(),'Borrowed transaction was used or closed');$pdo->rollBack();
    $outside=$root.'/storage/private-test-'.bin2hex(random_bytes(5)).'.png';file_put_contents($outside,'not public');
    symlink($outside,$directory.'/escape.png');
    foreach([substr($outside,strlen($root)+1),substr($directory,strlen($root)+1).'/escape.png',substr($directory,strlen($root)+1).'/missing.png'] as $path){$pdo->prepare('UPDATE wenzel_contacts SET photo_path=? WHERE id=11')->execute([$path]);$check(false,'Missing, escaping or symlinked file');}
    $pdo->prepare('UPDATE wenzel_contacts SET photo_path=? WHERE id=11')->execute([$relative]);

    // Drive the real controller over HTTP. Only synthetic fixture credentials are passed.
    $socket=stream_socket_server('tcp://127.0.0.1:0',$errno,$error);repairAssert($socket!==false,'No test port');
    $address=stream_socket_get_name($socket,false);fclose($socket);
    $log=$directory.'/http.log';
    $serverProcess=proc_open([PHP_BINARY,'-S',$address,__DIR__.'/tenant_public_offer_photo_router.php'],[['pipe','r'],['file',$log,'a'],['file',$log,'a']],$pipes,$root,[
        'WECONNECT_TRANSITION_TEST_RUNTIME'=>$runtime,'WECONNECT_PORTAL_TEST_DATABASE'=>$database,
    ]);repairAssert(is_resource($serverProcess),'Test HTTP server failed');fclose($pipes[0]);
    for($i=0;$i<40;$i++){$probe=@stream_socket_client('tcp://'.$address,$errno,$error,0.05);if($probe){fclose($probe);break;}usleep(25000);}
    $request=static function(string $query,string $host='weconnect.wenzel-logistics.com')use($address):array{
        $context=stream_context_create(['http'=>['header'=>'Host: '.$host."\r\n",'ignore_errors'=>true,'timeout'=>5]]);
        $body=file_get_contents('http://'.$address.'/angebot/contact-photo?'.$query,false,$context);
        return [$body,strtolower(implode("\n",$http_response_header??[]))];
    };
    $query=http_build_query(['token'=>$token,'id'=>11]);
    [$body,$headers]=$request($query);repairAssert($body===$bytes&&str_contains($headers,'200 ok')&&str_contains($headers,'content-type: image/png'),'Controller image response differs');
    foreach(['no-store','referrer-policy: no-referrer','noindex'] as $header)repairAssert(str_contains($headers,$header),'Missing bearer privacy header');
    repairAssert(!str_contains($headers,'max-age=86400'),'Revocable photo publicly cached');
    foreach([$query.'&id[]=11',http_build_query(['token'=>[$token],'id'=>11]),http_build_query(['token'=>$token,'id'=>15]),http_build_query(['token'=>$token,'id'=>'11oops']),http_build_query(['token'=>$token])] as $invalid){[$body,$headers]=$request($invalid);repairAssert($body===''&&str_contains($headers,'404'),'Malformed/foreign image request accepted');}
    [$body,$headers]=$request($query,'weconnect.global-mind.at');repairAssert($body===''&&str_contains($headers,'404'),'Foreign-host HTTP access');
    $pdo->exec('UPDATE tenant_offer_public_links SET is_enabled=0');[$body,$headers]=$request($query);repairAssert($body===''&&str_contains($headers,'404'),'Revoked HTTP image available');$pdo->exec('UPDATE tenant_offer_public_links SET is_enabled=1');
    $_SESSION['user']=['id'=>1,'role'=>'sysadmin'];$pdo->exec('DELETE FROM tenant_internal_contacts WHERE tenant_id=1 AND contact_id=11');$check(false,'Authenticated Sysadmin session must not widen bearer');$pdo->exec('INSERT INTO tenant_internal_contacts VALUES(1,11)');
    $pdo->exec('RENAME TABLE tenant_internal_contacts TO missing_contact_grants');$check(false,'Missing contact grants fail closed');$pdo->exec('RENAME TABLE missing_contact_grants TO tenant_internal_contacts');
    $check(true,'Final control');
    echo "Public contact photos: unchanged bytes/selection, tenant/contact/host/link boundaries, live revocation, read-only data, filesystem containment and real controller HTTP headers passed.\n";
}finally{
    if(is_resource($serverProcess)){proc_terminate($serverProcess);proc_close($serverProcess);}
    foreach(glob($directory.'/*')?:[] as $file)unlink($file);rmdir($directory);
    if(isset($outside)&&is_file($outside))unlink($outside);
}
