<?php
declare(strict_types=1);
namespace App\Services {
    final class OfferCompanyService {
        public static function letterheadPath(\PDO $pdo,array $offer): ?string {
            ++$GLOBALS['capturedMapHeadLookups'];return $GLOBALS['capturedMapHeadPath']??null;
        }
    }
}
namespace {
require dirname(__DIR__).'/vendor/autoload.php';
use App\Services\AddressMapPdfService;
$checks=[];$assert=static function(bool $ok,string $name)use(&$checks):void{if(!$ok)throw new RuntimeException($name);$checks[]=$name;};
$pdo=new PDO('sqlite::memory:');$pdo->exec('CREATE TABLE offer_settings(setting_key TEXT PRIMARY KEY,setting_value TEXT,is_active INTEGER)');
$values=['pdf_font_family'=>'Montserrat','pdf_font_size_base'=>'10','pdf_margin_left_mm'=>'15','pdf_margin_right_mm'=>'15','pdf_margin_top_mm'=>'28','pdf_margin_bottom_mm'=>'22'];
foreach($values as $key=>$value)$pdo->prepare('INSERT INTO offer_settings VALUES(?,?,1)')->execute([$key,$value]);
$settings=['font_family'=>'Montserrat','font_size_base'=>10.0,'margin_left'=>15.0,'margin_right'=>15.0,'margin_top'=>28.0,'margin_bottom'=>22.0];
$root='/private/tmp/weconnect-captured-map-pdf-'.bin2hex(random_bytes(6));mkdir($root,0700);
$GLOBALS['capturedMapHeadPath']=$root.'/head.pdf';$GLOBALS['capturedMapHeadLookups']=0;
$baseline=getenv('WECONNECT_MAP_RENDER_BASELINE');
if(is_string($baseline)&&str_starts_with($baseline,'/private/tmp/weconnect-address-map-lead-pdf-')&&is_file($baseline))require $baseline;
try{
    $head=new Mpdf\Mpdf(['tempDir'=>$root.'/cache']);
    $head->WriteFixedPosHTML('<b>SYNTHETISCHES MANDANTENBRIEFPAPIER</b>',15,8,180,10);$letterhead=$head->Output('','S');file_put_contents($root.'/head.pdf',$letterhead);
    $im=imagecreatetruecolor(1200,720);imagefill($im,0,0,imagecolorallocate($im,225,235,219));imagestring($im,5,35,40,'SYNTHETISCHE TESTKARTE',imagecolorallocate($im,35,70,100));ob_start();imagepng($im);$png=ob_get_clean();unset($im);
    $row=['line'=>1,'label'=>'Müller & Söhne – Standort','street'=>'Hauptstraße 1','zip'=>'1010','city'=>'Wien','country_code'=>'AT','status'=>'located','lat'=>48.2,'lng'=>16.37,'message'=>''];
    foreach([1,125] as $count){
        $rows=[];for($i=1;$i<=$count;++$i){$r=$row;$r['line']=$i;$r['label'].=' '.$i;$rows[]=$r;}
        $map=['title'=>'Synthetische Karte','customer_name'=>'Prüfkunde ÄÖÜ GmbH','rows'=>$rows];
        $legacy=AddressMapPdfService::create($pdo,$map,$png);
        $beforeLookups=$GLOBALS['capturedMapHeadLookups'];
        $captured=AddressMapPdfService::createCaptured($map,$png,$settings,$letterhead);
        $assert($beforeLookups===$GLOBALS['capturedMapHeadLookups'],'captured renderer performs no live letterhead lookup '.$count);
        $reader=new Mpdf\Mpdf(['tempDir'=>$root.'/cache']);
        $pages=$reader->setSourceFile(setasign\Fpdi\PdfParser\StreamReader::createByString($legacy));
        $assert($pages===$reader->setSourceFile(setasign\Fpdi\PdfParser\StreamReader::createByString($captured)),'same page count '.$count);
        $assert($count===1?$pages===1:$pages>1,'single and continuation pages preserved '.$count);
        $out=getenv('WECONNECT_MAP_RENDER_OUTPUT');
        if($out){
            $assert(str_starts_with($out,'/private/tmp/weconnect-address-map-lead-pdf-'),'isolated artifact location');
            if(!is_dir($out))mkdir($out,0700,true);
            file_put_contents($out.'/legacy-'.$count.'.pdf',$legacy);file_put_contents($out.'/captured-'.$count.'.pdf',$captured);
            if(class_exists(App\Services\BaselineAddressMapPdfService::class)){
                file_put_contents($out.'/baseline-'.$count.'.pdf',App\Services\BaselineAddressMapPdfService::create($pdo,$map,$png));
            }
        }
    }
    unlink($root.'/head.pdf');$GLOBALS['capturedMapHeadPath']=null;
    $assert(str_starts_with(AddressMapPdfService::createCaptured($map,$png,$settings,$letterhead),'%PDF-'),'captured briefpapier survives removed original file');
    foreach(['missing_font','font_array','negative_margin','invalid_width','nonfinite','missing_setting','nonpdf','invalid_pdf','invalid_png'] as $case){
        $bad=$settings;$paper=$letterhead;$image=$png;
        if($case==='missing_font')$bad['font_family']='';
        if($case==='font_array')$bad['font_family']=[];
        if($case==='negative_margin')$bad['margin_top']=-1.0;
        if($case==='invalid_width')$bad['margin_left']=210.0;
        if($case==='nonfinite')$bad['font_size_base']=INF;
        if($case==='missing_setting')unset($bad['margin_bottom']);
        if($case==='nonpdf')$paper='not pdf';
        if($case==='invalid_pdf')$paper='%PDF-broken';
        if($case==='invalid_png')$image='not png';
        $rejected=false;try{AddressMapPdfService::createCaptured($map,$image,$bad,$paper);}catch(Throwable){$rejected=true;}
        $assert($rejected,'invalid capture rejected: '.$case);
    }
    echo json_encode(['count'=>count($checks),'passed'=>$checks],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)."\n";
}finally{
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($it as $file){if($file->isDir())rmdir($file->getPathname());else unlink($file->getPathname());}rmdir($root);
}
}
