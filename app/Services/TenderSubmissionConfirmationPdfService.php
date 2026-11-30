<?php
declare(strict_types=1);
namespace App\Services;

use App\Views\TenderSubmissionConfirmationPdfRenderer;
use Mpdf\{Mpdf,HTMLParserMode};
use Mpdf\Output\Destination;

/**
 * Versandbestätigung als PDF (ohne QR-Code, Nutzerentscheidung 30.11.2026). Mit Briefpapier (Nutzerentscheidung 30.11.2026): Kundendokument-Briefpapier auf Seite 1,
 * Kundendokument-Folgeseite ab Seite 2, Ränder wie bei Briefen (CustomerDocumentPdf). Ohne Briefpapier: Logo/Firmenkopf.
 */
final class TenderSubmissionConfirmationPdfService
{
    public function create(array $data): string
    {
        if(!class_exists(Mpdf::class))throw new \DomainException('Die PDF-Erzeugung ist nicht verfügbar (mPDF fehlt).');
        $letterhead=is_string($data['letterhead']??null)?$data['letterhead']:null;
        $base=['mode'=>'utf-8','format'=>'A4','default_font'=>strtolower((string)$data['design']['pdf_font_family']),'default_font_size'=>9];
        $fontDir=dirname(__DIR__,2).'/storage/fonts/montserrat';
        if(is_file($fontDir.'/Montserrat-Regular.ttf')){
            $base['fontDir']=array_merge((new \Mpdf\Config\ConfigVariables())->getDefaults()['fontDir'],[$fontDir]);
            $base['fontdata']=(new \Mpdf\Config\FontVariables())->getDefaults()['fontdata']+['montserrat'=>['R'=>'Montserrat-Regular.ttf','B'=>'Montserrat-Bold.ttf','I'=>'Montserrat-Italic.ttf','BI'=>'Montserrat-BoldItalic.ttf']];
        }
        if(function_exists('set_time_limit'))@set_time_limit(120);
        if($letterhead!==null){
            $first=$data['margins']['first'];$following=$data['margins']['following'];
            $pdf=new CustomerDocumentPdf($base+['margin_left'=>$first['left'],'margin_right'=>$first['right'],'margin_top'=>$first['top'],'margin_bottom'=>$first['bottom'],'margin_footer'=>8],
                ['left'=>(float)$following['left'],'right'=>(float)$following['right'],'top'=>(float)$following['top'],'bottom'=>(float)$following['bottom'],'footer'=>8.0]);
            $template=\setasign\Fpdi\PdfParser\StreamReader::createByString(self::template($letterhead,is_string($data['following_letterhead']??null)?$data['following_letterhead']:null));
            $pdf->setSourceFile($template);$pdf->importPage(1);$pdf->SetDocTemplate($template,true);
        }else{
            $pdf=new Mpdf($base+['margin_left'=>15,'margin_right'=>15,'margin_top'=>15,'margin_bottom'=>19,'margin_footer'=>8]);
        }
        $pdf->shrink_tables_to_fit=1;
        [$css,$html,$footer]=TenderSubmissionConfirmationPdfRenderer::render($data);
        $pdf->SetTitle('Versandbestätigung Ausschreibung #'.(int)$data['tender']['id']);
        $pdf->SetAuthor((string)$data['tenant_name']);
        if($letterhead===null)$pdf->SetHTMLFooter($footer);
        $pdf->WriteHTML($css,HTMLParserMode::HEADER_CSS);
        $pdf->WriteHTML($html,HTMLParserMode::HTML_BODY);
        $bytes=$pdf->Output('',Destination::STRING_RETURN);
        if(!str_starts_with($bytes,'%PDF-'))throw new \RuntimeException('Ungültige PDF-Ausgabe.');
        return $bytes;
    }

    /** Seitenvorlage: Seite 1 = Briefpapier, Seite 2 = Folgeseite (wird für alle weiteren Seiten wiederholt). */
    private static function template(string $first,?string $following): string
    {
        $template=new Mpdf(['mode'=>'utf-8','format'=>'A4','margin_left'=>0,'margin_right'=>0,'margin_top'=>0,'margin_bottom'=>0]);
        foreach($following!==null?[$first,$following]:[$first] as $bytes){
            $template->setSourceFile(\setasign\Fpdi\PdfParser\StreamReader::createByString($bytes));
            $page=$template->importPage(1);$template->AddPage();$template->useTemplate($page,0,0,210,297);
        }
        return $template->Output('',Destination::STRING_RETURN);
    }
}
