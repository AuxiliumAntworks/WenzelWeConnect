<?php
declare(strict_types=1);
$escape=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$mm=static fn($v)=>number_format((float)$v,2,'.','').'mm';
$right=max(5,min(80,(float)($coverRightMm??15)));
$style='position:absolute;overflow:visible;left:'.$mm($coverLayout['left_mm']).';top:'.$mm($coverLayout['top_mm']).';width:'.$mm(210-$coverLayout['left_mm']-$right).';margin:0;padding:0;';
$labeledSections=\App\Services\OfferPdfCoverLayout::labeledSections($coverLayout);
$sectionLabel=static function(string $label)use($escape):void {
    echo '<div style="font-size:8pt;line-height:1.2;margin:0;padding:0;">'.$escape($label).'</div><div class="cover-divider" style="margin:2mm 0 0;padding-bottom:2mm;"></div>';
};
echo '<div class="cover-stacked" style="'.$style.'">';
$headingText=static fn($value)=>\App\Services\OfferPdfCoverLayout::headingText((string)$value,$coverLayout);
$numberSize=\App\Services\OfferPdfCoverLayout::numberFontSize($coverLayout);
echo '<div class="cover-title">'.(!empty($repeatPageHeading)?'&nbsp;':$escape($headingText($documentLabel))).'</div>';
echo '<div style="font-size:'.$numberSize.'pt;line-height:1.2;margin:0;padding:0;">'.(!empty($repeatPageHeading)?'&nbsp;':$escape($headingText($documentNumber!==''?$documentNumber:($offer['offer_number']??'')))).'</div>';
echo '<div style="padding-top:'.$mm($coverLayout['title_gap_mm']).';margin:0;">';
if($labeledSections)$sectionLabel('Angebotstitel');
if(trim((string)($offer['title']??''))!=='')echo '<div class="cover-subtitle" style="margin:0;">'.$escape($offer['title']).'</div>';
if(trim((string)($offer['project_name']??''))!=='')echo '<div style="font-size:10pt;line-height:1.2;margin:0;">'.$escape(($labeledSections?'Projekttitel: ':'').$offer['project_name']).'</div>';
echo '</div><div style="padding-top:'.$mm($coverLayout['recipient_gap_mm']).';margin:0;">';
if($labeledSections)$sectionLabel('Kunde');
if(!$labeledSections && !empty($customerLogoPath)) {
    $logoStyle=\App\Services\OfferCustomerLogoService::imageStyle($customerLogoLimits??\App\Services\OfferCustomerLogoService::limits());
    echo '<div style="font-size:0;line-height:0;margin:0;padding:0;"><img src="'.$escape($customerLogoPath).'" alt="Kundenlogo" style="'.$logoStyle.'"></div>';
}
foreach(($customerLines??[]) as $index=>$line) {
    if(trim((string)$line)!=='') {
        $bold=$index===0 && trim((string)($customerName??''))!=='' && trim((string)$line)===trim((string)$customerName) && \App\Services\OfferPdfCoverLayout::customerNameBold($coverLayout);
        echo '<div style="font-size:10pt;line-height:1.2;margin:0;padding:0;'.($bold?'font-weight:bold;':'').'">'.$escape($line).'</div>';
    }
}
foreach(($addressParts??[]) as $line) {
    if(trim((string)$line)!=='')echo '<div style="font-size:10pt;line-height:1.2;margin:0;padding:0;">'.$escape($line).'</div>';
}
if($labeledSections && !empty($customerLogoPath)) {
    $logoGap=$mm($coverLayout['customer_logo_gap_mm']??0);
    $logoStyle=\App\Services\OfferCustomerLogoService::imageStyle($customerLogoLimits??\App\Services\OfferCustomerLogoService::limits());
    echo '<div style="font-size:0;line-height:0;margin:0;padding:'.$logoGap.' 0 0;"><img src="'.$escape($customerLogoPath).'" alt="Kundenlogo" style="'.$logoStyle.'"></div>';
}
echo '</div>';
if (!$introSeparate && $introContentHtml!=='') {
    echo '<div class="cover-combined-intro">'.$introContentHtml.'</div>';
    if(($combinedSignatureHtml??'')!=='')echo '<div class="cover-combined-signature">'.$combinedSignatureHtml.'</div>';
}
echo '</div>'.$afterCoverHtml;
