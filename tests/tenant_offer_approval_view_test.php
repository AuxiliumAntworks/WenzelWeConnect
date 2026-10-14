<?php
declare(strict_types=1);
function checkView(bool $ok,string $message):void {if(!$ok)throw new RuntimeException($message);}
function approvalHtml(string $query):string {
    $process=proc_open([PHP_BINARY,__DIR__.'/support/offer_approval_view_page.php',$query],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
    $html=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
    checkView(proc_close($process)===0 && $error==='', 'Render error: '.$error);return $html;
}
function dom(string $html):DOMXPath {
    $document=new DOMDocument();@$document->loadHTML($html);return new DOMXPath($document);
}
$html=approvalHtml('tenant=1&sysadmin=1&unassigned=1');$xpath=dom($html);
checkView(str_contains($html,'Sysadmin-Freigabe:') && !str_contains($html,'Superadmin-Freigabe'),'Wrong global authority label');
foreach(['request','approve','reject'] as $action){
    $form=$xpath->query('//form[contains(@action,"/approval/'.$action.'?")]')->item(0);
    checkView($form!==null && $form->getAttribute('action')==='/system/offers/approval/'.$action.'?id=42&tenant=7','Wrong scoped action URL');
    $payload=$xpath->query('.//input[@name="context"]',$form)->item(0)?->getAttribute('value');
    $signature=$xpath->query('.//input[@name="signature"]',$form)->item(0)?->getAttribute('value');
    require_once __DIR__.'/../app/Tenancy/PermissionFormContext.php';
    $context=App\Tenancy\PermissionFormContext::verify((string)$payload,(string)$signature,'synthetic',11);
    checkView($context['subject']===42 && $context['tenant']===7 && $context['action']==='approval.'.$action,'Form lost signature binding');
}
$html=approvalHtml('tenant=1&readonly=1');$xpath=dom($html);
checkView($xpath->query('//input[@name="context"]')->length===0,'Read-only page exposes signed write form');
checkView($xpath->query('//fieldset[@disabled]')->length===1,'Read-only request controls remain editable');
checkView($xpath->query('//form[contains(@action,"/approve") or contains(@action,"/reject")]')->length===0,'Reader can decide');
checkView(!str_contains($html,'PDF prüfen') && !str_contains($html,'intern senden'),'Denied link visible');
foreach(['Freigabestatus','Historischer Kommentar','Freigabeprotokoll','Versand-/Abstimmungsprotokoll','intern@example.invalid'] as $label)checkView(str_contains($html,$label),'Missing historical information: '.$label);
checkView(!str_contains($html,'<script>kein Script</script>') && str_contains($html,'&lt;script&gt;kein Script&lt;/script&gt;'),'Unsafe historical note');
$html=approvalHtml('tenant=1&reject_only=1');$xpath=dom($html);
checkView($xpath->query('//form[contains(@action,"/approve")]')->length===0 && $xpath->query('//form[contains(@action,"/reject")]')->length===1,'Reject-only action rights ignored');
$html=approvalHtml('tenant=1&unassigned=1&superadmin=1');
checkView(!str_contains($html,'Als Superadmin freigeben') && !str_contains($html,'name="signature" value=""'),'Tenant inherited legacy override');
echo "PASS: existing approval view, scoped signed actions, Sysadmin approve/reject, independent rights, historical content and escaping.\n";

$legacyHashes=json_decode(file_get_contents(__DIR__.'/support/offer_approval_legacy_render_hashes.json'),true,flags:JSON_THROW_ON_ERROR);
foreach($legacyHashes as $query=>$hash)checkView(hash('sha256',str_replace('target="wc-offer-pdf-42"','target="_blank"',approvalHtml($query)))===$hash,'Legacy HTML changed: '.$query);
echo "PASS: 24 legacy states remain byte-identical except for the authorized per-offer PDF target.\n";
