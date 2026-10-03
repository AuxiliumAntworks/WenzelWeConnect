<?php
require __DIR__.'/mail_communication_bootstrap.php';
function page_back_action(string $href,string $label='Zurück'):void {$GLOBALS['fixture_back']='<a class="uk-button uk-button-default" href="'.e($href).'">'.e($label).'</a>';}
function page_start($title,$subtitle=''):void {echo '<header class="wc-page-header"><div class="wc-page-header__content"><h1>'.e($title).'</h1><p>'.e($subtitle).'</p>'.($GLOBALS['fixture_back']??'').'</div></header>';}
function page_end():void {}
function alert_saved():void {}
$body=json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'<b>{company.name}</b><br>{company.address}<br>{company.email}']],['type'=>'paragraph','data'=>['text'=>'<a href="{company.url}">Unsere Website</a>']]]],JSON_UNESCAPED_UNICODE);
$footers=[['id'=>1,'name'=>'Allgemeine Unternehmensangaben und Hinweise für alle Mandanten mit besonders langem Namen','body'=>$body,'revision'=>1],['id'=>2,'name'=>'Sicherheitshinweis','body'=>$body,'revision'=>1]];
$ready=true;$row=($_GET['new']??'')==='1'?['id'=>0,'name'=>'','body'=>'','revision'=>0]:$footers[0];$fields=['context'=>'synthetic','signature'=>'synthetic'];$error=isset($_GET['error'])?'Die Fußzeile wurde inzwischen geändert. Ihre Eingaben bleiben erhalten.':'';
if(($_SERVER['REQUEST_METHOD']??'')==='POST'){header('Content-Type: text/html; charset=utf-8');echo '<pre>'.e(json_encode($_POST,JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT)).'</pre>';return;}
?><!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"><link rel="stylesheet" href="/assets/admin/editor-variables.css">
<script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script><script src="/vendor/editorjs/editorjs.umd.js"></script><script src="/vendor/editorjs/header.umd.js"></script><script src="/vendor/editorjs/list.umd.js"></script><script src="/assets/admin/editor-variables.js"></script><script src="/assets/admin/editorjs-init.js"></script>
</head><body class="wc-design-system"><main class="uk-container">
<?php
if(isset($_GET['mail'])) {
 $GLOBALS['mail_settings']['system_mail_template_logo_url']='';
 $footer=App\Services\MailFooterService::render($body,['{company.name}'=>'Musterlogistik GmbH','{company.address}'=>"Beispielstraße 1\n1010 Wien\nÖsterreich",'{company.email}'=>'office@example.test','{company.url}'=>'https://example.test']);
 echo App\Services\SystemMailTemplateService::html('Ihre Unterlagen','<p>Guten Tag,</p><p>anbei erhalten Sie die vereinbarten Unterlagen.</p>','',null,$footer);
} elseif(isset($_GET['templates'])) {
 $tenant=22;$target=['id'=>22,'name'=>'Beispielmandant mit langem Unternehmensnamen GmbH'];$contexts=[['id'=>0,'name'=>'Grundwert'],['id'=>11,'name'=>'Wenzel'],$target];
 $groups=App\Services\MailTemplateSettingsService::fields();$footersReady=true;$manageFooters=true;
 foreach($groups as &$group)foreach($group['fields'] as $key=>&$field){$field['base_value']=App\Services\TenantMailTemplateStore::default($key);$field['value']=$field['base_value'];$field['own']=str_starts_with($key,'offer_mail_default');if($field['kind']==='footer')$field['value']='1';}unset($group,$field);
 echo(new App\Views\ViewRenderer())->render('settings/mail-templates',compact('tenant','target','contexts','fields','groups','footersReady','footers','manageFooters'));
} else echo(new App\Views\ViewRenderer())->render('settings/mail-footers',compact('ready','row','fields','error','footers'));
?>
</main></body></html>
