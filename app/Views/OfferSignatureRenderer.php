<?php
declare(strict_types=1);

namespace App\Views;

use DOMDocument;
use DOMXPath;
use Throwable;

final class OfferSignatureRenderer
{
    public static function textFontSize(): float {
        // v1301: Signaturtexte im PDF muessen die normale Angebots-Schriftgroesse verwenden.
        // Die Unterschrift-Grafik bleibt separat ueber signature_height_mm steuerbar.
        return \App\Services\OfferPdfSettingsService::baseFontSize();
    }

    public static function graphicHeightMm(?array $contact): float {
        $height = isset($contact['signature_height_mm']) ? (float)$contact['signature_height_mm'] : 0.0;
        if ($height <= 0 && isset($contact['signature_height_px'])) {
            // Fallback für ältere Installationen: ca. 96 dpi → 1 px = 0,264583 mm
            $height = ((float)$contact['signature_height_px']) * 0.264583;
        }
        if ($height <= 0) {
            $height = 8.0;
        }
        return max(4.0, min(50.0, $height));
    }

    public static function graphicOffsetMm(?array $contact): float {
        $offset = isset($contact['signature_offset_y_mm']) ? (float)$contact['signature_offset_y_mm'] : 0.0;
        if ($offset < 0) { $offset = 0.0; }
        return max(0.0, min(30.0, $offset));
    }

    public static function graphicHeightPx(?array $contact): int {
        // Nur für Admin-Vorschauen im Browser. PDF verwendet Millimeter.
        $mm = self::graphicHeightMm($contact);
        return max(16, min(220, (int)round($mm * 3.7795275591)));
    }

    public static function plain(?int $offerId = null): string {
        $contacts = array_column(\App\Services\OfferSignatureService::visibleContacts($offerId), 'contact');
        if (!$contacts) {
            return "Mit freundlichen Grüßen";
        }

        $lines = ['Mit freundlichen Grüßen'];
        foreach ($contacts as $index => $contact) {
            if ($index > 0) { $lines[] = ''; }
            foreach (self::displayLines($contact) as $line) {
                $lines[] = $line;
            }
        }
        return implode("\n", $lines);
    }

    public static function plainForRole(?int $offerId, string $role, bool $withGreeting, ?int $userId): string {
        if (!in_array($role, ['processor', 'sales'], true)) {
            return '';
        }
        $contact = \App\Services\OfferSignatureService::contactForRole($offerId, $role, $userId);
        if (!$contact) {
            return '';
        }

        $lines = [];
        if ($withGreeting) {
            $lines[] = 'Mit freundlichen Grüßen';
        }
        foreach (self::displayLines($contact) as $line) {
            $line = trim((string)$line);
            if ($line !== '') { $lines[] = $line; }
        }
        return implode("\n", $lines);
    }

    public static function htmlForRole(?int $offerId, string $role, bool $withGreeting, ?int $userId, bool $withFunction = true): string {
        if (!in_array($role, ['processor', 'sales'], true)) {
            return '';
        }
        $contact = \App\Services\OfferSignatureService::contactForRole($offerId, $role, $userId);
        if (!$contact) {
            return '';
        }

        $graphicHeightMm = \App\Services\StoredAssetService::contact($contact, 'signature_svg_path') ? self::graphicHeightMm($contact) : 0.0;
        $offsetMm = \App\Services\StoredAssetService::contact($contact, 'signature_svg_path') ? self::graphicOffsetMm($contact) : 0.0;
        $reservedGraphicHeightMm = min(80.0, max(0.0, $graphicHeightMm + $offsetMm));

        $graphicHtml = $graphicHeightMm > 0 ? self::graphicHtml($contact, $reservedGraphicHeightMm) : '';
        $textHtml = self::textHtml($contact, $withFunction);
        return (new ViewRenderer())->render('offers/signature/role', compact('withGreeting','graphicHeightMm','reservedGraphicHeightMm','graphicHtml','textHtml'));
    }

    public static function html(?int $offerId = null, bool $withFunction = true): string {
        $contacts = \App\Services\OfferSignatureService::visibleContacts($offerId);
        $data = compact('contacts');
        if (count($contacts) >= 2) {
            $left = $contacts[0]['contact'];
            $right = $contacts[1]['contact'];
            $leftGraphicHeightMm = \App\Services\StoredAssetService::contact($left, 'signature_svg_path') ? self::graphicHeightMm($left) : 0.0;
            $rightGraphicHeightMm = \App\Services\StoredAssetService::contact($right, 'signature_svg_path') ? self::graphicHeightMm($right) : 0.0;
            $leftOffsetMm = \App\Services\StoredAssetService::contact($left, 'signature_svg_path') ? self::graphicOffsetMm($left) : 0.0;
            $rightOffsetMm = \App\Services\StoredAssetService::contact($right, 'signature_svg_path') ? self::graphicOffsetMm($right) : 0.0;
            // v197: Die gemeinsame Grafikbox muss den Offset aufnehmen, ohne die Bildhoehe zu veraendern.
            // Reserviert wird daher max(Grafikhoehe + Offset). Das Bild selbst bleibt exakt signature_height_mm.
            $reservedGraphicHeightMm = min(80.0, max(
                0.0,
                $leftGraphicHeightMm + $leftOffsetMm,
                $rightGraphicHeightMm + $rightOffsetMm
            ));

            $leftGraphicHtml = self::graphicHtml($left, $reservedGraphicHeightMm);
            $rightGraphicHtml = self::graphicHtml($right, $reservedGraphicHeightMm);
            $leftTextHtml = self::textHtml($left, $withFunction);
            $rightTextHtml = self::textHtml($right, $withFunction);
            $data += compact('reservedGraphicHeightMm','leftGraphicHtml','rightGraphicHtml','leftTextHtml','rightTextHtml');
        } elseif ($contacts) {
            $contact = $contacts[0]['contact'];
            $graphicHeightMm = \App\Services\StoredAssetService::contact($contact, 'signature_svg_path') ? self::graphicHeightMm($contact) : 0.0;
            $offsetSingleMm = \App\Services\StoredAssetService::contact($contact, 'signature_svg_path') ? self::graphicOffsetMm($contact) : 0.0;
            $reservedSingleGraphicHeightMm = min(80.0, max(0.0, $graphicHeightMm + $offsetSingleMm));
            $singleGraphicHtml = $graphicHeightMm > 0 ? self::graphicHtml($contact, $reservedSingleGraphicHeightMm) : '';
            $singleTextHtml = self::textHtml($contact, $withFunction);
            $data += compact('graphicHeightMm','reservedSingleGraphicHeightMm','singleGraphicHtml','singleTextHtml');
        }
        return (new ViewRenderer())->render('offers/signature/combined', $data);
    }

    public static function displayLines(?array $contact): array {
        if (!$contact) { return []; }

        // Nur die eigentliche Angebots-Signatur darf die vollständige gespeicherte Signatur verwenden.
        // Damit bleibt der Ansprechpartner-Baustein kompakt, während Seite 2 weiterhin die gepflegte Signatur ausgeben kann.
        $custom = trim(\App\Services\OfferSignatureService::effectiveContactPlain($contact));
        if ($custom !== '') {
            $rawLines = preg_split('/\R/u', $custom) ?: [];
            $lines = [];
            foreach ($rawLines as $rawLine) {
                $line = \App\Views\OfferContactRenderer::normalizeDisplayLine((string)$rawLine);
                if ($line === '') {
                    if ($lines && end($lines) !== '') { $lines[] = ''; }
                    continue;
                }
                if (!$lines && preg_match('/^Mit\s+freundlichen\s+Gr(?:ü|ue)ßen\s*,?$/iu', $line)) {
                    // Die Grußformel wird von self::html() separat gesetzt.
                    continue;
                }
                $lines[] = $line;
            }
            while ($lines && $lines[0] === '') { array_shift($lines); }
            while ($lines && end($lines) === '') { array_pop($lines); }
            if ($lines) { return $lines; }
        }

        return \App\Views\OfferContactRenderer::displayLines($contact);
    }

    public static function graphicHtml(?array $contact, float $reservedGraphicHeightMm): string {
        // v197: mPDF-sichere Offset-Logik ohne CSS-position und ohne Bildskalierung.
        // Die Grafik bekommt exakt height=signature_height_mm. Der Offset wird als
        // fester unterer Innenraum innerhalb einer konstanten Grafikbox umgesetzt.
        // Berechnung: oben = reserviert - Grafikhoehe - Offset, dann Bild, dann Offset.
        // Dadurch wandert das Bild nach oben, seine Hoehe bleibt unveraendert.
        $sigFile = \App\Services\StoredAssetService::contact($contact, 'signature_svg_path');
        $graphicHeightMm = $sigFile ? self::graphicHeightMm($contact) : 0.0;
        if (!$sigFile || $graphicHeightMm <= 0) {
            return '&nbsp;';
        }

        $graphicHeightMm = min(50.0, max(0.0, $graphicHeightMm));
        $offsetMm = min(30.0, max(0.0, self::graphicOffsetMm($contact)));
        $reservedGraphicHeightMm = max($graphicHeightMm + $offsetMm, (float)$reservedGraphicHeightMm);
        $topSpacerMm = max(0.0, $reservedGraphicHeightMm - $graphicHeightMm - $offsetMm);
        $src = htmlspecialchars($sigFile, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        return (new ViewRenderer())->render('offers/signature/graphic', compact('reservedGraphicHeightMm','topSpacerMm','src','graphicHeightMm','offsetMm'));
    }

    public static function textHtml(?array $contact, bool $withFunction = true): string {
        $lines = self::displayLines($contact);
        // Angebotsweise PDF-Auswahl: Zeile mit genau der hinterlegten Funktion entfällt.
        if (!$withFunction) { $lines = \App\Services\OfferContactFunctionPdfService::stripFunctionLines($lines, $contact); }
        if (!$lines) { return ''; }
        $signatureTextFontSize = self::textFontSize();
        $safe = array_map(fn($line) => htmlspecialchars((string)$line, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), $lines);
        $textStyle = 'font-size:'.number_format($signatureTextFontSize, 2, '.', '').'pt;line-height:1.28;color:#111429;font-weight:normal;margin:0;padding:0;text-indent:0;';
        return (new ViewRenderer())->render('offers/signature/text', compact('textStyle','safe'));
    }

    public static function contactHtml(?array $contact, string $label, bool $includeSignature = true, ?float $reservedSignatureHeightMm = null): string {
        $lines = \App\Views\OfferContactRenderer::displayLines($contact);
        if (!$lines) { return ''; }

        // Die Ansprechpartner-Signatur besteht bewusst aus zwei strikt getrennten Ebenen:
        // 1) Grafik-Ebene: signature_height_mm skaliert NUR das SVG-/Bild der Unterschrift, max. 50 mm.
        // 2) Text-Ebene: Name/Funktion/E-Mail/Telefon verwenden immer die normale PDF-Grundschrift.
        // Dadurch kann eine Unterschrift optisch größer/kleiner sein, ohne die Schriftgröße der Signaturdaten zu verändern.
        $signatureTextFontSize = self::textFontSize();

        $sigFile = $includeSignature ? \App\Services\StoredAssetService::contact($contact, 'signature_svg_path') : null;
        $graphicHeightMm = $sigFile ? self::graphicHeightMm($contact) : 0.0;
        $reservedHeightMm = max(0.0, (float)($reservedSignatureHeightMm ?? 0.0), $graphicHeightMm);

        $safe = array_map(fn($line) => htmlspecialchars((string)$line, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), $lines);
        $contactHtml = implode('<br>', $safe);
        $textStyle = 'font-size:'.number_format($signatureTextFontSize, 2, '.', '').'pt;line-height:1.28;color:#111429;font-weight:normal;';

        return (new ViewRenderer())->render('offers/signature/contact', compact('label','includeSignature','sigFile','graphicHeightMm','reservedHeightMm','signatureTextFontSize','contactHtml','textStyle'));
    }

    /**
     * Trennt den obersten Unterschriftenblock aus gerendertem Einleitungs-HTML.
     * In der kombinierten Deckblattvariante wird er anschließend fest auf Seite 1
     * positioniert, damit mPDF ihn wegen page-break-inside:avoid nicht geschlossen
     * auf die Folgeseite verschiebt.
     *
     * @return array{0:string,1:string} Einleitungs-HTML ohne Signatur, Signatur-HTML
     */
    public static function detachHtml(string $html): array {
        if (trim($html) === '' || !class_exists(DOMDocument::class) || !class_exists(DOMXPath::class)) {
            return [$html, ''];
        }

        $previousLibxmlState = libxml_use_internal_errors(true);
        try {
            $document = new DOMDocument('1.0', 'UTF-8');
            $loaded = $document->loadHTML(
                '<?xml encoding="UTF-8"><html><body><div id="wenzel-pdf-intro-root">'.$html.'</div></body></html>',
                LIBXML_HTML_NODEFDTD
            );
            if (!$loaded) { return [$html, '']; }

            $xpath = new DOMXPath($document);
            $root = $xpath->query('//*[@id="wenzel-pdf-intro-root"]')->item(0);
            if (!$root) { return [$html, '']; }

            $matches = $xpath->query(
                '//*[@id="wenzel-pdf-intro-root"]//*[contains(concat(" ", normalize-space(@class), " "), " offer-signature ") and not(ancestor::*[contains(concat(" ", normalize-space(@class), " "), " offer-signature ")])]'
            );
            if (!$matches || $matches->length === 0) { return [$html, '']; }

            // DOMNodeList ist live; deshalb vor dem Entfernen in ein Array kopieren.
            $signatureNodes = [];
            foreach ($matches as $match) { $signatureNodes[] = $match; }
            $signatureHtml = '';
            foreach ($signatureNodes as $signatureNode) {
                $signatureHtml .= $document->saveHTML($signatureNode);
                $signatureNode->parentNode?->removeChild($signatureNode);
            }

            $introHtml = '';
            foreach ($root->childNodes as $childNode) {
                $introHtml .= $document->saveHTML($childNode);
            }
            return [$introHtml, $signatureHtml];
        } catch (Throwable $e) {
            error_log('Offer PDF signature detach failed: '.$e->getMessage());
            return [$html, ''];
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousLibxmlState);
        }
    }
}
