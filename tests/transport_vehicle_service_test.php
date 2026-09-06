<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/bootstrap.php';

use App\Services\TransportVehicleService;

$check=static function(bool $ok,string $message): void { if (!$ok) { throw new RuntimeException($message); } };
$pdo=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
// Reuse migration columns; only MySQL storage/index syntax is adapted for isolated SQLite execution.
$sql=explode(';',(string)file_get_contents(dirname(__DIR__).'/_database/migrations/308_transport_vehicles.sql'))[0];
$sql=str_replace('INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY','INTEGER PRIMARY KEY AUTOINCREMENT',$sql);
$sql=preg_replace('/,\s*KEY idx_transport_vehicles_active \(is_active,name\)/','',$sql);
$sql=preg_replace('/\) ENGINE=.*$/s',')',$sql);
$pdo->exec($sql);
        foreach (['body_code TEXT', 'body_certificate TEXT', 'load_plan_ref TEXT', 'load_limits TEXT'] as $column) {
            $existing=$pdo->query('PRAGMA table_info(transport_vehicles)')->fetchAll(PDO::FETCH_ASSOC);
            if (!in_array(explode(' ', $column)[0],array_column($existing,'name'),true)) { $pdo->exec('ALTER TABLE transport_vehicles ADD COLUMN '.$column); }
        }
$service=new TransportVehicleService($pdo);
$check($service->all()===[],'Empty catalog.');
$data=['id'=>0,'name'=>'Trailer ÄÖÜ','vehicle_type'=>'trailer','length_cm'=>'1360,5','width_cm'=>248,'height_cm'=>270,'payload_kg'=>24000,'rear_height_cm'=>260,'rear_width_cm'=>245,'side_height_cm'=>265,'side_width_cm'=>1300,'notes'=>'Rungen beachten','is_active'=>'1'];
$id=$service->save($data); $record=$service->find($id);
$check($id>0 && $record['name']===$data['name'] && (float)$record['length_cm']===1360.5 && count($service->all(true))===1,'Insert and reload.');
$profile=$data;
$profile['id']=$id; $profile['body_code']='XL'; $profile['body_certificate']='Aufbau-Testnachweis'; $profile['load_plan_ref']='Lastverteilung-Testnachweis'; $profile['load_limits']='0;10000;450;700';
$service->save($profile); $stored=$service->find($id);
$check($stored['body_code']==='XL' && $stored['load_limits']==='0;10000;450;700' && $stored['load_plan_ref']==='Lastverteilung-Testnachweis','Manufacturer references and load limits must persist.');
$data['id']=$id; $data['vehicle_type']='anhanger'; $data['side_height_cm']=0; $data['is_active']='0';
$service->save($data);
$check(count($service->all())===1 && $service->all(true)===[] && $service->find($id)['vehicle_type']==='anhanger','Update and deactivate without delete.');
$data['is_active']='1'; $service->save($data);
$check(count($service->all(true))===1,'Reactivate.');
$emptyEditor='{"time":1788700524292,"blocks":[],"version":"2.31.6"}';
$editorNote=json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'Rungen <b>beachten</b>']]]]);
$pdo->prepare('UPDATE transport_vehicles SET notes=?,load_limits=? WHERE id=?')->execute([$emptyEditor,$emptyEditor,$id]);
$check($service->find($id)['notes']==='' && $service->all(true)[0]['notes']==='' && $service->find($id)['load_limits']==='', 'Existing empty editor JSON must not leak into selection or editing.');
$pdo->prepare('UPDATE transport_vehicles SET notes=? WHERE id=?')->execute([$editorNote,$id]);
$check($service->all(true)[0]['notes']==='Rungen beachten','Existing rich notes must remain readable.');
$service->save(array_replace($data,['notes'=>$editorNote,'load_limits'=>$emptyEditor]));
$check($pdo->query('SELECT notes FROM transport_vehicles')->fetchColumn()==='Rungen beachten','Save legacy editor content as plain text.');
foreach (['16000;24000;600;750', json_encode(['time'=>1788700524292,'blocks'=>[['type'=>'paragraph','data'=>['text'=>'16000;24000;600;750']]],'version'=>'2.31.6'])] as $userRange) {
    $service->save(array_replace($data,['load_limits'=>$userRange,'load_plan_ref'=>'']));
    $selected=$service->all(true)[0];
    $check($selected['load_limits']==='16000;24000;600;750','Reported range must survive save and trailer selection, including legacy Editor.js.');
    $result=(new \App\Services\TrailerLoadingService())->calculate(['vehicle'=>$selected,'items'=>[['name'=>'Euro','quantity'=>33,'length_cm'=>120,'width_cm'=>80,'height_cm'=>120,'weight_kg'=>500,'rotate'=>'1']]]);
    $check($result['best']['securing']['distribution']==='within','Reported range must calculate without a number error after vehicle selection.');
}
foreach (['transport-vehicles.php','transport-securing-fields.php'] as $view) {
    preg_match_all('/<textarea\\b[^>]*>/',file_get_contents(dirname(__DIR__).'/app/Views/tools/'.$view),$textareas);
    foreach ($textareas[0] as $textarea) { $check(str_contains($textarea,'data-editorjs="off"'),'Plain trailer fields must opt out of global Editor.js.'); }
}
foreach (['name'=>'','vehicle_type'=>'truck','height_cm'=>0,'payload_kg'=>-1,'id'=>999,'rear_height_cm'=>[]] as $field=>$bad) {
    try { $service->save(array_replace($data,[$field=>$bad])); throw new RuntimeException('Invalid vehicle accepted: '.$field); } catch(InvalidArgumentException) {}
}
$check(count($service->all())===1 && $service->find(999)===null,'Invalid writes do not mutate catalog.');
$pdo->exec('CREATE TABLE freight_pallet_types (id INTEGER PRIMARY KEY,name TEXT,length_cm REAL,width_cm REAL,is_active INTEGER,sort_order INTEGER)');
$pdo->exec("INSERT INTO freight_pallet_types VALUES (1,'Euro',120,80,1,1),(2,'Inactive',100,100,0,2),(3,'Unknown',NULL,NULL,1,3)");
$check(count($service->loadEquipment())===1,'Only active equipment with dimensions.');
echo "Transport vehicle service: OK\n";
