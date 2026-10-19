<?php
require __DIR__.'/mail_communication_bootstrap.php';
function page_start($title,$subtitle=''):void {echo '<header class="wc-page-header"><h1>'.e($title).'</h1><p>'.e($subtitle).'</p></header>';}
function page_end():void {}
function alert_saved():void {}
$footersReady=($_GET['footers']??'1')==='1';$footers=[['id'=>1,'name'=>'Mandantenfußzeile']];
$tenant=(int)($_GET['tenant']??22);$target=['id'=>22,'name'=>'Beispielmandant mit langem Unternehmensnamen GmbH'];
$contexts=[['id'=>0,'name'=>'Grundwert'],['id'=>11,'name'=>'Wenzel'], $target];$fields=['context'=>'synthetic','signature'=>'synthetic'];
$groups=App\Services\MailTemplateSettingsService::fields();
foreach($groups as &$group)foreach($group['fields'] as $key=>&$field){$field['base_value']=App\Services\TenantMailTemplateStore::default($key);$field['value']=$field['base_value'];$field['inheritable']=App\Services\TenantMailTemplateStore::inheritable($key);$field['own']=!$field['inheritable']||str_starts_with($key,'tender_submission_');}unset($group,$field);
?>
<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"><link rel="stylesheet" href="/assets/admin/editor-variables.css">
<script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/editorjs/editorjs.umd.js"></script><script src="/vendor/editorjs/header.umd.js"></script><script src="/vendor/editorjs/list.umd.js"></script><script src="/assets/admin/editor-variables.js"></script><script src="/assets/admin/editorjs-init.js"></script>
</head><body class="wc-design-system"><main class="uk-container">
<?= (new App\Views\ViewRenderer())->render('settings/mail-templates',compact('tenant','target','contexts','fields','groups','footersReady','footers')) ?>
</main></body></html>
