<?php
// Isolated UI fixture: renders production views with synthetic data, no database or mail.
$root=dirname(__DIR__,2);
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if(str_starts_with($path,'/assets/')||str_starts_with($path,'/vendor/'))return false;
if($_SERVER['REQUEST_METHOD']==='POST') {
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="de"><meta charset="utf-8"><title>Lokaler Speichertest</title><h1>Lokaler Speichertest</h1><pre id="saved-result">';
    $result=json_encode(['result'=>'local-fixture-only','action'=>$_POST['mail_settings_action']??$_POST['operation']??'', 'name'=>$_POST['offer_mail_from_name']??'', 'csrf'=>$_POST['_csrf']??'', 'editor'=>json_decode($_POST['offer_mail_signature_text']??'',true)]);
    echo htmlspecialchars($result,ENT_QUOTES,'UTF-8').'</pre></html>';
    return;
}
function output(string $file,array $args=[]):string {return shell_exec('php '.escapeshellarg($file).' '.implode(' ',array_map('escapeshellarg',$args)));}
$base=shell_exec('php -r '.escapeshellarg('require '.var_export($root.'/app/Admin/Layout.php',true).'; require '.var_export(__DIR__.'/submenu_navigation_page.php',true).';')); 
$mode=$_GET['mode']??'mail';
$mail=output(__DIR__.'/mail_settings_page.php',[$mode==='preview'||$mode==='readonly'?'tenant':'central','microsoft_graph_system',$mode==='readonly'?'readonly':'']);
preg_match('~<main[^>]*>(.*)</main>~s',$mail,$match);$content=$match[1];
if(in_array($mode,['mail','editor'],true)) {
 $tabs='<div class="w-tabs-shell"><nav class="w-tabs-nav wc-tenant-switcher" aria-label="Mandanten"><a class="w-tab-button" href="?mode=mail" aria-current="page">Wenzel Logistics GmbH</a><a class="w-tab-button" href="?mode=mail&amp;tenant=2">Langer Testmandant Internationale Logistik Österreich GmbH</a><a class="w-tab-button" href="?mode=mail&amp;tenant=3">Weiterer Mandant</a></nav></div>';
 $content=preg_replace('~</header>~','</header>'.$tabs,$content,1);
}
if($mode==='nosave')$content='<header class="wc-page-header"><h1>Nur Lesen</h1></header><nav class="wc-tabs wc-tenant-switcher"><a class="wc-tabs__item" aria-current="page" href="?mode=nosave">Mandant</a></nav><div style="height:2000px">Keine seitenweite Speicheraktion</div>';
if(isset($_GET['nested'])) $content=preg_replace('~(<div class="w-tabs-shell">.*?</nav></div>)~s','<link rel="stylesheet" href="/assets/admin/tenant-design.css"><div style="height:0"><aside style="position:fixed" hidden>Workspace</aside></div><script></script><div class="wc-stack wc-stack--vertical">$1<div style="height:1500px">Inhalt</div></div>',$content,1);
if(isset($_GET['notice'])) $content=preg_replace('~(<div class="w-tabs-shell">)~','<div class="wc-alert wc-alert--success">Lokal gespeichert<button type="button" onclick="this.parentElement.remove()">Meldung schließen</button></div>$1',$content,1);
if($mode==='plain')$content='<header class="wc-page-header"><h1>Ohne Mandantenreiter</h1></header><button data-tenant-save>Speichern</button>';
if($mode==='editor') {
 foreach(['vendor/editorjs/editorjs.umd.js','vendor/editorjs/header.umd.js','vendor/editorjs/list.umd.js','assets/admin/editorjs-init.js'] as $asset) $base=str_replace('</head>','<script src="/'.$asset.'" defer></script></head>',$base);
}
$content.='<script>document.addEventListener("submit",function(event){event.preventDefault();const form=event.target;const data=new FormData(form,event.submitter);const result=document.getElementById("fixture-result");result.textContent=JSON.stringify({action:data.get("mail_settings_action")||data.get("operation"),name:data.get("offer_mail_from_name"),csrf:data.get("_csrf"),submitter:event.submitter?.textContent.trim()});});</script><output id="fixture-result" aria-live="polite"></output>';
$base=preg_replace('~<main[^>]*>.*</main>~s','<main class="uk-container w-container">'.$content.'</main>',$base);
if(isset($_GET['before']))$base=preg_replace('~<(link|script)[^>]*(?:tenant-toolbar.css|tenant-toolbar.js)[^>]*>(?:</script>)?~','',$base);
if(isset($_GET['modern'])) $base=str_replace('class="wc-design-system"','class="wc-design-system w-tabs-style-modern w-tabs-align-left w-tabs-size-standard"',$base);
echo $base;
