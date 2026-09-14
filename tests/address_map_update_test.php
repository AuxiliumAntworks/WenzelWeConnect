<?php
declare(strict_types=1);
require __DIR__.'/support/tender_portal_bootstrap.php';
use App\Services\AddressMapSnapshotService as Storage;
use App\Services\AddressMapService;
$pdo=portalFixture();
foreach(['319_customer_address_maps','320_lead_address_maps'] as $migration){
 $sql=file_get_contents(__DIR__.'/../_database/migrations/'.$migration.'.sql');
 $sql=str_replace('id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY','id INTEGER PRIMARY KEY AUTOINCREMENT',$sql);
 $sql=preg_replace('/^    INDEX .*\n/m','',$sql);$sql=preg_replace('/,?\s*\) ENGINE=[^;]+;/m',');',$sql);$pdo->exec($sql);
}
$root=sys_get_temp_dir().'/address-map-update-'.bin2hex(random_bytes(5));$storage=new Storage($root);
$rows=(new AddressMapService())->parse("Land\tPLZ\tOrt\tName des Standortes\nAT\t1010\tWien\tBüro");
$rows[0]=array_merge($rows[0],['lat'=>48.2085,'lng'=>16.3721,'status'=>'located']);
$loader=static function(array $jobs):array{$im=imagecreatetruecolor(256,256);ob_start();imagepng($im);$png=ob_get_clean();$tiles=[];foreach($jobs as $job)$tiles[implode('_',$job)]=$png;return $tiles;};
try{
 $id=$storage->save($pdo,1,'Vorher',$rows,1,$loader);$old=$storage->find($pdo,$id);$oldPath=$storage->imagePath($old);
 $pdo->exec('INSERT INTO offer_address_maps VALUES(8,'.$id.',1,NOW())');
 $pdo->exec('INSERT INTO lead_address_maps VALUES(7,'.$id.',1,NOW())');
 $rows[0]['label']='Zentrale Österreich';$source=Storage::sourceTable($rows);
 $updated=$storage->save($pdo,1,'Nachher Ä',$rows,2,$loader,$source,mapId:$id);
 $map=$storage->find($pdo,$id);$path=$storage->imagePath($map);
 portalCheck($updated===$id && (int)$pdo->query('SELECT COUNT(*) FROM customer_address_maps')->fetchColumn()===1,'Update retains ID and single customer entry');
 portalCheck($map['title']==='Nachher Ä' && $map['rows'][0]['label']==='Zentrale Österreich' && $map['source']===$source,'Title, rows and editable source updated');
 portalCheck($map['created_at']===$old['created_at'] && $map['created_by']===$old['created_by'],'Creation metadata preserved');
 portalCheck($path!==$oldPath && !is_file($oldPath) && is_file($path),'New image replaces previous file');
 portalCheck($storage->forOffer($pdo,8)[0]['title']==='Nachher Ä' && (int)$pdo->query('SELECT map_id FROM lead_address_maps WHERE lead_id=7')->fetchColumn()===$id,'Existing offer and lead associations retained');
 $same=$storage->save($pdo,1,'Nachher Ä',$rows,2,$loader,$source,mapId:$id);
 portalCheck($same===$id && count(glob($root.'/*.png'))===1,'Repeated save retains one row and image');
 $path=$storage->imagePath($storage->find($pdo,$id));
 portalReject(fn()=>$storage->save($pdo,2,'Fremd',$rows,1,$loader,mapId:$id));
 portalReject(fn()=>$storage->save($pdo,1,'Fehlt',$rows,1,$loader,mapId:999));
 portalReject(fn()=>$storage->save($pdo,1,'Ungültig',$rows,1,$loader,mapId:-1));
 portalCheck(count(glob($root.'/*.png'))===1,'Rejected updates do not leave images');
 $pdo->exec("CREATE TRIGGER reject_map_update BEFORE UPDATE ON customer_address_maps BEGIN SELECT RAISE(FAIL,'fixture failure'); END");
 try{$storage->save($pdo,1,'Fehler',$rows,2,$loader,mapId:$id);throw new LogicException('Expected SQL failure');}catch(PDOException){}
 portalCheck($storage->find($pdo,$id)['title']==='Nachher Ä' && is_file($path) && count(glob($root.'/*.png'))===1 && !$pdo->inTransaction(),'SQL rollback preserves previous map/image and cleans replacement');
 $pdo->exec('DROP TRIGGER reject_map_update');
 $newId=$storage->save($pdo,1,'Zusätzliche Karte',$rows,1,$loader);
 portalCheck($newId!==$id && count($storage->forCustomer($pdo,1))===2,'Explicit new map creates separate entry');
 echo "Address map in-place update, isolation, associations, image replacement and rollback tests passed.\n";
}finally{foreach(glob($root.'/*')?:[] as $file)unlink($file);if(is_dir($root))rmdir($root);}
