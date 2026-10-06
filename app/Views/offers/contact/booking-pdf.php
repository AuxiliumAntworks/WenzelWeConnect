<?php
    // v484: Editorial Corporate Operations Design.
    // Kein klassischer Kontaktblock, sondern eine ruhige, asymmetrische Signatursektion.
    // Texte kommen vollständig aus dem Baustein; Kontaktdaten aus Einstellungen.
    $headline = trim((string)($blockData['booking_headline'] ?? ''));
    $intro = trim((string)($blockData['booking_intro_text'] ?? ''));
    $footer = trim((string)($blockData['booking_footer_text'] ?? ''));
    if ($headline === '') { $headline = 'Auftragsabwicklung'; }
    $baseFontSize = $capturedContactFontSize ?? \App\Services\OfferPdfSettingsService::baseFontSize();
    $baseFontSizeCss = number_format($baseFontSize, 2, '.', '').'pt';
    $labelFontSizeCss = number_format(max(6.6, $baseFontSize - 2.4), 2, '.', '').'pt';
    $smallFontSizeCss = number_format(max(7.4, $baseFontSize - 1.4), 2, '.', '').'pt';
    $qrBoxSize = '17mm';
    $qrColumnWidth = '20mm';
    $qrSvgPixelSize = 160;

    $html = '<div class="wenzel-booking-editorial-v484" style="page-break-inside:avoid;margin:0 0 10mm 0;">';

    $html .= '<table style="width:100%;border-collapse:collapse;table-layout:fixed;margin:0 0 5mm 0;"><tr>';
    $html .= '<td style="width:30%;vertical-align:top;padding:0 7mm 0 0;">';
    $html .= '<div style="font-size:'.$labelFontSizeCss.';line-height:1.15;letter-spacing:.12em;text-transform:uppercase;color:#82BC21;font-weight:bold;margin:0 0 1.5mm 0;">Operations</div>';
    $html .= '<div style="font-size:'.$baseFontSizeCss.';line-height:1.25;font-weight:bold;color:#111429;margin:0;">'.htmlspecialchars($headline, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</div>';
    $html .= '</td>';
    $html .= '<td style="width:70%;vertical-align:bottom;padding:0;">';
    if (\App\Views\OfferContactRenderer::bookingTextPlain($intro) !== '') {
        $html .= '<div style="font-size:'.$baseFontSizeCss.';line-height:1.35;color:#344054;margin:0 0 2.4mm 0;">'.\App\Views\OfferContactRenderer::bookingTextHtml($intro, $bookingTextOptions ?? []).'</div>';
    }
    $html .= '<div style="height:0;border-top:0.2mm solid #d9dee8;margin:0;"></div>';
    $html .= '</td></tr></table>';

    foreach ($rows as $index => $row) {
        $title = trim((string)($row['title'] ?? '')) ?: 'Auftragsbuchungen';
        $area = trim((string)($row['area_name'] ?? ''));
        $phone = trim((string)($row['phone'] ?? ''));
        $email = trim((string)($row['email'] ?? ''));
        $note = trim((string)($row['note'] ?? ''));
        $qrUri = \App\Views\QrCodeRenderer::dataUri(\App\Views\OfferContactRenderer::bookingQrValue($row), $qrSvgPixelSize);
        $space = $index > 0 ? 'margin-top:5mm;padding-top:4mm;border-top:0.18mm solid #e7ebf2;' : '';

        $html .= '<div style="'.$space.'page-break-inside:avoid;">';
        $html .= '<table style="width:100%;border-collapse:collapse;table-layout:fixed;"><tr>';
        $html .= '<td style="width:32%;vertical-align:top;padding:0 6mm 0 0;">';
        $html .= '<div style="font-size:'.$baseFontSizeCss.';line-height:1.25;color:#111429;font-weight:bold;margin:0;">'.htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</div>';
        if ($area !== '' && $area !== $title) {
            $html .= '<div style="font-size:'.$labelFontSizeCss.';line-height:1.15;letter-spacing:.10em;text-transform:uppercase;color:#98a2b3;font-weight:bold;margin:1.1mm 0 0 0;">'.htmlspecialchars($area, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</div>';
        }
        if (\App\Views\OfferContactRenderer::bookingTextPlain($note) !== '') {
            $html .= '<div style="font-size:'.$smallFontSizeCss.';line-height:1.32;color:#667085;margin:2.2mm 0 0 0;">'.\App\Views\OfferContactRenderer::bookingTextHtml($note, $bookingTextOptions ?? []).'</div>';
        }
        $html .= '</td>';
        $html .= '<td style="width:52%;vertical-align:top;padding:0 5mm 0 0;">';
        if (isset($row['fallback_text'])) {
            $html .= '<div data-offer-booking-fallback="1" style="font-size:'.$baseFontSizeCss.';line-height:1.4;">'.nl2br(htmlspecialchars((string)$row['fallback_text'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')).'</div>';
        }
        if ($email !== '') {
            $html .= '<div style="font-size:'.$labelFontSizeCss.';line-height:1.15;letter-spacing:.10em;text-transform:uppercase;color:#82BC21;font-weight:bold;margin:0 0 1.2mm 0;">E-Mail</div>';
            $html .= '<div style="font-size:'.$baseFontSizeCss.';line-height:1.25;color:#111429;font-weight:bold;margin:0 0 2.4mm 0;overflow-wrap:anywhere;word-break:break-all;">'.htmlspecialchars($email, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</div>';
        }
        if ($phone !== '') {
            $html .= '<div style="font-size:'.$baseFontSizeCss.';line-height:1.25;color:#475467;margin:0;"><span style="color:#98a2b3;letter-spacing:.08em;text-transform:uppercase;font-size:'.$labelFontSizeCss.';font-weight:bold;">Tel</span>&nbsp;&nbsp;<span style="font-weight:600;color:#111429;">'.htmlspecialchars($phone, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</span></div>';
        }
        $html .= '</td>';
        $html .= '<td style="width:'.$qrColumnWidth.';vertical-align:top;text-align:right;padding:0;">';
        if (!isset($row['fallback_text'])) {
            $html .= '<div style="display:inline-block;width:'.$qrBoxSize.';min-width:'.$qrBoxSize.';max-width:'.$qrBoxSize.';text-align:center;opacity:.82;">';
            if ($qrUri !== '') {
                $html .= '<img src="'.$qrUri.'" style="width:'.$qrBoxSize.';height:'.$qrBoxSize.';min-width:'.$qrBoxSize.';min-height:'.$qrBoxSize.';max-width:'.$qrBoxSize.';max-height:'.$qrBoxSize.';display:block;margin:0 auto;" alt="QR-Code">';
            } else {
                $html .= '<div style="width:'.$qrBoxSize.';height:'.$qrBoxSize.';min-width:'.$qrBoxSize.';min-height:'.$qrBoxSize.';max-width:'.$qrBoxSize.';max-height:'.$qrBoxSize.';box-sizing:border-box;border:0.16mm solid #edf0f5;color:#c6ccd6;text-align:center;font-size:'.$labelFontSizeCss.';line-height:'.$qrBoxSize.';">QR</div>';
            }
            $html .= '<div style="font-size:'.$labelFontSizeCss.';line-height:1.1;color:#b0b8c4;margin-top:.8mm;text-align:center;letter-spacing:.08em;text-transform:uppercase;">QR</div>';
            $html .= '</div>';
        }
        $html .= '</td>';
        $html .= '</tr></table>';
        $html .= '</div>';
    }

    if (\App\Views\OfferContactRenderer::bookingTextPlain($footer) !== '') {
        $html .= '<div style="margin:6mm 0 0 30%;padding:3mm 0 0 0;border-top:0.18mm solid #e7ebf2;font-size:'.$smallFontSizeCss.';line-height:1.35;color:#667085;">'.\App\Views\OfferContactRenderer::bookingTextHtml($footer, $bookingTextOptions ?? []).'</div>';
    }
    $html .= '</div>';
    echo $html;
