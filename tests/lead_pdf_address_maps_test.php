<?php
declare(strict_types=1);
namespace App\Services {
    final class OfferCompanyService {
        public static function letterheadPath(\PDO $pdo,array $offer): ?string { return $GLOBALS['leadMapLetterhead']??null; }
    }
}
namespace {
require __DIR__.'/support/portal_reminder_lead_bootstrap.php';
use App\Services\{AddressMapService,AddressMapSnapshotService,AddressMapPdfService,LeadPdfService,LeadDocumentStorageService};
$pdo=domainFixture();
foreach(['319_customer_address_maps','320_lead_address_maps'] as $migration){
 $sql=file_get_contents(__DIR__.'/../_database/migrations/'.$migration.'.sql');
 $sql=str_replace('id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY','id INTEGER PRIMARY KEY AUTOINCREMENT',$sql);
 $sql=preg_replace('/^    INDEX .*\n/m','',$sql);$sql=preg_replace('/,?\s*\) ENGINE=[^;]+;/m',');',$sql);$pdo->exec($sql);
}
communicationSetting($pdo,'pdf_font_family','dejavusans');communicationSetting($pdo,'report_pdf_use_letterhead','0');
$root=sys_get_temp_dir().'/lead-map-export-'.bin2hex(random_bytes(5));mkdir($root,0700,true);
$beforeReport=glob(sys_get_temp_dir().'/wenzel-lead-report-*');$beforeMap=glob(sys_get_temp_dir().'/wenzel-lead-map-*');
try {
 $head=new \Mpdf\Mpdf();$head->WriteFixedPosHTML('<b>WE CONNECT - PRUEFBRIEFPAPIER</b>',15,8,180,10);$head->Output($root.'/letterhead.pdf','F');$GLOBALS['leadMapLetterhead']=$root.'/letterhead.pdf';
 $rows=(new AddressMapService())->parse("Land\tPLZ\tOrt\tName des Standortes\nAT\t1010\tWien\tZentrale Österreich\nDE\t80331\tMünchen\tLager Süd");
 foreach([[48.2085,16.3721],[48.137,11.575]] as $i=>$xy)$rows[$i]=array_merge($rows[$i],['status'=>'located','lat'=>$xy[0],'lng'=>$xy[1]]);
 $longRows=[];for($i=0;$i<125;$i++){$r=$rows[$i%2];$r['line']=$i+1;$r['label'].=' Standort '.($i+1);$longRows[]=$r;}
 $loader=static function(array $jobs):array{$im=imagecreatetruecolor(256,256);imagefill($im,0,0,imagecolorallocate($im,222,235,225));imageline($im,0,128,256,128,imagecolorallocate($im,255,255,255));ob_start();imagepng($im);$png=ob_get_clean();$tiles=[];foreach($jobs as $job)$tiles[implode('_',$job)]=$png;return $tiles;};
 $storage=new AddressMapSnapshotService($root.'/storage/customer_address_maps');
 $first=$storage->save($pdo,1,'Standorte Österreich & Deutschland',$rows,7,$loader);
 $second=$storage->save($pdo,1,'Standortliste Langfassung',$longRows,7,$loader);
 $unassigned=$storage->save($pdo,1,'NICHT ZUGEORDNET',$rows,7,$loader);
 $pdo->exec('INSERT INTO lead_address_maps VALUES(31,'.$first.',7,NOW()),(31,'.$second.',7,NOW()),(32,'.$unassigned.',7,NOW())');
 mailSame([$first,$second],array_map('intval',array_column($storage->forLead($pdo,31),'id')),'Only this lead maps loaded once');
 $pdf=new \Mpdf\Mpdf(['format'=>[120,80],'default_font'=>'dejavusans']);$pdf->WriteHTML('<h1>Hochgeladenes Dokument</h1>');
 LeadDocumentStorageService::storeBytes($pdo,31,'Anlage.pdf','application/pdf',$pdf->Output('','S'),7,null,[],'manual',$root);
 $expected=2;
 foreach($storage->forLead($pdo,31) as $map){$bytes=AddressMapPdfService::create($pdo,$map,(string)file_get_contents($storage->imagePath($map)));file_put_contents($root.'/single.pdf',$bytes);$reader=new \Mpdf\Mpdf();$expected+=$reader->setSourceFile($root.'/single.pdf');}
 [$filename,$binary]=LeadPdfService::withDocuments($pdo,31,7,$root);file_put_contents($root.'/merged.pdf',$binary);
 $reader=new \Mpdf\Mpdf();mailSame($expected,$reader->setSourceFile($root.'/merged.pdf'),'All report, uploaded PDF, map and continuation pages present');
 mailCheck($expected>4,'Long location list creates continuation pages');
 mailCheck(str_contains($binary,'/EmbeddedFiles') && str_contains($binary,'adresskarte-'.$first.'.pdf') && str_contains($binary,'adresskarte-'.$second.'.pdf'),'Map PDFs embedded alongside uploaded originals');
 mailCheck(!str_contains($binary,'adresskarte-'.$unassigned.'.pdf'),'Another lead map is not embedded');
 mailSame($beforeReport,glob(sys_get_temp_dir().'/wenzel-lead-report-*'),'Report temp file removed');mailSame($beforeMap,glob(sys_get_temp_dir().'/wenzel-lead-map-*'),'Map temp PDFs removed after output');
 if(!empty($argv[1]))file_put_contents($argv[1],$binary);
 // Exporting a lead with only maps must also append them.
 $pdo->exec('DELETE FROM lead_documents WHERE lead_id=31');
 [, $onlyMaps]=LeadPdfService::withDocuments($pdo,31,7,$root);file_put_contents($root.'/maps-only.pdf',$onlyMaps);$reader=new \Mpdf\Mpdf();mailSame($expected-1,$reader->setSourceFile($root.'/maps-only.pdf'),'Maps included without uploaded documents');
 // Basic report remains separate from the explicitly requested combined export.
 [, $report]=LeadPdfService::create($pdo,31);file_put_contents($root.'/report.pdf',$report);$reader=new \Mpdf\Mpdf();mailSame(1,$reader->setSourceFile($root.'/report.pdf'),'Ordinary report unchanged');
 unlink($storage->imagePath($storage->find($pdo,$second)));
 mailThrows(fn()=>LeadPdfService::withDocuments($pdo,31,7,$root),'Standortliste Langfassung');
 mailSame($beforeReport,glob(sys_get_temp_dir().'/wenzel-lead-report-*'),'Report cleaned on map error');mailSame($beforeMap,glob(sys_get_temp_dir().'/wenzel-lead-map-*'),'Earlier map temp PDFs cleaned when a later map fails');
 echo "Lead PDF with assigned maps, continuation pages, embedded files, isolation and failure cleanup passed.\n";
} finally {
 $it=new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root,\FilesystemIterator::SKIP_DOTS),\RecursiveIteratorIterator::CHILD_FIRST);
 foreach($it as $file){if($file->isDir())rmdir($file->getPathname());else unlink($file->getPathname());}rmdir($root);
}
}
