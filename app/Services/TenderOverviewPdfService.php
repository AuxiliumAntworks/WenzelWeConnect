<?php
declare(strict_types=1);
namespace App\Services;

use App\Views\{TenderOverviewPdfRenderer,QrCodeRenderer};
use Mpdf\{Mpdf,HTMLParserMode};
use Mpdf\Output\Destination;

final class TenderOverviewPdfService
{
    public function create(array $report, array $appendices = []): array
    {
        if (!class_exists(Mpdf::class)) throw new \DomainException('Die PDF-Erzeugung ist nicht verfügbar (mPDF fehlt).');
        $qr = QrCodeRenderer::dataUri($report['url'],220);
        if ($qr === '') throw new \DomainException('Der QR-Code konnte nicht erzeugt werden.');
        $pdf = new Mpdf(['mode'=>'utf-8','format'=>'A4','margin_left'=>15,'margin_right'=>15,'margin_top'=>15,'margin_bottom'=>19,
            'margin_footer'=>8,'default_font'=>strtolower($report['design']['pdf_font_family']),'default_font_size'=>10]);
        $pdf->shrink_tables_to_fit = 1;
        [$css,$html,$footer] = TenderOverviewPdfRenderer::render($report,$qr);
        $pdf->SetTitle('Ausschreibungsübersicht #'.(int)$report['tender']['id']);
        $pdf->SetAuthor($report['tenant_name']);
        $pdf->SetHTMLFooter($footer);
        $pdf->WriteHTML($css,HTMLParserMode::HEADER_CSS);
        $pdf->WriteHTML($html,HTMLParserMode::HTML_BODY);
        $overviewBytes = $pdf->Output('',Destination::STRING_RETURN);
        $bytes = $overviewBytes;
        if ($appendices) {
            $merged = new Mpdf(['mode'=>'utf-8','format'=>'A4','margin_left'=>0,'margin_right'=>0,'margin_top'=>0,'margin_bottom'=>0]);
            $merged->SetTitle('Ausschreibungsübersicht #'.(int)$report['tender']['id']);
            $merged->SetAuthor($report['tenant_name']);
            $all = [['name'=>'Ausschreibungsübersicht','bytes'=>$overviewBytes],...$appendices];
            $pages = 0;
            foreach ($all as $file) {
                $path = tempnam(sys_get_temp_dir(),'tender-overview-');
                if ($path === false) throw new \RuntimeException('PDF-Zwischenspeicher nicht verfügbar.');
                try {
                    chmod($path,0600);
                    if(file_put_contents($path,$file['bytes'])!==strlen($file['bytes']))throw new \RuntimeException('PDF-Zwischenspeicher konnte nicht geschrieben werden.');
                    $pages += PdfPageAppendService::append($merged,$path);
                    if ($pages>500) throw new \DomainException('Die PDF-Ausgabe überschreitet 500 Seiten. Bitte weniger PDFs auswählen.');
                } catch (\Throwable $error) {
                    throw new \DomainException('PDF konnte nicht angehängt werden: '.$file['name'].'. Bitte die Datei prüfen oder die Auswahl ändern.',0,$error);
                } finally { @unlink($path); }
            }
            $bytes = $merged->Output('',Destination::STRING_RETURN);
        }
        if (!str_starts_with($bytes,'%PDF-')) throw new \RuntimeException('Ungültige PDF-Ausgabe.');
        return ['name'=>'Ausschreibungsuebersicht-'.(int)$report['tender']['id'].'.pdf','bytes'=>$bytes];
    }
}
