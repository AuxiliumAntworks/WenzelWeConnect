body { font-size:9pt; color:<?= $design['pdf_footer_dark_color'] ?>; line-height:1.3; }
h1 { font-size:18pt; margin:0 0 1mm; }
h2 { font-size:11pt; margin:4mm 0 1.5mm; border-bottom:0.4mm solid <?= $design['pdf_footer_accent_color'] ?>; padding-bottom:1mm; page-break-after:avoid; }
p { margin:0 0 1.5mm; }
.header { width:100%; margin-bottom:2mm; }
.header td { vertical-align:top; padding:0 0 2mm; }
.brand { font-size:9pt; font-weight:bold; }
.small { font-size:7.5pt; }
.title { font-size:11pt; font-weight:bold; }
.kind { font-size:9pt; font-weight:bold; color:<?= $design['pdf_footer_accent_color'] ?>; }
.facts { width:100%; border-collapse:collapse; }
.facts td { vertical-align:top; padding:0.6mm 3mm 0.6mm 0; }
.facts td.label { width:38mm; font-size:7.5pt; font-weight:bold; }
.documents { width:100%; border-collapse:collapse; font-size:8pt; }
.documents th { background:<?= $design['color_background_light'] ?>; font-size:7pt; text-align:left; border-bottom:0.3mm solid <?= $design['pdf_footer_dark_color'] ?>; padding:1mm 1.2mm; }
.documents td { vertical-align:top; padding:0.8mm 1.2mm; border-bottom:0.2mm solid <?= $design['color_background_light'] ?>; }
.documents .numeric { text-align:right; }
.hash { font-size:6.5pt; }
.note { font-size:7.5pt; margin-top:3mm; page-break-inside:avoid; }
/* Mit Briefpapier: Kopf links neben dem Absenderblock (Variante B, 30.11.2026), Abschnitte darunter in voller Breite. */
.header--letterhead { width:105mm; }
.header--letterhead td { padding:0; }
