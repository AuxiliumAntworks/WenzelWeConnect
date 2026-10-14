<?php
declare(strict_types=1);
$escape = static fn($value) => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$mm = static fn($value) => number_format((float)$value, 2, '.', '').'mm';
$right = max(5, min(80, (float)($coverRightMm ?? 15)));
$numberSize = \App\Services\OfferPdfCoverLayout::headingTopNumberFontSize($coverLayout);
$headingText = static fn($value) => \App\Services\OfferPdfCoverLayout::headingTopText((string)$value, $coverLayout);
?>
<div class="cover-positioned-heading" style="position:absolute;overflow:visible;left:<?= $mm($coverLayout['left_mm']) ?>;top:<?= $mm($coverLayout['top_mm']) ?>;width:<?= $mm(210 - $coverLayout['left_mm'] - $right) ?>;margin:0;padding:0;">
<div class="cover-title"><?= $escape($headingText($documentLabel)) ?></div>
<div style="font-size:<?= $numberSize ?>pt;line-height:1.2;margin:0;padding:0;"><?= $escape($headingText($documentNumber !== '' ? $documentNumber : ($offer['offer_number'] ?? ''))) ?></div>
</div>
