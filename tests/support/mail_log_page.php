<?php
declare(strict_types=1);
require __DIR__.'/../../app/bootstrap.php';
function page_back_action(string $href,string $label='Zurück'):void {$GLOBALS['mail_test_back']='<a class="wc-button wc-button--secondary wc-page-header__back" href="'.e($href).'">'.e($label).'</a>';}
function page_start(string $title,string $subtitle=''):void {
    echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
    foreach(['vendor/uikit/uikit.min.css','assets/admin/admin-pro.css','assets/admin/offer-pane.css','assets/design-system/wc-design-system.css'] as $asset)echo '<link rel="stylesheet" href="/'.$asset.'">';
    echo '</head><body class="wc-design-system"><main class="uk-container w-container"><header class="w-page-hero wc-page-header"><div class="wc-page-header__content"><div class="w-page-kicker wc-page-header__kicker">Einstellungen</div><h1 class="w-page-title wc-page-header__title">'.e($title).'</h1><p class="w-page-subtitle wc-page-header__subtitle">'.e($subtitle).'</p></div><div class="wc-page-header__actions w-page-header-aside">'.$GLOBALS['mail_test_back'].'</div></header>';
}
function page_end():void {echo '</main><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script><script src="/assets/admin/row-link.js"></script></body></html>';}
$scenario=$argv[1]??'list';
$entry=['id'=>43,'created_at'=>'2026-09-30 12:34:56','finished_at'=>'2026-09-30 12:34:57','user_id'=>42,'tenant_id'=>7,'transport'=>'microsoft_graph','status'=>'accepted','source'=>'/system/offers/send-mail',
    'message'=>['from_email'=>'angebote@example.test','from_name'=>'Versand Österreich','reply_to'=>'antwort@example.test',
        'to'=>'Anna Beispiel <anna@example.test>, '.str_repeat('langername',12).'@example.test','cc'=>'team@example.test','bcc'=>'archiv@example.test',
        'subject'=>'Angebot Österreich – '.str_repeat('Langer Betreff ',10), 'body'=>'<p>Guten Tag,</p><p>Hier ist das Angebot mit sämtlichen Inhalten.</p><script>window.mailScriptExecuted=true</script><img src="https://tracking.invalid/pixel"><p>'.str_repeat('SehrLangerUngetrennterNachrichteninhalt',16).'</p><p>Mit freundlichen Grüßen</p>', 'html'=>true,
        'attachments'=>[['name'=>str_repeat('LangerDateiname',8).'.pdf','mime'=>'application/pdf','content_base64'=>base64_encode('%PDF fixture'),'inline'=>false,'content_id'=>'']]]];
if($scenario==='detail') {require __DIR__.'/../../app/Views/system/mail-log-show.php';exit;}
$error=$scenario==='error'?'Migration 365 prüfen.':'';$search='';$status='';$tenantId=0;$beforeId=0;$hasMore=true;$nextBeforeId=42;$total=123;
$rows=[];
foreach([43,42]as$id)$rows[]=['id'=>$id,'created_at'=>$entry['created_at'],'transport'=>'microsoft_graph','status'=>$id===43?'accepted':'uncertain','tenant_id'=>7,
    'subject'=>$entry['message']['subject'],'from_email'=>$entry['message']['from_email'],'recipients'=>implode("\n",['An: '.$entry['message']['to'],'Cc: '.$entry['message']['cc'],'Bcc: '.$entry['message']['bcc']])];
if($scenario==='empty'){$rows=[];$total=0;$hasMore=false;}
require __DIR__.'/../../app/Views/system/mail-log.php';
