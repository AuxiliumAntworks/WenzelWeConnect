<?php
declare(strict_types=1);
$mm = static fn(float $value): string => number_format($value, 2, '.', '').'mm';
$size = (float)($layout['company_font_size_pt'] ?? 8);
?>
<div class="cover-company pdf-text-small" style="position:absolute;left:<?= $mm($left) ?>;right:<?= $mm($right) ?>;bottom:<?= $mm((float)($layout['company_bottom_mm'] ?? 18)) ?>;font-size:<?= $size ?>pt;line-height:1.2;margin:0;padding:0;">
<?php foreach (\App\Services\OfferPdfCoverCompany::LINES as $key): ?>
<div style="margin:0;padding:0;"><?= htmlspecialchars((string)($layout[$key] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?: '&nbsp;' ?></div>
<?php endforeach; ?>
</div>
