<?php
declare(strict_types=1);

namespace App\Views;

final class OfferContentRenderer
{
    public static function pageBreakToken(): string {
        return '__WENZEL_PDF_PAGEBREAK__';
    }

    public static function pageBreakHtml(): string {
        // Interner Marker fuer manuelle PDF-Seitenumbrueche.
        // Wichtig: Der Marker wird vor mPDF in echte AddPage()-Aufrufe umgesetzt und
        // wird daher nie als HTML-Tag an mPDF uebergeben. Dadurch bleiben Inhalte vor
        // dem Umbruch erhalten und mPDF muss keine Pagebreak-Tags innerhalb von Blocks layouten.
        return "\n<!--WENZEL_PDF_PAGEBREAK-->\n";
    }

    public static function pageBreakPattern(): string {
        return '/(?:<!--\s*WENZEL_PDF_PAGEBREAK\s*-->|<pagebreak\s*\/?>)/iu';
    }

    public static function normalizePageBreakHtml(string $html): string {
        if ($html === '') { return ''; }

        $pageBreak = self::pageBreakHtml();

        // Alte/hardcodierte Seitenumbrueche aus frueheren Paketstaenden vereinheitlichen.
        // Ziel: Vor mPDF bleibt nur der neutrale HTML-Kommentar-Marker uebrig.
        // <pagebreak /> selbst wird nicht mehr an mPDF weitergegeben, sondern in AddPage() umgesetzt.
        $html = preg_replace('/<div\b[^>]*class=(?:"[^"]*\bpagebreak\b[^"]*"|\'[^\']*\bpagebreak\b[^\']*\')[^>]*>\s*<\/div>/iu', $pageBreak, $html) ?? $html;
        $html = preg_replace('/<div\b[^>]*style=(?:"[^"]*page-break-before\s*:\s*always[^"]*"|\'[^\']*page-break-before\s*:\s*always[^\']*\')[^>]*>\s*<\/div>/iu', $pageBreak, $html) ?? $html;
        $html = preg_replace('/<pagebreak\s*\/?>/iu', $pageBreak, $html) ?? $html;

        // Wenn der Marker allein in einem Absatz steht, wird der Absatz entfernt.
        // Text vor/nach dem Marker darf dabei nicht erfasst werden.
        $markerQuoted = preg_quote(trim($pageBreak), '/');
        $html = preg_replace('/<p\b[^>]*>\s*'.$markerQuoted.'\s*<\/p>/iu', $pageBreak, $html) ?? $html;

        // Mehrere unmittelbar folgende Seitenumbrueche auf einen reduzieren.
        $html = preg_replace('/(?:\s*'.preg_quote(trim($pageBreak), '/').'\s*){2,}/iu', $pageBreak, $html) ?? $html;
        return $html;
    }

    public static function wrapHtmlBlock(string $innerHtml, string $className, string $style = ''): string {
        $innerHtml = trim($innerHtml);
        if ($innerHtml === '') { return ''; }
        $pageBreak = self::pageBreakHtml();
        $styleAttr = trim($style) !== '' ? ' style="'.htmlspecialchars($style, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'"' : '';
        $classAttr = trim($className) !== '' ? ' class="'.htmlspecialchars($className, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'"' : '';

        $normalizedInner = self::normalizePageBreakHtml($innerHtml);
        if (!preg_match(self::pageBreakPattern(), $normalizedInner) && strpos($normalizedInner, trim($pageBreak)) === false) {
            return '<div'.$classAttr.$styleAttr.'>'.$normalizedInner.'</div>';
        }

        // Pagebreaks duerfen nicht innerhalb eines umschliessenden DIV/P-Blocks an mPDF gehen.
        // Deshalb Inhalt am internen Marker teilen und den Wrapper je Segment neu oeffnen.
        $parts = preg_split(self::pageBreakPattern(), $normalizedInner);
        if (!is_array($parts)) {
            $parts = explode(trim($pageBreak), $normalizedInner);
        }
        $out = '';
        $lastIndex = count($parts) - 1;
        foreach ($parts as $idx => $part) {
            $partTrimmed = trim((string)$part);
            if ($partTrimmed !== '') {
                $out .= '<div'.$classAttr.$styleAttr.'>'.$partTrimmed.'</div>';
            }
            if ($idx < $lastIndex) { $out .= $pageBreak; }
        }
        return $out;
    }

    public static function extractHtmlBody(string $html): string {
        if (preg_match('/<body\b[^>]*>(.*)<\/body>/isu', $html, $m)) {
            return (string)$m[1];
        }
        return $html;
    }

    public static function extractHtmlCss(string $html): string {
        $css = '';
        if (preg_match_all('/<style\b[^>]*>(.*?)<\/style>/isu', $html, $matches)) {
            foreach ($matches[1] as $style) { $css .= "\n".(string)$style; }
        }
        return trim($css);
    }

    public static function pageBreakPlaceholders(): array {
        $standardPlaceholders = [
            '{pdf.pagebreak}',
            '{pdf_pagebreak}',
            '{pagebreak}',
            '{page_break}',
            '{seitenumbruch}',
            '{pdf_seitenumbruch}',
            '{pdf.seitenumbruch}',
        ];
        return array_keys(\App\Services\OfferTextVariableService::withBraceAliases(array_fill_keys($standardPlaceholders, true)));
    }

    public static function markPageBreakPlaceholders(string $text): string {
        return str_replace(self::pageBreakPlaceholders(), self::pageBreakToken(), $text);
    }

    public static function applyPageBreakTokensToHtml(string $html): string {
        $token = self::pageBreakToken();
        if ($html === '' || strpos($html, $token) === false) {
            return $html;
        }

        // Der sichtbare HTML-Output bekommt nur einen neutralen Marker.
        // Die eigentliche neue Seite entsteht spaeter zentral per mPDF::AddPage().
        $pageBreak = self::pageBreakHtml();
        $tokenQuoted = preg_quote($token, '/');

        // Sicherster Fall: Der Platzhalter steht in einem Editor.js-Absatz.
        // Der Absatz wird sauber geteilt: Text vor dem Platzhalter bleibt vor dem Seitenumbruch,
        // Text danach bleibt danach. Keine rohen schließenden/öffnenden P-Tags injizieren.
        $html = preg_replace_callback('/<p\b([^>]*)>(.*?)<\/p>/isu', static function (array $m) use ($tokenQuoted, $pageBreak): string {
            $attrs = (string)($m[1] ?? '');
            $body = (string)($m[2] ?? '');
            if (strpos($body, self::pageBreakToken()) === false) {
                return $m[0];
            }

            // <br> direkt rund um den Platzhalter entfernen, aber keinen normalen Text konsumieren.
            // Kein "\s*...\s*" um den gesamten Ausdruck: Das hat in Grenzfällen Nachbartext
            // rund um den Umbruch zu aggressiv berührt.
            $body = preg_replace('/(?:<br\s*\/?\s*>\s*)*'.$tokenQuoted.'(?:\s*<br\s*\/?\s*>)*?/iu', self::pageBreakToken(), $body) ?? $body;

            $parts = explode(self::pageBreakToken(), $body);
            $out = '';
            $lastIndex = count($parts) - 1;
            foreach ($parts as $idx => $part) {
                $part = preg_replace('/^(?:\s*<br\s*\/?\s*>)+/iu', '', (string)$part) ?? (string)$part;
                $part = preg_replace('/(?:<br\s*\/?\s*>\s*)+$/iu', '', $part) ?? $part;
                $part = trim($part);
                if ($part !== '') {
                    $out .= '<p'.$attrs.'>'.$part.'</p>';
                }
                if ($idx < $lastIndex) {
                    $out .= $pageBreak;
                }
            }
            return $out;
        }, $html) ?? $html;

        // Standalone-/Altfall: Platzhalter außerhalb eines Absatzes wird ersetzt, ohne Nachbartext zu entfernen.
        $html = str_replace($token, $pageBreak, $html);

        // Defensives Aufräumen gegen mPDF-Warnings durch leere Absätze/Blocks rund um Seitenumbrüche.
        $html = preg_replace('/<p\b[^>]*>\s*<\/p>/iu', '', $html) ?? $html;
        $html = preg_replace('/<div\b[^>]*>\s*<\/div>/iu', '', $html) ?? $html;
        return self::normalizePageBreakHtml($html);
    }

    public static function removePageBreakTokensFromPlain(string $text): string {
        $token = self::pageBreakToken();
        if ($text === '') {
            return '';
        }
        $text = str_replace(self::pageBreakPlaceholders(), $token, $text);
        $text = str_replace($token, "\n\n", $text);
        $text = preg_replace("/\n{3,}/", "\n\n", $text) ?? $text;
        return trim($text);
    }

    public static function htmlForPdf(string $content, array $offer, int $offerId, ?float $unorderedListIconSizeMm, ?float $unorderedListFontSizePt, ?int $userId): string {
        $content = trim($content);
        if ($content === '') {
            return '';
        }

        $content = self::withoutDeselectedFunctionVariables($content, $offer, $offerId);
        [$content, $contactColumnMarker] = OfferMiniTableRenderer::prepareContactColumns($content);
        [$content, $signatureImages] = \App\Services\OfferSignatureImageVariable::prepare($content,
            static fn(string $role): string => \App\Services\OfferSignatureImageVariable::source($offerId, $userId, $role));
        $content = self::markPageBreakPlaceholders($content);

        $signatureTokens = [
            '__WENZEL_SIGNATURE_HTML__' => ['{{wenzel_signature}}', '{{wenzel_signatur}}', '{wenzel.signature}'],
            '__WENZEL_SIGNATURE_PROCESSOR_HTML__' => ['{{wenzel_signatur_innendienst}}', '{{wenzel_innendienst_signatur}}', '{{wenzel_signature_processor}}', '{{wenzel.signatur.innendienst}}', '{{wenzel.innendienst.signatur}}', '{wenzel.signatur.innendienst}', '{wenzel.innendienst.signatur}', '{wenzel.signature.processor}'],
            '__WENZEL_SIGNATURE_SALES_HTML__' => ['{{wenzel_signatur_aussendienst}}', '{{wenzel_aussendienst_signatur}}', '{{wenzel_signature_sales}}', '{{wenzel.signatur.aussendienst}}', '{{wenzel.aussendienst.signatur}}', '{wenzel.signatur.aussendienst}', '{wenzel.aussendienst.signatur}', '{wenzel.signature.sales}'],
        ];
        foreach ($signatureTokens as $tokenKey => $tokenPlaceholders) {
            $tokenMap = array_fill_keys($tokenPlaceholders, $tokenKey);
            $content = strtr($content, \App\Services\OfferTextVariableService::withBraceAliases($tokenMap));
        }
        $content = \App\Services\OfferTextVariableService::replace($content, $offer, $offerId, $userId);
        $html = editorjs_html($content, [
            'unordered_list_icon_src' => \App\Services\OfferPdfSettingsService::listIconSource(),
            'unordered_list_icon_size_mm' => $unorderedListIconSizeMm ?? \App\Services\OfferPdfSettingsService::listIconSizeMm(),
            'unordered_list_font_size_pt' => $unorderedListFontSizePt ?? 0,
        ]);
        if ($html === '') {
            return '';
        }

        // Legacy plain text has no paragraph wrapper; use the same mini-table
        // conversion as Editor.js paragraphs while leaving other text unchanged.
        if (!editorjs_is_json($content) && str_contains($html, '|')) {
            $html = '<p>'.$html.'</p>';
        }
        $html = self::applyPageBreakTokensToHtml($html);
        $html = OfferMiniTableRenderer::html($html, $contactColumnMarker);

        $signatureWithFunction = !str_contains($html, '__WENZEL_SIGNATURE_') || \App\Services\OfferContactFunctionPdfService::fromOffer($offer + ['id' => $offerId])['signature'];
        $signatureHtmlByToken = [
            '__WENZEL_SIGNATURE_HTML__' => \App\Views\OfferSignatureRenderer::html($offerId, $signatureWithFunction),
            '__WENZEL_SIGNATURE_PROCESSOR_HTML__' => \App\Views\OfferSignatureRenderer::htmlForRole($offerId, 'processor', false, $userId, $signatureWithFunction),
            '__WENZEL_SIGNATURE_SALES_HTML__' => \App\Views\OfferSignatureRenderer::htmlForRole($offerId, 'sales', false, $userId, $signatureWithFunction),
        ];
        foreach ($signatureHtmlByToken as $token => $signatureHtml) {
            $html = str_replace('<p>'.$token.'</p>', $signatureHtml, $html);
            $html = str_replace('<p>'.$token.'<br></p>', $signatureHtml, $html);
            $html = str_replace('<p>'.$token.'<br /></p>', $signatureHtml, $html);
            // Editor.js/mPDF kann rund um den Platzhalter Whitespace erzeugen.
            // In diesem Fall muss der gesamte Absatz ersetzt werden, damit kein Absatz-/Texteinzug übrig bleibt.
            $html = preg_replace('/<p[^>]*>\s*'.preg_quote($token, '/').'\s*(?:<br\s*\/?\s*>\s*)?<\/p>/u', $signatureHtml, $html) ?? $html;
            $html = str_replace($token, $signatureHtml, $html);
        }
        $html = self::applyPageBreakTokensToHtml($html);
        return strtr($html, $signatureImages);
    }

    /** Angebotsweise Auswahl „Funktion in der Signatur“ gilt auch für {mandant_innendienst_funktion}/{mandant_aussendienst_funktion} im PDF. */
    private static function withoutDeselectedFunctionVariables(string $content, array $offer, int $offerId): string {
        if (!\App\Services\OfferContactFunctionPdfService::containsFunctionVariable($content)) { return $content; }
        if (\App\Services\OfferContactFunctionPdfService::fromOffer($offer + ['id' => $offerId])['signature']) { return $content; }
        return \App\Services\OfferContactFunctionPdfService::removeFunctionVariables($content);
    }

    public static function plainForPdf(string $content, array $offer, int $offerId, ?int $userId): string {
        $content = trim($content);
        if ($content === '') {
            return '';
        }
        $content = self::withoutDeselectedFunctionVariables($content, $offer, $offerId);
        $content = \App\Services\OfferSignatureImageVariable::plain($content);
        $content = self::markPageBreakPlaceholders($content);
        $plain = self::removePageBreakTokensFromPlain(editorjs_plain_text(\App\Services\OfferTextVariableService::replace($content, $offer, $offerId, $userId)));
        // Steuerzeilen für Tabellenbreiten („[Breiten 30 | 70]“) sind keine Inhalte.
        return trim(preg_replace('/^[ \t]*\[[ \t]*Breiten[ \t]+[^\]\n]*\][ \t]*(?:\r?\n|$)/miu', '', $plain) ?? $plain);
    }

    public static function textAlignStyle(string $align): string {
        $align = \App\Services\OfferTextAlignmentService::normalize($align);
        return match ($align) {
            'justify' => 'text-align:justify;text-justify:inter-word;',
            'center' => 'text-align:center;',
            'right' => 'text-align:right;',
            default => 'text-align:left;',
        };
    }

    public static function textAlignCssValue(string $align): string {
        return match (\App\Services\OfferTextAlignmentService::normalize($align)) {
            'justify' => 'justify',
            'center' => 'center',
            'right' => 'right',
            default => 'left',
        };
    }

    public static function applyTextAlign(string $html, string $align): string {
        $html = trim($html);
        if ($html === '') {
            return '';
        }
        $align = \App\Services\OfferTextAlignmentService::normalize($align);
        $css = self::textAlignStyle($align);
        // v185: mPDF übernimmt text-align nicht in jeder Konstellation zuverlässig vom
        // Wrapper-DIV. Deshalb bekommen Absätze direkt den gewünschten Stil.
        $html = preg_replace('/<p(\s[^>]*)?>/i', '<p$1 style="'.$css.'">', $html) ?? $html;
        // Icon lists use table cells instead of paragraphs. mPDF does not inherit
        // the surrounding block alignment into these cells. Only the generated
        // text-cell marker is eligible; icon cells and price tables stay intact.
        $html = preg_replace_callback('/<td\b[^>]*>/i', static function (array $match) use ($css): string {
            $tag = $match[0];
            if (!preg_match('/\sclass="([^"]*)"/i', $tag, $classes)
                || !in_array('w-icon-list-text', preg_split('/\s+/', trim($classes[1])) ?: [], true)) {
                return $tag;
            }
            if (preg_match('/\sstyle="([^"]*)"/i', $tag)) {
                return preg_replace_callback('/\sstyle="([^"]*)"/i', static function (array $style) use ($css): string {
                    $existing = preg_replace('/(?:^|;)\s*text-(?:align|justify)\s*:[^;]*(?=;|$)/i', '', $style[1]) ?? $style[1];
                    return ' style="'.rtrim($existing, ';').';'.$css.'"';
                }, $tag, 1) ?? $tag;
            }
            return substr($tag, 0, -1).' style="'.$css.'">';
        }, $html) ?? $html;
        return $html;
    }
}
