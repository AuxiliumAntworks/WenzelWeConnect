<?php
declare(strict_types=1);
// Angebotsweise Auswahl „Funktion in der Einleitung/Signatur/im Kontaktbaustein“: Speichern, Erhalt anderer Auswahlen, Postback, Hilfsfunktionen.
require __DIR__.'/support/offer_contact_bootstrap.php';
use App\Services\{OfferContactFunctionPdfService as FunctionPdf,OfferContactPdfService as Pdf,OfferOrderMailPdfService as Mail};
$pdo=$contactPdo;
$pdo->exec('CREATE TABLE offers(id INTEGER PRIMARY KEY,tenant_id INTEGER,template_id INTEGER,contact_pdf_roles_json TEXT)');
$pdo->exec('CREATE TABLE offer_templates(id INTEGER PRIMARY KEY,pdf_contact_defaults_json TEXT,pdf_sales_order_mail_default INTEGER)');
$pdo->exec('INSERT INTO offer_templates VALUES(11,NULL,0)');
$pdo->exec('INSERT INTO offers VALUES(1,1,11,NULL),(2,1,11,NULL)');
$raw=static fn(int $id)=>$pdo->query('SELECT contact_pdf_roles_json FROM offers WHERE id='.$id)->fetchColumn();

// Bestand: ohne Auswahl wird die Funktion wie bisher angedruckt.
orderingAssertSame(FunctionPdf::DEFAULTS,FunctionPdf::forOffer($pdo,1),'Historical default changed');
orderingAssertSame(FunctionPdf::DEFAULTS,FunctionPdf::fromOffer(['id'=>1,'contact_pdf_roles_json'=>null]),'Offer row default changed');
orderingAssertSame(FunctionPdf::DEFAULTS,FunctionPdf::fromOffer(['id'=>1,'contact_pdf_roles_json'=>'{"sales":0}']),'Role-only JSON changed default');
// Bestand vor „Funktion im Kontaktbaustein“ (z. B. Angebot 917): Kontaktbaustein bleibt wie bisher mit Funktion.
orderingAssertSame(['intro'=>false,'signature'=>false,'contact'=>true],FunctionPdf::fromJson('{"area_lead":0,"function_display":{"intro":false,"signature":false}}'),'Legacy selection changed contact block');

// Unveränderter Standard ohne bisherige Auswahl schreibt keinen Schlüssel.
Pdf::save($pdo,1,['offer_contact_function_present'=>1,'offer_contact_function'=>['intro'=>'1','signature'=>'1','contact'=>'1']]);
orderingAssertSame(false,str_contains((string)$raw(1),FunctionPdf::KEY),'Unchanged default stored');

// Abwahl wird gespeichert und neben anderen Auswahlen erhalten.
$pdo->exec('UPDATE wenzel_contact_departments SET order_mail_contact_id=6 WHERE id=10');
Pdf::save($pdo,1,['offer_contact_pdf_present'=>1,'offer_contact_pdf'=>['processor'=>1,'sales'=>1,'dispatcher'=>1],
 'offer_order_mail_pdf_present'=>1,'offer_order_mail_pdf_seen'=>['contact6@example.test'],
 'offer_contact_function_present'=>1,'offer_contact_function'=>['signature'=>'1','contact'=>'1']]);
orderingAssertSame(['intro'=>false,'signature'=>true,'contact'=>true],FunctionPdf::forOffer($pdo,1),'Intro deselection not stored');
orderingAssertSame(['contact6@example.test'],Mail::stored($pdo,1),'Order mail selection lost');
orderingAssertSame(0,Pdf::stored($pdo,1)['area_lead'],'Role selection lost');

// Speichern ohne Feld (z. B. anderer Formularweg) behält die Auswahl.
Pdf::save($pdo,1,['offer_contact_pdf_present'=>1,'offer_contact_pdf'=>['processor'=>1]]);
orderingAssertSame(['intro'=>false,'signature'=>true,'contact'=>true],FunctionPdf::forOffer($pdo,1),'Selection lost without field');
orderingAssertSame(['contact6@example.test'],Mail::stored($pdo,1),'Order mail lost after role save');

// Alle abgewählt; erneutes Einschalten nach vorheriger Auswahl bleibt gespeichert.
Pdf::save($pdo,1,['offer_contact_function_present'=>1]);
orderingAssertSame(['intro'=>false,'signature'=>false,'contact'=>false],FunctionPdf::forOffer($pdo,1),'All deselected not stored');
Pdf::save($pdo,1,['offer_contact_function_present'=>1,'offer_contact_function'=>['intro'=>'1','signature'=>'1']]);
orderingAssertSame(['intro'=>true,'signature'=>true,'contact'=>false],FunctionPdf::forOffer($pdo,1),'Contact block deselection not stored');
Pdf::save($pdo,1,['offer_contact_function_present'=>1,'offer_contact_function'=>['intro'=>'1','signature'=>'1','contact'=>'1']]);
orderingAssertSame(FunctionPdf::DEFAULTS,FunctionPdf::forOffer($pdo,1),'Re-enabling not stored');
orderingAssertSame(true,str_contains((string)$raw(1),FunctionPdf::KEY),'Explicit re-enable not stored');

// Transaktion: Rücknahme stellt den alten Stand her; anderes Angebot unberührt.
$before=$raw(1);$pdo->beginTransaction();Pdf::save($pdo,1,['offer_contact_function_present'=>1]);$pdo->rollBack();
orderingAssertSame($before,$raw(1),'Rollback changed selection');
orderingAssertSame(null,$raw(2) ?: null,'Other offer changed');

// Ungültige gespeicherte Werte werden nicht stillschweigend umgedeutet.
foreach([['function_display'=>['intro'=>1]],['function_display'=>['unknown'=>true]],['function_display'=>'x']] as $bad){
 try{FunctionPdf::fromJson(json_encode($bad));throw new RuntimeException('Invalid selection accepted');}catch(DomainException){}
}

// Postback bei Vorlagenwechsel behält die Eingabe.
$postback=App\Services\OfferCreationTemplatePostback::data($pdo,[],[],['offer_contact_function_present'=>1,'offer_contact_function'=>['intro'=>'1']],true);
orderingAssertSame(['intro'=>true,'signature'=>false,'contact'=>false],$postback['contactFunctionPdf'],'Postback choice lost');

// Signaturzeilen: nur exakt passende Funktionszeile entfällt, keine doppelten Leerzeilen.
$contact=['function_title'=>'Leitung Vertrieb','role_title'=>'Innendienst'];
orderingAssertSame(['Max Muster','m@example.test'],FunctionPdf::stripFunctionLines(['Max Muster','Leitung Vertrieb','m@example.test'],$contact),'Function line kept');
orderingAssertSame(['Max Muster','Leitung Vertrieb Ost','','Firma'],FunctionPdf::stripFunctionLines(['Max Muster','Leitung Vertrieb Ost','','Innendienst','','Firma'],$contact),'Non-matching line removed or blank lines doubled');
orderingAssertSame(['A','B'],FunctionPdf::stripFunctionLines(['A','B'],['function_title'=>'']),'Lines changed without function');
orderingAssertSame(['name'=>'X','function_title'=>'','role_title'=>''],FunctionPdf::withoutFunction(['name'=>'X','function_title'=>'F','role_title'=>'R']),'Function not removed');
// Kontaktbaustein: nur function_title entfällt, role_title bleibt (Nutzerentscheidung 10.11.2026).
$persons=[['id'=>1,'name'=>'X','function_title'=>'Bereichsleitung','role_title'=>'R'],['id'=>2,'name'=>'Y']];
orderingAssertSame($persons,FunctionPdf::contactBlockPersons($persons,FunctionPdf::DEFAULTS),'Contact block changed by default');
orderingAssertSame([['id'=>1,'name'=>'X','function_title'=>'','role_title'=>'R'],['id'=>2,'name'=>'Y']],FunctionPdf::contactBlockPersons($persons,['intro'=>true,'signature'=>true,'contact'=>false]),'Contact block function not removed');

// Formularansicht: Standard angehakt, gespeicherte Abwahl nicht angehakt.
$view=new App\Views\ViewRenderer();
$html=$view->render('offers/contact/pdf-controls',['contactPdfRoles'=>[],'contactFunctionPdf'=>['intro'=>false,'signature'=>true,'contact'=>false]]);
orderingAssertSame(1,substr_count($html,'name="offer_contact_function_present"'),'Presence marker missing');
orderingAssertSame(true,(bool)preg_match('~name="offer_contact_function\[intro\]" value="1">~',$html),'Intro checked although deselected');
orderingAssertSame(true,(bool)preg_match('~name="offer_contact_function\[signature\]" value="1" checked>~',$html),'Signature not checked');
orderingAssertSame(true,(bool)preg_match('~name="offer_contact_function\[contact\]" value="1">~',$html),'Contact block checked although deselected');
orderingAssertSame(true,str_contains($html,'Funktion im Kontaktbaustein'),'Contact block label missing');
$html=$view->render('offers/contact/pdf-controls',['contactPdfRoles'=>[],'contactFunctionPdf'=>FunctionPdf::DEFAULTS]);
orderingAssertSame(true,(bool)preg_match('~name="offer_contact_function\[contact\]" value="1" checked>~',$html),'Contact block not checked by default');
// Funktions-Variablen bei abgewählter Signatur-Funktion (PDF-Text).
$editor=static fn(array $texts):string=>json_encode(['blocks'=>array_map(static fn($t)=>['type'=>'paragraph','data'=>['text'=>$t]],$texts)],JSON_UNESCAPED_UNICODE);
$blocks=static fn(string $json):array=>array_column(array_column(json_decode($json,true)['blocks'],'data'),'text');
orderingAssertSame(['Heike Pammer'],$blocks(FunctionPdf::removeFunctionVariables($editor(['Heike Pammer<br><small>{mandant_innendienst_funktion}</small>']))),'Function line not removed');
orderingAssertSame(['Text'],$blocks(FunctionPdf::removeFunctionVariables($editor(['Text','{{wenzel_aussendienst_funktion}}']))),'Variable-only paragraph not removed');
orderingAssertSame(['Ihre  hilft gern.'],$blocks(FunctionPdf::removeFunctionVariables($editor(['Ihre {mandant_innendienst_funktion} hilft gern.']))),'Inline variable not emptied');
orderingAssertSame(['{mandant_innendienst_name}<br>Gruß'],$blocks(FunctionPdf::removeFunctionVariables($editor(['{mandant_innendienst_name}<br>&nbsp;<b>{mandant_</b><b>innendienst_funktion}</b><br>Gruß']))),'Split-run variable or neighbouring lines wrong');
$untouched=$editor(['{mandant_innendienst_name}<br>{mandant_innendienst_email}']);
orderingAssertSame($untouched,FunctionPdf::removeFunctionVariables($untouched),'Content without function variable changed');
orderingAssertSame("Heike Pammer\nGruß",FunctionPdf::removeFunctionVariables("Heike Pammer\n{mandant_innendienst_funktion}\nGruß"),'Plain line not removed');
orderingAssertSame(false,FunctionPdf::containsFunctionVariable('{mandant_innendienst_name}'),'False function variable detection');
echo "offer_contact_function_pdf_test OK\n";
