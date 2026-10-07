<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;
use RuntimeException;
use App\Core\Audit;
use App\Services\OfferSettingStore;

final class LeadPdfService
{
    public static function create(\PDO $pdo, int $leadId): array
    {
        if (!class_exists('\\Mpdf\\Mpdf')) { throw new RuntimeException('mPDF ist nicht verfügbar.'); }
        $lead=\App\Services\LeadDataService::find($pdo,$leadId); $entries=\App\Services\LeadDataService::entries($pdo,$leadId); $entryComments=\App\Services\LeadDataService::comments($pdo,$leadId); $documents=\App\Services\LeadDocumentStorageService::rows($pdo,$leadId); $attendees=\App\Services\LeadAttendeeService::load($pdo,$leadId);

        return LeadReportLetterheadService::with($pdo,$leadId,fn(?string $letterheadPath,string $author):array=>self::renderReport($pdo,$lead,$entries,$entryComments,$documents,$attendees,$letterheadPath,$author));
    }

    private static function renderReport(PDO $pdo,array $lead,array $entries,array $entryComments,array $documents,array $attendees,?string $letterheadPath,string $author): array
    {

        $layout=LeadPdfDesignService::load($pdo);
        $marginLeft=$layout['margin_left_mm'];
        $marginRight=$layout['margin_right_mm'];
        $marginTop=$layout['margin_top_mm'];
        $marginBottom=$layout['margin_bottom_mm'];
        $fontFamily=$layout['font_family'] ?: (trim((string)OfferSettingStore::get($pdo, 'pdf_font_family','Montserrat')) ?: 'Montserrat');
        $fontSizeBase=$layout['font_size_base'];

        $mpdf=new \Mpdf\Mpdf([
            'mode'=>'utf-8',
            'format'=>'A4',
            'margin_left'=>$marginLeft,
            'margin_right'=>$marginRight,
            'margin_top'=>$marginTop,
            'margin_bottom'=>$marginBottom,
            'margin_footer'=>8,
            'setAutoBottomMargin'=>'stretch',
            'autoMarginPadding'=>3,
            'default_font'=>$fontFamily,
            'default_font_size'=>$fontSizeBase,
        ]);

        // Berichte besitzen ein eigenes, zentral administrierbares Briefpapier.
        // Es gibt bewusst keinen Fallback auf das Angebotsbriefpapier, damit beide
        // Dokumentarten unabhängig gestaltet und gewartet werden können.
        if($letterheadPath && is_file($letterheadPath)){
            try{
                $mpdf->SetDocTemplate($letterheadPath,true);
            }catch(Throwable $e){
                error_log('Lead PDF letterhead could not be loaded: '.$e->getMessage());
                if(\App\Tenancy\LeadTenantMode::enabled())throw new RuntimeException('Das ausgewählte Berichtsbriefpapier konnte nicht geladen werden.',0,$e);
            }
        }
        [$css, $html] = \App\Views\LeadPdfRenderer::render(
            $lead, $entries, $entryComments, $documents, $attendees,
            LeadCatalogService::statuses($pdo, false), $fontFamily, $fontSizeBase,
            ['unordered_list_icon_src' => (OfferPdfSettingsService::listIconSource() ?: ''), 'unordered_list_icon_size_mm' => OfferPdfSettingsService::listIconSizeMm()],
            LeadSalesPotentialService::pdfSummary($lead), $layout
        );
        $mpdf->WriteHTML($css, \Mpdf\HTMLParserMode::HEADER_CSS);
        $mpdf->SetHTMLFooter(\App\Views\LeadPdfRenderer::footer(date('d.m.Y H:i'),$author));
        $mpdf->WriteHTML($html, \Mpdf\HTMLParserMode::HTML_BODY);
        $filename=LeadPdfFilenameService::create($lead);
        $mpdf->SetTitle($filename);
        $mpdf->SetDisplayPreferences('DisplayDocTitle');
        return [$filename,$mpdf->Output('',\Mpdf\Output\Destination::STRING_RETURN),$lead];
    }

    public static function withDocuments(\PDO $pdo, int $leadId, ?int $actorId=null, ?string $projectRoot=null): array
    {
        if (!class_exists('\\Mpdf\\Mpdf')) { throw new RuntimeException('mPDF ist nicht verfügbar.'); }
        [, $reportBinary, $lead] = self::create($pdo, $leadId);
        $documents = \App\Services\LeadDocumentStorageService::rows($pdo, $leadId);
        $reportPath = tempnam(sys_get_temp_dir(), 'wenzel-lead-report-');
        if ($reportPath === false || file_put_contents($reportPath, $reportBinary) !== strlen($reportBinary)) {
            if ($reportPath !== false) { @unlink($reportPath); }
            throw new RuntimeException('Temporäre Lead-PDF konnte nicht erstellt werden.');
        }

        $mapPaths = [];
        try {
            $merged = new \Mpdf\Mpdf([
                'mode' => 'utf-8',
                'format' => 'A4',
                'margin_left' => 0,
                'margin_right' => 0,
                'margin_top' => 0,
                'margin_bottom' => 0,
            ]);
            $filename = LeadPdfFilenameService::create($lead,true);
            $merged->SetTitle($filename);
            $merged->SetDisplayPreferences('DisplayDocTitle');
            $merged->SetAuthor(LeadReportLetterheadService::load($pdo,$leadId)['author']);
            \App\Services\PdfPageAppendService::append($merged, $reportPath);

            $associatedFiles = [];
            $usedNames = [];
            $appendedPdfCount = 0;
            foreach ($documents as $document) {
                $fullPath = \App\Services\LeadDocumentStorageService::absolutePath($document, $projectRoot);
                $originalName = trim(basename((string)($document['original_name'] ?? ''))) ?: basename($fullPath);
                $attachmentName = $originalName;
                $nameKey = mb_strtolower($attachmentName, 'UTF-8');
                if (isset($usedNames[$nameKey])) {
                    $attachmentName = (int)($document['id'] ?? 0).'-'.$attachmentName;
                    $nameKey = mb_strtolower($attachmentName, 'UTF-8');
                }
                $usedNames[$nameKey] = true;
                $mime = trim((string)($document['mime_type'] ?? '')) ?: 'application/octet-stream';
                $associatedFiles[] = [
                    'path' => $fullPath,
                    'name' => $attachmentName,
                    'mime' => $mime,
                    'description' => 'Gespeichertes Dokument zum Lead #'.$leadId,
                    'AFRelationship' => 'Data',
                ];
                if ($mime === 'application/pdf' || strtolower(pathinfo($originalName, PATHINFO_EXTENSION)) === 'pdf') {
                    try {
                        \App\Services\PdfPageAppendService::append($merged, $fullPath);
                        $appendedPdfCount++;
                    } catch (Throwable $pdfError) {
                        throw new RuntimeException('PDF-Dokument konnte nicht angefügt werden: '.$originalName.'. '.$pdfError->getMessage(), 0, $pdfError);
                    }
                }
            }
            $mapStorage = new AddressMapSnapshotService($projectRoot !== null ? rtrim($projectRoot,'/').'/storage/customer_address_maps' : null);
            $maps = $mapStorage->forLead($pdo, $leadId);
            foreach ($maps as $map) {
                try {
                    $mapBinary = AddressMapPdfService::create($pdo, $map, (string)file_get_contents($mapStorage->imagePath($map)));
                    $mapPath = tempnam(sys_get_temp_dir(), 'wenzel-lead-map-');
                    if ($mapPath === false) throw new RuntimeException('Temporäre Karten-PDF konnte nicht erstellt werden.');
                    $mapPaths[] = $mapPath;
                    if (file_put_contents($mapPath, $mapBinary) !== strlen($mapBinary)) throw new RuntimeException('Temporäre Karten-PDF konnte nicht gespeichert werden.');
                    PdfPageAppendService::append($merged, $mapPath);
                    $attachmentName = 'adresskarte-'.(int)$map['id'].'.pdf';
                    while (isset($usedNames[mb_strtolower($attachmentName,'UTF-8')])) $attachmentName = 'karte-'.$attachmentName;
                    $usedNames[mb_strtolower($attachmentName,'UTF-8')] = true;
                    $associatedFiles[] = [
                        'path' => $mapPath, 'name' => $attachmentName, 'mime' => 'application/pdf',
                        'description' => 'Adresskarte zum Lead #'.$leadId.': '.$map['title'],
                        'AFRelationship' => 'Data',
                    ];
                } catch (Throwable $mapError) {
                    throw new RuntimeException('Adresskarte konnte nicht angefügt werden: '.$map['title'].'. '.$mapError->getMessage(), 0, $mapError);
                }
            }
            if ($associatedFiles) {
                $merged->SetAssociatedFiles($associatedFiles);
            }
            $binary = $merged->Output('', \Mpdf\Output\Destination::STRING_RETURN);
            if ($binary === '' || !str_starts_with($binary, '%PDF-')) {
                throw new RuntimeException('Die zusammengeführte Lead-PDF ist ungültig.');
            }
            try {
                Audit::log('lead.pdf_with_documents.created', $actorId, 'lead', (string)$leadId, [
                    'document_count' => count($documents),
                    'appended_pdf_count' => $appendedPdfCount,
                    'appended_map_count' => count($maps),
                    'embedded_file_count' => count($associatedFiles),
                ]);
            } catch (Throwable $auditError) {
                error_log('Lead PDF with documents audit failed: '.$auditError->getMessage());
            }
            return [$filename, $binary, $lead];
        } finally {
            @unlink($reportPath);
            foreach ($mapPaths as $mapPath) @unlink($mapPath);
        }
    }
}
