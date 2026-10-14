<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;

final class OfferPdfAttachmentService
{
    /** Existing public/mail filename; use only an already authorized offer row. */
    public static function filename(array $offer): string
    {
        return 'angebot-' . preg_replace('/[^A-Za-z0-9_-]+/', '-', (string)$offer['offer_number']) . '.pdf';
    }

    public static function create(PDO $pdo, ?int $actorId, int $offerId): array {
        \App\Tenancy\LegacyOfferAccess::requireLegacy();
        $stmt = $pdo->prepare('SELECT o.*, c.name AS customer_name, c.name_addition AS customer_name_addition, c.main_customer_number, c.street, c.street_addition, c.zip, c.city, c.country_code, c.email, c.phone, c.customer_logo_path,
            cc.salutation AS contact_salutation, cc.first_name AS contact_first_name, cc.last_name AS contact_last_name, cc.title AS contact_title, cc.position AS contact_position, cc.department AS contact_department, cc.email AS contact_email, cc.phone AS contact_phone, cc.mobile AS contact_mobile
            FROM offers o JOIN customers c ON c.id=o.customer_id LEFT JOIN customer_contacts cc ON cc.id=o.customer_contact_id WHERE o.id=:id');
        $stmt->execute([':id'=>$offerId]);
        $offer = $stmt->fetch();
        if (!$offer) { throw new RuntimeException('Angebot nicht gefunden.'); }
        \App\Services\OfferCompanyService::assertOfferBlocksAllowed($pdo, $offerId);
        $rows = \App\Services\OfferPdfDataService::rows($pdo, $offerId, $actorId);
        $settings = [
            'template_letterhead'=>true,
            'use_letterhead'=>\App\Services\SettingsReader::offer($pdo, 'pdf_use_letterhead', '1') === '1',
            'margin_left'=>(float)\App\Services\SettingsReader::offer($pdo, 'pdf_margin_left_mm', '15'),
            'margin_right'=>(float)\App\Services\SettingsReader::offer($pdo, 'pdf_margin_right_mm', '15'),
            'margin_top'=>(float)\App\Services\SettingsReader::offer($pdo, 'pdf_margin_top_mm', '20'),
            'margin_bottom'=>(float)\App\Services\SettingsReader::offer($pdo, 'pdf_margin_bottom_mm', '20'),
            'font_family'=>\App\Services\SettingsReader::offer($pdo, 'pdf_font_family', 'Helvetica'),
            'font_size_base'=>(float)\App\Services\SettingsReader::offer($pdo, 'pdf_font_size_base', '10'),
            'font_size_heading'=>(float)\App\Services\SettingsReader::offer($pdo, 'pdf_font_size_heading', '16'),
        ];
        $letterheadPath = \App\Services\SettingsReader::offer($pdo, 'pdf_use_letterhead', '1') === '1' ? \App\Services\OfferCompanyService::letterheadPath($pdo, $offer) : null;
        if (!class_exists('\\Mpdf\\Mpdf')) { throw new RuntimeException('mPDF ist nicht verfügbar. Für den Mailversand mit PDF-Anhang wird mPDF benötigt.'); }
        $binary = \App\Services\OfferPdfGenerationService::render($pdo, $offer, $rows, $settings, $letterheadPath, $actorId);
        $filename = self::filename($offer);
        return [$offer, $filename, $binary];
    }
}
