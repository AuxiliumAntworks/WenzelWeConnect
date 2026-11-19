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
$headingText=static fn($value)=>\App\Services\OfferPdfCoverLayout::headingText((string)$value,$coverLayout);
$numberSize=\App\Services\OfferPdfCoverLayout::numberFontSize($coverLayout);
// Optional template arrangement (09.11.2026): own heading position, logo top left, company column. Cover page only.
$customHeading=\App\Services\OfferPdfCoverArrangement::customHeading($coverLayout);
$logoTopLeft=\App\Services\OfferPdfCoverArrangement::logoTopLeft($coverLayout);
$withCompany=\App\Services\OfferPdfCoverArrangement::withCompany($coverLayout);
// 12.11.2026: customer contacts move from below the customer name into their own right column „Ansprechpartner“.
$withContacts=\App\Services\OfferPdfCoverArrangement::withContacts($coverLayout);
$contactNames=[];
if($withContacts)[$customerLines,$contactNames]=\App\Services\OfferPdfCoverArrangement::splitCustomerLines(is_array($customerLines??null)?$customerLines:[],(int)($customerNameLineCount??count($customerLines??[])));
$rightColumn=$withCompany||$withContacts;
$logoStyle=\App\Services\OfferCustomerLogoService::imageStyle($customerLogoLimits??\App\Services\OfferCustomerLogoService::limits());
if(!empty($pageHeadingDeferred))echo \App\Services\OfferPdfPageHeading::deferredSwitchHtml();
if($customHeading) {
    $headingLeft=\App\Services\OfferPdfCoverArrangement::headingLeftMm($coverLayout);
    echo '<div class="cover-positioned-heading" style="position:absolute;overflow:visible;left:'.$mm($headingLeft).';top:'.$mm(\App\Services\OfferPdfCoverArrangement::headingTopMm($coverLayout)).';width:'.$mm(max(20,210-$headingLeft-$right)).';margin:0;padding:0;">'
        // One line as in the document system: bold label, regular number.
        .'<div style="font-size:'.\App\Services\OfferPdfCoverArrangement::headingFontSize($coverLayout).'pt;line-height:1.2;margin:0;padding:0;"><span style="font-weight:bold;">'.$escape(\App\Services\OfferPdfCoverArrangement::label($coverLayout,'heading_custom_label')).'</span> '.$escape($documentNumber!==''?$documentNumber:($offer['offer_number']??'')).'</div></div>';
}
if($logoTopLeft && !empty($customerLogoPath)) {
    echo '<div class="cover-positioned-logo" style="position:absolute;overflow:visible;left:'.$mm($coverLayout['left_mm']).';top:'.$mm($coverLayout['top_mm']).';margin:0;padding:0;font-size:0;line-height:0;"><img src="'.$escape($customerLogoPath).'" alt="Kundenlogo" style="'.$logoStyle.'"></div>';
}
echo '<div class="cover-stacked" style="'.$style.'">';
// Placeholders keep the stored flow positions of the following cover sections.
$headingElsewhere=!empty($repeatPageHeading)||$customHeading;
echo '<div class="cover-title">'.($headingElsewhere?'&nbsp;':$escape($headingText($documentLabel))).'</div>';
echo '<div style="font-size:'.$numberSize.'pt;line-height:1.2;margin:0;padding:0;">'.($headingElsewhere?'&nbsp;':$escape($headingText($documentNumber!==''?$documentNumber:($offer['offer_number']??'')))).'</div>';
echo '<div style="padding-top:'.$mm($coverLayout['title_gap_mm']).';margin:0;">';
if($labeledSections)$sectionLabel('Angebotstitel');
if(trim((string)($offer['title']??''))!=='')echo '<div class="cover-subtitle" style="margin:0;">'.$escape($offer['title']).'</div>';
if(trim((string)($offer['project_name']??''))!=='')echo '<div style="font-size:10pt;line-height:1.2;margin:0;">'.$escape(($labeledSections?'Projekttitel: ':'').$offer['project_name']).'</div>';
echo '</div><div style="padding-top:'.$mm($coverLayout['recipient_gap_mm']).';margin:0;">';
$partyLine=static function(string $line,bool $bold)use($escape):string {
    return '<div style="font-size:10pt;line-height:1.2;margin:0;padding:0;'.($bold?'font-weight:bold;':'').'">'.$escape($line).'</div>';
};
$companyColumn='';
if($rightColumn) {
    // "zwischen" / "und" (or "Kunde" / "Ansprechpartner") on one line above one continuous divider; the right column starts at its stored left position.
    $customerColumnWidth=$mm(max(10,\App\Services\OfferPdfCoverArrangement::companyLeftMm($coverLayout)-(float)$coverLayout['left_mm']));
    $cell='padding:0;margin:0;vertical-align:top;';
    echo '<table class="cover-parties-labels" style="width:100%;border-collapse:collapse;margin:0;padding:0;" cellpadding="0" cellspacing="0"><tr>'
        .'<td style="'.$cell.'width:'.$customerColumnWidth.';font-size:8pt;line-height:1.2;">'.$escape(\App\Services\OfferPdfCoverArrangement::label($coverLayout,$withContacts?'parties_contacts_customer_label':'parties_customer_label')).'</td>'
        .'<td style="'.$cell.'font-size:8pt;line-height:1.2;">'.$escape(\App\Services\OfferPdfCoverArrangement::label($coverLayout,$withContacts?'parties_contacts_label':'parties_company_label')).'</td></tr></table>'
        .'<div class="cover-divider" style="margin:2mm 0 0;padding-bottom:2mm;"></div>';
    if($withContacts)foreach($contactNames as $line){if(trim((string)$line)!=='')$companyColumn.=$partyLine((string)$line,true);}
    else foreach(($companyLines??[]) as $index=>$line)$companyColumn.=$partyLine((string)$line,$index===0&&\App\Services\OfferPdfCoverLayout::customerNameBold($coverLayout));
    echo '<table class="cover-parties" style="width:100%;border-collapse:collapse;margin:0;padding:0;" cellpadding="0" cellspacing="0"><tr><td style="'.$cell.'width:'.$customerColumnWidth.';">';
} elseif($labeledSections)$sectionLabel('Kunde');
if(!$labeledSections && !$logoTopLeft && !empty($customerLogoPath)) {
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
if($rightColumn)echo '</td><td style="'.$cell.'">'.$companyColumn.'</td></tr></table>';
if($labeledSections && !$logoTopLeft && !empty($customerLogoPath)) {
    $logoGap=$mm($coverLayout['customer_logo_gap_mm']??0);
    echo '<div style="font-size:0;line-height:0;margin:0;padding:'.$logoGap.' 0 0;"><img src="'.$escape($customerLogoPath).'" alt="Kundenlogo" style="'.$logoStyle.'"></div>';
}
echo '</div>';
if (!$introSeparate && $introContentHtml!=='') {
    echo '<div class="cover-combined-intro">'.$introContentHtml.'</div>';
    if(($combinedSignatureHtml??'')!=='')echo '<div class="cover-combined-signature">'.$combinedSignatureHtml.'</div>';
}
echo '</div>'.$afterCoverHtml;
