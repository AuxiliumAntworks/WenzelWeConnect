<?php
declare(strict_types=1);
namespace App\Services {
    function current_user_id(): int { return 1; }
    function redirect(string $url): never {
        echo json_encode(['url'=>$url,'draft'=>$_SESSION['freight_import_draft_1_0'] ?? null], JSON_THROW_ON_ERROR);
        exit;
    }
}
namespace {
    spl_autoload_register(static function(string $class): void {
        if (str_starts_with($class, 'App\\')) { require_once dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php'; }
    });
    function check(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } }
    $runtime='/private/tmp/weconnect-mariadb-'.posix_geteuid().'-pallettoll';
    check(!is_link($runtime) && fileowner($runtime)===posix_geteuid(), 'Unexpected local instance owner.');
    check(trim(file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Missing synthetic instance marker.');
    $connectionClass=getenv('PALLET_TOLL_AUDITED')==='1' ? App\Core\AuditedPDO::class : PDO::class;
    $pdo=new $connectionClass('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid(posix_geteuid())['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
    $server=$pdo->query('SELECT @@datadir datadir, @@skip_networking socket_only, @@event_scheduler events')->fetch();
    check(realpath($server['datadir'])===realpath($runtime.'/data')&&(int)$server['socket_only']===1&&$server['events']==='OFF','Not an isolated database.');
    (new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
    if (($argv[1]??'')==='request') {
        $payload=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
        check((bool)preg_match('/^weconnect_offer_price_test_[a-f0-9]{12}$/D',$payload['database']),'Unexpected database.');
        $pdo->exec('USE `'.$payload['database'].'`');
        session_start(); $_POST=$payload['post'];
        // Match the real route's already-prepared schema before entering a transaction.
        App\Services\OfferFreightMatrixSchemaService::ensure($pdo);
        (new App\Services\OfferFreightSaveService())->handle($pdo,1,0,0);
    }
    $complete=in_array($argv[1]??'', ['complete','legacy'], true);
    $legacy=($argv[1]??'')==='legacy';
    $rowCount=$complete?14:7;
    $database='weconnect_offer_price_test_'.bin2hex(random_bytes(6));
    $pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
    try {
        $pdo->exec('USE `'.$database.'`');
        $pdo->exec('CREATE TABLE audit_logs (id INT AUTO_INCREMENT PRIMARY KEY,user_id INT,event_type VARCHAR(120),entity_type VARCHAR(120),entity_id VARCHAR(120),ip_address VARCHAR(64),user_agent TEXT,message TEXT,new_data LONGTEXT,created_at DATETIME)');
        $pdo->exec('CREATE TABLE offers (id INT UNSIGNED PRIMARY KEY,tenant_id INT UNSIGNED)');
        $pdo->exec('INSERT INTO offers VALUES(1,1),(2,2)');
        $pdo->exec('CREATE TABLE offer_block_instances (id INT UNSIGNED PRIMARY KEY, offer_id INT UNSIGNED, data_json LONGTEXT)');
        $pdo->exec('INSERT INTO offer_block_instances(id,offer_id,data_json) VALUES(22,2,\'{}\'),(11,1,\'{}\')');
        foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/_database/migrations/008_freight_tariff_matrix.sql')) as $sql) {
            if (preg_match('/^CREATE TABLE IF NOT EXISTS (?:freight_tariff_|offer_freight_)/i',ltrim($sql))) { $pdo->exec($sql); }
        }
        $pdo->exec('ALTER TABLE freight_tariff_sets ADD zone_model_id INT NULL, ADD pallet_type_code VARCHAR(30), ADD pallet_type_name VARCHAR(255), ADD pallet_length_cm DECIMAL(12,2), ADD pallet_width_cm DECIMAL(12,2), ADD pallet_height_cm DECIMAL(12,2), ADD loading_equipment_code VARCHAR(80), ADD loading_equipment_name VARCHAR(255), ADD max_weight_from_kg DECIMAL(12,2), ADD max_weight_to_kg DECIMAL(12,2), ADD matrix_key VARCHAR(180)');
        $pdo->exec('ALTER TABLE freight_tariff_price_rows ADD weight_from_kg DECIMAL(12,3), ADD weight_to_kg DECIMAL(12,3), ADD info_text TEXT');
    $pdo->exec('ALTER TABLE freight_tariff_price_rows ADD INDEX idx_tariff_price_rows_set_pallet (tariff_set_id,pallet_count)');
        foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/_database/migrations/220_freight_matrix_weight_tiers.sql')) as $sql) { $pdo->exec($sql); }
        $pdo->exec('CREATE TABLE freight_countries (code CHAR(2) PRIMARY KEY)');
        $pdo->exec('CREATE TABLE freight_pallet_types (code VARCHAR(30) PRIMARY KEY,name VARCHAR(180),short_label VARCHAR(80),is_active INT)');
        $pdo->exec("INSERT INTO freight_pallet_types VALUES('IBC','IBC Container','IBC',1),('EUP','Europalette','EUP',1)");
        $pdo->exec('CREATE TABLE freight_zone_models (id INT AUTO_INCREMENT PRIMARY KEY,country_code CHAR(2),name VARCHAR(180),sender_location_label VARCHAR(180),description TEXT,is_active INT,sort_order INT,created_by INT,updated_by INT,created_at DATETIME,updated_at DATETIME)');
        $pdo->exec('CREATE TABLE freight_zone_model_zones (id INT AUTO_INCREMENT PRIMARY KEY,zone_model_id INT,zone_number INT,zone_name VARCHAR(120),description TEXT,sort_order INT,created_at DATETIME,updated_at DATETIME)');
        $pdo->exec('CREATE TABLE freight_zone_model_plz_ranges (id INT AUTO_INCREMENT PRIMARY KEY,zone_id INT,plz_from VARCHAR(12),plz_to VARCHAR(12),label VARCHAR(120),sort_order INT,created_at DATETIME,updated_at DATETIME)');
        $pdo->exec("INSERT INTO offer_freight_tariff_lines(offer_id,block_instance_id,net_price,created_at,updated_at) VALUES(2,22,777,NOW(),NOW()),(1,22,888,NOW(),NOW())");
        App\Services\OfferFreightMatrixSchemaService::ensure($pdo);
        $untouched=$pdo->query('SELECT * FROM offer_freight_tariff_lines WHERE block_instance_id=22 ORDER BY id')->fetchAll();
        $post=['action'=>'import_offer_excel_matrix','excel_matrix_data'=>file_get_contents(__DIR__.'/fixtures/freight_matrix_free_header.tsv'),'freight_type'=>'piece_goods','freight_sender_country'=>'DE','freight_sender_zip'=>'10115','freight_sender_city'=>'Synthetischer Ort','freight_load_unit_code'=>'EUP','freight_weight_from'=>'0','freight_weight_to'=>'900','freight_length_cm'=>'120','freight_width_cm'=>'100','freight_height_cm'=>'140','freight_stackable'=>'nein'];
        $request=static function(array $post) use($database): array {
            $process=proc_open([PHP_BINARY,__FILE__,'request'],[['pipe','r'],['pipe','w'],['pipe','w']],$pipes);
            fwrite($pipes[0],json_encode(['database'=>$database,'post'=>$post],JSON_THROW_ON_ERROR));fclose($pipes[0]);
            $out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
            check(proc_close($process)===0 && ($err==='' || str_contains($err,'synthetic snapshot failure')), 'Request failed: '.$err.' '.$out);
            return json_decode($out,true,512,JSON_THROW_ON_ERROR);
        };

        foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/_database/migrations/405_parcel_country_matrix_layout.sql')) as $sql) $pdo->exec($sql);

        foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/_database/migrations/431_freight_matrix_price_basis.sql')) as $sql) $pdo->exec($sql);
        $source=file_get_contents(__DIR__.'/fixtures/freight_matrix_pallet_toll'.($complete?'_complete':'').'.tsv');
        if ($pdo instanceof App\Core\AuditedPDO) { App\Core\Audit::ensureChangeLogStorage($pdo); $pdo->exec('ALTER TABLE change_logs AUTO_INCREMENT=1000000'); }
        $post['excel_matrix_data']=$source; $post['matrix_import_price_basis']='FP';
        $result=$request($post);
        check(str_contains($result['url'],'excel_imported=1'), 'Import failed: '.json_encode($result));
        $set=$pdo->query('SELECT * FROM freight_tariff_sets ORDER BY id DESC LIMIT 1')->fetch(); $setId=(int)$set['id'];
        check($set['tariff_basis']==='custom' && App\Services\FreightMatrixPalletToll::isMatrix($set) && !$set['zone_model_id'], 'Type/geography incorrect.');
        $read=$pdo->prepare('SELECT l.*,z.zone_number,z.zone_name FROM offer_freight_tariff_lines l JOIN freight_tariff_zones z ON z.id=l.zone_id WHERE l.offer_id=1 AND l.block_instance_id IS NULL AND l.tariff_set_id=? ORDER BY l.sort_order,z.zone_number');
        $read->execute([$setId]);$lines=$read->fetchAll();check(count($lines)===$rowCount*2,'Only two components per row must be stored.');
        $expected=[[21.58,0.26,21.84],[31.83,0.51,32.34],[41.54,0.77,42.31],[48.01,1.03,49.04],[50.49,1.28,51.77],[55.56,1.53,57.09],[62.58,1.78,64.36]];
        if($complete) $expected=array_merge($expected,[[65.60,2.05,67.65],[70.78,2.29,73.07],[75.85,2.49,78.34],[79.95,3.01,82.96],[83.72,3.55,87.27],[91.71,5.01,96.72],[107.89,7.67,115.56]]);
        foreach($expected as $i=>[$freight,$toll,$total]){
            check((float)$lines[$i*2]['net_price']===$freight&&(float)$lines[$i*2+1]['net_price']===$toll,'Unit price changed.');
            check(App\Services\FreightMatrixPalletToll::total($freight,$toll)===$total,'Total differs.');
        }
        $snapshot=$pdo->query('SELECT * FROM offer_freight_matrices WHERE offer_id=1 AND block_instance_id IS NULL ORDER BY id DESC LIMIT 1')->fetch();
        check(App\Services\FreightMatrixPalletToll::isMatrix($snapshot) && (int)$pdo->query('SELECT COUNT(*) FROM offer_freight_matrix_cells WHERE offer_matrix_id='.(int)$snapshot['id'])->fetchColumn()===$rowCount*2,'Snapshot lost components or added duplicate totals.');
        check((int)$pdo->query('SELECT COUNT(*) FROM offer_freight_matrix_cells c JOIN offer_freight_matrix_rows r ON r.id=c.offer_matrix_row_id AND r.offer_matrix_id=c.offer_matrix_id WHERE c.offer_matrix_id='.(int)$snapshot['id'])->fetchColumn()===$rowCount*2,'Snapshot cells reference audit IDs instead of their own rows.');
        if ($legacy) {
            $mode=$pdo->query('SELECT @@SESSION.sql_mode')->fetchColumn();
            $pdo->exec("SET SESSION sql_mode=''");
            $pdo->exec("UPDATE freight_tariff_sets SET tariff_basis='PALLET_TOLL' WHERE id=".$setId);
            check($pdo->query('SELECT tariff_basis FROM freight_tariff_sets WHERE id='.$setId)->fetchColumn()==='', 'Original enum did not reproduce type loss.');
            $pdo->exec('SET SESSION sql_mode='.$pdo->quote($mode));
            $pdo->exec("UPDATE offer_freight_matrices SET price_basis='' WHERE id=".(int)$snapshot['id']);
        }
        // Exercise the actual legacy PDF route: block selection -> failed snapshot join ->
        // saved offer lines + captured metadata -> preparation -> both HTML/PDF templates.
        $pdo->beginTransaction();
        try {
            $matrixId=(int)$snapshot['id'];
            $pdo->exec('UPDATE offer_freight_matrix_cells SET offer_matrix_row_id=offer_matrix_row_id+10000000 WHERE offer_matrix_id='.$matrixId);
            check(App\Services\OfferFreightPdfDataService::customerMatrixRows($pdo,1,11,$setId)===[], 'Broken references did not enter the production fallback.');
            $savedBefore=$pdo->query('SELECT * FROM offer_freight_matrix_cells WHERE offer_matrix_id='.$matrixId.' ORDER BY id')->fetchAll();
            $pdo->exec('UPDATE freight_tariff_prices SET net_price=999 WHERE tariff_set_id='.$setId);
            $blockData=['freight_tariff_set_id'=>$setId, App\Services\OfferFreightLoadingUnits::DATA=>[['code'=>'EUP','name'=>'Europalette','short_label'=>'EUP']],
                'freight_matrix_basis_pallet_type_name'=>'Europalette','freight_matrix_basis_pallet_length_cm'=>'120','freight_matrix_basis_pallet_width_cm'=>'80',
                'freight_matrix_basis_pallet_height_cm'=>'200','freight_matrix_basis_weight_from'=>'0','freight_matrix_basis_weight_to'=>'1000','freight_matrix_basis_stackable'=>'nein'];
            $pdfRows=App\Services\OfferFreightPdfDataService::rowsForBlock(array_merge($lines,$untouched),['id'=>11],$blockData,1);
            check(count($pdfRows)===$rowCount*2,'Fallback lost rows or included another block.');
            $pdfPrepared=App\Services\OfferFreightPdfDataService::prepare($pdfRows,11,$blockData,1);
            check(array_values($pdfPrepared['groups'])[0]['tariff_basis']===App\Services\FreightMatrixPalletToll::BASIS,'Fallback lost matrix identity before native dispatch.');
            $foreign=[['tariff_set_id'=>999,'price_row_id'=>0,'pallet_count'=>0,'tariff_basis'=>'custom','net_price'=>123.45]];
            check(App\Services\OfferFreightPdfDataService::applyOfferMatrixRowLabels($pdo,1,11,$setId,$foreign)===$foreign,'Format metadata leaked to another tariff.');
            foreach(['annual','daily'] as $kind) {
                $html=App\Views\OfferFreightPdfRenderer::html($pdfPrepared,$kind);
                $dom=new DOMDocument();$dom->loadHTML('<?xml encoding="UTF-8">'.$html,LIBXML_NOERROR|LIBXML_NOWARNING);$xp=new DOMXPath($dom);
                check($xp->query('//thead/tr[1]/th')->length===4,'Fallback PDF must contain four columns.');
                check($xp->query('//tbody/tr[td/strong]')->length===$rowCount,'Fallback PDF lost quantity rows.');
                check($xp->query('//tbody/tr[td/strong]/td[4]/strong')->length===$rowCount,'Fallback totals must be emphasized.');
                check($xp->query('//thead/tr[1]/th[contains(@class,"pdf-table-numeric")]')->length===3,'Fallback numeric headers lost alignment.');
                foreach($expected as $i=>$values) check(str_contains($html,number_format($values[2],2,',','.')),'Fallback total differs.');
                check(str_contains($html,'Lademittel') && str_contains($html,'1 EUP') && str_contains($html,'EUP = Europalette'),'Fallback changed loading-unit labels.');
                check(!str_contains($html,'Zone Fracht') && !str_contains($html,'999,00'),'Fallback used generic zones or live tariff prices.');
                $pdfOut=getenv('PALLET_TOLL_FALLBACK_PDF_DIR');
                if($pdfOut) {
                    require_once dirname(__DIR__).'/vendor/autoload.php';
                    if(!is_dir($pdfOut))mkdir($pdfOut,0700,true);
                    file_put_contents($pdfOut.'/'.$kind.'.html',$html);
                    $mpdf=new Mpdf\Mpdf(['tempDir'=>$pdfOut.'/mpdf','format'=>'A4','margin_left'=>15,'margin_right'=>15,'margin_top'=>15,'margin_bottom'=>15]);
                    $mpdf->WriteHTML('<style>body{font-family:dejavusans;font-size:10pt}table.data{border-collapse:collapse;width:100%}table.data td,table.data th{padding:1.5mm}.muted{color:#666}.pdf-table-numeric{text-align:right}</style>');
                    $mpdf->WriteHTML($html);$mpdf->Output($pdfOut.'/'.$kind.'.pdf','F');
                }
            }
            if (getenv('PALLET_TOLL_FALLBACK_PDF_DIR')) {
                $pdf=new App\Pdf\SimplePdf(15,15,20,20,'Helvetica');
                App\Views\PalletTollSimplePdfRenderer::render($pdf,array_values($pdfPrepared['groups'])[0],508,$pdfPrepared['block_data']);
                file_put_contents(getenv('PALLET_TOLL_FALLBACK_PDF_DIR').'/simple.pdf',$pdf->output());
            }
            check($pdo->query('SELECT * FROM offer_freight_matrix_cells WHERE offer_matrix_id='.$matrixId.' ORDER BY id')->fetchAll()===$savedBefore,'PDF reading rewrote saved data.');
        } finally { $pdo->rollBack(); }
        if($pdo instanceof App\Core\AuditedPDO) {
            $auditRows=(int)$pdo->query("SELECT COUNT(*) FROM change_logs WHERE table_name='offer_freight_matrix_rows' AND event_type='db.insert'")->fetchColumn();
            check($auditRows >= $rowCount,'Snapshot row auditing was disabled.');
        }
        $prices=[];foreach($lines as $line)$prices[$line['id']]=number_format((float)$line['net_price'],2,'.','');
        $save=['action'=>'save_offer_matrix','tariff_set_id'=>$setId,'offer_line_price'=>$prices];
        $save['offer_line_price'][$lines[0]['id']]='25,00';$request($save);
        $prepared=App\Services\OfferFreightPdfDataService::prepare(App\Services\OfferFreightPdfDataService::customerMatrixRows($pdo,1,0,$setId),null,[],1);
        check(array_values($prepared['groups'])[0]['tariff_basis']===App\Services\FreightMatrixPalletToll::BASIS,'Native PDF dispatch lost identity.');
        $group=App\Services\FreightMatrixPalletToll::group(array_values($prepared['groups'])[0]);
        $first=reset($group['cells']);check($first['component_total']['price']===25.26,'Saved total stale.');
        $state=$pdo->query('SELECT * FROM offer_freight_tariff_lines ORDER BY id')->fetchAll();
        $invalid=$save;$invalid['offer_line_price'][$lines[0]['id']]='';
        check(str_contains($request($invalid)['url'],'pallet_toll_error=1'),'Empty price accepted.');
        check($pdo->query('SELECT * FROM offer_freight_tariff_lines ORDER BY id')->fetchAll()===$state,'Invalid price changed rows.');
        $forged=$invalid;$forged['tariff_set_id']=0;
        check(str_contains($request($forged)['url'],'pallet_toll_error=1'),'Forged set bypassed type validation.');
        check($pdo->query('SELECT * FROM offer_freight_tariff_lines ORDER BY id')->fetchAll()===$state,'Forged set changed rows.');
        $copy=(new App\Services\FreightMatrixImportService())->copyTariffMatrix($pdo,$setId,[]);
        check($pdo->query('SELECT tariff_basis FROM freight_tariff_sets WHERE id='.$copy)->fetchColumn()==='custom','Copy lost matrix type.');
        foreach([false,true] as $replace){$result=(new App\Services\FreightMatrixImportService())->import($pdo,$copy,$source,$replace,true,'','FP');check($result['rows']===$rowCount&&$result['prices']===$rowCount*2,'Repeat differs.');}
        check((int)$pdo->query('SELECT COUNT(*) FROM freight_zone_models')->fetchColumn()===0,'Geographic zone model invented.');
        check($pdo->query('SELECT * FROM offer_freight_tariff_lines WHERE block_instance_id=22 ORDER BY id')->fetchAll()===$untouched,'Other block/offer changed.');
        if($complete) {
            $full=$pdo->query("SELECT id,from_text,pallet_count,net_price,quantity,net_total FROM offer_freight_tariff_lines WHERE offer_id=1 AND block_instance_id IS NULL AND from_text='Komplettladung' ORDER BY id")->fetchAll();
            check(count($full)===2 && (int)$full[0]['pallet_count']===0 && (float)$full[0]['quantity']===1.0,'Full load has invented quantity.');
            $last=end($group['rows']);check($last['label']==='Komplettladung','Full load not last in PDF data.');
            $lastCells=end($group['cells']);check($lastCells['component_total']['price']===115.56,'Full-load PDF total wrong.');
            foreach (['renumber_offer_matrix_rows','convert_offer_matrix_prices'] as $action) $request(['action'=>$action,'tariff_set_id'=>$setId,'matrix_renumber_start'=>1,'matrix_price_conversion_mode'=>'divide']);
            check($pdo->query("SELECT id,from_text,pallet_count,net_price,quantity,net_total FROM offer_freight_tariff_lines WHERE offer_id=1 AND block_instance_id IS NULL AND from_text='Komplettladung' ORDER BY id")->fetchAll()===$full,'Renumber/conversion changed full load.');
        }
        $matrixState=$pdo->query('SELECT * FROM offer_freight_matrices ORDER BY id')->fetchAll();
        $setCount=(int)$pdo->query('SELECT COUNT(*) FROM freight_tariff_sets')->fetchColumn();
        $pdo->exec("CREATE TRIGGER fail_snapshot BEFORE INSERT ON offer_freight_matrix_cells FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic snapshot failure'");
        $failure=$request($post);check(!str_contains($failure['url'],'excel_imported=1'),'Snapshot failure accepted.');
        check((int)$pdo->query('SELECT COUNT(*) FROM freight_tariff_sets')->fetchColumn()===$setCount && $pdo->query('SELECT * FROM offer_freight_matrices ORDER BY id')->fetchAll()===$matrixState,'Import rollback incomplete.');
        $pdo->exec('DROP TRIGGER fail_snapshot');
        $output=getenv('PALLET_TOLL_EVIDENCE');
        if($output){
            if(!is_dir($output))mkdir($output,0700,true);
            file_put_contents($output.'/prepared.json',json_encode($prepared,JSON_THROW_ON_ERROR));
            $q=$pdo->query('SELECT * FROM freight_tariff_price_rows WHERE tariff_set_id='.$setId.' ORDER BY sort_order');$rows=$q->fetchAll();
            $q=$pdo->query('SELECT * FROM freight_tariff_zones WHERE tariff_set_id='.$setId.' ORDER BY sort_order');$zones=$q->fetchAll();
            $read->execute([$setId]);$lines=$read->fetchAll();
            file_put_contents($output.'/view.json',json_encode(['set'=>$set,'rows'=>$rows,'zones'=>$zones,'lines'=>$lines],JSON_THROW_ON_ERROR));
        }
        echo "Pallet toll native storage ($rowCount rows): import, unchanged per-palette components, derived total, edit/reload, copy, repeat, broken-reference PDF fallback, isolation and rollback passed\n";
    } finally { (new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,null);$pdo->exec('DROP DATABASE `'.$database.'`'); }
}
