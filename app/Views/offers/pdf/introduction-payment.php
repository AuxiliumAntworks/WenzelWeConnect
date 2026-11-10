<?php declare(strict_types=1);
$e=static fn($value)=>htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
// Compact pdf.meta / pdf.label-value cells; only this short metadata row is grouped.
?>
<table style="width:100%;border-spacing:0;margin:0;padding:0;font-size:10pt;line-height:1.2;">
<tr><td style="width:50%;padding:0;border:0;vertical-align:top;">
<div style="font-weight:bold;margin:0;padding:0;">Gültigkeit</div>
<table style="width:100%;border-spacing:0;margin:0;padding:0;font-size:10pt;line-height:1.2;">
<?php foreach ($dateRows as $index=>[$unused,$value]): ?>
<tr><td style="width:<?= \App\Services\OfferPdfIntroContacts::DATE_INDENT_MM ?>mm;padding:0;border:0;vertical-align:top;"><?= $index===0?'von:':'bis:' ?></td><td style="padding:0;border:0;vertical-align:top;"><?= $e($value) ?></td></tr>
<?php endforeach ?>
<?php if (($revocationGroupedText ?? '') !== ''): ?>
<tr><td colspan="2" style="padding:0;border:0;vertical-align:top;"><?= $e($revocationGroupedText) ?></td></tr>
<?php endif ?>
</table></td><td style="width:50%;padding:0;border:0;vertical-align:top;">
<div style="font-weight:bold;margin:0;padding:0;">Zahlungsbedingungen:</div>
<?= nl2br($e($paymentTerms), false) ?>
</td></tr></table>
