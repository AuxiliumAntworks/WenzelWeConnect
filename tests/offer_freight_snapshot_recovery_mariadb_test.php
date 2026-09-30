<?php
declare(strict_types=1);

spl_autoload_register(static function(string $class):void{
    if(str_starts_with($class,'App\\')){
        $path=dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php';
        if(is_file($path))require_once $path;
    }
});

function snapshotRecoveryAssert(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}

final class SnapshotRecoveryTestPdo extends PDO
{
    public function lastInsertId(?string $name = null): string|false
    {
        return '3188789';
    }

    public function lastInsertIdForTable(string $table): string|false
    {
        return parent::lastInsertId();
    }
}

$uid=posix_geteuid();
$runtime='/private/tmp/weconnect-mariadb-'.$uid;
snapshotRecoveryAssert(!is_link($runtime)&&is_dir($runtime)&&fileowner($runtime)===$uid,'Local runtime ownership mismatch');
snapshotRecoveryAssert(trim((string)file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Local instance marker missing');
$user=posix_getpwuid($uid)['name'];
$pdo=new SnapshotRecoveryTestPdo('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',$user,'',[
    PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES=>false,
]);
$server=$pdo->query('SELECT @@datadir datadir,@@skip_networking socket_only,@@event_scheduler events')->fetch();
snapshotRecoveryAssert(realpath($server['datadir'])===realpath($runtime.'/data')&&(int)$server['socket_only']===1&&$server['events']==='OFF','Wrong database instance');
$database='weconnect_freight_recovery_test_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try{
    $pdo->exec('USE `'.$database.'`');
    $pdo->exec('CREATE TABLE offers(id INT UNSIGNED PRIMARY KEY) ENGINE=InnoDB');
    $pdo->exec("CREATE TABLE offer_blocks(
        id INT UNSIGNED PRIMARY KEY,code VARCHAR(100) NOT NULL,config_json JSON NULL
    ) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE offer_block_instances(
        id INT UNSIGNED PRIMARY KEY,offer_id INT UNSIGNED NOT NULL,block_id INT UNSIGNED NULL,block_code VARCHAR(80),block_type VARCHAR(80),group_code VARCHAR(80),
        title VARCHAR(220),is_enabled TINYINT NOT NULL DEFAULT 1,sort_order INT NOT NULL DEFAULT 100,document_sort_order INT NULL,data_json TEXT
    ) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE offer_freight_tariff_lines(
        id INT UNSIGNED PRIMARY KEY,offer_id INT UNSIGNED NOT NULL,block_instance_id INT UNSIGNED NULL,tariff_set_id INT UNSIGNED NULL,
        zone_id INT UNSIGNED NULL,price_row_id INT UNSIGNED NULL,pallet_count INT UNSIGNED NULL,route_label VARCHAR(220),from_text VARCHAR(220),to_text VARCHAR(220),
        net_price DECIMAL(12,2),quantity DECIMAL(12,3),net_total DECIMAL(12,2),note TEXT,sort_order INT UNSIGNED
    ) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE offer_freight_matrices(
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,tenant_id INT UNSIGNED NULL,offer_id INT UNSIGNED NOT NULL,block_instance_id INT UNSIGNED NULL,
        source_tariff_set_id INT UNSIGNED NULL,name VARCHAR(255) NOT NULL,currency VARCHAR(10) NOT NULL DEFAULT 'EUR',
        created_at DATETIME NOT NULL,updated_at DATETIME NULL
    ) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE offer_freight_matrix_rows(
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,offer_matrix_id INT UNSIGNED NOT NULL,source_price_row_id INT UNSIGNED NULL,
        row_label VARCHAR(255) NOT NULL,pallet_count INT NULL,sort_order INT NOT NULL DEFAULT 100,created_at DATETIME NOT NULL,updated_at DATETIME NULL
    ) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE offer_freight_matrix_cells(
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,offer_matrix_id INT UNSIGNED NOT NULL,offer_matrix_row_id INT UNSIGNED NOT NULL,
        source_zone_id INT UNSIGNED NULL,source_offer_line_id INT UNSIGNED NULL,zone_no INT NOT NULL,zone_label VARCHAR(120),
        price DECIMAL(12,2) NOT NULL,currency VARCHAR(10) NOT NULL,created_at DATETIME NOT NULL,updated_at DATETIME NULL
    ) ENGINE=InnoDB");

    $service=new App\Services\OfferFreightSnapshotRecoveryService($pdo);
    try {
        $service->run(false,1);
        throw new RuntimeException('Missing offer ownership schema was accepted');
    } catch (RuntimeException $error) {
        snapshotRecoveryAssert(str_contains($error->getMessage(),'355_offer_tenant_ownership.sql'),'Missing ownership schema has no actionable error');
        snapshotRecoveryAssert(!$pdo->inTransaction(),'Schema preflight started a transaction');
    }
    $pdo->exec('ALTER TABLE offers ADD tenant_id INT UNSIGNED NULL');

    $pdo->exec("INSERT INTO offers VALUES(1,7),(2,7),(3,7)");
    $pdo->exec("INSERT INTO offer_blocks VALUES
        (140,'freight.tl','{\"editor\":\"freight_spot\",\"manual_offer_matrix\":true}')");
    $pdo->exec("INSERT INTO offer_block_instances VALUES
        (10,1,NULL,'freight.table',NULL,NULL,'Aktive Matrix',1,10,10,'{\"freight_tariff_set_id\":50}'),
        (11,1,NULL,'freight.table',NULL,NULL,'Deaktivierte Matrix',0,20,20,'{\"freight_tariff_set_id\":50}'),
        (12,1,NULL,'freight.table',NULL,NULL,'Matrix ohne Stand',1,30,30,'{\"freight_tariff_set_id\":51}'),
        (13,1,NULL,'free_text',NULL,NULL,'Kein Matrixbaustein',1,40,40,'{}'),
        (14,1,140,'freight.tl',NULL,NULL,'Frachtkosten LTL/FTL',1,50,50,'{\"editor\":\"freight_spot\"}'),
        (20,2,NULL,'freight.table',NULL,NULL,'Verwaister Altstand',1,10,10,'{\"freight_tariff_set_id\":60}'),
        (30,3,NULL,'freight.table',NULL,NULL,'Widersprüchlicher Altstand',1,10,10,'{\"freight_tariff_set_id\":70}')");
    $pdo->exec("INSERT INTO offer_freight_matrices(id,tenant_id,offer_id,block_instance_id,source_tariff_set_id,name,currency,created_at,updated_at) VALUES
        (99,NULL,1,10,50,'Alter Stand','EUR','2026-01-01 00:00:00','2026-01-01 00:00:00'),
        (100,NULL,1,10,50,'Gespeicherter Stand','EUR','2026-02-01 00:00:00','2026-02-01 00:00:00'),
        (110,7,2,20,60,'Leerer Zielstand','EUR','2026-03-01 00:00:00','2026-03-01 00:00:00'),
        (120,7,3,30,70,'Widersprüchlicher Zielstand','EUR','2026-03-01 00:00:00','2026-03-01 00:00:00')");
    $pdo->exec("INSERT INTO offer_freight_matrix_rows(id,offer_matrix_id,source_price_row_id,row_label,pallet_count,sort_order,created_at) VALUES
        (200,100,501,'1 PAL',1,10,NOW()),(201,100,502,'2 PAL',2,20,NOW()),(202,100,505,'5 PAL',5,50,NOW()),(190,99,501,'Alt',1,10,NOW())");
    $pdo->exec("INSERT INTO offer_freight_matrix_cells(id,offer_matrix_id,offer_matrix_row_id,source_zone_id,source_offer_line_id,zone_no,zone_label,price,currency,created_at) VALUES
        (300,100,200,601,NULL,1,'Zone 1',12.34,'EUR',NOW()),
        (301,100,201,601,0,1,'Zone 1',18.50,'EUR',NOW()),
        (302,100,200,604,1008,4,'Zone 4',40.00,'EUR',NOW()),
        (303,100,202,601,1009,1,'Zone 1',50.00,'EUR',NOW()),
        (304,100,200,605,1010,5,'Zone 5',18.50,'EUR',NOW()),
        (305,100,200,606,1011,6,'Zone 6',19.00,'EUR',NOW()),
        (306,100,201,606,NULL,6,'Zone 6',19.00,'EUR',NOW()),
        (390,99,190,601,NULL,1,'Zone 1',99.99,'EUR',NOW()),
        (400,9999,8881,701,2001,1,'Zone 1',10.00,'EUR',NOW()),
        (401,9999,8881,702,2002,2,'Zone 2',20.00,'EUR',NOW()),
        (402,9998,8882,801,3001,1,'Falsche Zone',31.00,'EUR',NOW())");
    $pdo->exec("INSERT INTO offer_freight_tariff_lines VALUES
        (1001,1,10,50,601,501,1,'Zeile 1','1 PAL','Zone 1',12.34,1,12.34,NULL,10),
        (1002,1,10,50,601,502,2,'Zeile 2','2 PAL','Zone 1',18.50,1,18.50,NULL,20),
        (1003,1,10,50,601,503,3,'Zeile 3','3 PAL','Zone 1',22.00,1,22.00,NULL,30),
        (1004,1,10,50,602,501,1,'Unbekannte Zone','1 PAL','Zone 2',30.00,1,30.00,NULL,40),
        (1005,1,11,50,601,501,1,'Deaktiviert','1 PAL','Zone 1',12.34,1,12.34,NULL,50),
        (1006,1,NULL,50,601,501,1,'Ohne Baustein','1 PAL','Zone 1',12.34,1,12.34,NULL,60),
        (1007,1,13,50,601,501,1,'Falscher Baustein','1 PAL','Zone 1',12.34,1,12.34,NULL,70),
        (1008,1,10,50,604,504,4,'Widersprüchlicher Link','4 PAL','Zone 4',40.00,1,40.00,NULL,80),
        (1009,1,10,50,601,999,5,'Historischer Tarifzeilen-Verweis','5 PAL','Zone 1',50.00,1,50.00,NULL,90),
        (1010,1,10,50,605,502,2,'Falsch verknüpfte Matrixzeile','2 PAL','Zone 5',18.50,1,18.50,NULL,100),
        (1011,1,10,50,606,502,2,'Belegte Zielzelle','2 PAL','Zone 6',19.00,1,19.00,NULL,110),
        (2001,2,20,60,701,801,1,'Altstand Zone 1','1 PAL','Zone 1',10.00,1,10.00,NULL,10),
        (2002,2,20,60,702,801,1,'Altstand Zone 2','1 PAL','Zone 2',20.00,1,20.00,NULL,20),
        (3001,3,30,70,801,901,1,'Widersprüchlicher Altstand','1 PAL','Zone 1',30.00,1,30.00,NULL,10)");

    $check=$service->run(false,1);
    snapshotRecoveryAssert($check['lines_complete']===1&&$check['lines_with_stale_source_row_reference']===1&&$check['lines_repairable']===4&&$check['lines_review_required']===5&&$check['lines_inactive']===1,'Check classified historical lines incorrectly');
    snapshotRecoveryAssert($check['active_freight_blocks']===2,'Manual LTL/FTL block was incorrectly counted as a tariff matrix');
    snapshotRecoveryAssert(!array_filter($check['issues'],static fn(array $issue):bool=>(int)($issue['block_instance_id']??0)===14),'Manual LTL/FTL block incorrectly requires a matrix snapshot');
    snapshotRecoveryAssert($check['matrix_tenant_assignments_pending']===2&&$check['matrix_tenant_assignments_applied']===0,'Check changed or missed tenant assignments');
    snapshotRecoveryAssert($check['repairable_offers']===1&&count($check['repair_groups'])===1,'Exact repairs were not grouped by offer');
    $repairGroup=$check['repair_groups'][0];
    snapshotRecoveryAssert($repairGroup['offer_id']===1&&$repairGroup['repair_count']===4&&$repairGroup['affected_line_count']===4,'Offer repair summary counts are incorrect');
    $repairCodes=array_column($repairGroup['codes'],null,'code');
    snapshotRecoveryAssert(($repairCodes['link_existing_cell']['repair_count']??0)===2,'Existing-cell repairs were not grouped correctly');
    snapshotRecoveryAssert(($repairCodes['create_missing_row_and_cell']['repair_count']??0)===1,'Row-and-cell repair was not grouped correctly');
    snapshotRecoveryAssert(($repairCodes['relink_matrix_row']['repair_count']??0)===1,'Matrix-row relink was not grouped correctly');
    snapshotRecoveryAssert(count($check['repair_candidates'])===4,'Technical repair candidates are incomplete');
    snapshotRecoveryAssert((int)$pdo->query('SELECT COUNT(*) FROM offer_freight_matrix_cells WHERE source_offer_line_id BETWEEN 1000 AND 1999')->fetchColumn()===4,'Read-only check changed cells');
    snapshotRecoveryAssert((int)$pdo->query('SELECT COUNT(*) FROM offer_freight_matrix_rows')->fetchColumn()===4,'Read-only check changed rows');
    foreach(['missing_matrix_snapshot','missing_saved_zone','missing_block_assignment','line_on_non_matrix_block','conflicting_line_link'] as $code){
        snapshotRecoveryAssert(isset($check['issue_counts'][$code]),'Missing issue classification: '.$code);
    }
    $conflictingIssue=array_values(array_filter($check['issues'],static fn(array $issue):bool=>(int)($issue['line_id']??0)===1008))[0]??[];
    snapshotRecoveryAssert(($conflictingIssue['details']??[])===['matrix_row_link','row_label','pallet_count'],'Conflicting line does not identify the saved row-value differences');
    $occupiedTargetIssue=array_values(array_filter($check['issues'],static fn(array $issue):bool=>(int)($issue['line_id']??0)===1011))[0]??[];
    snapshotRecoveryAssert(($occupiedTargetIssue['code']??'')==='duplicate_row_zone_cell','Occupied target cell was incorrectly treated as an exact relink');
    snapshotRecoveryAssert($check['affected_offers']===1&&count($check['review_groups'])===1,'Review findings were not grouped by offer');
    $reviewGroup=$check['review_groups'][0];
    snapshotRecoveryAssert($reviewGroup['offer_id']===1&&$reviewGroup['affected_line_count']===5&&$reviewGroup['object_issue_count']===1,'Offer review summary counts are incorrect');
    $reviewCodes=array_column($reviewGroup['codes'],null,'code');
    snapshotRecoveryAssert(($reviewCodes['missing_saved_zone']['affected_line_count']??0)===1,'Review findings were not grouped by type');
    snapshotRecoveryAssert(($reviewCodes['missing_matrix_snapshot']['object_issue_count']??0)===1,'Object-level review findings were not separated');

    $apply=$service->run(true,1);
    snapshotRecoveryAssert($apply['lines_repaired']===4&&$apply['cells_linked']===2&&$apply['cell_rows_relinked']===1&&$apply['cells_created']===1&&$apply['rows_created']===1,'Exact repairs were not applied');
    snapshotRecoveryAssert($apply['matrix_tenant_assignments_applied']===2,'Matrix tenants were not assigned from their offer');
    snapshotRecoveryAssert((int)$pdo->query('SELECT COUNT(*) FROM offer_freight_matrix_cells WHERE offer_matrix_id=100 AND source_offer_line_id IN(1001,1002,1003)')->fetchColumn()===3,'Recovered lines are not linked to the selected matrix');
    snapshotRecoveryAssert((int)$pdo->query('SELECT offer_matrix_row_id FROM offer_freight_matrix_cells WHERE source_offer_line_id=1010')->fetchColumn()===201,'Exact matrix-row relink was not applied');
    snapshotRecoveryAssert((string)$pdo->query('SELECT price FROM offer_freight_matrix_cells WHERE source_offer_line_id=1003')->fetchColumn()==='22.00','Saved offer price changed during recovery');
    snapshotRecoveryAssert((int)$pdo->query('SELECT COUNT(*) FROM offer_freight_matrix_cells WHERE offer_matrix_id=99 AND source_offer_line_id IS NOT NULL')->fetchColumn()===0,'Older snapshot was changed');
    snapshotRecoveryAssert((int)$pdo->query('SELECT COUNT(*) FROM offer_freight_matrices WHERE offer_id=1 AND tenant_id=7')->fetchColumn()===2,'Tenant assignment did not follow the offer');

    $again=$service->run(true,1);
    snapshotRecoveryAssert($again['lines_complete']===5&&$again['lines_with_stale_source_row_reference']===1&&$again['lines_repairable']===0&&$again['lines_repaired']===0&&$again['lines_review_required']===5,'Recovery is not idempotent');
    snapshotRecoveryAssert($again['matrix_tenant_assignments_pending']===0,'Repeated recovery found stale tenant work');
    snapshotRecoveryAssert((int)$pdo->query('SELECT COUNT(*) FROM offer_freight_matrix_rows')->fetchColumn()===5&&(int)$pdo->query('SELECT COUNT(*) FROM offer_freight_matrix_cells WHERE offer_matrix_id IN(99,100)')->fetchColumn()===9,'Repeated recovery duplicated snapshot rows');

    $orphanCheck=$service->run(false,2);
    snapshotRecoveryAssert($orphanCheck['lines_repairable']===2&&$orphanCheck['repairable_offers']===1&&$orphanCheck['lines_review_required']===0,'Safe orphan cells were not classified as exact repairs');
    snapshotRecoveryAssert($orphanCheck['rows_created']===0&&$orphanCheck['orphan_cells_adopted']===0,'Read-only orphan check changed data');
    $orphanCodes=array_column($orphanCheck['repair_groups'][0]['codes'],null,'code');
    snapshotRecoveryAssert(($orphanCodes['create_missing_row_and_adopt_orphan_cell']['repair_count']??0)===1,'Missing-row orphan repair was not grouped');
    snapshotRecoveryAssert(($orphanCodes['adopt_orphan_cell']['repair_count']??0)===1,'Existing-row orphan repair was not grouped');
    snapshotRecoveryAssert((int)$pdo->query('SELECT COUNT(*) FROM offer_freight_matrix_cells WHERE offer_matrix_id=9999')->fetchColumn()===2,'Read-only orphan check moved cells');

    $orphanApply=$service->run(true,2);
    snapshotRecoveryAssert($orphanApply['lines_repaired']===2&&$orphanApply['rows_created']===1&&$orphanApply['orphan_cells_adopted']===2&&$orphanApply['cells_created']===0,'Orphan cells were not adopted without duplication');
    snapshotRecoveryAssert((int)$pdo->query('SELECT COUNT(*) FROM offer_freight_matrix_cells WHERE offer_matrix_id=110 AND source_offer_line_id IN(2001,2002)')->fetchColumn()===2,'Adopted cells are not in the selected offer matrix');
    snapshotRecoveryAssert((int)$pdo->query('SELECT COUNT(*) FROM offer_freight_matrix_cells WHERE offer_matrix_id=9999')->fetchColumn()===0,'Orphan cells remained on the missing matrix');
    snapshotRecoveryAssert((int)$pdo->query('SELECT COUNT(*) FROM offer_freight_matrix_rows WHERE offer_matrix_id=110')->fetchColumn()===1,'Orphan adoption did not create the unique saved row');
    $orphanAgain=$service->run(false,2);
    snapshotRecoveryAssert($orphanAgain['lines_complete']===2&&$orphanAgain['lines_repairable']===0&&$orphanAgain['lines_review_required']===0,'Adopted orphan recovery is not idempotent');

    $unsafeOrphan=$service->run(true,3);
    snapshotRecoveryAssert($unsafeOrphan['lines_repairable']===0&&$unsafeOrphan['lines_repaired']===0&&$unsafeOrphan['lines_review_required']===1,'Conflicting orphan cell was treated as an exact repair');
    snapshotRecoveryAssert(($unsafeOrphan['issues'][0]['code']??'')==='conflicting_orphan_line_link'&&($unsafeOrphan['issues'][0]['details']??[])===['zone','price'],'Conflicting orphan diagnostics are incomplete');
    snapshotRecoveryAssert((int)$pdo->query('SELECT COUNT(*) FROM offer_freight_matrix_cells WHERE id=402 AND offer_matrix_id=9998')->fetchColumn()===1,'Conflicting orphan cell was changed');
    snapshotRecoveryAssert((int)$pdo->query('SELECT COUNT(*) FROM offer_freight_matrix_rows WHERE offer_matrix_id=120')->fetchColumn()===0,'Conflicting orphan repair created a row');
    // A current, exact snapshot takes precedence over obsolete orphan copies.
    $pdo->exec("INSERT INTO offers VALUES(4,7)");
    $pdo->exec("INSERT INTO offer_block_instances VALUES (40,4,NULL,'freight.table',NULL,NULL,'Cell captions',1,10,10,'{\"freight_tariff_set_id\":80}')");
    $pdo->exec("INSERT INTO offer_freight_matrices(id,tenant_id,offer_id,block_instance_id,source_tariff_set_id,name,currency,created_at) VALUES(130,7,4,40,80,'Current','EUR',NOW())");
    $pdo->exec("INSERT INTO offer_freight_matrix_rows(id,offer_matrix_id,source_price_row_id,row_label,pallet_count,sort_order,created_at) VALUES(600,130,901,'1 PAL',1,10,NOW()),(601,130,902,'2 PAL',2,20,NOW())");
    $pdo->exec("INSERT INTO offer_freight_tariff_lines VALUES
        (4001,4,40,80,901,901,1,'First','1 PAL','Zone 1 · 1 PAL',10,1,10,NULL,10),
        (4002,4,40,80,901,902,2,'Second','2 PAL','Zone 1 · 2 PAL',20,1,20,NULL,20)");
    $pdo->exec("INSERT INTO offer_freight_matrix_cells(id,offer_matrix_id,offer_matrix_row_id,source_zone_id,source_offer_line_id,zone_no,zone_label,price,currency,created_at) VALUES
        (700,130,600,901,4001,1,'Zone 1 · 1 PAL',10,'EUR',NOW()),
        (701,130,601,901,4002,1,'Zone 1 · 2 PAL',20,'EUR',NOW()),
        (702,9997,8883,901,4001,1,'Old caption',99,'EUR',NOW()),
        (703,9996,8884,901,4001,1,'Another obsolete copy',88,'EUR',NOW())");
    $before=$pdo->query('SELECT * FROM offer_freight_matrix_cells WHERE id>=700 ORDER BY id')->fetchAll();
    foreach([false,true,false] as $write){
        $captionReport=$service->run($write,4);
        snapshotRecoveryAssert($captionReport['lines_complete']===2&&$captionReport['lines_review_required']===0&&$captionReport['lines_repaired']===0,'Exact cell-specific captions or obsolete orphan copies blocked valid snapshot');
    }
    snapshotRecoveryAssert($before===$pdo->query('SELECT * FROM offer_freight_matrix_cells WHERE id>=700 ORDER BY id')->fetchAll(),'Caption recognition modified snapshot or orphan values');
    foreach([
        "zone_no=2"=> 'ambiguous_saved_zone',
        "currency='USD'"=> 'ambiguous_saved_zone',
        "zone_label='Different destination'"=> 'ambiguous_saved_zone',
        "price=21"=> 'conflicting_line_link',
        "offer_matrix_row_id=99999"=> null,
    ] as $change=>$expected){
        $pdo->exec('UPDATE offer_freight_matrix_cells SET '.$change.' WHERE id=701');
        $bad=$service->run(false,4);
        snapshotRecoveryAssert($bad['lines_complete']<2,'Conflicting current snapshot was hidden by caption handling');
        if($expected!==null)snapshotRecoveryAssert(isset($bad['issue_counts'][$expected]),'Wrong conflict classification for '.$change);
        $pdo->exec("UPDATE offer_freight_matrix_cells SET zone_no=1,currency='EUR',zone_label='Zone 1 · 2 PAL',price=20,offer_matrix_row_id=601 WHERE id=701");
    }
    $pdo->exec("UPDATE offer_freight_tariff_lines SET to_text='Zone 1 · unknown' WHERE id=4002");
    snapshotRecoveryAssert(isset($service->run(false,4)['issue_counts']['ambiguous_saved_zone']),'Unproven line caption accepted');
    $pdo->exec("UPDATE offer_freight_tariff_lines SET to_text='Zone 1 · 2 PAL' WHERE id=4002");
    $pdo->exec('UPDATE offer_freight_matrix_cells SET source_offer_line_id=NULL WHERE id=701');
    snapshotRecoveryAssert(isset($service->run(false,4)['issue_counts']['ambiguous_saved_zone']),'Unlinked caption variant was guessed');
    $pdo->exec('UPDATE offer_freight_matrix_cells SET source_offer_line_id=4002 WHERE id=701');
    $pdo->exec('UPDATE offer_freight_matrix_cells SET source_offer_line_id=4001 WHERE id=701');
    snapshotRecoveryAssert(isset($service->run(false,4)['issue_counts']['duplicate_line_link']),'Duplicate current link was hidden');
    // Legacy rows with deleted source IDs: identical descriptions, distinct PAL/WP rows.
    $pdo->exec("INSERT INTO offers VALUES(5,7)");
    $pdo->exec("INSERT INTO offer_block_instances VALUES(50,5,NULL,'freight.table',NULL,NULL,'Legacy null rows',1,10,10,'{}')");
    $pdo->exec("INSERT INTO offer_freight_matrices(id,tenant_id,offer_id,block_instance_id,source_tariff_set_id,name,currency,created_at) VALUES(150,7,5,50,90,'Empty legacy target','EUR',NOW())");
    foreach ([1,0,2] as $i=>$pallets) {
        $caption=$pallets ? $pallets.' PAL · FP' : 'WP · FP';
        for($zone=1;$zone<=2;$zone++) {
            $id=5001+$i*2+$zone-1;
            $price=10+$i+$zone;
            $sort=$i*20+$zone*10;
            $oldRow=9900+$i;
            $pdo->exec("INSERT INTO offer_freight_tariff_lines VALUES($id,5,50,90,$zone,NULL,$pallets,'Freight','Same general description','Zone $zone · $caption',$price,1,$price,NULL,$sort)");
            $pdo->exec("INSERT INTO offer_freight_matrix_cells(id,offer_matrix_id,offer_matrix_row_id,source_zone_id,source_offer_line_id,zone_no,zone_label,price,currency,created_at) VALUES($id,99000,$oldRow,$zone,$id,$zone,'Zone $zone',$price,'EUR',NOW())");
        }
    }
    $legacyLines=$pdo->query('SELECT * FROM offer_freight_tariff_lines WHERE offer_id=5 ORDER BY id')->fetchAll();
    $legacyCells=$pdo->query('SELECT * FROM offer_freight_matrix_cells WHERE id BETWEEN 5001 AND 5006 ORDER BY id')->fetchAll();
    $snapshotLegacy=static function()use($pdo):array{return [
        $pdo->query('SELECT * FROM offer_freight_tariff_lines WHERE offer_id=5 ORDER BY id')->fetchAll(),
        $pdo->query('SELECT * FROM offer_freight_matrix_cells WHERE id BETWEEN 5001 AND 5006 ORDER BY id')->fetchAll(),
        $pdo->query('SELECT * FROM offer_freight_matrix_rows WHERE offer_matrix_id=150 ORDER BY id')->fetchAll(),
    ];};
    $beforeLegacy=$snapshotLegacy();
    $check=$service->run(false,5);
    snapshotRecoveryAssert($check['lines_repairable']===6&&$check['lines_review_required']===0,'Proven legacy grid not recognized');
    snapshotRecoveryAssert($snapshotLegacy()===$beforeLegacy,'Legacy check modified saved values');
    foreach([
        ['offer_freight_matrix_cells','price=99','price=11'],
        ['offer_freight_matrix_cells',"currency='USD'","currency='EUR'"],
        ['offer_freight_matrix_cells','zone_no=2','zone_no=1'],
        ['offer_freight_matrix_cells','offer_matrix_row_id=9901','offer_matrix_row_id=9900'],
        ['offer_freight_matrix_cells','offer_matrix_id=99001','offer_matrix_id=99000'],
        ['offer_freight_matrix_cells','source_offer_line_id=NULL','source_offer_line_id=5001'],
        ['offer_freight_tariff_lines','pallet_count=0','pallet_count=1'],
        ['offer_freight_tariff_lines','tariff_set_id=91','tariff_set_id=90'],
        ['offer_freight_tariff_lines',"to_text='Zone 1 · 1 PAL · VP'","to_text='Zone 1 · 1 PAL · FP'"],
    ] as [$table,$change,$restore]){
        $pdo->exec("UPDATE $table SET $change WHERE id=5001");
        $beforeBad=$snapshotLegacy();
        $bad=$service->run(true,5);
        snapshotRecoveryAssert($bad['lines_repaired']===0&&$bad['lines_review_required']>0,'Unproven legacy grid repaired: '.$change);
        snapshotRecoveryAssert($snapshotLegacy()===$beforeBad,'Rejected legacy grid was partially changed: '.$change);
        $pdo->exec("UPDATE $table SET $restore WHERE id=5001");
    }
    $apply=$service->run(true,5);
    snapshotRecoveryAssert($apply['lines_repaired']===6&&$apply['rows_created']===3&&$apply['orphan_cells_adopted']===6&&$apply['cells_created']===0,'Legacy grid recovery counts incorrect');
    snapshotRecoveryAssert($pdo->query('SELECT * FROM offer_freight_tariff_lines WHERE offer_id=5 ORDER BY id')->fetchAll()===$legacyLines,'Legacy offer positions changed');
    $afterLegacy=$snapshotLegacy();
    foreach($afterLegacy[1] as $i=>$cell){
        foreach(['id','source_zone_id','source_offer_line_id','zone_no','zone_label','price','currency','created_at'] as $field){
            snapshotRecoveryAssert($cell[$field]===$legacyCells[$i][$field],'Historical cell value changed: '.$field);
        }
        snapshotRecoveryAssert((int)$cell['offer_matrix_id']===150,'Legacy cell not adopted');
    }
    snapshotRecoveryAssert(array_column($afterLegacy[2],'row_label')===['1 PAL · FP','WP · FP','2 PAL · FP'],'WP and pallet rows merged or reordered');
    snapshotRecoveryAssert(array_column($afterLegacy[2],'source_price_row_id')===[null,null,null],'Invented source row IDs');
    foreach([false,true,false] as $write){
        $again=$service->run($write,5);
        snapshotRecoveryAssert($again['lines_complete']===6&&$again['lines_review_required']===0&&$again['lines_repaired']===0,'Legacy recovery not idempotent');
        snapshotRecoveryAssert($snapshotLegacy()===$afterLegacy,'Repeated legacy run changed data');
    }
    echo "Offer freight snapshot recovery: check, exact saved-value repair, tenant assignment, review cases and idempotence passed.\n";
}finally{
    if($pdo->inTransaction())$pdo->rollBack();
    $pdo->exec('DROP DATABASE `'.$database.'`');
}
