<?php
// Nutzerauftrag 10.11.2026: Leistungsgruppe über den Schreibtisch in ein anderes Angebot kopieren.
// Läuft im Anschluss an tenant_offer_service_groups_cases.php mit denselben synthetischen Daten.
use App\Services\OfferServiceGroupService as GroupWriter;
use App\Services\OfferServiceGroupPolicy as GroupPolicy;

$copyAssert=static function(bool $ok,string $message):void{repairAssert($ok,'Gruppenkopie: '.$message);};
$copyReject=static function(callable $action,string $needle,string $message) use($pdo,$copyAssert):void {
    $before=serialize($pdo->query('SELECT * FROM offer_block_instances ORDER BY id')->fetchAll(PDO::FETCH_ASSOC))
        .serialize($pdo->query('SELECT * FROM offer_freight_matrices ORDER BY id')->fetchAll(PDO::FETCH_ASSOC))
        .serialize($pdo->query('SELECT * FROM offer_service_group_events ORDER BY id')->fetchAll(PDO::FETCH_ASSOC));
    try{$action();}catch(DomainException|App\Tenancy\PermissionConflict|RuntimeException $e){
        $copyAssert($needle===''||str_contains($e->getMessage(),$needle),$message.' – Meldung: '.$e->getMessage());
        $after=serialize($pdo->query('SELECT * FROM offer_block_instances ORDER BY id')->fetchAll(PDO::FETCH_ASSOC))
            .serialize($pdo->query('SELECT * FROM offer_freight_matrices ORDER BY id')->fetchAll(PDO::FETCH_ASSOC))
            .serialize($pdo->query('SELECT * FROM offer_service_group_events ORDER BY id')->fetchAll(PDO::FETCH_ASSOC));
        $copyAssert($after===$before,$message.' – Teiländerung hinterlassen');return;}
    throw new RuntimeException('Gruppenkopie: '.$message.' – nicht abgewiesen');
};

// Frachttabellen mit den produktiven Spalten (Stand 10.11.2026), soweit für die Kopie relevant.
$pdo->exec('ALTER TABLE offer_freight_tariff_lines MODIFY id INT AUTO_INCREMENT');
foreach(['tariff_set_id'=>'INT NULL','zone_id'=>'INT NULL','price_row_id'=>'INT NULL','created_by'=>'INT NULL','updated_by'=>'INT NULL','created_at'=>'DATETIME NULL','updated_at'=>'DATETIME NULL'] as $column=>$type){
    if(!in_array($column,array_column($pdo->query('SHOW COLUMNS FROM offer_freight_tariff_lines')->fetchAll(),'Field'),true))$pdo->exec("ALTER TABLE offer_freight_tariff_lines ADD `$column` $type");
}
// Am Ende des Laufs: Frachttabellen mit den produktiven Spalten neu anlegen (vorherige Fälle sind abgeschlossen).
$pdo->exec('DROP TABLE IF EXISTS offer_freight_matrices,offer_freight_matrix_rows,offer_freight_matrix_cells,offer_freight_price_adjustments');
$pdo->exec('CREATE TABLE IF NOT EXISTS offer_freight_matrices(id INT AUTO_INCREMENT PRIMARY KEY,tenant_id INT NULL,offer_id INT,block_instance_id INT,source_tariff_set_id INT NULL,zone_model_id INT NULL,name VARCHAR(190),created_by INT NULL,updated_by INT NULL,created_at DATETIME NULL,updated_at DATETIME NULL)');
$pdo->exec('CREATE TABLE IF NOT EXISTS offer_freight_matrix_rows(id INT AUTO_INCREMENT PRIMARY KEY,offer_matrix_id INT,source_price_row_id INT NULL,row_label VARCHAR(190),sort_order INT,created_at DATETIME NULL,updated_at DATETIME NULL)');
$pdo->exec('CREATE TABLE IF NOT EXISTS offer_freight_matrix_cells(id INT AUTO_INCREMENT PRIMARY KEY,offer_matrix_id INT,offer_matrix_row_id INT,source_zone_id INT NULL,source_offer_line_id INT NULL,zone_no INT,price DECIMAL(12,2),created_at DATETIME NULL,updated_at DATETIME NULL)');
$pdo->exec('CREATE TABLE IF NOT EXISTS offer_freight_price_adjustments(id INT AUTO_INCREMENT PRIMARY KEY,offer_matrix_id INT NULL,offer_id INT,block_instance_id INT,tariff_set_id INT NULL,adjustment_type VARCHAR(40),percent_value DECIMAL(8,2),created_by INT NULL,created_at DATETIME NULL)');
App\Core\DatabaseSchema::forget($pdo);

$pdo->exec("INSERT INTO offers(id,tenant_id,customer_id,offer_number,title,status,approval_status,offer_company_id) VALUES(17010,$w,1,'COPY-TARGET','Ziel','draft','not_requested',1),(17011,$w,1,'COPY-SENT','Gesendet','sent','not_requested',1)");
$pdo->exec("INSERT INTO tenant_offer_assignments VALUES($w,17010,1),($w,17011,1)");
$resetCopy=static function() use($pdo,$setupGroups,$w):void {
    $setupGroups();
    $pdo->exec('DELETE FROM offer_block_instances WHERE offer_id IN (17010,17011)');
    foreach(['offer_freight_tariff_lines','offer_freight_matrices','offer_freight_price_adjustments'] as $t)$pdo->exec("DELETE FROM $t WHERE offer_id IN (17000,17010,17011)");
    $pdo->exec('DELETE FROM offer_freight_matrix_rows; DELETE FROM offer_freight_matrix_cells; DELETE FROM offer_service_group_events WHERE offer_id IN (17010,17011)');
    $pdo->exec("UPDATE offer_blocks SET is_active=1 WHERE id BETWEEN 17100 AND 17106");
    $pdo->exec("UPDATE offers SET hidden_at=NULL WHERE id=17000");
    // Bestehende Zielgruppe mit manueller Position; Quellgruppe trägt ebenfalls eine manuelle Position.
    $pdo->exec("INSERT INTO offer_block_instances(id,offer_id,block_id,block_code,title,content,data_json,sort_order,document_sort_order,is_enabled,edit_status,service_group_kind,service_group_order) VALUES(171000,17010,17100,'logistics.services','Bestehend','X','{\"offer_manual_order\":20}',10,10,1,'open','ftl',10)");
    $pdo->exec("UPDATE offer_block_instances SET data_json='{\"price\":\"42.91\",\"offer_manual_order\":10,\"logistics_child_ids\":[170102,170107]}' WHERE id=170100");
    // Frachtdaten am Gruppenbaustein 170102 inkl. Matrix, Zeile, Zelle mit Tarifzeilenbezug und Preisanpassung.
    $pdo->exec("INSERT INTO offer_freight_tariff_lines(id,offer_id,block_instance_id,tariff_set_id,route_label,net_price,sort_order) VALUES(990001,17000,170102,2,'Wien–Graz',12.50,10)");
    $pdo->exec("INSERT INTO offer_freight_matrices(id,tenant_id,offer_id,block_instance_id,source_tariff_set_id,name) VALUES(990010,$w,17000,170102,2,'Matrix')");
    $pdo->exec("INSERT INTO offer_freight_matrix_rows(id,offer_matrix_id,row_label,sort_order) VALUES(990020,990010,'1 Palette',10)");
    $pdo->exec("INSERT INTO offer_freight_matrix_cells(id,offer_matrix_id,offer_matrix_row_id,source_offer_line_id,zone_no,price) VALUES(990030,990010,990020,990001,1,33.40)");
    $pdo->exec("INSERT INTO offer_freight_price_adjustments(id,offer_matrix_id,offer_id,block_instance_id,tariff_set_id,adjustment_type,percent_value) VALUES(990040,990010,17000,170102,2,'percent',5)");
    // Fremdes Angebot außerhalb der Gruppe bleibt unberührt.
    $pdo->exec("INSERT INTO offer_freight_matrices(id,tenant_id,offer_id,block_instance_id,name) VALUES(990011,$w,17000,170101,'Andere Gruppe')");
};
$pdo->exec("INSERT INTO tenant_offer_resource_grants VALUES('tariff',2,$w,1,NOW()) ON DUPLICATE KEY UPDATE created_by=1");

$resetCopy();
$sourceBefore=$pdo->query('SELECT * FROM offer_block_instances WHERE offer_id=17000 ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
$result=$runGroups('copy_group',['source_group_id'=>170100],1,null,17010);
$copied=array_values(array_filter($writer->rows(17010),fn($r)=>(int)$r['id']!==171000));
$group=array_values(array_filter($copied,fn($r)=>GroupPolicy::isGroup($r)))[0]??null;
$copyAssert($group!==null&&(int)$result['group_id']===(int)$group['id'],'Neue Gruppe fehlt');
$copyAssert($group['title']==='Saved warehouse'&&$group['service_group_kind']==='warehouse'&&$group['content']==='KEEP'&&$group['edit_status']==='complete','Gruppeninhalt nicht übernommen');
$groupData=json_decode($group['data_json'],true);
$copyAssert($groupData['price']==='42.91'&&!isset($groupData['offer_manual_order']),'Gruppendaten/Manuelle Position falsch');
$children=array_values(array_filter($copied,fn($r)=>(int)$r['service_group_id']===(int)$group['id']));
$copyAssert(array_column($children,'title')===['Child','Universal child','Assigned terms'],'Bausteine nicht vollständig kopiert');
foreach($children as $child)$copyAssert((int)$child['structure_parent_id']===(int)$group['id']&&$child['content']==='KEEP'&&(int)$child['offer_id']===17010,'Bausteinbezug falsch');
$copyAssert(json_decode($children[0]['data_json'],true)===['custom'=>true]&&(int)$children[2]['service_group_terms']===1,'Werte/Bedingungskennzeichen nicht übernommen');
$copyAssert($groupData['logistics_child_ids']===[(int)$children[0]['id']],'Interne Bausteinverweise nicht umgeschrieben');
$ordered=App\Services\OfferServiceGroupLayout::ordered(array_values(array_filter($writer->rows(17010),fn($r)=>GroupPolicy::isGroup($r))));
$copyAssert((int)end($ordered)['id']===(int)$group['id'],'Gruppe nicht am Ende');
$matrix=$pdo->query('SELECT * FROM offer_freight_matrices WHERE offer_id=17010')->fetchAll(PDO::FETCH_ASSOC);
$copyAssert(count($matrix)===1&&(int)$matrix[0]['block_instance_id']===(int)$children[0]['id']&&(int)$matrix[0]['tenant_id']===$w,'Matrix nicht kopiert');
$line=$pdo->query('SELECT * FROM offer_freight_tariff_lines WHERE offer_id=17010')->fetch(PDO::FETCH_ASSOC);
$cell=$pdo->query('SELECT c.* FROM offer_freight_matrix_cells c WHERE c.offer_matrix_id='.(int)$matrix[0]['id'])->fetch(PDO::FETCH_ASSOC);
$row=$pdo->query('SELECT * FROM offer_freight_matrix_rows WHERE offer_matrix_id='.(int)$matrix[0]['id'])->fetch(PDO::FETCH_ASSOC);
$copyAssert($line&&(float)$line['net_price']===12.5&&(int)$line['block_instance_id']===(int)$children[0]['id'],'Tarifzeile nicht kopiert');
$copyAssert($cell&&(int)$cell['source_offer_line_id']===(int)$line['id']&&(int)$cell['offer_matrix_row_id']===(int)$row['id']&&(float)$cell['price']===33.4,'Matrixzelle nicht umgeschrieben');
$adjustment=$pdo->query('SELECT * FROM offer_freight_price_adjustments WHERE offer_id=17010')->fetch(PDO::FETCH_ASSOC);
$copyAssert($adjustment&&(int)$adjustment['offer_matrix_id']===(int)$matrix[0]['id']&&(int)$adjustment['block_instance_id']===(int)$children[0]['id'],'Preisanpassung nicht kopiert');
$copyAssert($pdo->query('SELECT * FROM offer_block_instances WHERE offer_id=17000 ORDER BY id')->fetchAll(PDO::FETCH_ASSOC)===$sourceBefore,'Quellangebot verändert');
$event=$pdo->query("SELECT * FROM offer_service_group_events WHERE offer_id=17010 AND action='copy_group'")->fetch(PDO::FETCH_ASSOC);
$copyAssert($event&&json_decode($event['details_json'],true)['source_group_id']===170100,'Ereignis fehlt');
// Karte bleibt: dieselbe Gruppe ein zweites Mal einfügen ergibt eine weitere Gruppe.
$second=$runGroups('copy_group',['source_group_id'=>170100],1,null,17010);
$copyAssert((int)$second['group_id']!==(int)$result['group_id']&&count(array_filter($writer->rows(17010),fn($r)=>GroupPolicy::isGroup($r)))===3,'Wiederholtes Einfügen fehlerhaft');

$resetCopy();
$copyReject(fn()=>$runGroups('copy_group',['source_group_id'=>170100],1,null,17011),'gesperrt','Gesendetes Zielangebot angenommen');
$copyReject(fn()=>$runGroups('copy_group',['source_group_id'=>170200],1,null,17010),'','Fremder Mandant als Quelle angenommen');
$copyReject(fn()=>$runGroups('copy_group',['source_group_id'=>170102],1,null,17010),'nicht mehr verfügbar','Baustein statt Gruppe angenommen');
$copyReject(fn()=>$runGroups('copy_group',['source_group_id'=>0],1,null,17010),'','Leere Quelle angenommen');
$pdo->exec('UPDATE offers SET hidden_at=NOW() WHERE id=17000');
$copyReject(fn()=>$runGroups('copy_group',['source_group_id'=>170100],1,null,17010),'','Quelle im Papierkorb angenommen');
$pdo->exec('UPDATE offers SET hidden_at=NULL WHERE id=17000');
$pdo->exec('UPDATE offer_blocks SET is_active=0 WHERE id=17101');
$copyReject(fn()=>$runGroups('copy_group',['source_group_id'=>170100],1,null,17010),'„Child“ (Baustein ist in der Bibliothek nicht aktiv)','Inaktiver Baustein eingefügt');
$pdo->exec('UPDATE offer_blocks SET is_active=1 WHERE id=17101');
$pdo->exec("DELETE FROM tenant_offer_resource_grants WHERE resource_kind='tariff' AND resource_id=2 AND tenant_id=$w");
$copyReject(fn()=>$runGroups('copy_group',['source_group_id'=>170100],1,null,17010),'„Child“ (Tarif, Vorlage oder Kalkulationsgrundlage','Nicht freigegebener Tarif kopiert');
$pdo->exec("INSERT INTO tenant_offer_resource_grants VALUES('tariff',2,$w,1,NOW()) ON DUPLICATE KEY UPDATE created_by=1");
$setGroupRight(0);
$copyReject(fn()=>$runGroups('copy_group',['source_group_id'=>170100],1,null,17010),'','Ohne Bearbeitungsrecht eingefügt');
$setGroupRight(1);
$runGroups('copy_group',['source_group_id'=>170100],1,null,17010);
$copyAssert(count(array_filter($writer->rows(17010),fn($r)=>GroupPolicy::isGroup($r)))===2,'Nach Freigabe nicht einfügbar');

// Schreibtisch: Leistungsgruppe nur als Verweis auflösbar, mit Angebotsbezug; nicht in Suche/Tagesübersicht.
$resetCopy();
$desk=new App\Services\WorkspaceEntityService($pdo,['id'=>1],$w,['offers.view'=>true]);
$pinned=$desk->rows('service_group',id:170100);
$copyAssert(count($pinned)===1&&$pinned[0]['title']==='Saved warehouse'&&$pinned[0]['label']==='Leistungsgruppe'&&str_starts_with($pinned[0]['url'],'/system/offers/show?id=17000&tenant='.$w.'#moved-170100'),'Schreibtischeintrag falsch: '.json_encode($pinned));
$copyAssert($desk->rows('service_group','Saved')===[]&&$desk->rows('service_group',today:true)===[],'Leistungsgruppe in Suche/Tagesübersicht');
$copyAssert($desk->rows('service_group',id:170102)===[]&&$desk->rows('service_group',id:170200)===[],'Baustein oder fremde Gruppe aufgelöst');
$pdo->exec('UPDATE offers SET hidden_at=NOW() WHERE id=17000');
$copyAssert($desk->rows('service_group',id:170100)===[],'Gruppe im Papierkorb aufgelöst');
$pdo->exec('UPDATE offers SET hidden_at=NULL WHERE id=17000');
$copyAssert(App\Services\WorkspacePinService::validate([['type'=>'service_group','id'=>170100]])===[['type'=>'service_group','id'=>170100]],'Pin-Typ nicht zulässig');

// Bisheriger Wenzel-Pfad (ohne Mandantenbetrieb) mit Sysadmin: gleiche Kopie.
$resetCopy();
$_ENV['TENANT_OFFER_READS']='0';$pdo->exec('INSERT IGNORE INTO user_roles VALUES(1,90)');
try{
    $legacy=$writer->mutate(1,17010,GroupWriter::revision($writer->rows(17010)),'copy_group',['source_group_id'=>170100]);
    $copyAssert(count(array_filter($writer->rows(17010),fn($r)=>(int)($r['service_group_id']??0)===(int)$legacy['group_id']))===3,'Wenzel-Pfad kopiert nicht vollständig');
    $copyReject(fn()=>$writer->mutate(1,17011,GroupWriter::revision($writer->rows(17011)),'copy_group',['source_group_id'=>170100]),'gesperrt','Wenzel-Pfad: gesperrtes Ziel angenommen');
}finally{$_ENV['TENANT_OFFER_READS']='1';$pdo->exec('DELETE FROM user_roles WHERE user_id=1 AND role_id=90');}
$resetCopy();
echo "PASS: Leistungsgruppe kopieren – Inhalte/Werte/Frachtdaten, Ende, Wiederholung, Sperre, Mandant, Papierkorb, inaktiver Baustein, Tariffreigabe, Rechte, Schreibtischeintrag, Wenzel-Pfad.\n";
