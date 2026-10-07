<?php
require __DIR__.'/offer_communication_bootstrap.php';
$pdo=communicationFixture();
$map=['{company.website}'=>'www.example.test','{company.url}'=>'https://www.example.test/path?a=1&b=2','{user.mobile}'=>'+43 664 123-45'];
if($_SERVER['REQUEST_METHOD']==='POST'){
 $template=(string)($_POST['template']??'');
 App\Services\OfferSettingStore::save($pdo,'variable_link_fixture',$template,'text','Test','');
 $saved=App\Services\OfferSettingStore::get($pdo,'variable_link_fixture','');
 header('Content-Type: application/json');echo json_encode(['saved'=>$saved,'html'=>App\Services\MailEditorService::htmlWithMap($saved,$map)]);return;
}
?>
<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"><link rel="stylesheet" href="/assets/admin/editor-variables.css"><link rel="stylesheet" href="/vendor/jodit/jodit.min.css">
<script src="/vendor/editorjs/editorjs.umd.js"></script><script src="/vendor/editorjs/header.umd.js"></script><script src="/vendor/editorjs/list.umd.js"></script><script src="/assets/admin/editor-variables.js"></script><script src="/assets/admin/editorjs-init.js"></script><script src="/vendor/jodit/jodit.min.js"></script>
</head><body class="wc-design-system"><main class="uk-container"><h1>Variablen verlinken</h1>
<section <?= App\Services\EditorVariableCatalogService::attributes('offer-mail') ?>><h2>Blockeditor</h2><textarea id="blocks" data-editorjs="on">{company.website}

{user.mobile}</textarea></section>
<section <?= App\Services\EditorVariableCatalogService::attributes('mail-signature') ?>><h2>HTML-Editor</h2><textarea id="rich" data-editorjs="off"><p>{company.website}</p><p>{user.mobile}</p></textarea></section>
<section><h2>Gespeicherte Ausgabe</h2><div id="output"></div></section>
<script>window.rich=Jodit.make('#rich',{height:240,toolbarAdaptive:false,buttons:['bold','italic','link','unlink','undo','redo']});WenzelEditorVariables.jodit(rich,document.querySelector('#rich'));</script>
</main></body></html>
