<?php
if(str_starts_with($_SERVER['REQUEST_URI'],'/assets/')||str_starts_with($_SERVER['REQUEST_URI'],'/vendor/'))return false;
$fixture=json_decode(file_get_contents(getenv('TWO_CONTACT_ARTIFACTS').'/fixture.json'),true);
$width=in_array($_GET['width']??'',['390','1280'],true)?(int)$_GET['width']:1280;
if(!isset($_GET['frame'])){echo '<!doctype html><meta charset="utf-8"><title>Optionale Kontakte – isolierte Prüfung</title><iframe style="border:0;height:850px;width:'.$width.'px" src="?frame=1"></iframe>';return;}
?><!doctype html><html lang="de"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Optionale Kontakte – isolierte Prüfung</title>
<?php foreach(['vendor/uikit/uikit.min.css','assets/admin/admin-pro.css','assets/design-system/wc-design-system.css','vendor/jodit/jodit.min.css','assets/admin/editor-variables.css'] as $css)echo '<link rel="stylesheet" href="/'.$css.'">'; ?>
<body class="wc-design-system"><main class="uk-container"><h1>Optionale Ansprechpartner</h1><textarea id="text"></textarea><p>Die Variablen werden nur bei Bedarf eingefügt.</p><div id="preview"></div></main>
<script src="/vendor/jodit/jodit.min.js"></script><script src="/assets/admin/editor-variables.js"></script><script>
const fixture=<?=json_encode($fixture,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?>;
const textarea=document.querySelector('#text');textarea.dataset.editorVariables=JSON.stringify(fixture.catalog);textarea.dataset.editorjs='off';
const editor=Jodit.make(textarea,{height:180,toolbarAdaptive:false,buttons:['bold','link','undo','redo']});editor.value='<p>Mit freundlichen Grüßen</p>';
WenzelEditorVariables.jodit(editor,textarea);
</script></body></html>
