<?php
declare(strict_types=1);

namespace App\Views;

use App\Services\SpecialTransportOfferService as Service;

/**
 * PDF- und Textausgabe „Projekt- u. Sondertransporte“ (Nutzerentscheidungen 26.11.2026: ein Layout für alle Vorlagen
 * und Mandanten). Je Transport Beschriftung links und Wert rechts wie im Word-Angebot, Betrag rechtsbündig
 * (pdf.table.numeric); danach Hinweis und die angehakten Punkte „inkludiert / nicht inkludiert“ als Tabelle wie die
 * Zusatzleistungen (Nutzerauftrag 26.11.2026): Listentitel und Bezeichnung links bündig, Text darunter, Aufpreis rechts bündig.
 *
 * Alle Editor-Texte eines Bausteins werden in EINEM Aufruf des Variablen-Textrenderers ausgegeben (Trennabsätze),
 * damit Variablenersetzung und Signaturprüfung nicht je Punkt erneut laufen.
 */
final class SpecialTransportPdfRenderer
{
    private const LABEL = 'font-size:7.4pt;color:#6d7785;text-transform:uppercase;font-weight:bold;letter-spacing:.35px;';
    private const MARKER = '@@STP%d@@';

    /** @param ?callable(string):string $richText Variablen-Textrenderer des Angebots (Editor.js-JSON → HTML) */
    public static function html(array $rawData, ?callable $richText = null, ?float $baseFontSize = null, ?float $descriptionFontSize = null): string
    {
        $data = Service::effectiveData($rawData);
        $transports = array_values(array_filter($data['transports'], [Service::class, 'hasData']));
        $lists = [];
        foreach (Service::LISTS as $list => $title) {
            $items = Service::enabledItems($data[$list]);
            if ($items) { $lists[$list] = $items; }
        }
        if (!$transports && !$lists) { return ''; }
        $baseFontSize ??= is_callable('App\\Services\\SettingsReader::offer') ? \App\Services\OfferPdfSettingsService::baseFontSize() : 10.0;
        if (!is_finite($baseFontSize) || $baseFontSize < 6.0 || $baseFontSize > 30.0) { throw new \DomainException('Ungültige PDF-Basisschriftgröße.'); }
        $font = number_format($baseFontSize, 2, '.', '').'pt';
        // Schriftgrößen wie die Zusatzleistungen (offers/service-options/pdf.php).
        $descriptionFontSize ??= is_callable('App\\Services\\SettingsReader::offer') ? \App\Services\OfferPdfSettingsService::descriptionFontSize() : max(5.0, $baseFontSize - 1.0);
        if (!is_finite($descriptionFontSize) || $descriptionFontSize < 5.0 || $descriptionFontSize > 30.0) { throw new \DomainException('Ungültige PDF-Beschreibungsschriftgröße.'); }
        $listFont = number_format(max(7.8, $baseFontSize - 0.3), 2, '.', '').'pt';
        $listDescriptionFont = number_format(max(7.0, $descriptionFontSize - 0.2), 2, '.', '').'pt';

        // Editor-Texte sammeln: [icon] zentrales Listen-Icon (nur mit Listen), Transportgut/Hinweis je Transport, Text je Punkt.
        $docs = $lists ? [self::document(['blocks' => [['type' => 'list', 'data' => ['style' => 'unordered', 'items' => ['x']]]]])] : [];
        $keys = $lists ? ['icon'] : [];
        foreach ($transports as $t => $transport) {
            foreach (['goods', 'notes'] as $field) {
                if (editorjs_has_visible_content((string)$transport[$field])) { $docs[] = (string)$transport[$field]; $keys[] = $field.'.'.$t; }
            }
        }
        foreach ($lists as $list => $items) {
            foreach ($items as $i => $item) {
                if (editorjs_has_visible_content((string)$item['text'])) { $docs[] = (string)$item['text']; $keys[] = $list.'.'.$i; }
            }
        }
        $rendered = $docs ? array_combine($keys, self::renderBatch($docs, $richText)) : [];

        $html = '<div data-special-transport-pdf="1" style="font-size:'.$font.';">';
        $numbered = count($transports) > 1;
        foreach ($transports as $t => $transport) {
            $html .= '<div data-special-transport-item="1" style="margin:0 0 3mm 0;">';
            if ($numbered) {
                $html .= '<div style="'.self::LABEL.'margin:0 0 1mm 0;">'.e('Transport '.str_pad((string)($t + 1), 2, '0', STR_PAD_LEFT)).'</div>';
            }
            $html .= self::transportTable($transport, self::inline($rendered['goods.'.$t] ?? ''), $font);
            $notes = (string)($rendered['notes.'.$t] ?? '');
            if (trim(strip_tags($notes, '<img>')) !== '') {
                $html .= '<div data-special-transport-notes="1" style="margin:1.5mm 0 0 0;">'.$notes.'</div>';
            }
            $html .= '</div>';
        }
        $bullet = self::bulletCell((string)($rendered['icon'] ?? ''));
        foreach ($lists as $list => $items) {
            // Wie Zusatzleistungen: Kopf (Listentitel | Aufpreis) mit Linie, Bezeichnung fett, Text klein grau, Zeilenlinie.
            $withSurcharge = array_filter($items, static fn(array $item): bool => Service::surchargeText($item) !== '') !== [];
            $html .= '<table class="data service-options-compact" data-special-transport-list="'.e($list).'" style="width:100%;border-collapse:collapse;font-size:'.$listFont.';line-height:1.25;margin:2mm 0 4px 0;">';
            // Aufzählung (Nutzerauftrag 26.11.2026): Icon-Spalte, Bezeichnung und Beschreibung gleich eingerückt.
            $html .= '<thead><tr><th colspan="2" style="padding:5px 7px 0 0;text-align:left;font-size:'.$listFont.';">'.e(Service::LISTS[$list]).'</th>'
                .'<th class="pdf-table-numeric" style="width:25%;padding:5px 0 0 7px;text-align:right;font-size:'.$listFont.';">'.($withSurcharge ? 'Aufpreis' : '').'</th></tr>'
                .'<tr><td colspan="3" style="padding:0 0 5px 0;"><hr style="height:0.2mm;color:#999;background-color:#999;margin:1mm 0 0;" /></td></tr></thead><tbody>';
            foreach ($items as $i => $item) {
                $text = (string)($rendered[$list.'.'.$i] ?? '');
                $title = trim((string)$item['title']);
                $html .= '<tr style="page-break-inside:avoid;">'.$bullet.'<td style="padding:5px 7px 5px 0;border-bottom:1px solid #e7ebf0;vertical-align:top;font-size:'.$listFont.';line-height:1.25;">'
                    .($title !== '' ? '<div style="font-weight:bold;color:#111429;margin:0 0 2px 0;font-size:'.$listFont.';line-height:1.22;">'.e($title).'</div>' : '')
                    // Beschreibender Text ausdrücklich nicht fett (Nutzerauftrag 26.11.2026).
                    .(trim(strip_tags($text, '<img>')) !== '' ? '<div data-special-transport-item-text="1" style="color:#4b5563;font-weight:normal;font-size:'.$listDescriptionFont.';line-height:1.22;margin:0;">'.$text.'</div>' : '').'</td>'
                    .'<td class="pdf-table-numeric" style="width:25%;padding:5px 0 5px 7px;border-bottom:1px solid #e7ebf0;vertical-align:top;text-align:right;color:#111429;font-size:'.$listFont.';line-height:1.25;">'.self::surchargeHtml($item).'</td></tr>';
            }
            $html .= '</tbody></table>';
        }
        return $html.'</div>';
    }

    public static function plain(array $rawData): string
    {
        $data = Service::effectiveData($rawData);
        $lines = [];
        $transports = array_values(array_filter($data['transports'], [Service::class, 'hasData']));
        foreach ($transports as $index => $transport) {
            if (count($transports) > 1) { $lines[] = 'Transport '.($index + 1); }
            $goods = (string)$transport['goods'];
            foreach (self::rows($transport, editorjs_has_visible_content($goods) ? e(editorjs_plain_text($goods)) : '') as [$label, $value, $amount]) {
                $lines[] = $label.': '.trim(html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8').($value !== '' && $amount !== '' ? ' ' : '').$amount);
            }
            $notes = (string)$transport['notes'];
            if (editorjs_has_visible_content($notes)) { $lines[] = 'Hinweis: '.editorjs_plain_text($notes); }
        }
        foreach (Service::LISTS as $list => $title) {
            $items = Service::enabledItems($data[$list]);
            if (!$items) { continue; }
            $lines[] = $title.':';
            foreach ($items as $item) {
                $text = editorjs_has_visible_content((string)$item['text']) ? editorjs_plain_text((string)$item['text']) : '';
                $surcharge = Service::surchargeText($item);
                $lines[] = '- '.trim(implode(': ', array_filter([trim((string)$item['title']), $text], static fn(string $part): bool => $part !== '')).($surcharge !== '' ? ' ('.$surcharge.')' : ''));
            }
        }
        return implode("\n", $lines);
    }

    /** @return list<array{0:string,1:string,2:string}> Beschriftung, Wert als HTML, Betrag (nur Preiszeile) */
    private static function rows(array $transport, string $goodsHtml): array
    {
        $rows = [];
        foreach (Service::STOPS as $stop => $label) {
            $line = Service::placeLine($transport, $stop);
            if ($line !== '') { $rows[] = [$label, e($line), '']; }
        }
        foreach (['loading_date' => 'Ladedatum', 'unloading_date' => 'Entladedatum', 'permit_duration' => 'Genehmigungsdauer'] as $field => $label) {
            $value = trim((string)$transport[$field]);
            if ($value !== '') { $rows[] = [$label, e($value), '']; }
        }
        $parts = Service::goodsParts($transport);
        // „4 × Ponton + Zubehör je 17 t, L×B×H 20 × 3 × 1,6 m“ (Bezeichnung aus dem Editor, Inline-Formatierung bleibt).
        $goods = implode(' ', array_filter([e($parts['prefix']), $goodsHtml, e($parts['suffix'])], static fn(string $part): bool => $part !== ''));
        if ($goods !== '') { $rows[] = ['Transportgut', $goods, '']; }
        $amount = Service::money((string)$transport['price']);
        $note = trim((string)$transport['price_note']);
        if ($amount !== '' || $note !== '') { $rows[] = [Service::priceLabel($transport), e($note), $amount]; }
        return $rows;
    }

    private static function transportTable(array $transport, string $goodsHtml, string $font): string
    {
        $rows = self::rows($transport, $goodsHtml);
        if (!$rows) { return ''; }
        $html = '<table data-special-transport-table="1" style="width:100%;border-collapse:collapse;font-size:'.$font.';line-height:1.4;color:#202634;">';
        foreach ($rows as [$label, $value, $amount]) {
            $html .= '<tr><td style="width:32%;padding:0.7mm 4mm 0.7mm 0;vertical-align:top;">'.e($label.':').'</td>';
            if ($amount === '') {
                $html .= '<td colspan="2" style="padding:0.7mm 0;vertical-align:top;">'.$value.'</td></tr>';
                continue;
            }
            $html .= '<td style="padding:0.7mm 4mm 0.7mm 0;vertical-align:top;">'.$value.'</td>'
                .'<td class="pdf-table-numeric" style="width:26%;padding:0.7mm 0;vertical-align:top;text-align:right;white-space:nowrap;font-weight:bold;">'.e($amount).'</td></tr>';
        }
        return $html.'</table>';
    }

    /**
     * Mehrere Editor-Texte in einem Renderer-Aufruf ausgeben und wieder trennen. Gelingt die Trennung nicht
     * (z. B. abweichende Ausgabe), wird jeder Text einzeln gerendert.
     * @param list<string> $docs @return list<string>
     */
    private static function renderBatch(array $docs, ?callable $richText): array
    {
        $render = $richText ?? static fn(string $text): string => editorjs_html($text);
        $blocks = [];
        foreach ($docs as $i => $doc) {
            $blocks[] = ['type' => 'paragraph', 'data' => ['text' => sprintf(self::MARKER, $i)]];
            foreach (self::blocks($doc) as $block) { $blocks[] = $block; }
        }
        $html = (string)$render(self::document(['blocks' => $blocks]));
        $parts = preg_split('/<p\b[^>]*>\s*@@STP(\d+)@@\s*<\/p>/u', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
        $result = [];
        if (is_array($parts)) {
            for ($p = 1; $p + 1 < count($parts); $p += 2) { $result[(int)$parts[$p]] = trim((string)$parts[$p + 1]); }
        }
        if (count($result) !== count($docs)) {
            return array_map(static fn(string $doc): string => (string)$render($doc), $docs);
        }
        ksort($result);
        return array_values($result);
    }

    /** Editor.js-Blöcke eines Textes; einfacher Text wird zu maskierten Absätzen. @return list<array> */
    private static function blocks(string $text): array
    {
        if (editorjs_is_json($text)) {
            $decoded = json_decode($text, true);
            return array_values(array_filter((array)($decoded['blocks'] ?? []), 'is_array'));
        }
        $blocks = [];
        foreach (preg_split('/\R{2,}/u', trim($text)) ?: [] as $paragraph) {
            if (trim($paragraph) !== '') { $blocks[] = ['type' => 'paragraph', 'data' => ['text' => nl2br(e(trim($paragraph)), false)]]; }
        }
        return $blocks;
    }

    private static function document(array $data): string
    {
        return (string)json_encode(['time' => 0] + $data, JSON_UNESCAPED_UNICODE);
    }

    /** Aufpreis rechts wie Zusatzleistungen: Betrag fett, Einheit klein darunter (Nutzerentscheidung 26.11.2026). */
    private static function surchargeHtml(array $item): string
    {
        $parts = Service::surchargeParts($item);
        if ($parts['amount'] === '' && $parts['unit'] === '') { return ''; }
        return '<div style="font-weight:bold;text-align:right;">'.e($parts['amount']).'</div>'
            .($parts['unit'] !== '' ? '<div style="font-size:80%;font-weight:normal;text-align:right;">'.e($parts['unit']).'</div>' : '');
    }

    /** Aufzählungszelle mit dem zentralen Listen-Icon (Quelle/Größe aus dem PDF-Textrenderer); sonst „•“. */
    private static function bulletCell(string $listHtml): string
    {
        $style = 'width:5.5mm;padding:5px 1.4mm 5px 0;border-bottom:1px solid #e7ebf0;vertical-align:top;';
        if (preg_match('/<table class="w-icon-list"[^>]*>.*?(<img\b[^>]*>)/su', $listHtml, $match)) { return '<td style="'.$style.'">'.$match[1].'</td>'; }
        return '<td style="'.$style.'">•</td>';
    }

    /** Transportgut innerhalb der Tabellenzeile: Absätze als Zeilenumbruch, nur Inline-Formatierung. */
    private static function inline(string $html): string
    {
        $html = preg_replace('/<\/(p|div|li|h[1-6]|tr)>/i', '<br>', $html) ?? $html;
        $html = strip_tags($html, '<b><strong><i><em><u><s><sub><sup><br><span>');
        $html = preg_replace('/^(\s|<br\s*\/?>)+|(\s|<br\s*\/?>)+$/iu', '', $html) ?? $html;
        return trim($html);
    }
}
