<?php
$hasHeaderLogo=false;
$pdfTemplatePanel=['selected'=>11,'introReady'=>true,'introContentReady'=>true,'templates'=>[
 ['id'=>11,'name'=>'Jahresofferte','is_active'=>1,'owner_name'=>'Muster Logistics GmbH','pdf_layout_key'=>'annual','pdf_cover_intro_mode'=>'separate','pdf_intro_layout_json'=>'{"layout":"metadata","contact_layout":"grouped","date_contact_gap_mm":6,"text_gap_mm":50,"title_display":"hide","sales_contact_display":"hide","text_divider":"line","payment_terms_position":"right"}','pdf_intro_content'=>'Jahrestext für {customer.name}','form'=>['context'=>'fixture','signature'=>'fixture']],
 ['id'=>12,'name'=>'Tagespreisofferte','is_active'=>1,'owner_name'=>'Muster Logistics GmbH','pdf_layout_key'=>'daily','pdf_cover_intro_mode'=>'combined','pdf_intro_content'=>'Tagestext für {customer.name}','form'=>['context'=>'fixture','signature'=>'fixture']]
]];
require __DIR__.'/offer_pdf_template_settings_page.php';
