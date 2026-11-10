<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DatabaseSchema;
use PDO;


/** Repeated offer heading from the selected template and its cover typography. */
final class OfferPdfPageHeading
{
    public static function forOffer(PDO $pdo, array $offer, array $cover, float $headingSize): ?array
    {
        $id = (int)($offer['template_id'] ?? 0);
        if ($id < 1 || !DatabaseSchema::cachedHasColumn($pdo, 'offer_templates', 'pdf_layout_key')) return null;
        $query = $pdo->prepare('SELECT pdf_layout_key FROM offer_templates WHERE id=?');
        $query->execute([$id]);
        $templateKind = $query->fetchColumn();
        if (!in_array($templateKind, ['annual', 'daily'], true)) return null;
        return self::fromCover($offer, $cover, $headingSize, $templateKind);
    }

    public static function fromStand(array $stand, array $cover, float $headingSize): ?array
    {
        $offer = $stand['content']['offer'];
        $id = (int)($offer['template_id'] ?? 0);
        $templateKind = $stand['catalogs']['template'][$id]['pdf_layout_key'] ?? null;
        if (!in_array($templateKind, ['annual', 'daily'], true)) return null;
        return self::fromCover($offer, $cover, $headingSize, $templateKind);
    }

    public static function fromCover(array $offer, array $cover, float $headingSize, string $templateKind = 'annual'): ?array
    {
        $cover = OfferPdfCoverLayout::values($cover);
        if (($cover['repeat_heading_pages'] ?? 'cover_only') !== 'all_pages') return null;
        if ($templateKind === 'daily' && $cover['layout'] !== 'heading_top') return null;
        $daily = $templateKind === 'daily';
        $heading = [
            'title' => $daily ? OfferPdfCoverLayout::headingTopText('Angebot', $cover) : 'ANGEBOT',
            'number' => $daily
                ? OfferPdfCoverLayout::headingTopText((string)($offer['offer_number'] ?? ''), $cover)
                : OfferPdfCoverLayout::headingText((string)($offer['offer_number'] ?? ''), $cover),
            'left_mm' => $cover['left_mm'],
            'top_mm' => $cover['top_mm'],
            'title_size_pt' => $headingSize + 4,
            'number_size_pt' => $daily
                ? OfferPdfCoverLayout::headingTopNumberFontSize($cover)
                : OfferPdfCoverLayout::numberFontSize($cover),
        ];
        // The cover prints heading and number at its own position; the repeated heading starts on page 2.
        if (OfferPdfCoverArrangement::customHeading($cover)) $heading['skip_first_page'] = true;
        return $heading;
    }

    /** mPDF name of the repeated heading when it must not appear on the cover page. */
    public const DEFERRED_HEADER_NAME = 'wcOfferPageHeading';

    public static function skipsFirstPage(?array $heading): bool
    {
        return !empty($heading['skip_first_page']);
    }

    /** Cover markup switching the deferred repeated heading on for the following pages (mPDF only). */
    public static function deferredSwitchHtml(): string
    {
        return '<sethtmlpageheader name="'.self::DEFERRED_HEADER_NAME.'" value="on" />';
    }

    public static function contentTopMm(array $heading, float $currentTop): float
    {
        $heightMm = ($heading['title_size_pt'] * 1.1 + $heading['number_size_pt'] * 1.2) * 25.4 / 72;
        return max($currentTop, $heading['top_mm'] + $heightMm + 5);
    }

    public static function html(array $heading, float $pageLeft): string
    {
        $offset = number_format($heading['left_mm'] - $pageLeft, 2, '.', '');
        $titleSize = number_format($heading['title_size_pt'], 2, '.', '');
        $numberSize = number_format($heading['number_size_pt'], 2, '.', '');
        $title = htmlspecialchars($heading['title'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $number = htmlspecialchars($heading['number'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        return '<div style="margin-left:'.$offset.'mm;padding:0;">'
            .'<div style="font-size:'.$titleSize.'pt;line-height:1.1;font-weight:bold;margin:0;padding:0;">'.$title.'</div>'
            .'<div style="font-size:'.$numberSize.'pt;line-height:1.2;margin:0;padding:0;">'.$number.'</div>'
            .'</div>';
    }
}
