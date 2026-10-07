<?php
declare(strict_types=1);
require_once __DIR__.'/lead_newsletter_preview.php';
function newsletterAuxPreview(string $view,bool $before=false):string
{
    if(!in_array($view,['attachments','settings','list-create','list-edit','list-show'],true))throw new InvalidArgumentException('Unknown fixture');
    $access=new App\Tenancy\LeadRecordAccess(new PDO('sqlite::memory:'),1,2);
    $_SESSION=['tenant_permission_form_key'=>str_repeat('a',64)];
    $newsletterLeadFields=App\Tenancy\LeadRequestContext::fieldsFor($access);
    $newsletterFormFields=['newsletter_context'=>'synthetic-context','newsletter_signature'=>'synthetic-signature'];
    $newsletterUrl=static fn(string $url):string=>App\Services\LeadNewsletterNavigation::url($url,$access);
    $presentationOnly=$ownNewsletterTenant=true;$flash=null;$cronKeyConfigured=true;
    $countries=['AT','DE'];$languages=['de','en'];$departments=['Kundenbetreuung'];$tags=[['id'=>1,'name'=>'Synthetische Kundengruppe']];
    $list=['id'=>1,'name'=>'Synthetische lange Empfängerliste für internationale Unternehmensvorstellungen','source_type'=>'excel','source_filename'=>'synthetische-empfaenger.xlsx','recipient_count'=>1,'filter_json'=>'{}','recipients'=>[['first_name'=>'Alexandra','last_name'=>'Muster','email'=>'synthetic@example.test','company_name'=>'Synthetisches Unternehmen','department'=>'','country_code'=>'AT','language_code'=>'de','source'=>'excel','status'=>'active','custom_fields_json'=>'{}']]];
    $attachments=[['id'=>1,'category_name'=>'Unternehmensvorstellung','display_name'=>'Synthetische Unternehmensvorstellung mit langem Dokumentnamen','original_name'=>'synthetische-vorstellung.pdf','size_bytes'=>1024,'archived_at'=>null]];
    $categories=$attachmentCategories=[['id'=>1,'name'=>'Unternehmensvorstellung','sort_order'=>100,'attachment_count'=>1,'is_active'=>1,'is_system'=>0,'archived_at'=>null]];
    $settings=['hourly_limit'=>100,'batch_size'=>10,'mail_width'=>640,'column_gap'=>20,'two_column_background_color'=>'#F2F4F6','two_column_ratios'=>'30/70, 50/50, 70/30','two_column_text_padding_top'=>20,'two_column_text_padding_bottom'=>20,'two_column_text_padding_outer'=>20,'status_recipient_email'=>'global-status@example.test','company_presentation_subject'=>'Synthetische Unternehmensvorstellung','company_presentation_body'=>'<p>Guten Tag {vorname},</p><p>Synthetischer Inhalt.</p>','info_header_text'=>'','info_footer_text'=>'Synthetischer Abschluss'];
    $queue=['pending'=>1,'sent_last_hour'=>0,'hourly_limit'=>100];$GLOBALS['wenzel_page_header_aside_html']='';
    ob_start();echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
    foreach(['vendor/uikit/uikit.min.css','assets/admin/admin-pro.css','assets/design-system/wc-design-system.css']as$asset)echo '<link rel="stylesheet" href="/'.$asset.'">';
    echo '</head><body class="wc-design-system"><main class="uk-container w-container">';
    if($before){unset($newsletterLeadFields,$newsletterUrl);require __DIR__.'/fixtures/lead-newsletter-aux/'.$view.'.php';}
    else require dirname(__DIR__,2).'/app/Views/newsletters/'.$view.'.php';
    echo '</main><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script></body></html>';
    return (string)ob_get_clean();
}
