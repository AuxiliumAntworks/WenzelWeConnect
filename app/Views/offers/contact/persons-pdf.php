<?php
    // v1071: Der Ansprechpartner-Baustein verwendet die normale PDF-Schriftgröße.
    // Die kleine Signatur-/Beschreibungsschrift bleibt auf Deckblatt und Einleitung unverändert.
    $contactFontSize = $capturedContactFontSize ?? \App\Services\OfferPdfSettingsService::baseFontSize();
    $contactFontSizeCss = number_format($contactFontSize, 2, '.', '').'pt';
    $html = '<div class="wenzel-contact-persons" style="page-break-inside:avoid;margin:0 0 8px 0;font-size:'.$contactFontSizeCss.';line-height:1.32;">';
    foreach ($groups as $group) {
        if (empty($group['roles'])) { continue; }
        ksort($group['roles'], SORT_NATURAL);
        $html .= '<div class="wenzel-contact-department" style="margin:0 0 8px 0;page-break-inside:avoid;">';
        $html .= '<div style="font-size:'.$contactFontSizeCss.';line-height:1.32;text-transform:uppercase;letter-spacing:.04em;color:#111429;font-weight:bold;border-bottom:0.4pt solid #d8dde6;padding:0 0 2px 0;margin:0 0 4px 0;">'.htmlspecialchars((string)$group['title'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</div>';

        foreach ($group['roles'] as $role) {
            $contacts = $role['rows'] ?? [];
            if (!$contacts) { continue; }
            usort($contacts, static function($a, $b) {
                return strnatcasecmp((string)($a['name'] ?? ''), (string)($b['name'] ?? '')) ?: ((int)($a['id'] ?? 0) <=> (int)($b['id'] ?? 0));
            });
            $html .= '<div class="wenzel-contact-role" style="margin:0 0 5px 0;page-break-inside:avoid;">';
            $html .= '<div style="font-size:'.$contactFontSizeCss.';line-height:1.32;color:#111429;font-weight:bold;margin:0 0 3px 0;">'.htmlspecialchars((string)$role['title'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</div>';
            $html .= '<table style="width:100%;border-collapse:collapse;table-layout:fixed;font-size:'.$contactFontSizeCss.';line-height:1.32;">';
            $col = 0;
            foreach ($contacts as $contact) {
                if ($col === 0) { $html .= '<tr>'; }
                $html .= '<td style="width:50%;vertical-align:top;padding:0 7mm 5px 0;font-size:'.$contactFontSizeCss.';line-height:1.32;color:#111429;font-weight:normal;">';
                $lines = \App\Views\OfferContactRenderer::displayLines($contact);
                $safeLines = array_map(static fn($line) => htmlspecialchars((string)$line, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), $lines);
                $html .= '<div class="wenzel-contact-person" style="font-size:'.$contactFontSizeCss.';line-height:1.32;color:#111429;font-weight:normal;margin:0;padding:0;">'.implode('<br>', $safeLines).'</div>';
                $html .= '</td>';
                $col++;
                if ($col === 2) { $html .= '</tr>'; $col = 0; }
            }
            if ($col === 1) { $html .= '<td style="width:50%;vertical-align:top;padding:0 0 5px 0;">&nbsp;</td></tr>'; }
            $html .= '</table></div>';
        }
        $html .= '</div>';
    }
    $html .= '</div>';
    echo $html;
