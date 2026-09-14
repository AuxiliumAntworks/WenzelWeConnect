<?php
declare(strict_types=1);
namespace App\Services {
    // Supply an isolated letterhead; the real PDF writer and settings store run below.
    final class OfferCompanyService {
        public static function letterheadPath(\PDO $pdo,array $offer): ?string { $GLOBALS['mapPdfCompany']=$offer['offer_company_id'];return $GLOBALS['mapPdfLetterhead']??null; }
    }
}
namespace {
    require __DIR__.'/../app/bootstrap.php';
    use App\Services\AddressMapPdfService;
    function mapPdfCheck(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
    $pdo=new PDO('sqlite::memory:');$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
    $pdo->exec('CREATE TABLE offer_settings(setting_key TEXT,setting_value TEXT,is_active INTEGER)');
    foreach(['pdf_margin_top_mm'=>'28','pdf_margin_bottom_mm'=>'22','pdf_font_family'=>'Montserrat'] as $key=>$value)$pdo->prepare('INSERT INTO offer_settings VALUES(?,?,1)')->execute([$key,$value]);
    $dir=sys_get_temp_dir().'/address-map-pdf-'.bin2hex(random_bytes(5));mkdir($dir);
    try{
        $head=new \Mpdf\Mpdf();$head->WriteFixedPosHTML('<b>PRUEFBRIEFPAPIER</b>',15,8,180,10);$head->Output($dir.'/head.pdf','F');$GLOBALS['mapPdfLetterhead']=$dir.'/head.pdf';
        $image=imagecreatetruecolor(1200,720);imagefill($image,0,0,imagecolorallocate($image,225,235,219));ob_start();imagepng($image);$png=ob_get_clean();
        $map=['title'=>'Standorte Müller & Söhne','customer_name'=>'Kundenname & Test GmbH','rows'=>[['line'=>2,'label'=>'Zentrale ÄÖÜ','street'=>'Hauptstraße 1','zip'=>'1010','city'=>'Wien','country_code'=>'AT','status'=>'located','lat'=>48.2,'lng'=>16.37,'message'=>'']]];
        $bytes=AddressMapPdfService::create($pdo,$map,$png,7);
        $preview=(new \App\Views\ViewRenderer())->render('tools/address-map-pdf',['map'=>$map,'showMap'=>true,'numbers'=>[2=>1],'width'=>180,'image'=>'']);
        mapPdfCheck(str_contains($preview,'Kundenname &amp; Test GmbH'),'Linked customer name printed and escaped');
        if(!empty($argv[1]))file_put_contents($argv[1],$bytes);
        mapPdfCheck(str_starts_with($bytes,'%PDF-') && $GLOBALS['mapPdfCompany']===7,'Direct PDF uses the selected company letterhead and actual writer');
        file_put_contents($dir.'/map.pdf',$bytes);$reader=new \Mpdf\Mpdf();mapPdfCheck($reader->setSourceFile($dir.'/map.pdf')===1,'Direct export fits on a single page');
        $compactMap=$map;$compactMap['rows']=array_fill(0,10,$map['rows'][0]);
        $legend=(new \App\Views\ViewRenderer())->render('tools/address-map-pdf',['map'=>$compactMap,'showMap'=>false,'numbers'=>[2=>1],'width'=>180,'image'=>'']);
        $compact=new \Mpdf\Mpdf(['margin_top'=>20]);$compact->AddPage();$startY=$compact->y;$compact->WriteHTML($legend);
        mapPdfCheck($compact->page===1 && $compact->y-$startY<65 && $compact->y-$startY>35,'Ten site rows remain readable and compact (35–65 mm including header)');
        $GLOBALS['mapPdfLetterhead']=null;$rejected=false;try{AddressMapPdfService::create($pdo,$map,$png);}catch(DomainException $e){$rejected=str_contains(mb_strtolower($e->getMessage()),'briefpapier');}mapPdfCheck($rejected,'Missing letterhead is explicit');
        $routes=file_get_contents(__DIR__.'/../app/Http/routes.php');
        foreach([['saved','customers.view'],['pdf','customers.view'],['save','customers.edit']] as [$action,$permission])mapPdfCheck(str_contains($routes,"AddressMapController::class, '$action'], '$permission'"),'Explicit permission '.$action);
        mapPdfCheck(str_contains($routes,"OfferAddressMapController::class, 'assign'], 'offers.edit'"),'Offer attachment permission');
        echo "address map direct PDF, central settings, letterhead and route tests passed\n";
    }finally{foreach(glob($dir.'/*') as $file)unlink($file);rmdir($dir);}
}
