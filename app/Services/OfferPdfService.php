<?php
declare(strict_types=1);

namespace App\Services;

use App\Auth\Auth;
use App\Core\Database;
use App\Pdf\SimplePdf;
use Throwable;

final class OfferPdfService
{
    public function streamFromRequest(): void
    {
        $stageAt = microtime(true);
        require_login(); Auth::requirePermission('offers.view'); \App\Http\OfferModuleAccess::requireReady();
        $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
        // Invalid requests must not start data preparation or diagnostics for "offer 0".
        if ($id === false) {
            http_response_code(404);
            exit('Angebot nicht gefunden');
        }
        $pdo = Database::pdo();
        $requestStartedAt = (float)($_SERVER['REQUEST_TIME_FLOAT'] ?? $stageAt);
        OfferPdfGenerationService::debugStage($id, 'since-request-start', $requestStartedAt);
        $stageAt = OfferPdfGenerationService::debugStage($id, 'access', $stageAt);
    
        $stmt = $pdo->prepare('SELECT o.*, c.name AS customer_name, c.name_addition AS customer_name_addition, c.main_customer_number, c.street, c.street_addition, c.zip, c.city, c.country_code, c.email, c.phone, c.customer_logo_path,
            cc.salutation AS contact_salutation, cc.first_name AS contact_first_name, cc.last_name AS contact_last_name, cc.title AS contact_title, cc.position AS contact_position, cc.department AS contact_department, cc.email AS contact_email, cc.phone AS contact_phone, cc.mobile AS contact_mobile
            FROM offers o
            JOIN customers c ON c.id=o.customer_id
            LEFT JOIN customer_contacts cc ON cc.id=o.customer_contact_id
            WHERE o.id=:id');
        $stmt->execute([':id'=>$id]);
        $offer = $stmt->fetch();
        if (!$offer) {
            http_response_code(404);
            exit('Angebot nicht gefunden');
        }
        OfferCompanyService::assertOfferBlocksAllowed($pdo, $id);
        $stageAt = OfferPdfGenerationService::debugStage($id, 'offer', $stageAt);
    
        $marginLeft = (float)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'pdf_margin_left_mm', '15');
        $marginRight = (float)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'pdf_margin_right_mm', '15');
        $marginTop = (float)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'pdf_margin_top_mm', '20');
        $marginBottom = (float)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'pdf_margin_bottom_mm', '20');
    
        $pdfFontFamily = \App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'pdf_font_family', 'Helvetica');
        $pdfFontSizeBase = (float)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'pdf_font_size_base', '10');
        $pdfFontSizeHeading = (float)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'pdf_font_size_heading', '16');
        $pdfEngine = \App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'pdf_engine', 'auto');
        $useLetterhead = \App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'pdf_use_letterhead', '1') === '1';
        $letterheadPath = $useLetterhead ? OfferCompanyService::letterheadPath($pdo, $offer) : null;
        $filename = 'ANGEBOT-' . preg_replace('/[^A-Za-z0-9_-]+/', '-', (string)$offer['offer_number']) . '.pdf';
        $stageAt = OfferPdfGenerationService::debugStage($id, 'settings', $stageAt);
    
        $renderNativePdf = static function() use ($pdo, $offer, $id, $marginLeft, $marginRight, $marginTop, $marginBottom, $pdfFontFamily, $pdfFontSizeBase, $pdfFontSizeHeading): string {
    
        $coverLayout = OfferPdfCoverLayout::forOffer($pdo, $offer);
        $templateKind = OfferPdfTemplateLayout::kindForOffer($pdo,$offer);
        $metadataLine=$templateKind==='daily'?($coverLayout['metadata_line_style']??'legacy'):'legacy';
        $lineStyles=$metadataLine==='legacy'?[]:PdfLineStyleService::forOffer($pdo,$offer);
        $pageHeading = OfferPdfPageHeading::forOffer($pdo, $offer, $coverLayout, $pdfFontSizeHeading);
        $nativeTop = $pageHeading === null ? $marginTop : OfferPdfPageHeading::contentTopMm($pageHeading, $marginTop);
        $pdf = new SimplePdf($marginLeft, $marginRight, $nativeTop, $marginBottom, $pdfFontFamily);
        if ($pageHeading !== null) $pdf->setPageHeading($pageHeading);
        OfferPdfCoverCompany::native($pdf, $coverLayout, $marginLeft, $marginRight);
            if (\App\Services\OfferPdfSettingsService::footerEnabled() && method_exists($pdf, 'setFooter')) {
                $pdf->setFooter(\App\Views\OfferPdfDocumentRenderer::footerPlainLeft($offer), \App\Services\OfferPdfSettingsService::footerFontSize());
            }
    
            $rows = \App\Services\OfferPdfDataService::rows($pdo, $id, \current_user_id());
            $rows['blocks'] = OfferPdfContactVisibility::blocks($rows['blocks'] ?? [], OfferPdfContactVisibility::forOffer($pdo, $offer));
            $rows = OfferPdfCompanySection::rows($rows, OfferPdfCompanySection::forOffer($pdo, $offer));
            $nativeIntroSeparate = false;
            $nativeIntroParts = [];
            foreach (($rows['blocks'] ?? []) as $candidateBlock) {
                if (!\App\Services\OfferPdfDocumentService::isIntroBlock($candidateBlock)) { continue; }
                $candidateData = \App\Services\OfferBlockDataService::effectiveInstanceData($candidateBlock);
                if (\App\Services\OfferBlockPageFlowService::mode($candidateBlock, $candidateData) !== 'none') { $nativeIntroSeparate = true; }
                $candidateContent = \App\Views\OfferBlockRenderer::contentShouldRenderInPdf($candidateBlock, $candidateData)
                    ? \App\Views\OfferContentRenderer::plainForPdf(trim((string)($candidateBlock['content'] ?? '')), $offer, (int)$offer['id'], \current_user_id())
                    : '';
                $candidateStructured = \App\Views\OfferBlockRenderer::structuredPlain($candidateBlock, $candidateData);
                $candidatePlain = trim($candidateContent."\n\n".$candidateStructured);
                if ($candidatePlain !== '') { $nativeIntroParts[] = $candidatePlain; }
            }
            $nativeIntroSeparate = OfferPdfTemplateLayout::separate(OfferPdfTemplateLayout::forOffer($pdo, $offer), $nativeIntroSeparate);
            $nativeIntroLayout = OfferPdfIntroLayout::forOffer($pdo,$offer);
            $nativeIntroPlain = trim(implode("\n\n", $nativeIntroParts));
    
            // Seite 1 - Deckblatt
            // In der Standarddarstellung folgen Titel, Metadaten und Einleitung im Fluss.
            // Die bisherige untere Deckblattposition bleibt für die getrennte Variante erhalten.
            [$processorContact,$salesContact] = OfferContactPdfDefaults::coverContacts($pdo,$offer);
            $coverProcessorLabel=OfferContactPdfDefaults::coverProcessorLabel(OfferContactPdfDefaults::forTemplate($pdo,(int)($offer['template_id']??0)));
    
            if ($coverLayout['layout'] === 'stacked') {
                OfferPdfStackedCover::native($pdf, $offer, $coverLayout, $marginRight, $pdfFontSizeHeading, $pageHeading !== null, OfferPdfCoverArrangement::companyLines(OfferPdfCoverArrangement::companyForOffer($pdo, $offer, $coverLayout)));
            } else {
            if (method_exists($pdf, 'setYFromTop')) {
                $pdf->setYFromTop($nativeIntroSeparate ? 470 : 55);
            }
            if ($coverLayout['layout'] === 'heading_top' && $pageHeading === null) {
                OfferPdfCoverHeading::native($pdf, $offer, $coverLayout, $marginRight, $pdfFontSizeHeading);
                // Only the approved emergency output moves its following cover content.
                $pdf->setYFromTop($pdf->getYFromTop() + $pdf->mmToPt(6));
                $pdf->heading('', max(18, $pdfFontSizeHeading + 4));
            } elseif ($pageHeading !== null) {
                $pdf->setYFromTop($pdf->getYFromTop() + max(18, $pdfFontSizeHeading + 4) + 8);
            } else {
                $pdf->heading('Angebot ' . (string)$offer['offer_number'], max(18, $pdfFontSizeHeading + 4));
            }
            $titleAtContentStart = OfferPdfCoverLayout::titleAtContentStart($coverLayout);
            if ($titleAtContentStart) $pdf->setYFromTop($pdf->mmToPt($nativeTop));
            if (trim((string)$offer['title']) !== '') {
                if ($titleAtContentStart) {
                    $titleSize = max(12, $pdfFontSizeHeading - 2);
                    $pdf->paragraph((string)$offer['title'], $titleSize, $titleSize + 4);
                } else {
                    $pdf->paragraph((string)$offer['title'], $pdfFontSizeBase + 3, $pdfFontSizeBase + 7);
                }
            }
            // Exakt 10 mm Abstand zwischen Überschriftblock und Linie sowie zwischen Linie und Detailblock.
            $coverSpacingPt = method_exists($pdf, 'mmToPt') ? $pdf->mmToPt(10) : (10 * 72 / 25.4);
            $coverLineY = method_exists($pdf, 'getYFromTop') ? ($pdf->getYFromTop() + $coverSpacingPt) : 532;
            if (method_exists($pdf, 'setYFromTop')) {
                $pdf->setYFromTop($coverLineY);
            }
            if (method_exists($pdf, 'line')) {
                if (!$nativeIntroSeparate && $metadataLine!=='legacy') PdfLineStyleService::native($pdf,$lineStyles,$metadataLine,$marginLeft,$marginRight,$coverLineY);
                else $pdf->line($marginLeft * 72 / 25.4, $coverLineY, 595.28 - ($marginRight * 72 / 25.4), $coverLineY);
            }
            if (method_exists($pdf, 'setYFromTop')) {
                $pdf->setYFromTop($coverLineY + $coverSpacingPt);
            }
            if (!empty($offer['project_name'])) {
                $pdf->labelValue('Projekt', (string)$offer['project_name'], 8.8);
            }
            if (method_exists($pdf, 'labelValueLines')) {
                $pdf->labelValueLines('Kunde', \App\Services\OfferPdfDocumentService::coverCustomerLines($offer), 8.8);
            } else {
                $pdf->labelValue('Kunde', implode(' | ', \App\Services\OfferPdfDocumentService::coverCustomerLines($offer)), 8.8);
            }
            $countryName = \App\Services\OfferPdfDocumentService::coverCountryName($offer['country_code'] ?? '');
            $addressParts = array_filter([
                trim((string)($offer['street'] ?? '')),
                trim((string)($offer['street_addition'] ?? '')),
                trim(trim((string)($offer['zip'] ?? '') . ' ' . (string)($offer['city'] ?? ''))),
                $countryName,
            ], static fn($v) => $v !== '');
            $address = implode(', ', $addressParts);
            if ($address !== '') {
                $pdf->labelValue('Adresse', $address, 8.8);
            }
            if (!empty($offer['contact_email'])) {
                $pdf->labelValue('E-Mail', (string)$offer['contact_email'], 8.8);
            }
            $pdf->labelValue('Angebotsdatum', (string)($offer['offer_date'] ?: date('Y-m-d')), 8.8);
            $validityRow = OfferPdfCoverLayout::validityRow($offer, $coverLayout);
            if ($validityRow !== null) $pdf->labelValue($validityRow[0], $validityRow[1], 8.8);
            $revocationRow = OfferValidityRevocation::pdfRow($pdo, $offer, $templateKind);
            if ($revocationRow !== null) $pdf->labelValue($revocationRow[0], $revocationRow[1], 8.8);
            if ($processorContact) {
                $lines = \App\Services\OfferPdfDocumentService::coverContactLines($processorContact);
                if ($lines) {
                    if (method_exists($pdf, 'labelValueLines')) { $pdf->labelValueLines($coverProcessorLabel, $lines, 8.8); }
                    else { $pdf->labelValue($coverProcessorLabel, implode(' | ', $lines), 8.8); }
                }
            }
            $salesOrderMailEmails=OfferSalesOrderMailService::coverEmails($pdo,(int)$offer['id']);
            if ($salesOrderMailEmails) $pdf->labelValueLines('Auftragsmail',$salesOrderMailEmails,8.8);
            if ($salesContact) {
                $lines = \App\Services\OfferPdfDocumentService::coverContactLines($salesContact);
                if ($lines) {
                    if (method_exists($pdf, 'labelValueLines')) { $pdf->labelValueLines('Kundenbetreuer', $lines, 8.8); }
                    else { $pdf->labelValue('Kundenbetreuer', implode(' | ', $lines), 8.8); }
                }
            }
    
            }

            if ($nativeIntroSeparate) {
                $pdf->pageBreak();
                if ($nativeIntroPlain !== '') {
                    if($nativeIntroLayout['layout']==='metadata') OfferPdfIntroduction::native($pdf,$offer,$nativeIntroLayout,$coverLayout,$marginRight,$pdfFontSizeHeading,OfferPdfDocumentService::coverContactLines($processorContact),$nativeIntroPlain,$pageHeading !== null,$pageHeading['number_size_pt']??null,OfferPdfTemplateLayout::kindForOffer($pdo,$offer),$salesContact,$processorContact,OfferPdfIntroPayment::forOffer($pdo,$offer,$nativeIntroLayout,OfferPdfTemplateLayout::kindForOffer($pdo,$offer)),OfferValidityRevocation::pdfRow($pdo,$offer,$templateKind));
                    else $pdf->paragraph($nativeIntroPlain, $pdfFontSizeBase, $pdfFontSizeBase + 4);
                    $pdf->pageBreak();
                }
            } else {
                if ($nativeIntroPlain !== '') {
                    if ($metadataLine!=='legacy' && $coverLayout['layout']!=='stacked') {
                        $lineY=$pdf->getYFromTop()+$pdf->mmToPt(5);
                        PdfLineStyleService::native($pdf,$lineStyles,$metadataLine,$marginLeft,$marginRight,$lineY);
                        $pdf->setYFromTop($lineY+$pdf->mmToPt(4));
                    }
                    $pdf->paragraph($nativeIntroPlain, $pdfFontSizeBase, $pdfFontSizeBase + 4);
                }
                $pdf->pageBreak();
            }
    
            // Übrige Angebotsbausteine in dokumentierter Reihenfolge ausgeben.
            $hasTermsBlock = false;
            $hasAnyDocumentBlock = false;
            $freightMatrixRendered = false;
            // SimplePdf-Fallback rendert keine komplexen Überbaustein-HTML-Gruppen.
            // Deshalb dürfen Children hier nicht global übersprungen werden; sie werden
            // als eigene nummerierte Bausteine ausgegeben. Die mPDF-Ausgabe verwendet
            // weiter die gruppierte Darstellung.
            $groupedChildIdsForPdf = [];
            foreach (($rows['blocks'] ?? []) as $b) {
                $code = (string)($b['block_code'] ?? '');
                if ($code === 'cover.customer' || \App\Services\OfferPdfDocumentService::isIntroBlock($b) || \App\Services\OfferPaymentTermsService::isPaymentTermsBlock($b)) {
                    continue;
                }
                $blockInstanceIdForPdf = (int)($b['id'] ?? 0);
                if ($blockInstanceIdForPdf > 0 && isset($groupedChildIdsForPdf[$blockInstanceIdForPdf])) {
                    continue;
                }
                if (\App\Services\OfferBlockEditorRegistry::isInterleaf($b)) {
                    // Zwischenblatt (Nutzerauftrag 10.11.2026): reduzierte Notfallausgabe auf eigener Seite.
                    $hasAnyDocumentBlock = true;
                    $interleafTitleSize = $interleafTitleSize ?? \App\Services\OfferPdfInterleafLayout::forOffer($pdo, $offer);
                    $pdf->pageBreak();
                    $pdf->setYFromTop(300.0);
                    $interleafTitle = \App\Services\OfferPdfDocumentService::blockTitle($b);
                    if ($interleafTitle !== '') { $pdf->heading($interleafTitle, $interleafTitleSize); }
                    $interleafText = \App\Views\OfferContentRenderer::plainForPdf(trim((string)($b['content'] ?? '')), $offer, (int)$offer['id'], \current_user_id());
                    if ($interleafText !== '') { $pdf->paragraph($interleafText, $pdfFontSizeBase, $pdfFontSizeBase + 4); }
                    $interleafPending = true;
                    continue;
                }
                $interleafBreakDone = !empty($interleafPending);
                if ($interleafBreakDone) {
                    $interleafPending = false;
                    $pdf->pageBreak();
                }
                if (!$interleafBreakDone && \App\Services\OfferBlockPageFlowService::breakBefore($b)) {
                    $pdf->pageBreak();
                }
                if ($code === 'terms.conditions') {
                    $hasTermsBlock = true;
                }
                $hasAnyDocumentBlock = true;
                $title = \App\Services\OfferPdfDocumentService::blockTitle($b);
                if ($title !== '' && \App\Services\OfferPdfDocumentService::showBlockTitle($b)) {
                    $pdf->heading($title, max(12, $pdfFontSizeHeading - 2));
                }
                if (\App\Services\OfferBlockEditorRegistry::isFreightMatrix($b)) {
                    $blockData = \App\Services\OfferBlockDataService::effectiveInstanceData($b);
                    $freightRowsForBlock = \App\Services\OfferFreightPdfDataService::rowsForBlock($rows['freight'] ?? [], $b, $blockData, (int)$offer['id']);
                    $groups = \App\Services\OfferFreightPdfDataService::matrixGroups($freightRowsForBlock, (int)$b['id']);
                    if ($groups) { $freightMatrixRendered = true;
                        $priceUnit = OfferFreightPriceUnit::pdfLabel($blockData, $templateKind);
                        if ($priceUnit !== '') $pdf->paragraph($priceUnit, max(8, $pdfFontSizeBase - 1), $pdfFontSizeBase + 2);
                        foreach ($groups as $group) {
                            $group = OfferFreightLoadingUnits::group($group, $blockData);
                            if (($group['tariff_basis'] ?? '') === FreightMatrixPalletToll::BASIS) {
                                \App\Views\PalletTollSimplePdfRenderer::render($pdf, $group, 595.28-($marginLeft+$marginRight)*72/25.4, $blockData);
                                continue;
                            }
                            if (($group['tariff_basis'] ?? '') === FreightMatrixCountryParcelStorage::BASIS) {
                                \App\Views\ParcelCountrySimplePdfRenderer::render($pdf,$group,595.28-($marginLeft+$marginRight)*72/25.4,$blockData);
                                continue;
                            }
                            $meta = [];
                            if ($group['country'] !== '') { $meta[] = $group['country'] . ($group['country_scope'] !== '' ? ' · '.$group['country_scope'] : ''); }
                            $loadingBasis = $blockData;
                            $loadingUnits = OfferFreightLoadingUnits::snapshot($blockData);
                            if ($loadingUnits !== null) $loadingBasis['freight_matrix_basis_pallet_type_name'] = implode(', ', array_column($loadingUnits, 'name'));
                            $meta = array_merge($meta, \App\Services\FreightMatrixFormatService::basisMeta($loadingBasis, $group));
                            if (!empty($group['title'])) { $pdf->paragraph((string)$group['title'], max(9, $pdfFontSizeBase), $pdfFontSizeBase + 3); }
                            if ($meta) { foreach (\App\Views\OfferFreightPdfRenderer::metaLines($meta) as $metaLine) { $pdf->paragraph($metaLine, max(8, $pdfFontSizeBase - 1), $pdfFontSizeBase + 2); } }
                            $weightColumnHeaders = ($group['tariff_basis'] ?? '') === FreightMatrixDestinationParser::BASIS ? null : \App\Views\FreightMatrixPdfHeaders::weightColumns($group['zones']);
                            $headers = [\App\Views\FreightMatrixPdfHeaders::rowLabel(($group['first_column_label'] ?? \App\Services\OfferFreightPdfDataService::firstColumnLabel($group, $blockData)), $weightColumnHeaders)];
                            $zoneCount = max(1, count($group['zones']));
                            $usableWidth = 595.28 - ($marginLeft * 72 / 25.4) - ($marginRight * 72 / 25.4);
                            $firstWidth = min(90.0, max(58.0, $usableWidth * ($zoneCount >= 6 ? 0.16 : 0.20)));
                            $hintWidth = !empty($group['has_hints']) ? $usableWidth * ($zoneCount >= 6 ? 0.14 : 0.20) : 0.0; // Nutzerauftrag 09.11.2026: Hinweis rechts
                            $zoneWidth = max(28.0, ($usableWidth - $firstWidth - $hintWidth) / $zoneCount);
                            $widths = [$firstWidth];
                            $matrixBasis = (string)($group['tariff_basis'] ?? '');
                            foreach ($group['zones'] as $zoneId => $zone) {
                                // Kopfzeile bewusst nur mit Zonenname: PLZ-/Gebietstexte stehen ausschließlich in der separaten zweiten Zeile (12.11.2026: „Zone <Nummer>“ bei Gebiets-Freitext).
                                $headers[] = $weightColumnHeaders[$zoneId] ?? (\App\Views\FreightMatrixPdfHeaders::zoneArea($zone, $matrixBasis) !== '' ? \App\Views\FreightMatrixPdfHeaders::zoneHeading($zone, $matrixBasis) : trim((string)($zone['label'] ?? '')));
                                $widths[] = $zoneWidth;
                            }
                            if ($hintWidth > 0) { $headers[] = 'Hinweis'; $widths[] = $hintWidth; }
                            $tableRows = [];
                            $areaRow = \App\Views\FreightMatrixPdfHeaders::areaRow($group['zones'], $matrixBasis, $weightColumnHeaders !== null);
                            if ($areaRow !== null) {
                                $plzRow = [$areaRow['label']];
                                foreach ($group['zones'] as $zoneId => $zone) { $plzRow[] = implode("\n", $areaRow['cells'][$zoneId] ?? []); }
                                $tableRows[] = $plzRow;
                            }
                            foreach ($group['rows'] as $rowId => $row) {
                                $tr = [$row['label']];
                                foreach ($group['zones'] as $zoneId => $zone) {
                                    $value = $group['cells'][$rowId][$zoneId] ?? null;
                                    $priceValue = is_array($value) ? ($value['price'] ?? null) : $value;
                                    $tr[] = $priceValue === null ? '-' : \App\Views\TextDisplay::price((float)$priceValue);
                                }
                                if ($hintWidth > 0) { $tr[] = (string)($row['hint'] ?? ''); }
                                $tableRows[] = $tr;
                            }
                            $pdf->table($headers, $tableRows, $widths, 7.2, 12, (($group['tariff_basis'] ?? '') === FreightMatrixDestinationParser::BASIS || $weightColumnHeaders !== null) ? range(1, count($group['zones'])) : (isset($group['loading_unit_legend']) ? [count($group['zones'])] : []), true);
                            if (!empty($group['loading_unit_legend'])) $pdf->paragraph('Legende: '.implode(', ', $group['loading_unit_legend']), 8.4, 12);
                            \App\Views\OfferFreightBulkinessRenderer::simplePdf($pdf,$group['bulkiness_rules_json']??null);
                        }
                    } else {
                        $pdf->paragraph('Keine Frachtkosten-Matrix vorhanden.', 9, 12);
                    }
                    $content = \App\Views\OfferContentRenderer::plainForPdf(trim((string)($b['content'] ?? '')), $offer, (int)$offer['id'], \current_user_id());
                    // Einleitender Text wird im SimplePdf-Fallback direkt vor dem strukturierten Hinweis ausgegeben.
                    if ($content !== '') {
                        $pdf->paragraph($content, $pdfFontSizeBase, $pdfFontSizeBase + 4);
                    }
                    $postContent = \App\Views\OfferContentRenderer::plainForPdf(trim((string)($blockData['post_content'] ?? '')), $offer, (int)$offer['id'], \current_user_id());
                    if ($postContent !== '') {
                        $pdf->paragraph($postContent, $pdfFontSizeBase, $pdfFontSizeBase + 4);
                    }
                    if (\App\Services\OfferBlockPageFlowService::breakAfter($b)) {
                        $pdf->pageBreak();
                    }
                    continue;
                }
                $blockData = \App\Services\OfferBlockDataService::effectiveInstanceData($b);
                $blockContent = \App\Services\OfferPaymentTermsService::isPaymentTermsBlock($b)
                    ? \App\Services\OfferPaymentTermsService::contentTemplate()
                    : trim((string)($b['content'] ?? ''));
                $blockContent = \App\Services\OfferPaymentTermsService::contentWithCustomerPaymentTerms($blockContent, $b);
                $content = \App\Views\OfferBlockRenderer::contentShouldRenderInPdf($b, $blockData) ? \App\Views\OfferContentRenderer::plainForPdf($blockContent, $offer, (int)$offer['id'], \current_user_id()) : '';
                $blockFontSize = \App\Services\OfferPaymentTermsService::usesTermsPdfTypography($b) ? \App\Services\OfferPdfSettingsService::termsFontSize() : $pdfFontSizeBase;
                if ($content !== '') {
                    $pdf->paragraph($content, $blockFontSize, $blockFontSize + 4);
                }
                $b = OfferAdditionalTransitService::resolvePdfDescriptions($b, $offer, \current_user_id());
                $structuredPlain = \App\Views\OfferBlockRenderer::structuredPlain($b, $blockData);
                if (\App\Services\OfferBlockEditorRegistry::kind($b) === 'acceptance_signature') {
                    \App\Views\OfferAcceptanceSignatureRenderer::native($pdf, $marginLeft, $marginRight, (string)($b[\App\Views\OfferAcceptanceSignatureRenderer::PARTY_KEY] ?? ''));
                } elseif ($structuredPlain !== '') {
                    $structuredPages = OfferServiceOptionsService::isAdditionalServicesBlock($b) && !empty($blockData['additional_transit_page_break_before'])
                        ? \App\Views\OfferServiceOptionsRenderer::plainPages($b, $b['_serviceItems'] ?? OfferServiceOptionsService::normalizeOptions($blockData), $b['_serviceCountryOptions'] ?? [])
                        : [$structuredPlain];
                    foreach ($structuredPages as $pageIndex => $paragraph) {
                        if ($pageIndex > 0) $pdf->pageBreak();
                        $pdf->paragraph($paragraph, $blockFontSize, $blockFontSize + 4);
                    }
                }
                $postContent = \App\Views\OfferContentRenderer::plainForPdf(trim((string)($blockData['post_content'] ?? '')), $offer, (int)$offer['id'], \current_user_id());
                if ($postContent !== '') {
                    $pdf->paragraph($postContent, $blockFontSize, $blockFontSize + 4);
                }
                if (\App\Services\OfferPdfDocumentService::isIntroBlock($b)) {
                    // v202: Seite 2 nur Einleitung; Folgebausteine starten auf Folgeseite.
                    $pdf->pageBreak();
                } elseif (\App\Services\OfferBlockPageFlowService::breakAfter($b)) {
                    $pdf->pageBreak();
                }
            }
            if (!$freightMatrixRendered && \App\Services\OfferFreightPdfDataService::hasAnyCandidate($rows, $rows['blocks'] ?? [])) {
                $fallbackFreightRows = \App\Services\OfferFreightPdfDataService::anyRowsForOffer($rows, $rows['blocks'] ?? [], (int)$offer['id']);
                $groups = \App\Services\OfferFreightPdfDataService::matrixGroups($fallbackFreightRows, null);
                if ($groups) {
                    $pdf->heading('Frachtkosten', max(12, $pdfFontSizeHeading - 2));
                    foreach ($groups as $group) {
                            if (($group['tariff_basis'] ?? '') === FreightMatrixPalletToll::BASIS) {
                                \App\Views\PalletTollSimplePdfRenderer::render($pdf, $group, 595.28-($marginLeft+$marginRight)*72/25.4);
                                continue;
                            }
                            if (($group['tariff_basis'] ?? '') === FreightMatrixCountryParcelStorage::BASIS) {
                                \App\Views\ParcelCountrySimplePdfRenderer::render($pdf,$group,595.28-($marginLeft+$marginRight)*72/25.4);
                                continue;
                            }
                        $meta = [];
                        if ($group['country'] !== '') { $meta[] = $group['country'] . ($group['country_scope'] !== '' ? ' · '.$group['country_scope'] : ''); }
                        if ($group['pallet'] !== '') { $meta[] = $group['pallet']; }
                        // v1153: Im globalen Fallback werden Gewicht/Höhe nicht mehr aus
                        // Stammmatrix/Tarifdaten angezeigt. Diese Werte sind nur zulässig,
                        // wenn sie als angebotsspezifische Matrix-Grunddaten vorhanden sind.
                        if (!empty($group['title'])) { $pdf->paragraph((string)$group['title'], max(9, $pdfFontSizeBase), $pdfFontSizeBase + 3); }
                        if ($meta) { foreach (\App\Views\OfferFreightPdfRenderer::metaLines($meta) as $metaLine) { $pdf->paragraph($metaLine, max(8, $pdfFontSizeBase - 1), $pdfFontSizeBase + 2); } }
                        $weightColumnHeaders = ($group['tariff_basis'] ?? '') === FreightMatrixDestinationParser::BASIS ? null : \App\Views\FreightMatrixPdfHeaders::weightColumns($group['zones']);
                        $headers = [\App\Views\FreightMatrixPdfHeaders::rowLabel(\App\Services\OfferFreightPdfDataService::firstColumnLabel($group), $weightColumnHeaders)];
                        $zoneCount = max(1, count($group['zones']));
                        $usableWidth = 595.28 - ($marginLeft * 72 / 25.4) - ($marginRight * 72 / 25.4);
                        $firstWidth = min(90.0, max(58.0, $usableWidth * ($zoneCount >= 6 ? 0.16 : 0.20)));
                        $hintWidth = !empty($group['has_hints']) ? $usableWidth * ($zoneCount >= 6 ? 0.14 : 0.20) : 0.0; // Nutzerauftrag 09.11.2026: Hinweis rechts
                        $zoneWidth = max(28.0, ($usableWidth - $firstWidth - $hintWidth) / $zoneCount);
                        $widths = [$firstWidth];
                        foreach ($group['zones'] as $zoneId => $zone) { $headers[] = $weightColumnHeaders[$zoneId] ?? trim((string)($zone['label'] ?? '')); $widths[] = $zoneWidth; }
                        if ($hintWidth > 0) { $headers[] = 'Hinweis'; $widths[] = $hintWidth; }
                        $tableRows = [];
                        foreach ($group['rows'] as $rowId => $row) {
                            $tr = [$row['label']];
                            foreach ($group['zones'] as $zoneId => $zone) {
                                $value = $group['cells'][$rowId][$zoneId] ?? null;
                                $priceValue = is_array($value) ? ($value['price'] ?? null) : $value;
                                $tr[] = $priceValue === null ? '-' : \App\Views\TextDisplay::price((float)$priceValue);
                            }
                            if ($hintWidth > 0) { $tr[] = (string)($row['hint'] ?? ''); }
                            $tableRows[] = $tr;
                        }
                        $pdf->table($headers, $tableRows, $widths, 7.2, 12, (($group['tariff_basis'] ?? '') === FreightMatrixDestinationParser::BASIS || $weightColumnHeaders !== null) ? range(1, count($group['zones'])) : [], true);
                        \App\Views\OfferFreightBulkinessRenderer::simplePdf($pdf,$group['bulkiness_rules_json']??null);
                    }
                    $hasAnyDocumentBlock = true;
                }
            }
    
            if (!$hasAnyDocumentBlock) {
                $pdf->paragraph('Noch keine Bausteine geladen.', 10, 14);
            }
    
            // v557: Auch im expliziten Native-PDF-Modus keine automatischen
            // Hinweise oder Bedingungen ergänzen. Ausgabe nur über Angebotsbausteine.
    
    
            return $pdf->output();
        };
    
        // Wichtig: Die ursprüngliche Angebotsformatierung kommt aus mPDF.
        // Native PDF ist nur ein expliziter Notmodus und darf nicht automatisch die mPDF-Ausgabe ersetzen.
        if ($pdfEngine === 'native') {
            try {
                ob_start();
                $binary = $renderNativePdf();
                if ($useLetterhead) $binary = (new OfferTemplateLetterheadService($pdo))->applyToNative($binary, $offer);
                $noise = ob_get_clean();
                if (trim((string)$noise) !== '') {
                    error_log('PDF native pre-output offer '.$id.': '.substr((string)$noise, 0, 800));
                }
                \App\Http\PdfResponse::stream($binary, $filename, true);
            } catch (Throwable $e) {
                if (ob_get_level() > 0) { @ob_end_clean(); }
                http_response_code(500);
                page_start('PDF konnte nicht erzeugt werden', 'Die native PDF-Ausgabe ist fehlgeschlagen.');
                echo '<div class="uk-alert-danger" uk-alert><strong>PDF konnte nicht erzeugt werden.</strong><br>'.e($e->getMessage()).'</div>';
                echo '<p><a class="uk-button uk-button-default" href="/system/offers/show?id='.(int)$id.'">Zurück zum Angebot</a></p>';
                page_end();
                exit;
            }
        }
    
        if (!class_exists('\\Mpdf\\Mpdf')) {
            http_response_code(500);
            page_start('mPDF nicht verfügbar', 'Die formatierte Angebots-PDF-Ausgabe benötigt mPDF.');
            echo '<div class="uk-alert-danger" uk-alert><strong>mPDF ist nicht verfügbar.</strong><br>Die native PDF-Ausgabe wird nicht automatisch verwendet, weil dabei die ursprünglichen Formatierungen verloren gehen würden.</div>';
            echo '<p><a class="uk-button uk-button-default" href="/system/offers/show?id='.(int)$id.'">Zurück zum Angebot</a></p>';
            page_end();
            exit;
        }
    
        try {
            ob_start();
            $rows = \App\Services\OfferPdfDataService::rows($pdo, $id, \current_user_id());
            OfferPdfGenerationService::debugStage($id, 'rows', $stageAt);
            $binary = \App\Services\OfferPdfGenerationService::render($pdo, $offer, $rows, [
                'template_letterhead'=>true,
                'use_letterhead'=>$useLetterhead,
                'margin_left'=>$marginLeft,
                'margin_right'=>$marginRight,
                'margin_top'=>$marginTop,
                'margin_bottom'=>$marginBottom,
                'font_family'=>$pdfFontFamily,
                'font_size_base'=>$pdfFontSizeBase,
                'font_size_heading'=>$pdfFontSizeHeading,
            ], $letterheadPath, \current_user_id());
            $noise = ob_get_clean();
            if (trim((string)$noise) !== '') {
                error_log('PDF mPDF pre-output offer '.$id.': '.substr((string)$noise, 0, 1200));
            }
            \App\Http\PdfResponse::stream($binary, $filename, true);
        } catch (Throwable $e) {
            if (ob_get_level() > 0) { @ob_end_clean(); }
            error_log('PDF mPDF failed offer '.$id.': '.$e->getMessage());
            http_response_code(500);
            page_start('PDF konnte nicht erzeugt werden', 'Die formatierte PDF-Ausgabe ist fehlgeschlagen.');
            echo '<div class="uk-alert-danger" uk-alert><strong>mPDF-Ausgabe fehlgeschlagen.</strong><br>'.e($e->getMessage()).'</div>';
            echo '<div class="uk-alert-primary" uk-alert>Die automatische native Ersatz-Ausgabe wurde deaktiviert, damit keine unformatierten PDFs mehr ausgeliefert werden. Bitte Fehlertext prüfen; die ursprüngliche Formatierung bleibt mPDF-gebunden.</div>';
            echo '<p><a class="uk-button uk-button-default" href="/system/offers/show?id='.(int)$id.'">Zurück zum Angebot</a></p>';
            page_end();
            exit;
        }
    }
}
