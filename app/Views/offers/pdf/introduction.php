<?php declare(strict_types=1);
$e=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
echo '<div style="margin-left:'.number_format((float)$leftOffsetMm,2,'.','').'mm;padding:0;">';
$headingLayout=$headingLayout??[];
$headingText=static fn($value)=>\App\Services\OfferPdfIntroduction::headingText((string)$value,$headingLayout);
$numberSize=\App\Services\OfferPdfIntroduction::numberFontSize($headingLayout);
$valueIndent=number_format(\App\Services\OfferPdfIntroduction::VALUE_INDENT_MM,2,'.','');
if(empty($repeatPageHeading)) {
    echo '<div class="cover-title">'.$e($headingText($documentLabel)).'</div>';
    echo '<div style="font-size:'.$numberSize.'pt;line-height:1.2;margin:0;padding:0;">'.$e($headingText($documentNumber)).'</div>';
}
echo '<div style="font-size:10pt;line-height:1.2;font-weight:normal;margin:0;padding:0;">'.$e($title).'</div>';
echo '<div style="height:'.number_format($layout['title_date_gap_mm'],2,'.','').'mm;font-size:0;line-height:0;margin:0;padding:0;"></div>';
echo '<table style="width:100%;border-collapse:collapse;border-spacing:0;margin:0;padding:0;font-size:10pt;line-height:1.2;font-weight:normal;">';
foreach([['Gültig von:',$validFrom],['Gültig bis:',$validUntil]] as [$label,$value])echo '<tr><td style="width:'.$valueIndent.'mm;padding:0;border:0;vertical-align:top;">'.$e($label).'</td><td style="padding:0;border:0;vertical-align:top;">'.$e($value).'</td></tr>';
echo '</table>';
if($contactLines){
    echo '<div style="height:'.number_format($layout['date_contact_gap_mm'],2,'.','').'mm;font-size:0;line-height:0;margin:0;padding:0;"></div>';
    echo '<table style="width:100%;border-collapse:collapse;border-spacing:0;margin:0;padding:0;font-size:10pt;line-height:1.2;font-weight:normal;"><tr><td style="width:'.$valueIndent.'mm;padding:0;border:0;vertical-align:top;">Kontaktperson:</td><td style="padding:0;border:0;vertical-align:top;">';
    foreach($contactLines as $line)echo '<div style="margin:0;padding:0;">'.$e($line).'</div>';
    echo '</td></tr></table>';
}
echo '<div style="height:'.number_format($layout['text_gap_mm'],2,'.','').'mm;font-size:0;line-height:0;margin:0;padding:0;"></div>';
// Remove only the leading block's top margin so the stored free space stays exact.
$content=preg_replace_callback('~<(p|h[1-6]|ul|ol|table|blockquote)\b([^>]*)>~i',static function($m){
    $attrs=$m[2];
    if(preg_match('~\bstyle\s*=\s*(["\x27])(.*?)\1~is',$attrs))$attrs=preg_replace_callback('~\bstyle\s*=\s*(["\x27])(.*?)\1~is',static fn($style)=>'style='.$style[1].$style[2].';margin-top:0;'.$style[1],$attrs,1);
    else $attrs.=' style="margin-top:0;"';
    return '<'.$m[1].$attrs.'>';
},$content,1);
echo $content.'</div>';
