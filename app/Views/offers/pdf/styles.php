<?php
    $css = '
        body { font-family: '.htmlspecialchars($fontFamily ?: 'Helvetica').', sans-serif; font-size: '.$fontSizeBase.'pt; color:#111; }
        .offer-intro-content { margin-left:0; padding-left:0; }
        .offer-intro-content p { margin-left:0; padding-left:0; text-indent:0; }
        .offer-intro-content table { margin-left:0; }
        .offer-intro-content td:first-child { padding-left:0; }
        .offer-intro-content .offer-signature,
        .offer-intro-content .offer-signature-single,
        .offer-intro-content .offer-signature-contact,
        .offer-intro-content .offer-contact-block,
        .offer-intro-content .cover-contact { margin-left:0 !important; padding-left:0 !important; text-indent:0 !important; }
        .offer-intro-content .offer-signature-grid { margin-left:0 !important; padding-left:0 !important; border-spacing:0 !important; }
        .offer-intro-content .offer-signature-grid td:first-child,
        .offer-intro-content .offer-signature-cell-left { padding-left:0 !important; margin-left:0 !important; }
        h1 { font-size: '.((float)($settings['font_size_heading'] ?? 16) + 4).'pt; margin:0 0 8mm 0; }
        h2 { font-size: '.((float)($settings['font_size_heading'] ?? 16)).'pt; margin:0 0 5mm 0; }
        h3 { font-size: '.max(12, ((float)($settings['font_size_heading'] ?? 16) - 2)).'pt; margin:8mm 0 3mm 0; }
        .muted { color:#666; font-size:9pt; }
        .w-icon-list { width:100%; border-collapse:collapse; margin:2.5mm 0 3mm 0; }
        .w-icon-list td { border:0; padding:0.7mm 0 0.9mm 0; vertical-align:top; }
        .meta { width:100%; border-collapse:collapse; margin-top:5mm; }
        .meta th { text-align:left; width:38mm; vertical-align:top; color:#333; padding:1.5mm 0; }
        .meta td { padding:1.5mm 0; }
        table.data { width:100%; border-collapse:collapse; margin-top:4mm; }
        table.data th { text-align:left; border-bottom:0.2mm solid #999; padding:2mm 1.5mm; font-weight:bold; }
        table.data td { border-bottom:0.1mm solid #ddd; padding:2mm 1.5mm; vertical-align:top; }
        table.data.freight-matrix th, table.data.freight-matrix td { padding-top:'.$freightMatrixRowPadding.'mm; padding-bottom:'.$freightMatrixRowPadding.'mm; }
        table.freight-matrix { width:100%; table-layout:fixed; }
        .offer-toc { padding-top:6mm; }
        .offer-toc h2 { margin:0 0 8mm 0; color:#111429; }
        .offer-toc-table { width:100%; border-collapse:collapse; }
        .offer-toc-table td { border-bottom:0.1mm solid #d9dde5; padding:2.2mm 0; vertical-align:top; }
        .offer-toc-no { width:10mm; color:#666; font-weight:bold; }
        .offer-toc-title { color:#111429; font-weight:600; }
        .offer-toc-note { margin-top:7mm; color:#666; font-size:8.5pt; }
        table.freight-matrix th, table.freight-matrix td { overflow-wrap:break-word; word-wrap:break-word; }
        .pagebreak { page-break-before: always; }
        .freight-free-text { margin-top:5mm; }
        .freight-free-text-before { margin-top:0; margin-bottom:4mm; }
        .freight-free-text-after, .offer-text-block-after { margin-top:4mm; }
        .offer-text-block p, .offer-intro-content p, .freight-free-text p { text-align:inherit; }
        .offer-signature{margin-top:7mm;page-break-inside:avoid;}
        .offer-signature-greeting{margin:0 0 5mm 0;}
        .offer-signature-grid{width:100%;border-collapse:collapse;border-spacing:0;table-layout:fixed;margin:0;padding:0;}
        .offer-signature-grid td{width:50%;vertical-align:top;font-size:'.$signatureTextFontSize.'pt;line-height:1.28;color:#111429;}
        .offer-signature-grid .offer-signature-cell-left{padding:0 12mm 0 0 !important;margin:0 !important;}
        .offer-signature-grid .offer-signature-cell-right{padding:0 0 0 10mm !important;margin:0 !important;}
        .offer-signature-single{font-size:'.$signatureTextFontSize.'pt;line-height:1.28;color:#111429;}
        .offer-signature-contact{margin-left:0;padding-left:0;text-indent:0;font-size:'.$signatureTextFontSize.'pt;line-height:1.28;color:#111429;}
        .offer-signature-contact .cover-contact,
        .offer-signature-contact .offer-contact-block{margin-left:0 !important;padding-left:0 !important;text-indent:0 !important;}
        .offer-signature-two-layer{width:100%;border-collapse:collapse;border-spacing:0;table-layout:fixed;margin:0;padding:0;}
        .offer-signature-graphic-row td{vertical-align:bottom;}
        .offer-signature-text-row td{vertical-align:top;font-size:'.$signatureTextFontSize.'pt;line-height:1.28;color:#111429;}
        .offer-signature-graphic-box{line-height:normal !important;font-size:1px;border-collapse:collapse;border-spacing:0;}
        .offer-signature-graphic{font-size:0;line-height:0;display:block;}
        .offer-signature-text{font-size:'.$signatureTextFontSize.'pt !important;line-height:1.28 !important;color:#111429;font-weight:normal;margin:0;padding:0;text-indent:0;}
    ';

    echo $css.'
        .cover-customer-logo{position:absolute;top:100mm;right:'.number_format($marginRight, 2, '.', '').'mm;width:62mm;text-align:right;}
        .cover-customer-logo img{max-width:62mm;max-height:34mm;width:auto;height:auto;}
        .cover-bottom{position:absolute;left:'.number_format($marginLeft, 2, '.', '').'mm;right:'.number_format($marginRight, 2, '.', '').'mm;bottom:24mm;box-sizing:border-box;}
        .cover-title{font-size:'.((float)($settings['font_size_heading'] ?? 16) + 4).'pt;line-height:1.1;font-weight:bold;color:#111429;margin:0;}
        .cover-subtitle{font-size:'.((float)($settings['font_size_heading'] ?? 16)).'pt;line-height:1.15;font-weight:bold;color:#111429;margin:2.5mm 0 0 0;}
        .cover-heading-block{margin:0;}
        .cover-spacer{height:10mm;line-height:10mm;font-size:0;}
        .cover-divider{height:0;border-top:0.35mm solid #82BC21;margin:0;}
        .cover-meta{width:100%;border-collapse:collapse;margin:0;table-layout:fixed;}
        .cover-meta th{width:34mm;text-align:left;vertical-align:top;padding:0 3mm 1.35mm 0;font-size:8.2pt;line-height:1.18;color:#555;font-weight:bold;}
        .cover-meta td{vertical-align:top;padding:0 0 1.35mm 0;font-size:9pt;line-height:1.18;color:#111429;}
        .cover-contact-sep{height:1.2mm;}
        .cover-combined{padding-top:12mm;}
        .cover-combined-heading{width:100%;border-collapse:collapse;table-layout:fixed;margin:0;}
        .cover-combined-heading-main{vertical-align:bottom;padding:0 8mm 0 0;}
        .cover-combined-logo{width:48mm;vertical-align:bottom;text-align:right;padding:0;}
        .cover-combined-logo img{height:18mm;width:auto;}
        .cover-combined .cover-divider{margin:6mm 0;}
        .cover-combined-intro{margin-top:5mm;padding-top:4mm;border-top:0.15mm solid #d9dde5;}
        .cover-combined-intro .offer-intro-content{margin:0;padding:0;}
        .cover-combined-intro .offer-intro-content p:first-child{margin-top:0;}
        .cover-combined-intro .offer-signature{margin-top:4mm;page-break-inside:avoid;}
        .cover-combined-signature{position:absolute;left:'.number_format($marginLeft, 2, '.', '').'mm;right:'.number_format($marginRight, 2, '.', '').'mm;bottom:20mm;box-sizing:border-box;page-break-inside:avoid;}
        .cover-combined-signature .offer-signature{margin:0 !important;page-break-inside:avoid;}
    ';

echo $css;
