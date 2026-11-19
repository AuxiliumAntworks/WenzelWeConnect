<?php
declare(strict_types=1);
$headingStyle = 'color:#6d7785;font-size:7.7pt;font-weight:bold;text-transform:uppercase;letter-spacing:.35px;';
$valueStyle = 'font-size:12.4pt;';
$cellStyle = 'padding:'.$topPadding.' 7px 0 7px;vertical-align:top;color:#111429;';
?>
<td style="width:37%;<?= e($cellStyle) ?>padding-left:0;text-align:left;">
    <?php if ($showTypeLabel ?? true): ?><span style="<?= e($headingStyle) ?>">Stückgut / Teilladung</span><br><?php endif; ?>
    <strong style="<?= e($valueStyle) ?>"><?= nl2br(e(implode("\n", $quantityLabels))) ?></strong>
</td>
<td style="width:30%;<?= e($cellStyle) ?>text-align:left;white-space:nowrap;">
    <span style="<?= e($headingStyle) ?>">Gesamtgewicht</span><br>
    <strong style="<?= e($valueStyle) ?>"><?= e($weightText) ?></strong>
</td>
<td style="width:33%;<?= e($cellStyle) ?>padding-right:0;text-align:right;white-space:nowrap;">
    <span style="<?= e($headingStyle) ?>"><?= e($priceHeading ?? 'Gesamtpreis') ?></span><br>
    <strong style="<?= e($valueStyle) ?>"><?= e($priceText) ?></strong>
</td>
