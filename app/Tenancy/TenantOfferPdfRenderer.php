<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Views\OfferContentRenderer;
use DomainException;
use Mpdf\Mpdf;
use Mpdf\HTMLParserMode;
use setasign\Fpdi\PdfParser\StreamReader;

/** Internal renderer: captured business data only; returns bytes, never archives or sends. */
final class TenantOfferPdfRenderer
{
    public function __construct(private readonly string $tempDirectory) {}

    public function render(array $stand): string
    {
        $expected=$stand['sha256']??null;$unsigned=$stand;unset($unsigned['sha256']);
        if(!is_string($expected)||!hash_equals($expected,hash('sha256',json_encode($unsigned,JSON_THROW_ON_ERROR))))throw new DomainException('PDF-Datenstand wurde verändert.');
        $document=(new TenantOfferPdfDocument())->compose($stand);
        $maps=(new TenantOfferPdfMapPages())->prepare($stand);
        $settings=$document['settings'];$font=strtolower(str_replace(' ','',$settings['font_family']));
        $config=['mode'=>'utf-8','format'=>'A4','tempDir'=>$this->tempDirectory,'default_font'=>$font,
            'default_font_size'=>$settings['font_size_base'],'simpleTables'=>true,'packTableData'=>false,
            'margin_header'=>$document['header_top_mm']];
        foreach(['left','right','top','bottom'] as $side)$config['margin_'.$side]=$settings['margin_'.$side];
        if($font==='montserrat'){
            $directory=dirname(__DIR__,2).'/storage/fonts/montserrat';
            $fonts=['R'=>'Montserrat-Regular.ttf','B'=>'Montserrat-Bold.ttf','I'=>'Montserrat-Italic.ttf','BI'=>'Montserrat-BoldItalic.ttf'];
            foreach($fonts as $file)if(!is_file($directory.'/'.$file))throw new DomainException('Mandantenschrift ist nicht installiert.');
            $config['fontDir']=array_merge((new \Mpdf\Config\ConfigVariables())->getDefaults()['fontDir'],[$directory]);
            $config['fontdata']=(new \Mpdf\Config\FontVariables())->getDefaults()['fontdata']+['montserrat'=>$fonts];
        }
        $pdf=new Mpdf($config);$pdf->shrink_tables_to_fit=1;$pdf->use_kwt=false;
        if(!empty($stand['assets']['letterhead'])){
            $asset=$stand['assets']['letterhead'];$bytes=base64_decode((string)($asset['content_base64']??''),true);
            if($bytes===false||($asset['mime_type']??'')!=='application/pdf'||strlen($bytes)!==(int)($asset['size']??0)||!hash_equals((string)($asset['sha256']??''),hash('sha256',$bytes)))throw new DomainException('Ungültiger Briefpapierstand.');
            $stream=StreamReader::createByString($bytes);
            // Validate before installing the template: parsing may otherwise fail later in WriteHTML.
            // Wenzel preserves the existing output without background on an import failure only.
            // Fingerprint/MIME/size checks above are never bypassed by this compatibility path.
            try{
                $pdf->setSourceFile($stream);$pdf->importPage(1);$pdf->SetDocTemplate($stream,true);
            }catch(\Throwable $error){
                if(TenantOfferPdfSettings::legacyValues($stand)===null)throw $error;
                error_log('PDF letterhead skipped tenant '.(int)$stand['tenant_id'].' offer '.(int)$stand['offer_id'].': '.get_class($error));
            }
        }
        $pdf->setAutoBottomMargin = 'stretch';
        $pdf->SetHTMLHeader($document['header_html']);$pdf->SetHTMLFooter($document['footer_html']);
        if(($document['deferred_header_html']??null)!==null)$pdf->DefHTMLHeaderByName(\App\Services\OfferPdfPageHeading::DEFERRED_HEADER_NAME,$document['deferred_header_html']);
        $pdf->WriteHTML($document['css'],HTMLParserMode::HEADER_CSS);
        // PDF-Grafiken am Ende des Bausteins „Unternehmen“ (Seite 1 als Vektorgrafik); Stand-Hash oben geprüft.
        \App\Services\OfferPdfCompanyGraphics::register($pdf,TenantOfferPdfCompanyContact::graphics($stand),$document['body_html']);
        $segments=preg_split(OfferContentRenderer::pageBreakPattern(),$document['body_html']);$wrote=false;
        foreach($segments?:[] as $segment){
            if(trim($segment)==='')continue;
            if($wrote)$pdf->AddPage();
            $pdf->WriteHTML($segment,HTMLParserMode::HTML_BODY);$wrote=true;
        }
        // Preserve the existing explicit page after a terminal contact group (including its footer).
        if(!empty($document['contact_end_page_break']))$pdf->AddPage();
        foreach($maps as $map)\App\Services\AddressMapPdfService::write($pdf,$map['map'],$map['png'],true,$map['width_mm'],$map['colors']);
        return $pdf->Output('','S');
    }
}
