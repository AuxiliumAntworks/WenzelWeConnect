<?php
// Guarded disposable MariaDB database and temporary synthetic image only.
$root=sys_get_temp_dir().'/tenant-pdf-maps-'.bin2hex(random_bytes(8));
mkdir($root.'/storage/customer_address_maps',0700,true);
$name=str_repeat('a',48).'.png';$path=$root.'/storage/customer_address_maps/'.$name;
$png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=');
file_put_contents($path,$png);
$rows=json_encode([['line'=>1,'label'=>'Synthetic location','street'=>'Test','zip'=>'1010','city'=>'Wien','country_code'=>'AT','status'=>'located','lat'=>48.2,'lng'=>16.3]]);
try {
$pdo->exec("DELETE FROM tenant_user_action_overrides WHERE action_code='action.offers.pdf.open'");
$pdo->exec("INSERT INTO tenant_permission_scopes(tenant_id,scope_code,is_enabled) VALUES($w,'documents',1)");
$pdo->exec("INSERT INTO tenant_role_permissions VALUES($w,1,'documents',2)");
$pdo->prepare('INSERT INTO customer_address_maps VALUES(1,?,1,?,?,?)')->execute([$w,'Synthetic map',$rows,$name]);
$pdo->exec('INSERT INTO offer_address_maps VALUES(1,1,NOW())');
$service=new App\Tenancy\TenantOfferPdfMaps($pdo,$root);
$pdo->exec("INSERT INTO tenant_role_action_permissions VALUES($w,1,'offers','action.offers.cooperation.open',1)");
$capture=static function()use($pdo,$service,$w):array{
 $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');$pdo->beginTransaction();
 try{return $service->capture(1,$w,1);}finally{$pdo->rollBack();}
};
$captureKv=static function()use($pdo,$service,$w):array{
 $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');$pdo->beginTransaction();
 try{return $service->capture(1,$w,1,'cooperation.open');}finally{$pdo->rollBack();}
};
 $first=$capture();repairAssert(count($first)===1&&base64_decode($first[0]['image']['content_base64'])===$png,'Map bytes missing');
 repairAssert(!isset($first[0]['image_name'])&&!isset($first[0]['rows_json']),'Storage metadata leaked');
 $pdo->exec("UPDATE customer_address_maps SET tenant_id=$g WHERE id=1");$fails($capture);
 $pdo->exec("UPDATE customer_address_maps SET tenant_id=$w,customer_id=2 WHERE id=1");$fails($capture);
 $pdo->exec('UPDATE customer_address_maps SET customer_id=1 WHERE id=1');
 $pdo->exec("UPDATE tenant_role_permissions SET access_level=1 WHERE tenant_id=$w AND scope_code='documents'");$fails($capture);
 repairAssert(count($captureKv())===1,'Existing KV map gained an extra documents permission');
 $pdo->exec("UPDATE tenant_role_permissions SET access_level=2 WHERE tenant_id=$w AND scope_code='documents'");
 $pdo->exec("UPDATE customer_address_maps SET rows_json='broken' WHERE id=1");$fails($capture);
 $pdo->prepare('UPDATE customer_address_maps SET rows_json=? WHERE id=1')->execute([$rows]);
 unlink($path);symlink('/etc/hosts',$path);$fails($capture);unlink($path);
 file_put_contents($path,'not a PNG');$fails($capture);file_put_contents($path,$png);
 $pdo->exec("UPDATE customer_address_maps SET title='Changed map' WHERE id=1");
 repairAssert($capture()[0]['title']!==$first[0]['title']&&$first[0]['title']==='Synthetic map','Map snapshot changed retrospectively');
 $pdo->exec("UPDATE customer_address_maps SET image_name='../outside.png' WHERE id=1");$fails($capture);
 $pdo->prepare('UPDATE customer_address_maps SET image_name=? WHERE id=1')->execute([$name]);
 $pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.pdf.open',0)");$fails($capture);
 $pdo->exec("DELETE FROM tenant_user_action_overrides WHERE user_id=1 AND tenant_id=$w AND action_code='action.offers.pdf.open'");
 $pdo->exec('UPDATE offer_address_maps SET map_id=999');$fails($capture);
 $pdo->exec('DELETE FROM offer_address_maps');repairAssert($capture()===[],'Unassigned map included');
 echo "PDF maps: tenant/customer ownership, document access revocation, invalid JSON/PNG, symlink, missing reference and immutable captured values passed.\n";
}finally{
$pdo->exec("DELETE FROM tenant_role_action_permissions WHERE tenant_id=$w AND action_code='action.offers.cooperation.open'");
 $pdo->exec('DELETE FROM offer_address_maps');$pdo->exec('DELETE FROM customer_address_maps');
 if(is_file($path)||is_link($path))unlink($path);
 rmdir($root.'/storage/customer_address_maps');rmdir($root.'/storage');rmdir($root);
}
