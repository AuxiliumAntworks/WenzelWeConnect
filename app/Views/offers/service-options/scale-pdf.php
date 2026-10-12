<?php
    $transit = $transit ?? false;
    $html = '<div class="service-scale-grid" style="margin:7px 0 0 0;page-break-inside:auto;width:100%;">';
    $html .= '<table'.($transit ? ' class="transit-details"' : '').' style="width:100%;border-collapse:separate;border-spacing:0;table-layout:fixed;margin:0;">';

    $openRow = false;
    $col = 0;
    foreach ($rows as $row) {
        $label = trim((string)($row['label'] ?? ''));
        $runtime = trim((string)($row['runtime'] ?? ''));
        $price = trim((string)($row['price'] ?? ''));
        $note = trim((string)($row['note'] ?? ''));
        if ($label === '' && $runtime === '' && $price === '' && $note === '') { continue; }

        if ($col === 0) {
            $html .= '<tr style="page-break-inside:avoid;">';
            $openRow = true;
        }

        $padRight = $col < 2 ? '14px' : '0';
        $padLeft = $col > 0 ? '14px' : '0';
        $html .= '<td style="width:33.333%;vertical-align:top;padding:'.($transit ? '2.5mm' : '0').' '.$padRight.' '.($transit ? '3mm' : '9px').' '.$padLeft.';'.($transit ? '' : 'border:0;').'page-break-inside:avoid;">';
        if ($label !== '') {
            $html .= '<div style="font-weight:bold;color:#111429;font-size:'.htmlspecialchars((string)$titleFont, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'pt;line-height:1.22;margin:0 0 '.($transit ? '1.5mm' : '3px').' 0;">'.htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</div>';
        }
        if ($runtime !== '') {
            $html .= '<div style="color:#111429;font-size:'.htmlspecialchars((string)$textFont, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'pt;line-height:1.26;margin:0 0 2px 0;">'.htmlspecialchars($runtime, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</div>';
        }
        if ($price !== '') {
            $html .= '<div style="color:#4b5563;font-size:'.htmlspecialchars((string)$noteFont, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'pt;line-height:1.23;margin:2px 0 0 0;">'.htmlspecialchars($price, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</div>';
        }
        if ($note !== '') {
            $html .= '<div style="color:#4b5563;font-size:'.htmlspecialchars((string)$noteFont, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'pt;line-height:1.23;margin:2px 0 0 0;">'.htmlspecialchars($note, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</div>';
        }
        $html .= '</td>';

        $col++;
        if ($col === 3) {
            $html .= '</tr>';
            $openRow = false;
            $col = 0;
        }
    }

    if ($openRow) {
        while ($col < 3) {
            $html .= '<td style="width:33.333%;padding:0;border:0;">&nbsp;</td>';
            $col++;
        }
        $html .= '</tr>';
    }

    $html .= '</table></div>';
    echo $html;
