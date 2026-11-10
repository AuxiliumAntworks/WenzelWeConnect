<?php declare(strict_types=1);
$e=static fn($value)=>htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
// pdf.text.standard / pdf.text.bold and compact label-value rows; no unbreakable wrapper.
echo '<div style="font-size:10pt;line-height:1.2;margin:0;padding:0;">';
if (empty($skipDates)) {
echo '<div style="font-weight:bold;margin:0;padding:0;">Gültigkeit</div>';
echo '<table style="width:100%;border-collapse:collapse;border-spacing:0;margin:0;padding:0;font-size:10pt;line-height:1.2;">';
foreach($dateRows as $index=>[$unused,$value]) {
    echo '<tr><td style="width:'.\App\Services\OfferPdfIntroContacts::DATE_INDENT_MM.'mm;padding:0;border:0;vertical-align:top;">'.($index===0?'von:':'bis:').'</td><td style="padding:0;border:0;vertical-align:top;">'.$e($value).'</td></tr>';
}
if (($revocationGroupedText ?? '') !== '') echo '<tr><td colspan="2" style="padding:0;border:0;vertical-align:top;">'.$e($revocationGroupedText).'</td></tr>';
echo '</table>';
}
foreach($contactGroups as $group) {
    echo '<div style="height:'.number_format($layout['date_contact_gap_mm'],2,'.','').'mm;font-size:0;line-height:0;margin:0;padding:0;"></div>';
    echo '<div style="font-weight:bold;margin:0;padding:0;">'.$e($group['heading']).'</div>';
    foreach($group['lines'] as $line) {
        $text=$e($line['text']);
        if($line['email']) $text='<a style="color:'.$e($layout['contact_link_color']).';text-decoration:underline;" href="mailto:'.$text.'">'.$text.'</a>';
        echo '<div style="margin:0;padding:0;">'.$text.'</div>';
    }
}
echo '</div>';
