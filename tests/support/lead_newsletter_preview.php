<?php
declare(strict_types=1);
// Synthetic visual fixture; no application bootstrap, database credentials or transport.
require_once dirname(__DIR__,2).'/vendor/autoload.php';
function e($value):string{return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');}
function csrf_field():string{return '<input type="hidden" name="_csrf" value="synthetic-only">';}
function page_start(string $title,string $subtitle=''):void {
    // Exact shared header structure from Layout; only authentication/navigation are omitted.
    echo '<header class="w-page-hero wc-page-header"><div class="wc-page-header__content"><div class="w-page-kicker wc-page-header__kicker">Newsletter</div><h1 class="w-page-title wc-page-header__title">'.e($title).'</h1><p class="w-page-subtitle wc-page-header__subtitle">'.e($subtitle).'</p></div>';
    if(!empty($GLOBALS['wenzel_page_header_aside_html']))echo '<div class="wc-page-header__actions w-page-header-aside">'.$GLOBALS['wenzel_page_header_aside_html'].'</div>';
    echo '</header>';
}
function page_end():void{}

function newsletterPreview(string $variant='draft',bool $before=false,bool $own=false):string
{
    if(!in_array($variant,['new','draft','queued','template','templates','index','empty'],true))throw new InvalidArgumentException('Unknown fixture');
    $pdo=new PDO('sqlite::memory:');$access=new App\Tenancy\LeadRecordAccess($pdo,1,2);
    $_SESSION=['tenant_permission_form_key'=>str_repeat('a',64)];$_GET=['template_id'=>5];
    $newsletterLeadFields=App\Tenancy\LeadRequestContext::fieldsFor($access);$newsletterLeadTenant=2;
    $newsletterFormFields=['newsletter_context'=>'synthetic-context','newsletter_signature'=>'synthetic-signature'];
    $presentationOnly=$own;$ownNewsletterTenant=$own;$dispatchTypes=$own?['presentation']:array_keys(App\Tenancy\TenantNewsletterPolicy::TYPES);$personalSenderAvailable=true;
    $newsletterUrl=static fn(string $url):string=>App\Services\LeadNewsletterNavigation::url($url,$access);
    $GLOBALS['wenzel_page_header_aside_html']='';
    $contact=['email'=>'office@example.test','first_name'=>'Alexandra','last_name'=>'Muster mit langem Doppelnamen','company_name'=>'Synthetisches Unternehmen für internationale Transporte und umfassende Logistikdienstleistungen','country_code'=>'AT','language_code'=>'de','department'=>'','custom_fields'=>['briefanrede'=>'Sehr geehrte Frau Muster']];
    $blocks=[['type'=>'heading','text'=>'Unsere Unternehmensvorstellung','url'=>''],['type'=>'text','text'=>'<p>Sehr geehrte Frau Muster,</p><p>dieser Inhalt gehört ausschließlich zur synthetischen lokalen Prüfung.</p>','url'=>''],['type'=>'signature','text'=>'<p>Freundliche Grüße</p>{signatur}','url'=>'']];
    $campaign=['id'=>31,'status'=>$variant==='queued'?'queued':'draft','title'=>'Vorstellung · '.$contact['company_name'],'subject'=>'Unternehmensvorstellung und gemeinsame Transportplanung','preview_text'=>'Synthetische Vorschau','recipient_mode'=>'system','design_style'=>'info_mail','system_customer_id'=>1,'system_customer_contact_id'=>1,'system_lead_id'=>123,'direct_recipients'=>[$contact],'blocks'=>$blocks,'sender_mode'=>'user','sender_user_id'=>1,'sender_name'=>'','reply_to'=>'','cc_recipients'=>'','bcc_recipients'=>'','attachments'=>[],'sent_count'=>0,'recipient_count'=>1,'failed_count'=>0,'scheduled_at'=>'2026-10-07 12:00:00'];
    $campaignPreset=['template_id'=>5,'title'=>$campaign['title'],'subject'=>$campaign['subject'],'blocks'=>$blocks,'system_customer_id'=>1,'system_customer_contact_id'=>1,'system_lead_id'=>0,'direct_recipients'=>$contact['email'],'direct_recipient_context'=>[$contact]];
    $preset='company_presentation';$canSelectSystemRecipient=true;$canCreateCustomer=true;$globalAttachmentsAvailable=true;
    $lists=$images=$globalAttachments=$globalAttachmentImages=$senderContacts=[];
    $senderUser=['id'=>1,'name'=>'Alexandra Muster','email'=>'alexandra@example.test','phone'=>'+43 000 00 00','signature_values'=>['name'=>'Alexandra Muster','company'=>'Synthetischer Mandant','email'=>'alexandra@example.test']];
    $weconnectSender=['name'=>'Synthetischer Mandant','email'=>'system@example.test'];
    if($own)$senderContacts=[['id'=>7,'name'=>'Maria Mustermann mit langem Namen','role_title'=>'Verantwortliche für internationale Kundenbetreuung','email'=>'maria@example.test','phone'=>'+43 1 100','mobile'=>'','signature_text'=>'','signature_values'=>['name'=>'Maria Mustermann','company'=>'Global Mind','email'=>'maria@example.test']]];
    $signaturePreview=static function(array $values):array{
        $values+=['position'=>'Kundenbetreuung','phone'=>'+43 1 100','mobile'=>'','office'=>'','extra'=>'','photo_url'=>'','logo_url'=>'','url'=>'https://example.test','website'=>'example.test'];
        $values['signature_html']=App\Views\UserSignatureRenderer::html($values,str_replace('alt="Wenzel Logistics"','alt="{company}"',App\Views\UserSignatureRenderer::defaultHtml()));
        return $values;
    };
    $senderUser['signature_values']=$signaturePreview($senderUser['signature_values']);
    foreach($senderContacts as &$senderContact)$senderContact['signature_values']=$signaturePreview($senderContact['signature_values']);unset($senderContact);
    $weconnectSender['signature_values']=$signaturePreview(['name'=>'Synthetischer Systemabsender','company'=>$own?'Global Mind':'Synthetischer Mandant','email'=>'system@example.test']);
    $template=['id'=>5,'name'=>'Vorstellung für ein Unternehmen mit langem Namen','description'=>'Synthetische wiederverwendbare Vorlage','category'=>'presentation','design_style'=>'info_mail','subject'=>'Unternehmensvorstellung','preview_text'=>'','blocks'=>$blocks,'is_system'=>0];
    $templates=$campaignTemplates=[$template];$campaignTemplateFilter='presentation';
    $deliveryFeedback=['rows'=>[],'total'=>0,'documented'=>0,'search'=>''];$feedbackOptions=[];
    $campaignProgress=['status'=>'queued','total'=>1,'pending'=>1,'sent'=>0,'failed'=>0,'suppressed'=>0,'cancelled'=>0];
    $queue=['pending'=>1,'ready'=>1,'sent_last_hour'=>3,'hourly_limit'=>100,'scheduled_campaigns'=>1,'next_scheduled_at'=>'2026-10-07 12:00:00'];
    $campaigns=[$campaign];$previewHtml='';$isNew=false;$flash=null;
    if($variant==='new')$campaign=null;
    if($variant==='empty'){$campaigns=[];$queue['pending']=$queue['ready']=$queue['scheduled_campaigns']=0;}
    $view=match($variant){'template'=>'template-edit','templates'=>'templates','index','empty'=>'index',default=>'campaign-edit'};
    ob_start();
    echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
    foreach(['vendor/uikit/uikit.min.css','assets/admin/admin-pro.css','assets/design-system/wc-design-system.css']as$asset)echo '<link rel="stylesheet" href="/'.$asset.'">';
    echo '</head><body class="wc-design-system"><main class="uk-container w-container">';
    if($before){unset($newsletterUrl,$newsletterLeadFields,$newsletterLeadTenant);require dirname(__DIR__,2).'/visual/newsletter-before/'.$view.'.php';}
    else require dirname(__DIR__,2).'/app/Views/newsletters/'.$view.'.php';
    echo '</main><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script></body></html>';
    return (string)ob_get_clean();
}
