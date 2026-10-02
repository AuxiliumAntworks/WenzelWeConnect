<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
function e(mixed $value):string{return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');}
function csrf_field():string{return '<input type="hidden" name="csrf" value="synthetic">';}
foreach(['submitted','draft','not_offered','lost'] as $status){
    $tenant=1;$id=1;$embedded=true;$row=['status_code'=>$status];$fields=['context'=>'synthetic','signature'=>'synthetic'];
    $statuses=[$status=>$status,'not_offered'=>'Nicht angeboten'];
    if($status==='submitted')$statuses+=['won'=>'Gewonnen','lost'=>'Verloren'];
    if($status==='not_offered')$statuses['draft']='Entwurf';
    ob_start();require dirname(__DIR__).'/app/Views/tenancy/tender-status.php';$html=ob_get_clean();
    $dom=new DOMDocument();@$dom->loadHTML('<?xml encoding="UTF-8">'.$html);$x=new DOMXPath($dom);
    $current=$x->query('//*[@data-tender-current-status]');
    if($current->length!==1||trim($current->item(0)->textContent)!=='Aktueller Status: '.$statuses[$status])throw new RuntimeException('Saved status text missing or incorrect: '.$status);
    if($x->query('//*[@name="reason"]')->length!==1)throw new RuntimeException('Reason field duplicated or missing: '.$status);
    if($x->query('//*[@data-status-reason]')->length!==($status!=='not_offered'?1:0))throw new RuntimeException('Loss reason in wrong state');
    if($x->query('//*[@data-status-resume]')->length!==($status==='not_offered'?1:0))throw new RuntimeException('Resume reason changed');
    if($status==='submitted'&&$x->query('//input[@name="reason" and @maxlength="1000"]')->length!==1)throw new RuntimeException('Loss reason limit missing');
    $hash=substr(hash_file('sha256',dirname(__DIR__).'/public/assets/admin/tender-status.js'),0,16);
    if(!str_contains($html,'tender-status.js?v='.$hash))throw new RuntimeException('Status script is not content-versioned');
}
echo "Lost reason view: conditional field, unique form value, existing resume field and content hash passed.\n";
