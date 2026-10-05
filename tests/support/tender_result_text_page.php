<?php
// Standalone, synthetic browser fixture. No application bootstrap or external transport.
declare(strict_types=1);
spl_autoload_register(static function(string $class):void{if(str_starts_with($class,'App\\')){$file=dirname(__DIR__,2).'/app/'.str_replace('\\','/',substr($class,4)).'.php';if(is_file($file))require $file;}});
require dirname(__DIR__,2).'/app/Helpers/helpers.php';
session_start();
$tenant=1;$id=1;$embedded=true;$canEdit=!isset($_GET['locked']);$error='';$fields=['context'=>'synthetic','signature'=>'synthetic'];
$row=['id'=>1,'title'=>'Synthetische Ausschreibung – Transporte Österreich / Deutschland','submission_deadline'=>'2026-10-12 12:00:00'];
$body=$_SESSION['result_text_fixture']??'';
if(isset($_GET['paragraphs']))$body=json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'Erster Absatz mit dem Ergebnis.']],['type'=>'paragraph','data'=>['text'=>'Zweiter Absatz mit Laufzeiten und Konditionen.']],['type'=>'paragraph','data'=>['text'=>'Dritter Absatz mit einer abschließenden Erläuterung.']]]]);
if(isset($_GET['long']))$body=App\Services\TenderResultTextContent::normalize(str_repeat('Langes Ergebnis mit Preisen, Laufzeiten und weiteren Bedingungen. ',20).' https://example.invalid/'.str_repeat('lange-referenz-',25));
if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
 $body=$_POST['body']??'';
 if(isset($_GET['error'])){$error='Der Ergebnistext wurde inzwischen geändert. Bitte den aktuellen Stand prüfen.';http_response_code(409);}
 else{try{$body=App\Services\TenderResultTextContent::normalize($body);$_SESSION['result_text_fixture']=$body;$_GET['result_text_saved']=1;}catch(InvalidArgumentException $e){$error=$e->getMessage();}}
}
if(isset($_GET['conflict']))$error='Der Ergebnistext wurde inzwischen geändert. Bitte den aktuellen Stand prüfen.';
$resultText=$body!==''?['body'=>$body,'resolved_body'=>App\Services\TenderResultTextContent::resolve($body,$row,['name'=>'Synthetische Firma GmbH']),'created_at'=>'2026-10-05 10:00:00']:null;
?>
<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<?php foreach(['vendor/uikit/uikit.min.css','assets/admin/admin-pro.css','assets/design-system/wc-design-system.css','assets/admin/editor-variables.css'] as $asset): ?><link rel="stylesheet" href="/<?= $asset ?>"><?php endforeach; ?>
<script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script>
<script src="/assets/admin/editor-variables.js"></script>
</head><body class="wc-design-system"><main class="uk-container w-container">
<header class="wc-page-header"><div class="wc-page-header__content"><div class="wc-page-header__kicker">Synthetische Ausschreibung</div><h1 class="wc-page-header__title"><?= e($row['title']) ?></h1></div></header>
<div class="wc-stack wc-stack--vertical">
<?php require dirname(__DIR__,2).'/app/Views/tenancy/tender-result-text.php'; ?>
<?php
$documentUrl=static fn(string $path,array $extra=[]):string=>'/system/tenders/'.$path.'?'.http_build_query(['id'=>$id,'tenant'=>$tenant]+$extra);
$guideStep=5;$selectedGroup='final';$documents=[];$canUpload=$canEdit;$groups=['final'=>'Ergebnisdokumente'];$versionSelection=null;$batchFields=$fields;$uploadNote='';$removalForms=[];$versionable=[];
require dirname(__DIR__,2).'/app/Views/tenancy/tender-documents-guide.php';
?>
</div></main>
<script src="/vendor/editorjs/editorjs.umd.js"></script><script src="/vendor/editorjs/header.umd.js"></script><script src="/vendor/editorjs/list.umd.js"></script><script src="/assets/admin/editorjs-init.js"></script><script src="/assets/admin/file-picker.js"></script>
</body></html>
