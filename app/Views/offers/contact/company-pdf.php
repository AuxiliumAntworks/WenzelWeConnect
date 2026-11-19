<?php
    // Shared pdf.label-value presentation for every template that shows this block.
    $escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $labelFont = $baseFont;
    $text = static function(string $value) use ($escape): string {
        // Invisible break opportunities prevent mPDF from shrinking the whole table.
        // The original value remains the target of email and web links.
        $display = preg_replace_callback('/\S{25,}/u', static fn(array $match): string => implode("\u{200B}", mb_str_split($match[0], 16, 'UTF-8')), $value) ?? $value;
        $display = nl2br($escape($display));
        $target = filter_var($value, FILTER_VALIDATE_EMAIL) ? 'mailto:'.$value
            : (preg_match('~^https?://~i', $value) && filter_var($value, FILTER_VALIDATE_URL) ? $value : null);
        return $target === null ? $display : '<a href="'.$escape($target).'" style="color:#111429;text-decoration:none;">'.$display.'</a>';
    };
    $line = static function(string $label, string $value) use ($baseFont, $labelFont, $escape, $text): string {
        $value = trim($value);
        if ($value === '') { return ''; }
        return '<tr>'
            .'<td style="width:18mm;text-align:left;vertical-align:top;padding:0.7mm 3mm 0.7mm 0;color:#555;font-size:'.$labelFont.';line-height:1.28;">'.$escape($label).'</td>'
            .'<td style="vertical-align:top;padding:0.7mm 0;color:#111429;font-size:'.$baseFont.';line-height:1.28;">'.$text($value).'</td>'
            .'</tr>';
    };
    $groups = static function(string $label, string $value) use ($baseFont, $labelFont, $escape, $text): array {
        if (trim($value) === '') return [];
        // Bound individual rows, including very long free-text notes/certifications.
        // Split at whitespace where possible; keep every original character.
        $chunks = []; $current = '';
        $tokens = [];
        foreach (preg_split('/(?<=\n)/u', $value) as $sourceLine) {
            $tokens = array_merge($tokens, mb_strlen($sourceLine, 'UTF-8') <= 300 ? [$sourceLine] : preg_split('/(\s+)/u', $sourceLine, -1, PREG_SPLIT_DELIM_CAPTURE));
        }
        foreach ($tokens as $token) {
            foreach (mb_str_split($token, 300, 'UTF-8') as $part) {
                if ($current !== '' && mb_strlen($current.$part, 'UTF-8') > 300) {
                    $chunks[] = $current; $current = '';
                }
                $current .= $part;
            }
        }
        if ($current !== '') $chunks[] = $current;
        $rows = [];
        foreach ($chunks as $index => $chunk) {
            $heading = $index === 0 ? '<tr><td style="padding:0 0 0.8mm;color:#555;font-size:'.$labelFont.';line-height:1.28;">'.$escape($label).'</td></tr>' : '';
            $rows[] = '<table style="width:100%;border-collapse:collapse;">'.$heading
                .'<tr><td style="padding:0;color:#111429;font-size:'.$baseFont.';line-height:1.28;">'.$text($chunk).'</td></tr></table>';
        }
        return $rows;
    };
    $place = trim(trim((string)($central['zip'] ?? '')).' '.trim((string)($central['city'] ?? '')));
    $address = array_filter([
        trim((string)($central['street'] ?? '')),
        trim($place . (trim((string)($central['country'] ?? '')) !== '' ? ', '.\App\Services\CountryDisplayService::name((string)$central['country']) : ''), ', '),
    ], static fn($value) => $value !== '');
    $legalParts = array_filter([
        trim((string)($central['uid'] ?? '')) !== '' ? 'UID: '.trim((string)$central['uid']) : '',
        trim((string)($central['company_register'] ?? '')) !== '' ? 'Firmenbuch: '.trim((string)$central['company_register']) : '',
        trim((string)($central['court'] ?? '')) !== '' ? 'Gericht: '.trim((string)$central['court']) : '',
        editorjs_has_visible_content((string)($central['legal_notes'] ?? '')) ? editorjs_plain_text((string)($central['legal_notes'] ?? '')) : '',
    ], static fn($value) => trim((string)$value) !== '');

    // Each semantic group is an independent table row. A large list of branches
    // must continue on another page rather than shrink one oversized outer row.
    $left = [];
    $right = [];
    $continuations = [];
    $appendGroups = static function(array $groups) use (&$left, &$continuations): void {
        foreach ($groups as $index => $group) {
            $continuations[count($left)] = $index > 0;
            $left[] = $group;
        }
    };
    $cell = static fn(string $content, string $padding = '0'): string => '<tr><td style="padding:'.$padding.';color:#111429;font-size:'.$baseFont.';line-height:1.28;">'.$content.'</td></tr>';
    $left[] = '<table style="width:100%;border-collapse:collapse;">'
        .$cell('<b>'.$text((string)($central['company_name'] ?: 'Wenzel Logistics GmbH')).'</b>', '0 0 1mm')
        .($address ? $cell(implode('<br>', array_map($text, $address))) : '')
        .'</table>';
    $contacts = $line('Telefon', (string)($central['phone'] ?? ''))
        .$line('E-Mail', (string)($central['email'] ?? ''))
        .$line('Web', (string)($central['website'] ?? ''));
    if ($contacts !== '') $left[] = '<table style="width:100%;border-collapse:collapse;">'.$contacts.'</table>';
    if ($legalParts) $appendGroups($groups('Rechtliches', implode("\n", $legalParts)));
    if (editorjs_has_visible_content((string)($central['certifications'] ?? ''))) {
        $appendGroups($groups('Zertifizierungen', editorjs_plain_text((string)$central['certifications'])));
    }
    foreach ($branches as $branch) {
        $bPlace = trim(trim((string)($branch['zip'] ?? '')).' '.trim((string)($branch['city'] ?? '')));
        $bits = array_filter([
            trim((string)($branch['street'] ?? '')),
            trim($bPlace . (trim((string)($branch['country'] ?? '')) !== '' ? ', '.\App\Services\CountryDisplayService::name((string)$branch['country']) : ''), ', '),
            trim((string)($branch['phone'] ?? '')),
            trim((string)($branch['email'] ?? '')),
        ], static fn($value) => $value !== '');
        $right[] = '<table style="width:100%;border-collapse:collapse;">'
            .$cell('<b>'.$text((string)($branch['name'] ?: 'Niederlassung')).'</b>', '0 0 1mm')
            .($bits ? $cell(implode('<br>', array_map($text, $bits))) : '').'</table>';
    }
    $html = '<div class="wenzel-company-contact" style="margin-top:1.5mm;font-size:'.$baseFont.';line-height:1.28;">';
    $html .= '<table autosize="1" style="width:100%;border-collapse:collapse;table-layout:fixed;overflow:visible;">';
    for ($index = 0; $index < max(count($left), count($right)); $index++) {
        $top = $index === 0 ? '0' : '4mm';
        $leftTop = !empty($continuations[$index]) ? '0' : $top;
        $html .= '<tr><td style="width:50%;vertical-align:top;padding:'.$leftTop.' 8mm 0 0;">'.($left[$index] ?? '').'</td>'
            .'<td style="width:50%;vertical-align:top;padding:'.$top.' 0 0 8mm;border-left:0.1mm solid #e4e8ef;">'.($right[$index] ?? '').'</td></tr>';
    }
    // Grafiken am Bausteinende: linksbündig untereinander (OfferPdfCompanyGraphics).
    echo $html.'</table>'.($graphicsHtml ?? '').'</div>';
