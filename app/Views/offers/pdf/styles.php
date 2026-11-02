<?php
    // Missing captured value preserves the spacing of historical PDF snapshots.
    $largeMatrixCss = isset($freightMatrixLargeRowPadding)
        ? 'table.data.freight-matrix-large tbody td { padding-top:'.number_format(min((float)$freightMatrixRowPadding, (float)$freightMatrixLargeRowPadding), 2, '.', '').'mm; padding-bottom:'.number_format(min((float)$freightMatrixRowPadding, (float)$freightMatrixLargeRowPadding), 2, '.', '').'mm; }'
        : '';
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
        table.offer-acceptance-signature { width:100%; border-collapse:collapse; table-layout:fixed; page-break-inside:avoid; margin:4mm 0; font-size:10pt; }
        .offer-acceptance-signature td, .offer-acceptance-signature th { padding:0; border:0; text-align:left; vertical-align:bottom; }
        .offer-acceptance-signature .acceptance-party { width:47%; font-weight:bold; }
        .offer-acceptance-signature .acceptance-gap { width:6%; }
        .offer-acceptance-signature .acceptance-signature-line { height:20mm; }
        .offer-acceptance-signature .acceptance-writing-line { height:10mm; }
        hr.acceptance-rule { margin:0; height:0.2mm; }
        .offer-acceptance-signature .acceptance-label { padding-top:1mm; font-size:8pt; }
        .pdf-text-small { font-size:8pt; }
        td.spot-feature-line { border-top:0.2mm solid; padding:2mm 0; font-size:10pt; line-height:1.42; }
        .w-icon-list { width:100%; border-collapse:collapse; margin:2.5mm 0 3mm 0; }
        .w-icon-list td { border:0; padding:0.7mm 0 0.9mm 0; vertical-align:top; }
        .meta { width:100%; border-collapse:collapse; margin-top:5mm; }
        .meta th { text-align:left; width:38mm; vertical-align:top; color:#333; padding:1.5mm 0; }
        .meta td { padding:1.5mm 0; }
        table.data { width:100%; border-collapse:collapse; margin-top:4mm; }
        table.data th { text-align:left; border-bottom:0.2mm solid #999; padding:2mm 1.5mm; font-weight:bold; }
        table.data td { border-bottom:0.1mm solid #ddd; padding:2mm 1.5mm; vertical-align:top; }
        table.data th.data-cell-flush-left, table.data td.data-cell-flush-left { padding-left:0; }
        table.data th.pdf-table-numeric, table.data td.pdf-table-numeric { text-align:right; }
        table.data.insurance-scale-compact td, table.data.data-rows-compact td { padding-top:0.7mm; padding-bottom:0.7mm; }
        .warehouse-module-facts { line-height:1.42; }
        .warehouse-module-facts .warehouse-meta-label, .warehouse-module-facts .warehouse-meta-value { color:#667085; }
        .warehouse-module-facts td { padding-top:0; padding-bottom:0; }
        .warehouse-module-facts .warehouse-module-info-start td { padding-top:2mm; }
        .warehouse-module-description { padding-left:0; padding-right:1.85mm; }
        .warehouse-location-group { page-break-inside:avoid; }
        .warehouse-location-metadata { margin:0 0 4.23mm; }
        table.warehouse-location-heading, table.warehouse-meta-table { width:100%; border-collapse:collapse; table-layout:fixed; margin:0; }
        .warehouse-meta-label { width:25%; padding:1.06mm 1.85mm 1.06mm 0; border:0; vertical-align:top; }
        .warehouse-meta-value { width:75%; padding:1.06mm 1.85mm; border:0; vertical-align:top; }
        /* 1.85mm cell inset + 75% of the details inset (4mm + 0.2mm border). */
        .warehouse-location-heading .warehouse-meta-value, .warehouse-meta-value-aligned { padding-left:5mm; }
        .warehouse-location-details { border-left:0.2mm solid; padding:0 0 0 4mm; margin:0 0 2mm; page-break-inside:auto; }
        td.spot-feature-line, .warehouse-location-details { border-color:#999; }
        table.warehouse-delivery-hours { width:100%; border-collapse:collapse; table-layout:fixed; margin:0; }
        .warehouse-delivery-day { width:24mm; padding:0 3mm 0 0; border:0; vertical-align:top; white-space:nowrap; }
        .warehouse-delivery-windows { padding:0; border:0; vertical-align:top; }
        .pdf-row-divider-cell { padding:0; border:0; font-size:0; line-height:0; }
        hr.pdf-row-divider { margin:0; height:0.1mm; color:#ddd; }
        table.data.freight-matrix th, table.data.freight-matrix td { padding-top:'.$freightMatrixRowPadding.'mm; padding-bottom:'.$freightMatrixRowPadding.'mm; }
        '.$largeMatrixCss.'
        table.freight-matrix { width:100%; table-layout:fixed; }
        table.data th.transit-price-cell, table.data td.transit-price-cell { text-align:right; }
        .transit-price-amount { font-weight:normal; }
        .transit-price-note { font-size:80%; font-weight:normal; text-align:right; }
        .service-options-transit-clean { width:100%; margin:0 0 2mm; page-break-inside:auto; }
        .transit-choice { margin:0 0 3mm; page-break-inside:auto; }
        .transit-choice-heading { border-left:0.7mm solid #82BC21; padding:0.4mm 0 0.4mm 3mm; margin:0 0 2.5mm; page-break-inside:avoid; page-break-after:avoid; }
        .transit-choice-title { font-weight:bold; color:#111429; }
        .transit-choice-runtime { color:#333; }
        .transit-choice-description { color:#333; }
        table.transit-details { margin-top:3mm !important; border-top:0.2mm solid #d9dde5; }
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
        .cover-bottom{position:absolute;left:'.number_format($marginLeft, 2, '.', '').'mm;right:'.number_format($marginRight, 2, '.', '').'mm;bottom:24mm;box-sizing:border-box;}
        .cover-title{font-size:'.((float)($settings['font_size_heading'] ?? 16) + 4).'pt;line-height:1.1;font-weight:bold;color:#111429;margin:0;}
        .cover-subtitle{font-size:'.((float)($settings['font_size_heading'] ?? 16)).'pt;line-height:1.15;font-weight:bold;color:#111429;margin:2.5mm 0 0 0;}
        .cover-heading-block{margin:0;}
        .cover-spacer{height:10mm;line-height:10mm;font-size:0;}
        .pdf-block-heading-divider,.pdf-contact-block-heading{border-bottom:0.25mm solid #d8dde6;}
        .cover-divider{height:0;border-top:0.35mm solid #82BC21;margin:0;}
        .cover-meta{width:100%;border-collapse:collapse;margin:0;table-layout:fixed;}
        .cover-meta th{width:34mm;text-align:left;vertical-align:top;padding:0 3mm 1.35mm 0;font-size:8.2pt;line-height:1.18;color:#555;font-weight:bold;}
        .cover-meta td{vertical-align:top;padding:0 0 1.35mm 0;font-size:9pt;line-height:1.18;color:#111429;}
        .cover-contact-sep{height:1.2mm;}
        .cover-combined{padding-top:12mm;}
        .cover-combined-heading{width:100%;border-collapse:collapse;table-layout:fixed;margin:0;}
        .cover-combined-heading-main{vertical-align:bottom;padding:0 8mm 0 0;}
        .cover-combined-logo{width:48mm;vertical-align:bottom;text-align:right;padding:0;}
        .cover-combined .cover-divider{margin:6mm 0;}
        .cover-combined-intro{margin-top:5mm;padding-top:4mm;border-top:0.15mm solid #d9dde5;}
        .cover-combined-intro .offer-intro-content{margin:0;padding:0;}
        .cover-combined-intro .offer-intro-content p:first-child{margin-top:0;}
        .cover-combined-intro .offer-signature{margin-top:4mm;page-break-inside:avoid;}
        .cover-combined-signature{position:absolute;left:'.number_format($marginLeft, 2, '.', '').'mm;right:'.number_format($marginRight, 2, '.', '').'mm;bottom:20mm;box-sizing:border-box;page-break-inside:avoid;}
        .cover-combined-signature .offer-signature{margin:0 !important;page-break-inside:avoid;}
    ';

$lineId=$settings['cover_layout']['metadata_line_style']??'legacy';
if (($settings['pdf_template_kind']??null)==='daily' && $lineId!=='legacy') {
    $border=\App\Services\PdfLineStyleService::border($settings['line_styles']??[], $lineId);
    $css.='.cover-combined .cover-divider,.cover-combined-intro{border-top:'.$border.';}';
}
$allBlockHeadings=($settings['block_lines_all']??false)===true;
$blockLineId=$settings['cover_layout']['block_line_style']??($allBlockHeadings?'02':'legacy');
if (($allBlockHeadings || ($settings['pdf_template_kind']??null)==='daily') && $blockLineId!=='legacy') {
    // Previously captured stands retain their main-heading lines; new stands underline subheadings only.
    $mainHeadingSelector=($settings['block_lines_subheadings_only']??false)===true?'':',.pdf-block-title';
    $css.='.pdf-block-heading-divider'.($allBlockHeadings?$mainHeadingSelector.',.pdf-contact-block-heading':'').'{border-bottom:'.\App\Services\PdfLineStyleService::border($settings['line_styles']??[], $blockLineId).' !important;}';
}
echo $css;
