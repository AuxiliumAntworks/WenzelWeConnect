body { font-size:10pt; color:<?= $design['pdf_footer_dark_color'] ?>; line-height:1.4; }
h1 { font-size:20pt; margin:0 0 3mm; }
h2 { font-size:13pt; margin:7mm 0 3mm; border-bottom:0.4mm solid <?= $design['pdf_footer_accent_color'] ?>; padding-bottom:2mm; page-break-after:avoid; }
h3 { font-size:10pt; margin:4mm 0 2mm; }
p { margin:0 0 3mm; }
.header { width:100%; border-bottom:0.5mm solid <?= $design['pdf_footer_accent_color'] ?>; margin-bottom:5mm; }
.header td { vertical-align:top; padding:0 0 4mm; }
.brand { font-size:10pt; font-weight:bold; }
.small { font-size:8pt; }
.title { font-size:13pt; font-weight:bold; }
.facts { width:100%; border-collapse:collapse; }
.facts td { width:50%; vertical-align:top; padding:1.5mm 4mm 1.5mm 0; }
.label { font-size:8pt; font-weight:bold; }
.documents { width:100%; border-collapse:collapse; font-size:10pt; }
.documents th { background:<?= $design['color_background_light'] ?>; font-size:8pt; text-align:left; border-bottom:0.3mm solid <?= $design['pdf_footer_dark_color'] ?>; padding:2mm; }
.documents td { vertical-align:top; padding:2mm; border-bottom:0.2mm solid <?= $design['color_background_light'] ?>; }
.event { width:100%; border-collapse:collapse; margin:0; page-break-inside:avoid; }
.event td { vertical-align:top; padding:2mm; }
.event .marker { width:7mm; padding:0; }
.event .time { width:37mm; font-size:8pt; }

.approval-summary { page-break-inside:avoid; }
