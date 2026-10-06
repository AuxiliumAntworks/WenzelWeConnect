<?php
declare(strict_types=1);
/** Read-only operational inventory: counts only, no file contents, names, tokens or credentials. */
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
spl_autoload_register(static function(string $class):void{if(str_starts_with($class,'App\\')){$file=dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php';if(is_file($file))require_once $file;}});
App\Core\Env::load(dirname(__DIR__).'/.env');
try{
    $pdo=App\Core\Database::pdo();
    $pdo->exec('SET TRANSACTION READ ONLY');$pdo->beginTransaction();
    $schema=$pdo->query("SELECT TABLE_NAME,COLUMN_NAME,DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME,ORDINAL_POSITION")->fetchAll(PDO::FETCH_ASSOC);
    $tables=[];foreach($schema as $column)$tables[$column['TABLE_NAME']][$column['COLUMN_NAME']]=$column['DATA_TYPE'];
    $report=['mode'=>'read-only','database'=>[],'directories'=>[]];
    foreach($tables as $table=>$columns){
        if(!preg_match('/^[A-Za-z0-9_]+$/D',$table))continue;
        $files=[];foreach($columns as $name=>$type)if(preg_match('/(?:file_path|storage_path|logo_path|photo_path|image_path|signature_path|attachment|contents|binary|letterhead)/i',$name)||in_array($type,['blob','longblob','mediumblob'],true))$files[]=$name;
        if(!$files)continue;
        $owner=isset($columns['tenant_id'])?'tenant_id':(isset($columns['scope_id'])?'scope_id':null);
        $parents=array_values(array_intersect(['offer_id','lead_id','tender_id','request_id','campaign_id','customer_id','user_id','connection_id'],array_keys($columns)));
        $counts=$owner?$pdo->query('SELECT `'.$owner.'` owner,COUNT(*) records FROM `'.$table.'` GROUP BY `'.$owner.'`')->fetchAll(PDO::FETCH_ASSOC):[['owner'=>null,'records'=>(int)$pdo->query('SELECT COUNT(*) FROM `'.$table.'`')->fetchColumn()]];
        $report['database'][]=['table'=>$table,'file_columns'=>$files,'owner_column'=>$owner,'parent_columns'=>$parents,'counts'=>$counts];
    }
    $pdo->rollBack();
    // No symlink traversal and no disclosure of individual filenames.
    $root=dirname(__DIR__);$visited=0;$limit=200000;
    foreach(['storage','public/storage','import','backups'] as $area){
        $base=$root.'/'.$area;if(!is_dir($base)||is_link($base))continue;
        $counts=[];
        $iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base,FilesystemIterator::SKIP_DOTS));
        foreach($iterator as $file){
            if(++$visited>$limit)throw new RuntimeException('Inventargrenze erreicht; Bereich vor Fortsetzung eingrenzen.');
            if($file->isLink()||!$file->isFile())continue;
            $relative=substr($file->getPathname(),strlen($base)+1);$bucket=str_contains($relative,'/')?explode('/',$relative,2)[0]:'(root)';
            $counts[$bucket]??=['files'=>0,'bytes'=>0];++$counts[$bucket]['files'];$counts[$bucket]['bytes']+=$file->getSize();
        }
        ksort($counts);$report['directories'][$area]=$counts;
    }
    $report['limits']='Counts identify candidates, not proven ownership or completed isolation. JSON references, external M365/OneDrive files and temporary processing require separate review.';
    echo json_encode($report,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)."\n";
}catch(Throwable $e){if(isset($pdo)&&$pdo->inTransaction())$pdo->rollBack();fwrite(STDERR,'Inventar nicht abgeschlossen: '.$e->getMessage()."\n");exit(1);}
