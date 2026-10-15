<?php
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if(str_starts_with($path,'/assets/')||str_starts_with($path,'/vendor/'))return false;
if($path==='/settings') {
 $pdfTemplatePanel=['contactDefaultsReady'=>true,'salesMailReady'=>true,'companyReady'=>true,'contactsReady'=>true,'selected'=>12,'templates'=>[['id'=>12,'name'=>'Tagespreisofferte','is_active'=>1,'pdf_cover_intro_mode'=>'separate','pdf_contact_defaults_json'=>json_encode(['processor'=>1,'sales'=>0,'dispatcher'=>0,'area_lead'=>0,'dispatcher_mail'=>0,'cover_roles'=>1]),'pdf_sales_order_mail_default'=>1,'pdf_sales_order_mail_position'=>'cover','pdf_company_section_enabled'=>0,'pdf_contact_blocks_mode'=>'hide','form'=>['context'=>'fixture','signature'=>'fixture']]]];
 require __DIR__.'/offer_contact_visibility_settings_page.php';
} else require __DIR__.'/offer_contact_pdf_defaults_page.php';
