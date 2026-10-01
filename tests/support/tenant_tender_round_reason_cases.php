<?php
use App\Services\TenderRoundReasonService as Reasons;
$pdo->exec("CREATE TABLE offer_settings(id INT AUTO_INCREMENT PRIMARY KEY,setting_key VARCHAR(100) UNIQUE,setting_value TEXT,setting_type VARCHAR(20),label VARCHAR(150),description TEXT,is_active TINYINT,created_at DATETIME,updated_at DATETIME)");
$pdo->exec('CREATE TABLE permissions(id INT PRIMARY KEY,code VARCHAR(100))');
$pdo->exec('CREATE TABLE role_permissions(role_id INT,permission_id INT)');
$pdo->exec("INSERT INTO permissions VALUES(1,'tenders.view'),(2,'offers.templates'),(3,'tenders.edit')");
$pdo->exec('INSERT INTO user_roles(user_id,role_id) VALUES(99,99)');
$defaults=Reasons::defaults();
repairAssert(Reasons::rows($pdo)===$defaults,'Default reasons missing');
$input=['reason_version'=>Reasons::version($defaults),'reason_code'=>array_column($defaults,'code'),'reason_name'=>array_column($defaults,'name'),'reason_sort'=>['10','20'],'reason_active'=>[0=>'1',1=>'1']];
$blocked(fn()=>Reasons::save($pdo,3,$input),'Unprivileged user changed reasons');
$pdo->exec("UPDATE users SET status='locked' WHERE id=99");
$blocked(fn()=>Reasons::save($pdo,99,$input),'Locked sysadmin changed reasons');
$pdo->exec("UPDATE users SET status='active' WHERE id=99");
$pdo->exec('DELETE FROM user_roles WHERE user_id=99');
$blocked(fn()=>Reasons::save($pdo,99,$input),'Revoked sysadmin changed reasons');
$pdo->exec('INSERT INTO user_roles(user_id,role_id) VALUES(99,99)');
Reasons::save($pdo,99,$input);
repairAssert(Reasons::rows($pdo)===$defaults,'Saved reasons did not reload');
$expected=$customerRounds->version(99,$w,$third);$reasonKey=bin2hex(random_bytes(16));
try{$customerRounds->create(99,$w,$third,$expected,$reasonKey,'Fourth round','2026-12-15T14:00','','unknown');throw new RuntimeException('Unknown reason accepted');}catch(InvalidArgumentException){}
$fourth=$customerRounds->create(99,$w,$third,$expected,$reasonKey,'Fourth round','2026-12-15T14:00','Mehr Laufzeit gewünscht','conditions');
$original=$customerRounds->series(99,$w,$fourth)['rows'][3]['reason'];
repairAssert($original==='Nachbessern, da Konditionen nicht gut genug – Mehr Laufzeit gewünscht','Reason and details not stored');
$input['reason_name'][1]='Neue Konditionsbezeichnung';$input['reason_sort'][1]='5';unset($input['reason_active'][1]);
Reasons::save($pdo,99,$input);
repairAssert(Reasons::rows($pdo)[0]['code']==='conditions'&&!isset(Reasons::options($pdo)['conditions']),'Order or deactivation failed');
repairAssert($customerRounds->series(99,$w,$fourth)['rows'][3]['reason']===$original,'Historical reason overwritten');
repairAssert($customerRounds->create(99,$w,$third,$expected,$reasonKey,'Fourth round','2026-12-15T14:00','Mehr Laufzeit gewünscht','conditions')===$fourth,'Replay failed after catalogue change');
try{$customerRounds->create(99,$w,$fourth,$customerRounds->version(99,$w,$fourth),bin2hex(random_bytes(16)),'Fifth round','2026-12-20T14:00','','conditions');throw new RuntimeException('Inactive reason accepted');}catch(InvalidArgumentException){}
try{Reasons::save($pdo,99,$input);throw new RuntimeException('Stale settings overwritten');}catch(App\Tenancy\PermissionConflict){}
$rows=Reasons::rows($pdo);$input=['reason_version'=>Reasons::version($rows),'reason_code'=>array_column($rows,'code'),'reason_name'=>array_column($rows,'name'),'reason_sort'=>array_column($rows,'sort_order'),'reason_active'=>[1=>'1',2=>'1']];
$input['reason_code'][]='';$input['reason_name'][]='Zusätzliche Verhandlung';$input['reason_sort'][]='30';
Reasons::save($pdo,99,$input);repairAssert(count(Reasons::rows($pdo))===3,'New reason missing');
$rows=Reasons::rows($pdo);$input=['reason_version'=>Reasons::version($rows),'reason_code'=>array_column($rows,'code'),'reason_name'=>array_column($rows,'name'),'reason_sort'=>array_column($rows,'sort_order'),'reason_active'=>[]];
$bad=$input;$bad['reason_name'][1]=$bad['reason_name'][0];
try{Reasons::save($pdo,99,$bad);throw new RuntimeException('Duplicate label accepted');}catch(InvalidArgumentException){}
repairAssert(Reasons::rows($pdo)===$rows,'Failed save changed catalogue');
Reasons::save($pdo,99,$input);repairAssert(Reasons::options($pdo)===[],'All inactive restored defaults');
$pdo->exec("INSERT INTO roles VALUES(77,'reason_editor','Reason editor')");$pdo->exec('INSERT INTO user_roles VALUES(3,77)');$pdo->exec('INSERT INTO role_permissions VALUES(77,1),(77,2),(77,3)');
$input['reason_version']=Reasons::version(Reasons::rows($pdo));$input['reason_active']=[0=>'1'];Reasons::save($pdo,3,$input);
repairAssert(count(Reasons::options($pdo))===1,'Normal authorized editor blocked');
$pdo->exec('DELETE FROM role_permissions WHERE role_id=77 AND permission_id=3');$blocked(fn()=>Reasons::save($pdo,3,$input),'Revoked normal edit grant bypassed');
$pdo->exec('DELETE FROM user_roles WHERE user_id=99');
echo "Round reasons: persisted settings, sorting, activation, additions, validation, stale forms, unchanged historical labels, details, replay, sysadmin and normal permissions passed.\n";
