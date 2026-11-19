<?php
declare(strict_types=1);

namespace App\Views;

use App\Services\OfferPdfDocumentService;
use App\Services\OfferPdfSettingsService;

final class OfferPdfDocumentRenderer
{
    public static function footerHtml(array $offer): string {
        if (!OfferPdfSettingsService::footerEnabled()) { return ''; }
        $left = OfferPdfDocumentService::footerLeftText($offer);
        $leftHtml = OfferPdfDocumentService::footerLeftHtml($offer);
        $accent = OfferPdfSettingsService::footerAccentColor();
        $fontSize = OfferPdfSettingsService::footerFontSize();
        return (new ViewRenderer())->render('offers/pdf/footer', compact('left', 'leftHtml', 'accent', 'fontSize'));
    }

    public static function tocHtml(array $entries): string {
        if (!$entries) { return ''; }
        return (new ViewRenderer())->render('offers/pdf/toc', compact('entries'));
    }

    public static function footerPlainLeft(array $offer): string {
        return OfferPdfSettingsService::footerEnabled() ? OfferPdfDocumentService::footerLeftText($offer) : '';
    }

    public static function styles(array $settings, ?array $offer = null): string {
        $marginLeft = (float)($settings['margin_left'] ?? 15);
        $marginRight = (float)($settings['margin_right'] ?? 15);
        $fontFamily = (string)($settings['font_family'] ?? 'Helvetica');
        $fontSizeBase = (float)($settings['font_size_base'] ?? 10);
        $signatureTextFontSize = OfferSignatureRenderer::textFontSize();
        $freightMatrixRowPadding = number_format(OfferPdfSettingsService::freightMatrixRowPaddingMm(), 2, '.', '');
        $spacing = $settings['freight_matrix_spacing'] ?? \App\Services\FreightMatrixPdfSpacingService::settingsForOffer($offer);
        $freightMatrixLargeRowPadding = $spacing['tiers'] === null ? $spacing['legacy_mm'] : null;
        return (new ViewRenderer())->render('offers/pdf/styles', compact('settings', 'marginLeft', 'marginRight', 'fontFamily', 'fontSizeBase', 'signatureTextFontSize', 'freightMatrixRowPadding', 'freightMatrixLargeRowPadding'));
    }

    public static function documentHtml(string $css, string $body, string $loadSecuringHtml, string $appendSignatureHtml): string {
        $appendix = $loadSecuringHtml !== '' ? OfferContentRenderer::pageBreakHtml().$loadSecuringHtml : '';
        $html = (new ViewRenderer())->render('offers/pdf/document', compact('css', 'body', 'appendix', 'appendSignatureHtml'));
        return OfferContentRenderer::normalizePageBreakHtml($html);
    }

    public static function bodyHtml(array $offer, array $rows, array $settings, ?int $userId): string {
        $pdfLayout = (array)($settings['cover_layout'] ?? []);
        $pdfLayout['freight_matrix_spacing'] = $settings['freight_matrix_spacing'] ?? null;
        $pdfLayout['pdf_template_kind'] = $settings['pdf_template_kind'] ?? null;
        $documentLabel = trim((string)($settings['document_label'] ?? 'Angebot')) ?: 'Angebot';
        $documentNumber = trim((string)($settings['document_number'] ?? ($offer['offer_number'] ?? '')));
        $referenceOfferNumber = trim((string)($settings['reference_offer_number'] ?? ''));
        $introOverrideHtml = trim((string)($settings['intro_override_html'] ?? ''));
        $introOverrideUsed = false;
        [$processorContact, $salesContact] = \App\Services\OfferPdfDataService::coverContacts($offer);
        // Deckblatt und Einleitung bleiben getrennte Bausteine, werden für die
        // Standarddarstellung aber vor dem normalen Bausteinloop gemeinsam komponiert.
        $introBlocksForCover = [];
        foreach (($rows['blocks'] ?? []) as $candidateBlock) {
            if (\App\Services\OfferPdfDocumentService::isIntroBlock($candidateBlock)) { $introBlocksForCover[] = $candidateBlock; }
        }
        $introSeparate = false;
        $introContentHtml = '';
        foreach ($introBlocksForCover as $introBlockForCover) {
            $introBlockData = \App\Services\OfferBlockDataService::effectiveInstanceData($introBlockForCover);
            if (\App\Services\OfferBlockPageFlowService::mode($introBlockForCover, $introBlockData) !== 'none') { $introSeparate = true; }
            $introContent = trim((string)($introBlockForCover['content'] ?? ''));
            $introPartHtml = \App\Views\OfferBlockRenderer::contentShouldRenderInPdf($introBlockForCover, $introBlockData)
                ? \App\Views\OfferContentRenderer::htmlForPdf($introContent, $offer, (int)$offer['id'], null, null, $userId)
                : '';
            // Nutzerauftrag 12.11.2026: mPDF übernimmt Blocksatz nicht vom Wrapper-DIV in die Absätze;
            // die Einleitung erhält die Ausrichtung deshalb wie alle Textbausteine direkt an den Absätzen.
            $introAlign = (string)($introBlockData['text_align'] ?? 'left');
            $introPartHtml = \App\Views\OfferContentRenderer::applyTextAlign($introPartHtml, $introAlign);
            $introPartHtml .= \App\Views\OfferBlockRenderer::structuredHtml($introBlockForCover, $introBlockData, $pdfLayout);
            if ($introOverrideHtml !== '' && !$introOverrideUsed) {
                $introPartHtml = \App\Views\OfferContentRenderer::applyTextAlign($introOverrideHtml, $introAlign);
                $introOverrideUsed = true;
            }
            if ($introPartHtml !== '') {
                $introContentHtml .= \App\Views\OfferContentRenderer::wrapHtmlBlock($introPartHtml, 'offer-intro-content', \App\Views\OfferContentRenderer::textAlignStyle((string)($introBlockData['text_align'] ?? 'left')));
            }
        }
        if (!$introBlocksForCover && $introOverrideHtml !== '') {
            $introContentHtml = \App\Views\OfferContentRenderer::wrapHtmlBlock($introOverrideHtml, 'offer-intro-content', \App\Views\OfferContentRenderer::textAlignStyle('left'));
            $introOverrideUsed = true;
        }
        $introSeparate = \App\Services\OfferPdfTemplateLayout::separate((string)($settings['cover_intro_mode'] ?? 'inherit'), $introSeparate);
        $combinedSignatureHtml = '';
        if (!$introSeparate && $introContentHtml !== '') {
            [$introContentHtml, $combinedSignatureHtml] = \App\Views\OfferSignatureRenderer::detachHtml($introContentHtml);
        }

        $coverData = \App\Services\OfferPdfDataService::coverData($offer, $processorContact, $salesContact);
        $coverData['companyLines'] = is_array($settings['cover_company_lines'] ?? null) ? $settings['cover_company_lines'] : [];
        $coverData['pageHeadingDeferred'] = !empty($settings['page_heading_deferred']);
        $html = (new ViewRenderer())->render('offers/pdf/cover', $coverData + compact('offer', 'documentLabel', 'documentNumber', 'referenceOfferNumber', 'introSeparate', 'introContentHtml', 'combinedSignatureHtml') + ['pageBreak' => OfferContentRenderer::pageBreakHtml(), 'coverLayout' => $settings['cover_layout'] ?? null, 'coverRightMm' => (float)($settings['margin_right'] ?? 15), 'introLayout'=>$settings['intro_layout']??null, 'introPaymentTerms'=>$settings['intro_payment_terms']??'', 'introPageMargins'=>['left'=>$settings['margin_left']??15,'right'=>$settings['margin_right']??15,'top'=>$settings['margin_top']??20,'bottom'=>$settings['margin_bottom']??20], 'repeatPageHeading' => !empty($settings['repeat_page_heading']), 'pdfTemplateKind'=>$settings['pdf_template_kind']??null, 'validityRevocationRow'=>$settings['validity_revocation_row']??null]);
        $pdfRemainingMm = \App\Services\OfferBlockPageFlowService::pageContentHeightMm();
        // Render each contact group once; optional acceptance titles follow visible fallback sections.
        $contactHtml = []; $acceptanceTitles = [];
        foreach ($rows['blocks'] ?? [] as $contactParent) {
            if (!\App\Services\OfferContactBlockService::isGroup($contactParent)) { continue; }
            $contactHtml[(int)$contactParent['id']] = OfferContactRenderer::groupPdfHtml($rows['blocks'], $offer, $rows, $contactParent, null, $userId, $acceptanceTitles);
        }
        $tocBlocks = $rows['blocks'] ?? [];
        foreach ($tocBlocks as &$tocBlock) {
            if (isset($acceptanceTitles[(int)($tocBlock['id'] ?? 0)])) {
                $tocBlock['title'] = $acceptanceTitles[(int)$tocBlock['id']]; $tocBlock['display_number'] = '';
            }
        }
        unset($tocBlock);
        $tocEnabled = \App\Services\OfferPdfSettingsService::tocEnabled();
        $tocHtml = $tocEnabled ? \App\Views\OfferPdfDocumentRenderer::tocHtml(\App\Services\OfferPdfDocumentService::tocEntries($tocBlocks)) : '';
        $tocInserted = true;
        if ($tocHtml !== '') { $html .= $tocHtml.\App\Views\OfferContentRenderer::pageBreakHtml(); }
        $hasTermsBlock = false;
        $hasAnyDocumentBlock = false;
        $freightMatrixRendered = false;
        $hasLogisticsGroupBlock = false;
        $hasContactGroupBlock = false;
        $hasIntroPdfBlock = !empty($introBlocksForCover);
        foreach (($rows['blocks'] ?? []) as $candidateBlock) {
            if (\App\Services\OfferBlockEditorRegistry::isLogisticsGroup($candidateBlock)) { $hasLogisticsGroupBlock = true; }
            if (\App\Services\OfferContactBlockService::isGroup($candidateBlock)) { $hasContactGroupBlock = true; }
            if ($hasIntroPdfBlock && $hasLogisticsGroupBlock && $hasContactGroupBlock) { break; }
        }
        /*
         * v576: Nur tatsaechlich in einer konkreten Structure-Unit gerenderte Children
         * werden im Hauptloop uebersprungen. Die fruehere Sperrliste anhand aller
         * strukturell geeigneten Logistik-Children markierte bei vorhandenem Logistik-Container
         * alle road_* Bausteine als bereits gruppiert. Dadurch verschwand z. B. der
         * standalone Hauptbaustein "Zusatzleistungen" aus dem PDF, obwohl er in der
         * Angebotsansicht korrekt als Punkt 2 sichtbar war. Die kanonische Sperrliste
         * kommt jetzt ausschliesslich aus \App\Services\OfferPdfDocumentService::groupedChildIdsForPdf().
         */
        $groupedChildIdsForPdf = \App\Services\OfferPdfDocumentService::groupedChildIdsForPdf($rows['blocks'] ?? []);
        foreach ($rows['blocks'] as $b) {
            $code = (string)($b['block_code'] ?? '');
            if ($code === 'cover.customer' || \App\Services\OfferPdfDocumentService::isIntroBlock($b) || \App\Services\OfferPaymentTermsService::isPaymentTermsBlock($b)) {
                continue;
            }
            $blockInstanceIdForPdf = (int)($b['id'] ?? 0);
            if ($blockInstanceIdForPdf > 0 && isset($groupedChildIdsForPdf[$blockInstanceIdForPdf])) {
                continue;
            }
            $blockData = \App\Services\OfferBlockDataService::effectiveInstanceData($b);
            if (\App\Services\OfferBlockEditorRegistry::isInterleaf($b)) {
                // Nutzerauftrag 10.11.2026: Zwischenblatt immer auf eigener Seite, ohne Nummer.
                $hasAnyDocumentBlock = true;
                $interleafContent = trim((string)($b['content'] ?? ''));
                $interleafHtml = \App\Views\OfferContentRenderer::applyTextAlign(\App\Views\OfferContentRenderer::htmlForPdf($interleafContent, $offer, (int)$offer['id'], null, null, $userId), 'center');
                $html .= \App\Views\OfferContentRenderer::pageBreakHtml()
                    . OfferInterleafPdfRenderer::html(
                        \App\Services\OfferPdfDocumentService::blockTitle($b),
                        $interleafHtml,
                        (float)($settings['interleaf_title_size'] ?? \App\Services\OfferPdfInterleafLayout::DEFAULT_TITLE_SIZE),
                        \App\Services\OfferPdfInterleafLayout::contentHeightMm((float)($settings['margin_top'] ?? 20), (float)($settings['margin_bottom'] ?? 20)),
                        210.0 - (float)($settings['margin_left'] ?? 15) - (float)($settings['margin_right'] ?? 15),
                        $interleafContent
                    )
                    . \App\Views\OfferContentRenderer::pageBreakHtml();
                $interleafEndLength = strlen($html);
                $pdfRemainingMm = \App\Services\OfferBlockPageFlowService::pageContentHeightMm();
                continue;
            }
            if (!$tocInserted && !\App\Services\OfferPdfDocumentService::isIntroBlock($b)) {
                $html .= \App\Views\OfferContentRenderer::pageBreakHtml() . $tocHtml . \App\Views\OfferContentRenderer::pageBreakHtml();
                $tocInserted = true;
                $pdfRemainingMm = \App\Services\OfferBlockPageFlowService::pageContentHeightMm();
            }
            $pageFlowMode = \App\Services\OfferBlockPageFlowService::mode($b, $blockData);
            if (in_array($pageFlowMode, ['before','before_after'], true)) {
                $html .= \App\Views\OfferContentRenderer::pageBreakHtml();
                $pdfRemainingMm = \App\Services\OfferBlockPageFlowService::pageContentHeightMm();
            }
            if ($code === 'terms.conditions') {
                $hasTermsBlock = true;
            }
            $hasAnyDocumentBlock = true;
            $title = \App\Services\OfferPdfDocumentService::blockTitle($b);
            if ($title !== '' && \App\Services\OfferPdfDocumentService::showBlockTitle($b)) {
                $html .= '<h3 class="pdf-block-title">'.htmlspecialchars($title).'</h3>';
            }
            if (\App\Services\OfferBlockEditorRegistry::isLogisticsGroup($b)) {
                $html .= \App\Views\OfferLogisticsPdfRenderer::groupPdfHtml($rows['blocks'] ?? [], $offer, $rows, $b, $userId, $pdfLayout);
                if (in_array($pageFlowMode, ['after','before_after'], true)) {
                    $html .= \App\Views\OfferContentRenderer::pageBreakHtml();
                    $pdfRemainingMm = \App\Services\OfferBlockPageFlowService::pageContentHeightMm();
                }
                continue;
            }
            if (\App\Services\OfferContactBlockService::isGroup($b)) {
                $html .= $contactHtml[(int)$b['id']];
                if (in_array($pageFlowMode, ['after','before_after'], true)) {
                    $html .= \App\Views\OfferContentRenderer::pageBreakHtml();
                    $pdfRemainingMm = \App\Services\OfferBlockPageFlowService::pageContentHeightMm();
                }
                continue;
            }
            if (\App\Services\OfferBlockEditorRegistry::isFreightMatrix($b)) {
                $content = trim((string)($b['content'] ?? ''));
                $contentHtml = \App\Views\OfferContentRenderer::htmlForPdf($content, $offer, (int)$offer['id'], null, null, $userId);
                $contentHtml = \App\Views\OfferContentRenderer::applyTextAlign($contentHtml, (string)($blockData['text_align'] ?? 'left'));
                if ($contentHtml !== '') {
                    $html .= \App\Views\OfferContentRenderer::wrapHtmlBlock($contentHtml, 'freight-free-text freight-free-text-before', \App\Views\OfferContentRenderer::textAlignStyle((string)($blockData['text_align'] ?? 'left')));
                }
                $freightRowsForBlock = \App\Services\OfferFreightPdfDataService::rowsForBlock($rows['freight'] ?? [], $b, $blockData, (int)$offer['id']);
                $freightHtml = \App\Views\OfferFreightPdfRenderer::html(\App\Services\OfferFreightPdfDataService::prepare($freightRowsForBlock, (int)$b['id'], $blockData, (int)$offer['id']), $settings['pdf_template_kind'] ?? null, $settings['freight_matrix_spacing']['tiers'] ?? null);
                $html .= $freightHtml;
                if ($freightRowsForBlock) { $freightMatrixRendered = true; }
                $postContentHtml = \App\Views\OfferContentRenderer::htmlForPdf(trim((string)($blockData['post_content'] ?? '')), $offer, (int)$offer['id'], null, null, $userId);
                $postContentHtml = \App\Views\OfferContentRenderer::applyTextAlign($postContentHtml, (string)($blockData['text_align'] ?? 'left'));
                if ($postContentHtml !== '') {
                    $html .= \App\Views\OfferContentRenderer::wrapHtmlBlock($postContentHtml, 'freight-free-text freight-free-text-after', \App\Views\OfferContentRenderer::textAlignStyle((string)($blockData['text_align'] ?? 'left')));
                }
                if (in_array($pageFlowMode, ['after','before_after'], true)) {
                    $html .= \App\Views\OfferContentRenderer::pageBreakHtml();
                    $pdfRemainingMm = \App\Services\OfferBlockPageFlowService::pageContentHeightMm();
                }
                continue;
            }
            $content = \App\Services\OfferPaymentTermsService::isPaymentTermsBlock($b)
                ? \App\Services\OfferPaymentTermsService::contentTemplate()
                : trim((string)($b['content'] ?? ''));
            $content = \App\Services\OfferPaymentTermsService::contentWithCustomerPaymentTerms($content, $b);
            $isTermsConditions = \App\Services\OfferPaymentTermsService::usesTermsPdfTypography($b);
            $termsFontSize = $isTermsConditions ? \App\Services\OfferPdfSettingsService::termsFontSize() : null;
            $termsListIconSize = $isTermsConditions ? \App\Services\OfferPdfSettingsService::termsListIconSizeMm() : null;
            $contentHtml = \App\Views\OfferBlockRenderer::contentShouldRenderInPdf($b, $blockData)
                ? \App\Views\OfferContentRenderer::htmlForPdf($content, $offer, (int)$offer['id'], $termsListIconSize, $termsFontSize, $userId)
                : '';
            $contentHtml = \App\Views\OfferContentRenderer::applyTextAlign($contentHtml, (string)($blockData['text_align'] ?? 'left'));
            $b = \App\Services\OfferAdditionalTransitService::resolvePdfDescriptions($b, $offer, $userId);
            $structuredHtml = \App\Views\OfferBlockRenderer::structuredHtml($b, $blockData, $pdfLayout, static fn(string $text): string => \App\Views\OfferContentRenderer::htmlForPdf($text, $offer, (int)$offer['id'], null, null, $userId));
            if (\App\Services\OfferPdfDocumentService::isIntroBlock($b)) {
                $introHtml = $contentHtml . $structuredHtml;
                if ($introOverrideHtml !== '' && !$introOverrideUsed) {
                    $introHtml = $introOverrideHtml;
                    $introOverrideUsed = true;
                }
                if ($introHtml !== '') {
                    // Seite 2 / Einleitung: kein zusätzlicher linker Innenabstand.
                    // Der Text beginnt exakt am über die PDF-Einstellungen definierten Seitenrand.
                    $html .= \App\Views\OfferContentRenderer::wrapHtmlBlock($introHtml, 'offer-intro-content', \App\Views\OfferContentRenderer::textAlignStyle((string)($blockData['text_align'] ?? 'left')));
                }
            } else {
                $blockTextStyle = \App\Views\OfferContentRenderer::textAlignStyle((string)($blockData['text_align'] ?? 'left'));
                if ($isTermsConditions) {
                    $blockTextStyle .= 'font-size:'.number_format((float)$termsFontSize, 2, '.', '').'pt;';
                }
                if ($contentHtml !== '') {
                    $html .= \App\Views\OfferContentRenderer::wrapHtmlBlock($contentHtml, 'offer-text-block'.($isTermsConditions ? ' offer-terms-block' : ''), $blockTextStyle);
                }
                if ($structuredHtml !== '') {
                    $html .= $structuredHtml;
                }
                $postContentHtml = \App\Views\OfferContentRenderer::htmlForPdf(trim((string)($blockData['post_content'] ?? '')), $offer, (int)$offer['id'], $termsListIconSize, $termsFontSize, $userId);
                $postContentHtml = \App\Views\OfferContentRenderer::applyTextAlign($postContentHtml, (string)($blockData['text_align'] ?? 'left'));
                if ($postContentHtml !== '') {
                    $html .= \App\Views\OfferContentRenderer::wrapHtmlBlock($postContentHtml, 'offer-text-block offer-text-block-after'.($isTermsConditions ? ' offer-terms-block' : ''), $blockTextStyle);
                }
            }
            if (in_array($pageFlowMode, ['after','before_after'], true)) {
                $html .= \App\Views\OfferContentRenderer::pageBreakHtml();
                $pdfRemainingMm = \App\Services\OfferBlockPageFlowService::pageContentHeightMm();
            }
        }
        if (!$tocInserted) {
            $html .= \App\Views\OfferContentRenderer::pageBreakHtml() . $tocHtml . \App\Views\OfferContentRenderer::pageBreakHtml();
            $tocInserted = true;
        }
        if (isset($interleafEndLength) && $interleafEndLength === strlen($html)) {
            // Zwischenblatt als letzter Baustein: kein Umbruch auf eine leere Schlussseite.
            $html = substr($html, 0, -strlen(\App\Views\OfferContentRenderer::pageBreakHtml()));
        }
        if (!$hasAnyDocumentBlock) {
            $html .= '<p>Noch keine Bausteine geladen.</p>';
        }
        return $html;
    }
}
