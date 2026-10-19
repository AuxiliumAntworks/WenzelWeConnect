<?php
declare(strict_types=1);
set_error_handler(static function(int $severity,string $message,string $file,int $line):never{throw new ErrorException($message,0,$severity,$file,$line);});
ob_start();require __DIR__.'/support/cooperation_edit_preview.php';$html=ob_get_clean();restore_error_handler();
$check=static function(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);};
$doc=new DOMDocument();@$doc->loadHTML($html);$xp=new DOMXPath($doc);
$check($xp->query('//header//a[contains(@href,"/offers/show?")]')->length===1,'Exactly one header back action');
$check($xp->query('//textarea[@name="intro_text" and @data-editorjs="on" and @data-editor-variables]')->length===1,'Existing editor and variables');
$check($xp->query('//form//button[@type="submit"]')->item(0)->textContent===' Speichern und schließen','Save and close');
$check(str_contains($xp->query('//header//p')->item(0)->textContent,'WEL-KV26-00004 · AN26-00020'),'Agreement identity');
$check($xp->query('//form//a[@title="Ohne Speichern schließen" and contains(@href,"/offers/show?")]')->length===1,'Close without submit');
$blocked=true;$introText='Entwurf <script>alert(1)</script>';$error='Konflikt';
$html=(new App\Views\ViewRenderer())->render('offers/cooperation-edit',compact('editContext','offerId','agreementId','introText','fields','error','blocked'));
$check(str_contains($html,'type="submit" disabled')&&str_contains($html,'Entwurf &lt;script&gt;'),'Conflict keeps escaped input');
$check(str_contains($html,'Aktuellen Stand neu öffnen'),'Recovery link');
echo "Cooperation edit view: header return, real renderer, editor/variables, save/close, escaped draft and blocked conflict passed.\n";
