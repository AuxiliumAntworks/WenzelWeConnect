<?php
    $line = static function(string $label, string $value) use ($baseFont): string {
        $value = trim($value);
        if ($value === '') { return ''; }
        return '<tr>'
            .'<th style="width:30mm;text-align:left;vertical-align:top;padding:1.1mm 3mm 1.1mm 0;color:#555;font-size:'.$baseFont.';line-height:1.28;font-weight:600;">'.htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</th>'
            .'<td style="vertical-align:top;padding:1.1mm 0;color:#111429;font-size:'.$baseFont.';line-height:1.28;">'.nl2br(htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')).'</td>'
            .'</tr>';
    };
    $place = trim(trim((string)($central['zip'] ?? '')).' '.trim((string)($central['city'] ?? '')));
    $address = implode('<br>', array_filter([
        htmlspecialchars((string)($central['street'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
        htmlspecialchars($place . (trim((string)($central['country'] ?? '')) !== '' ? ', '.\App\Services\CountryDisplayService::name((string)$central['country']) : ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
    ], static fn($v) => trim(strip_tags($v)) !== ''));
    $legalParts = array_filter([
        trim((string)($central['uid'] ?? '')) !== '' ? 'UID: '.trim((string)$central['uid']) : '',
        trim((string)($central['company_register'] ?? '')) !== '' ? 'Firmenbuch: '.trim((string)$central['company_register']) : '',
        trim((string)($central['court'] ?? '')) !== '' ? 'Gericht: '.trim((string)$central['court']) : '',
        editorjs_has_visible_content((string)($central['legal_notes'] ?? '')) ? editorjs_plain_text((string)($central['legal_notes'] ?? '')) : '',
    ], static fn($v) => trim((string)$v) !== '');

    // Der generische PDF-Blockkopf liefert bereits Nummer und Überschrift.
    // Hauptsitz und erste Niederlassung beginnen bewusst auf identischer vertikaler Höhe.
    $html = '<div class="wenzel-company-contact" style="page-break-inside:avoid;margin-top:1.5mm;font-size:'.$baseFont.';line-height:1.28;">';
    $html .= '<table style="width:100%;border-collapse:collapse;table-layout:fixed;"><tr>';
    $html .= '<td style="width:50%;vertical-align:top;padding:0 8mm 0 0;">';
    $html .= '<div style="font-weight:700;color:#111429;font-size:'.$baseFont.';line-height:1.28;margin:0 0 2mm 0;">'.htmlspecialchars((string)($central['company_name'] ?: 'Wenzel Logistics GmbH'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</div>';
    $html .= '<table style="width:100%;border-collapse:collapse;font-size:'.$baseFont.';">';
    if ($address !== '') {
        $html .= '<tr><th style="width:30mm;text-align:left;vertical-align:top;padding:1.1mm 3mm 1.1mm 0;color:#555;font-size:'.$baseFont.';line-height:1.28;font-weight:600;">Adresse</th><td style="vertical-align:top;padding:1.1mm 0;color:#111429;font-size:'.$baseFont.';line-height:1.28;">'.$address.'</td></tr>';
    }
    $html .= $line('Telefon', (string)($central['phone'] ?? ''));
    $html .= $line('E-Mail', (string)($central['email'] ?? ''));
    $html .= $line('Web', (string)($central['website'] ?? ''));
    if ($legalParts) { $html .= $line('Rechtliches', implode("\n", $legalParts)); }
    if (editorjs_has_visible_content((string)($central['certifications'] ?? ''))) {
        $html .= $line('Zertifizierungen', editorjs_plain_text((string)$central['certifications']));
    }
    $html .= '</table></td>';

    $html .= '<td style="width:50%;vertical-align:top;padding:0 0 0 8mm;border-left:0.1mm solid #e4e8ef;">';
    if ($branches) {
        // mPDF behandelt vertikale Margins auf verschachtelten DIVs nicht in allen Fällen zuverlässig.
        // Daher werden Niederlassungen als eigene Tabellenzeilen mit expliziter Abstandzeile gerendert.
        $html .= '<table style="width:100%;border-collapse:collapse;table-layout:fixed;font-size:'.$baseFont.';">';
        $branchCount = count($branches);
        foreach ($branches as $branchIndex => $branch) {
            $bPlace = trim(trim((string)($branch['zip'] ?? '')).' '.trim((string)($branch['city'] ?? '')));
            $bits = array_filter([
                trim((string)($branch['street'] ?? '')),
                trim($bPlace . (trim((string)($branch['country'] ?? '')) !== '' ? ', '.\App\Services\CountryDisplayService::name((string)$branch['country']) : '')),
                trim((string)($branch['phone'] ?? '')),
                trim((string)($branch['email'] ?? '')),
            ], static fn($v) => $v !== '');

            $html .= '<tr><td style="vertical-align:top;padding:0;page-break-inside:avoid;font-size:'.$baseFont.';line-height:1.28;">';
            $html .= '<div style="font-weight:700;color:#111429;font-size:'.$baseFont.';line-height:1.28;margin:0 0 2mm 0;">'.htmlspecialchars((string)($branch['name'] ?: 'Niederlassung'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</div>';
            if ($bits) {
                $html .= '<div style="color:#111429;font-size:'.$baseFont.';line-height:1.28;margin:0;">'.implode('<br>', array_map(static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), $bits)).'</div>';
            }
            $html .= '</td></tr>';

            if ($branchIndex < $branchCount - 1) {
                $html .= '<tr><td style="height:5mm;line-height:5mm;font-size:1pt;padding:0;">&nbsp;</td></tr>';
            }
        }
        $html .= '</table>';
    }
    $html .= '</td></tr></table></div>';
    echo $html;
