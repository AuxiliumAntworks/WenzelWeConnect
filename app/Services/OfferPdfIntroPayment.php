<?php
declare(strict_types=1);
namespace App\Services;

use App\Pdf\SimplePdf;
use App\Tenancy\TenantOfferPdfPaymentTerms;
use PDO;

/** Uses the existing payment resolver; captured PDFs never read live customer data. */
final class OfferPdfIntroPayment
{
    public static function enabled(array $layout, ?string $kind): bool
    {
        return $kind === 'annual' && ($layout['layout'] ?? 'legacy') === 'metadata'
            && ($layout['payment_terms_position'] ?? 'none') === 'right';
    }

    public static function forOffer(PDO $pdo, array $offer, array $layout, ?string $kind): string
    {
        if (!self::enabled($layout, $kind)) return '';
        $values = OfferPaymentTermsService::snapshot($pdo, (int)$offer['id']);
        // Nutzerauftrag 25.11.2026: Zusatztext des Angebotsmandanten unter „Fakturenlauf“.
        $note = (new \App\Tenancy\TenantCustomerDefaults($pdo))->introPaymentNoteForOffer((int)$offer['id']);
        return self::text($values['payment_terms_text'], $values['invoice_cycle_resolved_text'], $note);
    }

    public static function fromStand(array $stand): string
    {
        if (!self::enabled(OfferPdfIntroLayout::fromStand($stand), OfferPdfTemplateLayout::kindFromStand($stand))) return '';
        $paymentTerms = new TenantOfferPdfPaymentTerms();
        $values = $paymentTerms->values($stand);
        if (!array_key_exists('customer.payment_terms', $values)) throw new \DomainException('Zahlungsbedingungsstand für die Einleitung fehlt.');
        return self::text($values['customer.payment_terms'], $paymentTerms->introductionInvoiceCycle($stand), $paymentTerms->introductionNote($stand));
    }

    private static function text(string $paymentTerms, string $invoiceCycle, string $note = ''): string
    {
        $note = trim($note);
        return 'Zahlungsziel: '.$paymentTerms."\n".'Fakturenlauf: '.$invoiceCycle.($note !== '' ? "\n".$note : '');
    }

    public static function native(SimplePdf $pdf, float $left, float $width, float &$top, array $offer, string $text, ?array $revocationRow = null): void
    {
        $dateTop = $paymentTop = $top;
        $half = $width / 2;
        $pdf->positionedParagraph($left, $half, $dateTop, 'Gültigkeit', 10, 12, true);
        foreach (OfferPdfIntroduction::dateRows($offer, 'annual') as $index => [$unused, $date]) {
            $labelTop = $valueTop = $dateTop;
            $pdf->positionedParagraph($left, OfferPdfIntroContacts::DATE_INDENT_MM, $labelTop, $index === 0 ? 'von:' : 'bis:', 10, 12);
            $pdf->positionedParagraph($left + OfferPdfIntroContacts::DATE_INDENT_MM, $half - OfferPdfIntroContacts::DATE_INDENT_MM, $valueTop, $date, 10, 12);
            $dateTop = max($labelTop, $valueTop);
        }
        if ($revocationRow !== null) $pdf->positionedParagraph($left, $half, $dateTop, OfferValidityRevocation::groupedText($revocationRow), 10, 12);
        $pdf->positionedParagraph($left + $half, $half, $paymentTop, 'Zahlungsbedingungen:', 10, 12, true);
        $pdf->positionedParagraph($left + $half, $half, $paymentTop, $text, 10, 12);
        $top = max($dateTop, $paymentTop);
    }
}
