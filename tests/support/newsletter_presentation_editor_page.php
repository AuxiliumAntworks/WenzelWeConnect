<?php
declare(strict_types=1);
require dirname(__DIR__,2).'/vendor/autoload.php';
function e($value): string { return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8'); }
function csrf_field(): string { return ''; }
function page_start(string $title,string $subtitle=''): void {
    echo '<header class="wc-page-header"><div><h1>'.e($title).'</h1><p>'.e($subtitle).'</p></div>'.($GLOBALS['wenzel_page_header_aside_html'] ?? '').'</header>';
}
function page_end(): void {}
$_GET['template_id']=1;
$campaign=null;
$preset='company_presentation';
$contact=['email'=>'office@example.test','first_name'=>'','last_name'=>'','company_name'=>'Musterunternehmen für internationale Transporte und Logistik','country_code'=>'AT','language_code'=>'de','department'=>'','custom_fields'=>['briefanrede'=>'Sehr geehrte Damen und Herren']];
$campaignPreset=['title'=>'Unternehmensvorstellung · '.$contact['company_name'],'subject'=>'Unsere Vorstellung','blocks'=>[['type'=>'heading','text'=>'Vorstellung','url'=>'']],'system_customer_id'=>1,'system_customer_contact_id'=>0,'system_lead_id'=>0,'direct_recipients'=>'office@example.test','direct_recipient_context'=>[$contact]];
$flash=['type'=>'success','message'=>'Die Firmenvorstellung ist vorbereitet. Der Mail-Lead wird erst bei Übergabe an die Versandqueue angelegt.'];
$lists=$images=$globalAttachments=$senderContacts=[];
$senderUser=['id'=>10,'name'=>'Test Benutzer','email'=>'test@example.test'];
$weconnectSender=['name'=>'Test System','email'=>'system@example.test'];
$canSelectSystemRecipient=true;
$globalAttachmentsAvailable=true;
$previewHtml='';
echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
foreach (['vendor/uikit/uikit.min.css','assets/admin/admin-pro.css','assets/design-system/wc-design-system.css'] as $asset) echo '<link rel="stylesheet" href="/'.$asset.'">';
echo '</head><body class="wc-design-system"><main class="uk-container w-container">';
require dirname(__DIR__,2).'/app/Views/newsletters/campaign-edit.php';
echo '</main><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script></body></html>';
