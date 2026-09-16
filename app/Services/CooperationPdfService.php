<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;


final class CooperationPdfService
{
    public static function settings(PDO $pdo, array $agreement, array $offer = []): array {
        return [
            'margin_left'=>(float)\App\Services\SettingsReader::offer($pdo, 'pdf_margin_left_mm', '15'),
            'margin_right'=>(float)\App\Services\SettingsReader::offer($pdo, 'pdf_margin_right_mm', '15'),
            'margin_top'=>(float)\App\Services\SettingsReader::offer($pdo, 'pdf_margin_top_mm', '20'),
            'margin_bottom'=>(float)\App\Services\SettingsReader::offer($pdo, 'pdf_margin_bottom_mm', '20'),
            'font_family'=>\App\Services\SettingsReader::offer($pdo, 'pdf_font_family', 'Helvetica'),
            'font_size_base'=>(float)\App\Services\SettingsReader::offer($pdo, 'pdf_font_size_base', '10'),
            'font_size_heading'=>(float)\App\Services\SettingsReader::offer($pdo, 'pdf_font_size_heading', '16'),
            'document_label'=>'Kooperationsvereinbarung',
            'document_number'=>(string)($agreement['agreement_number'] ?? ''),
            'reference_offer_number'=>(string)($agreement['original_offer_number'] ?? ''),
            'append_signature_html'=>\App\Views\CooperationPdfRenderer::signature($agreement, $offer),
        ];
    }

    public static function create(PDO $pdo, array $agreement, ?int $actorId): array
    {
        $offer = CooperationAgreementService::offer($pdo, (int)$agreement['offer_id']);
        if (!$offer) { throw new RuntimeException('Referenziertes Angebot nicht gefunden.'); }
        $rows = OfferPdfDataService::rows($pdo, (int)$offer['id'], $actorId);
        $settings = self::settings($pdo, $agreement, $offer);
        $settings['intro_override_html'] = \App\Views\OfferContentRenderer::htmlForPdf(trim((string)$agreement['intro_text']), $offer, (int)$offer['id'], null, null, $actorId);
        $letterhead = \App\Services\StoredAssetService::branding($pdo, 'cooperation_letterhead_pdf') ?: \App\Services\StoredAssetService::branding($pdo, 'offer_letterhead_pdf');
        if (!class_exists('\\Mpdf\\Mpdf')) { throw new RuntimeException('mPDF ist nicht verfügbar.'); }
        $pdf = OfferPdfGenerationService::render($pdo, $offer, $rows, $settings, $letterhead, $actorId);
        $filename = 'kooperationsvereinbarung-'.preg_replace('/[^A-Za-z0-9_-]+/', '-', (string)$agreement['agreement_number']).'.pdf';
        return [$filename, $pdf];
    }
}
