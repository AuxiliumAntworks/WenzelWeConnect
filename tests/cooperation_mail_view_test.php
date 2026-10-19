<?php
declare(strict_types=1);
// Use the real ViewRenderer: its internal $data must not shadow the mail context.
set_error_handler(static function(int $severity,string $message,string $file,int $line):never{throw new ErrorException($message,0,$severity,$file,$line);});
ob_start();require __DIR__.'/support/cooperation_mail_preview.php';$html=ob_get_clean();restore_error_handler();
$doc=new DOMDocument();@$doc->loadHTML($html);$xp=new DOMXPath($doc);
$check=static function(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);};
$check(str_contains($xp->query('//header//p')->item(0)->textContent,'WEL-KV26-00004 · Beispiel Logistik'),'Real renderer preserves agreement and customer in header');
$pdf=$xp->query('//a[contains(@href,"/cooperation-pdf?")]');$check($pdf->length===1&&str_contains($pdf->item(0)->textContent,'WEL-KV26-00004'),'Attachment name present');
$check($xp->query('//header//a[contains(@href,"/offers/show?")]')->length===1,'Single header return');
$check($xp->query('//*[@data-editorjs="on" and @data-editor-variables]')->length===1,'Existing editor and variable picker');
$legacy=(new App\Views\ViewRenderer())->render('offers/cooperation-mail',['data'=>$mailContext]+compact('offerId','agreementId','values','senderOptions','fields','error','result','blocked','ready','history'));
$check(str_contains($legacy,'WEL-KV26-00004 · Beispiel Logistik'),'Previous controller contract remains compatible during upload');
echo "Cooperation view: actual ViewRenderer, agreement/customer header, PDF label, header return and editor contract passed.\n";
