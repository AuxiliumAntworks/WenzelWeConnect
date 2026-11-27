<?php
declare(strict_types=1);

namespace App\Views;

final class OfferLogisticsPdfRenderer
{
    public static function groupPdfHtml(array $blocks, array $offer, array $rows, array $logisticsBlock, ?int $userId, array $pdfLayout = []): string {
        $children = \App\Services\OfferLogisticsContextService::pdfChildren($blocks, $logisticsBlock);

        $html = '';
        if (!$children) {
            return (new ViewRenderer())->render('offers/logistics/empty-group-pdf');
        }

        foreach ($children as $child) {
            $childData = \App\Services\OfferBlockDataService::effectiveInstanceData($child);
            $childPageFlowMode = \App\Services\OfferBlockPageFlowService::mode($child, $childData);
            $childNumber = trim((string)($child['display_number'] ?? ''));
            $childTitle = trim((string)($child['title'] ?: ($child['library_name'] ?? '') ?: ($child['block_code'] ?? '')));
            if ($childTitle === '') {
                $childTitle = \App\Services\OfferStructureService::childAreaLabel(\App\Services\OfferStructureService::area($child));
            }
            $sectionTitle = trim(($childNumber !== '' ? $childNumber.' ' : '').$childTitle);
            $inner = self::childPdfHtml($child, $childData, $offer, $rows, $userId, $pdfLayout);

            if (trim(strip_tags($inner)) === '' && !str_contains($inner, '<table')) {
                $inner = (new ViewRenderer())->render('offers/logistics/empty-child-pdf');
            }

            if (in_array($childPageFlowMode, ['before','before_after'], true)) {
                $html .= \App\Views\OfferContentRenderer::pageBreakHtml();
            }

            $inner = \App\Views\OfferContentRenderer::normalizePageBreakHtml($inner);
            if (preg_match(\App\Views\OfferContentRenderer::pageBreakPattern(), $inner)) {
                // v1313: Ein manueller Seitenumbruch innerhalb eines Logistik-Childs darf nicht
                // in einem umschliessenden page-break-inside:avoid-Abschnitt liegen. Genau das
                // konnte beim SPOT-Baustein den Einleitungstext vor der Matrix verschlucken.
                // Deshalb wird der Child-Abschnitt am Marker getrennt: Text vor dem Umbruch
                // wird in einem vollständig geschlossenen Abschnitt gerendert, danach folgt
                // AddPage(), danach die Matrix bzw. der restliche Inhalt in einem neuen Abschnitt.
                $parts = preg_split(\App\Views\OfferContentRenderer::pageBreakPattern(), $inner);
                if (!is_array($parts)) { $parts = [$inner]; }
                $titleWritten = false;
                foreach ($parts as $idx => $part) {
                    $part = trim((string)$part);
                    if ($idx > 0) {
                        $html .= \App\Views\OfferContentRenderer::pageBreakHtml();
                    }
                    if ($part === '') {
                        continue;
                    }
                    $showTitle = !$titleWritten;
                    $html .= self::sectionHtml($sectionTitle, $part, $showTitle, false);
                    if ($showTitle) { $titleWritten = true; }
                }
                if (in_array($childPageFlowMode, ['after','before_after'], true)) {
                    $html .= \App\Views\OfferContentRenderer::pageBreakHtml();
                }
                continue;
            }

            // v1434: Mehrseitige Tabellenbausteine dürfen niemals als ein einziger
            // unteilbarer Block an mPDF gehen. Insbesondere freight_spot konnte durch
            // page-break-inside:avoid eine permanente Shrink-/Border-Neuberechnung auslösen.
            $childKind = \App\Services\OfferBlockEditorRegistry::kind($child);
            $tableHeavyChild = \App\Services\OfferBlockEditorRegistry::isFreightMatrix($child)
                || \App\Services\OfferServiceOptionsService::isAdditionalServicesBlock($child)
                || \App\Services\OfferServiceSections::ownsOptionalTransit($child)
                || in_array($childKind, ['freight_spot', 'ftl_price_list', 'warehouse_logistics', 'sea_freight', 'special_transport'], true);
            $html .= self::sectionHtml($sectionTitle, $inner, true, !$tableHeavyChild);
            if (in_array($childPageFlowMode, ['after','before_after'], true)) {
                $html .= \App\Views\OfferContentRenderer::pageBreakHtml();
            }
        }

        return $html;
    }

    public static function childPdfHtml(array $b, array $blockData, array $offer, array $rows, ?int $userId, array $pdfLayout = []): string {
        $html = '';
        if (\App\Services\OfferBlockEditorRegistry::isFreightMatrix($b)) {
            $content = trim((string)($b['content'] ?? ''));
            $contentHtml = \App\Views\OfferContentRenderer::htmlForPdf($content, $offer, (int)$offer['id'], null, null, $userId);
            $contentHtml = \App\Views\OfferContentRenderer::applyTextAlign($contentHtml, (string)($blockData['text_align'] ?? 'left'));
            if ($contentHtml !== '') {
                $html .= \App\Views\OfferContentRenderer::wrapHtmlBlock($contentHtml, 'freight-free-text freight-free-text-before', \App\Views\OfferContentRenderer::textAlignStyle((string)($blockData['text_align'] ?? 'left')));
            }
            $freightRowsForBlock = \App\Services\OfferFreightPdfDataService::rowsForBlock($rows['freight'] ?? [], $b, $blockData, (int)$offer['id']);
            $html .= \App\Views\OfferFreightPdfRenderer::html(\App\Services\OfferFreightPdfDataService::prepare($freightRowsForBlock, (int)$b['id'], $blockData, (int)$offer['id']), $pdfLayout['pdf_template_kind'] ?? null, $pdfLayout['freight_matrix_spacing']['tiers'] ?? null);
            $postContentHtml = \App\Views\OfferContentRenderer::htmlForPdf(trim((string)($blockData['post_content'] ?? '')), $offer, (int)$offer['id'], null, null, $userId);
            $postContentHtml = \App\Views\OfferContentRenderer::applyTextAlign($postContentHtml, (string)($blockData['text_align'] ?? 'left'));
            if ($postContentHtml !== '') {
                $html .= \App\Views\OfferContentRenderer::wrapHtmlBlock($postContentHtml, 'freight-free-text freight-free-text-after', \App\Views\OfferContentRenderer::textAlignStyle((string)($blockData['text_align'] ?? 'left')));
            }
            return $html;
        }
        $content = \App\Services\OfferPaymentTermsService::isPaymentTermsBlock($b)
            ? \App\Services\OfferPaymentTermsService::contentTemplate()
            : trim((string)($b['content'] ?? ''));
        $contentHtml = \App\Views\OfferBlockRenderer::contentShouldRenderInPdf($b, $blockData) ? \App\Views\OfferContentRenderer::htmlForPdf($content, $offer, (int)$offer['id'], null, null, $userId) : '';
        $contentHtml = \App\Views\OfferContentRenderer::applyTextAlign($contentHtml, (string)($blockData['text_align'] ?? 'left'));
        if ($contentHtml !== '') {
            $html .= \App\Views\OfferContentRenderer::wrapHtmlBlock($contentHtml, 'offer-text-block', \App\Views\OfferContentRenderer::textAlignStyle((string)($blockData['text_align'] ?? 'left')));
        }
        $b = \App\Services\OfferAdditionalTransitService::resolvePdfDescriptions($b, $offer, $userId);
        $structuredHtml = \App\Views\OfferBlockRenderer::structuredHtml($b, $blockData, $pdfLayout, static fn(string $text): string => \App\Views\OfferContentRenderer::htmlForPdf($text, $offer, (int)$offer['id'], null, null, $userId));
        if ($structuredHtml !== '') { $html .= $structuredHtml; }
        $postContentHtml = \App\Views\OfferContentRenderer::htmlForPdf(trim((string)($blockData['post_content'] ?? '')), $offer, (int)$offer['id'], null, null, $userId);
        $postContentHtml = \App\Views\OfferContentRenderer::applyTextAlign($postContentHtml, (string)($blockData['text_align'] ?? 'left'));
        if ($postContentHtml !== '') {
            $html .= \App\Views\OfferContentRenderer::wrapHtmlBlock($postContentHtml, 'offer-text-block offer-text-block-after', \App\Views\OfferContentRenderer::textAlignStyle((string)($blockData['text_align'] ?? 'left')));
        }
        return $html;
    }

    private static function sectionHtml(string $sectionTitle, string $inner, bool $showTitle, bool $keepTogether = true): string {
        $inner = trim($inner);
        if ($inner === '') { return ''; }
        return (new ViewRenderer())->render('offers/logistics/section-pdf', compact('sectionTitle', 'inner', 'showTitle', 'keepTogether'));
    }
}
