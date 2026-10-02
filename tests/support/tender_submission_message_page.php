<?php
require __DIR__.'/mail_communication_bootstrap.php';
function page_start(...$args): void {}
function page_end(): void {}
$embedded=true;$tenant=1;$id=42;$row=['title'=>str_repeat('Ausschreibung Österreich & Süd ',4)];
$mailDefaults=['subject'=>'Ergebnisdokumente: '.$row['title'],'body'=>App\Services\TenantMailTemplateStore::default('tender_submission_mail_body')];
$recipients=[['id'=>1,'name'=>'Anna Beispiel','subline'=>'anna@example.invalid']];
$forms=['send'=>['context'=>'synthetic','signature'=>'synthetic']];$submission=null;$deliveries=[];
?>
<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"><link rel="stylesheet" href="/assets/admin/editor-variables.css">
<script src="/vendor/editorjs/editorjs.umd.js"></script><script src="/vendor/editorjs/header.umd.js"></script><script src="/vendor/editorjs/list.umd.js"></script>
<link rel="stylesheet" href="/assets/admin/company-picker.css"><script src="/assets/admin/company-picker.js"></script>
<script src="/assets/admin/editor-variables.js"></script><script src="/assets/admin/editorjs-init.js"></script>
</head><body class="wc-design-system"><main class="uk-container">
<?= (new App\Views\ViewRenderer())->render('tenancy/tender-delivery',compact('mailDefaults','embedded','tenant','id','row','recipients','forms','submission','deliveries')) ?>
</main></body></html>
