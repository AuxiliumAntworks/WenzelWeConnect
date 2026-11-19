<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;

final class OfferPdfGenerationService
{
    public static function render(PDO $pdo, array $offer, array $rows, array $settings, ?string $letterheadPath, ?int $userId): string {
        // Textvariablen werden je Angebot/Benutzer nur einmal pro PDF aufgelöst statt pro Textbaustein.
        return OfferTextVariableService::withRenderCache(static fn(): string => self::renderDocument($pdo, $offer, $rows, $settings, $letterheadPath, $userId));
    }

    private static function renderDocument(PDO $pdo, array $offer, array $rows, array $settings, ?string $letterheadPath, ?int $userId): string {
        $stageAt = microtime(true);
        $offer = OfferPdfDataService::recipientOffer($pdo, $offer);
        $settings['intro_layout'] = OfferPdfIntroLayout::forOffer($pdo, $offer);
        $settings['cover_intro_mode'] = OfferPdfTemplateLayout::forOffer($pdo, $offer);
        $settings['cover_layout'] = OfferPdfCoverLayout::forOffer($pdo, $offer);
        $settings['cover_company_lines'] = OfferPdfCoverArrangement::companyLines(OfferPdfCoverArrangement::companyForOffer($pdo, $offer, $settings['cover_layout']));
        $settings['block_lines_all']=true;
        $settings['block_lines_subheadings_only']=true;
        if (($settings['cover_layout']['metadata_line_style']??'legacy')!=='legacy'||($settings['cover_layout']['block_line_style']??'02')!=='legacy') $settings['line_styles']=PdfLineStyleService::forOffer($pdo,$offer);
        $settings['pdf_template_kind'] = OfferPdfTemplateLayout::kindForOffer($pdo, $offer);
        $settings['intro_payment_terms'] = OfferPdfIntroPayment::forOffer($pdo, $offer, $settings['intro_layout'], $settings['pdf_template_kind']);
        $settings['validity_revocation_row'] = OfferValidityRevocation::pdfRow($pdo, $offer, $settings['pdf_template_kind']);
        $stageAt = self::debugStage((int)($offer['id'] ?? 0), 'recipient', $stageAt);
        $rows['blocks'] = OfferPdfContactVisibility::blocks($rows['blocks'] ?? [], OfferPdfContactVisibility::forOffer($pdo, $offer));
        $rows = OfferPdfPresentationService::prepareRows($pdo, $rows, (int)($offer['id'] ?? 0));
        $rows = OfferPdfCompanySection::rows($rows, OfferPdfCompanySection::forOffer($pdo, $offer));
        self::debugStage((int)($offer['id'] ?? 0), 'presentation', $stageAt);
        $renderStartedAt = microtime(true);
        self::debugLog('PDF render start offer '.(int)($offer['id'] ?? 0).'; blocks='.count((array)($rows['blocks'] ?? [])).'; freight='.count((array)($rows['freight'] ?? [])));
        $marginLeft = (float)($settings['margin_left'] ?? 15);
        $marginRight = (float)($settings['margin_right'] ?? 15);
        $marginTop = (float)($settings['margin_top'] ?? 20);
        $marginBottom = (float)($settings['margin_bottom'] ?? 20);
        $fontFamily = (string)($settings['font_family'] ?? 'Helvetica');
        $fontSizeBase = (float)($settings['font_size_base'] ?? 10);
        $pageHeading = OfferPdfPageHeading::forOffer($pdo, $offer, $settings['cover_layout'], (float)($settings['font_size_heading'] ?? 16));
        if ($pageHeading !== null) {
            $marginTop = OfferPdfPageHeading::contentTopMm($pageHeading, $marginTop);
            $settings['margin_top'] = $marginTop;
            $settings['repeat_page_heading'] = true;
            if (OfferPdfPageHeading::skipsFirstPage($pageHeading)) $settings['page_heading_deferred'] = true;
        }

        // Komplexe Angebote mit vielen Bausteinen/Tabellen duerfen nicht an der Standard-30s-Grenze abbrechen.
        // Die HTML-Segmentierung unten reduziert die Last; das erweiterte Limit ist ein zusaetzlicher Schutz.
        if (function_exists('set_time_limit')) { @set_time_limit(120); }
        @ini_set('pcre.backtrack_limit', '10000000');
        @ini_set('pcre.recursion_limit', '10000000');

        $mpdf = new \Mpdf\Mpdf([
            'mode' => 'utf-8',
            'format' => 'A4',
            'margin_left' => $marginLeft,
            'margin_right' => $marginRight,
            'margin_top' => $marginTop,
            'margin_header' => $pageHeading['top_mm'] ?? 9,
            'margin_bottom' => $marginBottom,
            'default_font' => $fontFamily ?: 'Helvetica',
            'default_font_size' => $fontSizeBase,
            // v1434: Tabellen werden im schnellen mPDF-Modus gerendert. simpleTables reduziert
            // komplexe Border-Berechnungen erheblich; packTableData bleibt aus, weil das
            // Binär-Packen die Laufzeit erhöht. Die HTML-Segmente enden ausschließlich
            // zwischen vollständig geschlossenen Blöcken und niemals innerhalb einer Tabelle.
            'simpleTables' => true,
            'packTableData' => false,
            'useSubstitutions' => false,
        ]);

        // Keine wiederholten Tabellen-Shrink-Durchläufe am Seitenende. Große Tabellenbausteine
        // werden nicht mehr mit page-break-inside:avoid umschlossen und dürfen regulär umbrechen.
        $mpdf->shrink_tables_to_fit = 1;
        $mpdf->use_kwt = false;
        self::debugLog('PDF mPDF initialized offer '.(int)($offer['id'] ?? 0).': '.number_format(microtime(true) - $renderStartedAt, 3, '.', '').'s');

        $templateLetterhead = (!empty($settings['template_letterhead']) && ($settings['use_letterhead'] ?? true))
            ? (new OfferTemplateLetterheadService($pdo))->capture($offer) : null;
        if ($templateLetterhead !== null) {
            $stream = \setasign\Fpdi\PdfParser\StreamReader::createByString(base64_decode($templateLetterhead['content_base64'], true));
            $mpdf->setSourceFile($stream);$mpdf->importPage(1);$mpdf->SetDocTemplate($stream, true);
        }
        if ($templateLetterhead === null && $letterheadPath && is_file($letterheadPath)) {
            $templateStartedAt = microtime(true);
            try {
                // SetDocTemplate defers parsing until WriteHTML/AddPage. Validate
                // the first page now so an unreadable background uses this fallback.
                $mpdf->setSourceFile($letterheadPath);
                $mpdf->importPage(1);
                $mpdf->SetDocTemplate($letterheadPath, true);
                self::debugLog('PDF letterhead ready offer '.(int)($offer['id'] ?? 0).': '.number_format(microtime(true) - $templateStartedAt, 3, '.', '').'s');
            } catch (Throwable $templateError) {
                error_log('PDF letterhead skipped offer '.(int)($offer['id'] ?? 0).': '.$templateError->getMessage());
                // Wenn das Briefpapier-PDF nicht als Template importiert werden kann,
                // wird dennoch ein PDF ohne Hintergrund erzeugt.
            }
        }

        $footerHtml = \App\Views\OfferPdfDocumentRenderer::footerHtml($offer);
        if ($footerHtml !== '') {
            $mpdf->setAutoBottomMargin = 'stretch';
            $mpdf->SetHTMLFooter($footerHtml);
        }
        if ($pageHeading !== null && OfferPdfPageHeading::skipsFirstPage($pageHeading)) {
            // Cover-only arrangement: the cover switches this named heading on for the following pages.
            $mpdf->DefHTMLHeaderByName(OfferPdfPageHeading::DEFERRED_HEADER_NAME, OfferPdfPageHeading::html($pageHeading, $marginLeft));
        } elseif ($pageHeading !== null) {
            $mpdf->SetHTMLHeader(OfferPdfPageHeading::html($pageHeading, $marginLeft));
        }

        $settings['freight_matrix_spacing'] = FreightMatrixPdfSpacingService::settingsForOffer($offer);
        foreach ((array)($rows['blocks'] ?? []) as $interleafCandidate) {
            // Vorlagenwert nur laden, wenn das Angebot ein Zwischenblatt enthält.
            if (OfferBlockEditorRegistry::isInterleaf((array)$interleafCandidate)) { $settings['interleaf_title_size'] = OfferPdfInterleafLayout::forOffer($pdo, $offer); break; }
        }
        $css = \App\Views\OfferPdfDocumentRenderer::styles($settings, $offer);
        $body = \App\Views\OfferPdfDocumentRenderer::bodyHtml($offer, $rows, $settings, $userId);
        $loadSecuringHtml = OfferPdfDataService::loadSecuringHtml($pdo, $offer);
        $html = \App\Views\OfferPdfDocumentRenderer::documentHtml($css, $body, $loadSecuringHtml, trim((string)($settings['append_signature_html'] ?? '')));
        $htmlBuiltAt = microtime(true);
        self::debugLog('PDF HTML ready offer '.(int)($offer['id'] ?? 0).': '.number_format($htmlBuiltAt - $renderStartedAt, 3, '.', '').'s; html='.strlen($html).' bytes; blocks='.count((array)($rows['blocks'] ?? [])).'; freight='.count((array)($rows['freight'] ?? [])));

        OfferPdfCompanyGraphics::register($mpdf, (array)($rows['_contactPresentation']['company']['graphics'] ?? []), $html);
        $binary = self::writeHtmlSafely($mpdf, $html, static fn() => AddressMapPdfService::appendToOffer($pdo, $mpdf, (int)$offer['id']));
        $renderSeconds = microtime(true) - $renderStartedAt;
        if ($renderSeconds >= 8.0) {
            self::debugLog('PDF render slow offer '.(int)($offer['id'] ?? 0).': '.number_format($renderSeconds, 3, '.', '').'s; html='.strlen($html).' bytes; blocks='.count((array)($rows['blocks'] ?? [])).'; freight='.count((array)($rows['freight'] ?? [])));
        }
        return $binary;
    }

    public static function writeHtmlSegmented(object $mpdf, string $html): void {
        $html = \App\Views\OfferContentRenderer::normalizePageBreakHtml($html);
        $css = \App\Views\OfferContentRenderer::extractHtmlCss($html);
        $body = \App\Views\OfferContentRenderer::extractHtmlBody($html);

        if ($css !== '') {
            $mpdf->WriteHTML($css, \Mpdf\HTMLParserMode::HEADER_CSS);
        }

        // Nur am internen Pagebreak-Marker splitten. Text vor dem Marker bleibt exakt im vorherigen Segment.
        // Nicht trimmen, bevor geschrieben wird: fuehrende/nachlaufende Inline-Inhalte duerfen nicht verloren gehen.
        $segments = preg_split(\App\Views\OfferContentRenderer::pageBreakPattern(), $body);
        if (!is_array($segments)) { $segments = [$body]; }

        $wroteAny = false;
        foreach ($segments as $idx => $segmentRaw) {
            $segment = (string)$segmentRaw;
            if ($idx > 0 && $wroteAny) {
                $mpdf->AddPage();
            }
            if (trim($segment) === '') { continue; }
            // Keine vollstaendigen html/head/body-Tags in Teilsegmente geben.
            $segment = preg_replace('/<\/?(?:html|head|body)\b[^>]*>/iu', '', $segment) ?? $segment;
            // Falls Alt-Tags trotzdem bis hierher gelangen, keinesfalls an mPDF senden.
            $segment = preg_replace('/<pagebreak\s*\/?>/iu', '', $segment) ?? $segment;
            $segment = str_replace(trim(\App\Views\OfferContentRenderer::pageBreakHtml()), '', $segment);
            if (trim($segment) === '') { continue; }
            $segmentStartedAt = microtime(true);
            self::debugLog('PDF WriteHTML segment start: index='.(int)$idx.'; bytes='.strlen($segment));
            $mpdf->WriteHTML($segment, \Mpdf\HTMLParserMode::HTML_BODY);
            $segmentSeconds = microtime(true) - $segmentStartedAt;
            self::debugLog('PDF WriteHTML segment done: index='.(int)$idx.'; '.number_format($segmentSeconds, 3, '.', '').'s; pages='.(int)($mpdf->page ?? 0));
            $wroteAny = true;
        }

        if (!$wroteAny) {
            $mpdf->WriteHTML('<p></p>', \Mpdf\HTMLParserMode::HTML_BODY);
        }
    }

    public static function writeHtmlSafely(object $mpdf, string $html, ?callable $afterBody = null): string {
        // Seitenumbrüche werden segmentiert und per AddPage() ausgeführt. Ab v1433 werden
        // mPDF-Kernwarnungen nicht mehr unterdrückt: die Tabellenursache wird beseitigt,
        // damit echte Fehler sichtbar bleiben und nicht bis zum FastCGI-Timeout weiterlaufen.
        set_error_handler(static function (int $severity, string $message, string $file = '', int $line = 0): bool {
            $normalizedFile = str_replace('\\', '/', $file);
            $isMpdfBlockTagWarning = (bool)preg_match('/Undefined array key/i', $message)
                && str_contains($normalizedFile, '/mpdf/mpdf/src/Tag/BlockTag.php');
            if ($isMpdfBlockTagWarning && in_array($severity, [E_WARNING, E_NOTICE, E_USER_WARNING, E_USER_NOTICE], true)) {
                return true;
            }
            return false;
        });
        try {
            self::writeHtmlSegmented($mpdf, $html);
            if ($afterBody !== null) { $afterBody(); }
            $outputStartedAt = microtime(true);
            self::debugLog('PDF Output start: pages='.(int)($mpdf->page ?? 0));
            $binary = (string)$mpdf->Output('', 'S');
            self::debugLog('PDF Output done: '.number_format(microtime(true) - $outputStartedAt, 3, '.', '').'s; bytes='.strlen($binary));
            return $binary;
        } finally {
            restore_error_handler();
        }
    }

    /** Diagnose: Dauer eines Vorbereitungsschritts protokollieren; liefert den neuen Startzeitpunkt. */
    public static function debugStage(int $offerId, string $stage, float $since): float {
        $now = microtime(true);
        self::debugLog('PDF prepare offer '.$offerId.': '.$stage.' '.number_format($now - $since, 3, '.', '').'s');
        return $now;
    }

    public static function debugLog(string $message): void {
        if (OfferPdfSettingsService::debugLoggingEnabled()) {
            error_log($message);
        }
    }
}
