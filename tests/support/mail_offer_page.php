<?php
declare(strict_types=1);
$mode=$argv[1]??'review';
ob_start();$argv[1]='/system/settings/ai';require __DIR__.'/settings_navigation_page.php';ob_end_clean();
require __DIR__.'/mail_offer_fixture.php';
$review=mailOfferFixture();$review['analysis']=App\Services\MailOfferAiService::validate($review['analysis'],$review['mail']['text'],[['id'=>7]],['EUR'=>'Europalette']);$review['analysis']['questions']=['Ist ein einmaliger Tagespreis oder ein laufender Tarif gewünscht?'];
$review['analysis']['services'][0]['source'].=' <script>alert(1)</script>';
$catalog=[7=>['id'=>7,'name'=>'Frachtkosten Spot','code'=>'freight.spot','description'=>'Tagespreis'],8=>['id'=>8,'name'=>'Lagerlogistik','code'=>'warehouse.logistics','description'=>'Lagerung und Umschlag']];
$templates=mailOfferTemplates();
$token=str_repeat('a',48);$error='';$_POST=[];
if($mode==='clear'||$mode==='changed')$review['analysis']['questions']=[];
if($mode==='changed')$_POST=['clarification'=>'Abholung am Vormittag.'];
if($mode==='empty'){$review['analysis']=null;$review['selected']=[];}
if($mode==='price'){
    function selected(mixed $a,mixed $b): string {return (string)$a===(string)$b?' selected':'';}
    $pdo=new PDO('sqlite::memory:');(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
    $customers=[['id'=>1,'name'=>'Alpha','customer_number'=>'T1','city'=>'Wien']];
    $customerContacts=[['id'=>2,'customer_id'=>1,'first_name'=>'Anna','last_name'=>'Test','name'=>'Anna Test','email'=>'anna@example.invalid','phone'=>'+43 123','mobile'=>'']];
    $dispatcherUsers=[['id'=>21,'name'=>'Dispo Nord','first_name'=>'Dispo','last_name'=>'Nord','email'=>'nord@example.invalid']];
    $loadingUnitLabels=['EUR'=>'Europalette'];
    $ltl=App\Services\MailOfferDataService::relations($review,'ltl');$ltl[0]['sender_stops'][0]['country']='';$ltl[0]['preserve_missing_countries']=true;
    $mailPrefill=['offer_id'=>77,'customer_id'=>1,'contact_id'=>2,'type'=>'ltl','loading_date_from'=>'2026-10-02','loading_date_to'=>'','note'=>'Synthetic offer #77','ltl'=>$ltl,'ftl'=>[]];
    ob_start();require __DIR__.'/../../app/Views/offers/price-request-create.php';$html=ob_get_clean();
    echo str_replace('</head>','<link rel="stylesheet" href="/assets/admin/company-picker.css"><script src="/assets/admin/company-picker.js"></script></head>',$html);
}
elseif($mode==='notes'){
    page_start('KI-Auswertung');
    $offer=['ai_assistant_note'=>'','internal_note'=>json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'KI-Auswertung der Kundenanfrage<br>Ursprungsmail<br>Fiktive Anfrage']]]])."\nAngebotsvorlage: Standard Spot (#2)"];
    echo '<form><label>Interne Notiz<textarea data-editorjs="off" name="internal_note">'.e($offer['internal_note']).'</textarea></label>';
    require __DIR__.'/../../app/Views/offers/ai-note-field.php';
    echo '</form>';
    $o=['ai_assistant_note'=>"Fiktive KI-Auswertung\nKein automatisches Hinweisfenster"];
    require __DIR__.'/../../app/Views/offers/ai-note-display.php';
    page_end();
}
elseif($mode==='created'){$review['offer_id']=77;require __DIR__.'/../../app/Views/mail/offer-created.php';}
elseif($mode==='pickers'){
    page_start('Preisanfrage Test');
    echo '<link rel="stylesheet" href="/assets/admin/company-picker.css"><script src="/assets/admin/company-picker.js"></script>';

    echo '<select id="spotQuickCustomer"><option value="1">Alpha</option><option value="2">Beta</option></select><label>Ansprechpartner</label><select id="spotQuickContact" name="spot_customer_contact_id"><option value="">Bitte wählen</option><option value="11" data-base-label="Anna Test" data-meta="anna@example.invalid · +43 123" selected>Anna Test · anna@example.invalid · +43 123</option><option value="12" data-base-label="Berta Test" data-meta="berta@example.invalid">Berta Test · berta@example.invalid</option></select><div><label><input type="checkbox" name="spot_dispatcher_user_ids[]" value="21"><strong>Dispo Nord</strong><div class="w-small">nord@example.invalid</div></label><label><input type="checkbox" name="spot_dispatcher_user_ids[]" value="22"><strong>Dispo Süd</strong><div class="w-small">sued@example.invalid</div></label></div><script src="/assets/admin/price-request-mail-pickers.js?v=1" defer></script>';
    page_end();
}else{require __DIR__.'/../../app/Views/mail/offer-review.php';}
