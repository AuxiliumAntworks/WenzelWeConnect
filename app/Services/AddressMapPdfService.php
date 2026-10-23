<?php
declare(strict_types=1);
namespace App\Services;

use PDO;
use RuntimeException;

final class AddressMapPdfService
{
    public static function create(PDO $pdo,array $map,string $png,?int $companyId=null): string
    {
        if(function_exists('set_time_limit'))@set_time_limit(120);
        $config=['mode'=>'utf-8','format'=>'A4','default_font'=>OfferSettingStore::get($pdo,'pdf_font_family','Montserrat'),'default_font_size'=>(float)OfferSettingStore::get($pdo,'pdf_font_size_base','10'),'simpleTables'=>true];
        foreach(['left'=>15,'right'=>15,'top'=>20,'bottom'=>20] as $side=>$default)$config['margin_'.$side]=(float)OfferSettingStore::get($pdo,'pdf_margin_'.$side.'_mm',(string)$default);
        $pdf=self::document($config);
        $path=OfferCompanyService::letterheadPath($pdo,['offer_company_id'=>$companyId??0]);
        if(!$path)throw new \DomainException('Bitte das Angebotsbriefpapier in den Einstellungen hinterlegen.');
        return self::complete($pdf,$map,$png,$path);
    }

    /** Internal renderer for already authorized bytes/settings; no live business reads. */
    public static function createCaptured(array $map,string $png,array $settings,string $letterhead): string
    {
        if(!str_starts_with($letterhead,'%PDF-')||strlen($letterhead)>20*1024*1024){
            throw new \DomainException('Ungültiges erfasstes Kartenbriefpapier.');
        }
        $font=$settings['font_family']??null;
        if(!is_string($font)||trim($font)===''||strlen($font)>100)throw new \DomainException('Ungültige erfasste Kartenschrift.');
        $config=['mode'=>'utf-8','format'=>'A4','default_font'=>$font,'simpleTables'=>true];
        foreach(['font_size_base'=>'default_font_size','margin_left'=>'margin_left','margin_right'=>'margin_right',
            'margin_top'=>'margin_top','margin_bottom'=>'margin_bottom'] as $key=>$target){
            $value=$settings[$key]??null;
            if((!is_int($value)&&!is_float($value))||!is_finite((float)$value)||$value<0
                ||($key==='font_size_base'&&$value<=0))throw new \DomainException('Ungültige erfasste Kartenabmessungen.');
            $config[$target]=(float)$value;
        }
        if($config['margin_left']+$config['margin_right']>=210
            ||$config['margin_top']+$config['margin_bottom']>=297)throw new \DomainException('Ungültige erfasste Kartenränder.');
        if(function_exists('set_time_limit'))@set_time_limit(120);
        $pdf=self::document($config);
        return self::complete($pdf,$map,$png,\setasign\Fpdi\PdfParser\StreamReader::createByString($letterhead));
    }

    private static function document(array $config): \Mpdf\Mpdf
    {
        $fontDir=dirname(__DIR__,2).'/storage/fonts/montserrat';
        if(is_file($fontDir.'/Montserrat-Regular.ttf')){
            $config['fontDir']=array_merge((new \Mpdf\Config\ConfigVariables())->getDefaults()['fontDir'],[$fontDir]);
            $config['fontdata']=(new \Mpdf\Config\FontVariables())->getDefaults()['fontdata']+['montserrat'=>['R'=>'Montserrat-Regular.ttf','B'=>'Montserrat-Bold.ttf','I'=>'Montserrat-Italic.ttf','BI'=>'Montserrat-BoldItalic.ttf']];
        }
        return new \Mpdf\Mpdf($config);
    }

    private static function complete(\Mpdf\Mpdf $pdf,array $map,string $png,string|\setasign\Fpdi\PdfParser\StreamReader $letterhead): string
    {
        $pdf->setSourceFile($letterhead);$pdf->importPage(1);$pdf->SetDocTemplate($letterhead,true);
        $pdf->SetTitle((string)$map['title']);$pdf->SetAuthor('WeConnect');
        self::write($pdf,$map,$png,false);
        return $pdf->Output('','S');
    }

    /** Also used inside offer generation, with its company letterhead and margins. */
    public static function write(\Mpdf\Mpdf $pdf,array $map,string $png,bool $newPage=true,?float $maximumWidth=null,array $colors=[]): void
    {
        if(!str_starts_with($png,"\x89PNG\r\n\x1a\n"))throw new RuntimeException('Kartendatei ist ungültig.');
        $colors+=['dark'=>'#111429','surface'=>'#ffffff'];
        foreach($colors as $color)if(!is_string($color)||!preg_match('/^#[0-9a-fA-F]{6}$/D',$color))throw new \DomainException('Ungültige Kartenfarbe.');
        if($maximumWidth!==null&&(!is_finite($maximumWidth)||$maximumWidth<=0))throw new \DomainException('Ungültige Kartenbreite.');
        if($newPage)$pdf->AddPage();
        $width=min($maximumWidth??180,(float)$pdf->w-(float)$pdf->lMargin-(float)$pdf->rMargin);
        $imageKey='addressmap'.sha1($png);$pdf->imageVars[$imageKey]=$png;
        $numbers=[];foreach(AddressMapImageService::groups($map['rows']) as $group)foreach($group['lines'] as $line)$numbers[$line]=$group['number'];
        foreach(array_chunk($map['rows'],100) as $index=>$chunk){
            $part=$map;$part['rows']=$chunk;
            $html=(new \App\Views\ViewRenderer())->render('tools/address-map-pdf',['map'=>$part,'numbers'=>$numbers,'showMap'=>$index===0,'image'=>'var:'.$imageKey,'width'=>$width,'colors'=>$colors]);
            $pdf->WriteHTML($html);
        }
    }

    public static function appendToOffer(PDO $pdo,\Mpdf\Mpdf $pdf,int $offerId,?AddressMapSnapshotService $storage=null): void
    {
        $storage??=new AddressMapSnapshotService();
        foreach($storage->forOffer($pdo,$offerId) as $map)self::write($pdf,$map,(string)file_get_contents($storage->imagePath($map)));
    }
}
