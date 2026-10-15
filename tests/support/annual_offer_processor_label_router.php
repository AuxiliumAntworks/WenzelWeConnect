<?php
declare(strict_types=1);
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if(str_starts_with($path,'/assets/')||str_starts_with($path,'/vendor/'))return false;
$label=isset($_GET['empty'])?'':(isset($_GET['long'])?str_repeat('Langer Name ',13):'Zuständige Kontaktperson für dieses Angebot');
$pdfTemplatePanel=['contactDefaultsReady'=>true,'salesMailReady'=>true,'companyReady'=>true,'contactsReady'=>true,'selected'=>11,'templates'=>[['id'=>11,'name'=>'Jahresofferte','is_active'=>1,'pdf_cover_intro_mode'=>'separate','pdf_contact_defaults_json'=>json_encode(['processor_label'=>$label]),'pdf_sales_order_mail_default'=>0,'pdf_sales_order_mail_position'=>'booking','pdf_company_section_enabled'=>1,'pdf_contact_blocks_mode'=>'show','form'=>['context'=>'fixture','signature'=>'fixture']]]];
require __DIR__.'/offer_contact_visibility_settings_page.php';
