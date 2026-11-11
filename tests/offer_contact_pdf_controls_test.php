<?php
declare(strict_types=1);
require __DIR__.'/support/offer_contact_bootstrap.php';
use App\Services\OfferContactPdfService as Pdf;
use App\Services\OfferContactAssignmentService as Assignment;
$contactPdo->exec('CREATE TABLE offers (id INTEGER PRIMARY KEY)');
$contactPdo->exec('INSERT INTO offers VALUES (1),(2)');
$all=array_fill_keys(array_keys(Pdf::LABELS),1);
orderingAssertSame(null,Pdf::stored($contactPdo,1),'Historical offer must remain untouched.');
logisticsTestBlock(901,'wenzel.contact_persons_placeholder',['editor'=>'contact_placeholder','contact_output_roles'=>['processor'=>0,'sales'=>1,'dispatcher'=>0,'area_lead'=>1]],0,1);
$legacy=Pdf::forForm($contactPdo,1);
orderingAssertSame(0,$legacy['processor']??null,'Existing block output settings not loaded.');
$before=$contactPdo->query('SELECT * FROM offer_contact_assignments ORDER BY offer_id,contact_id')->fetchAll();
Pdf::save($contactPdo,1,['offer_contact_pdf_present'=>1,'offer_contact_pdf'=>['sales'=>1,'area_lead'=>1]]);
orderingAssertSame($legacy,Pdf::stored($contactPdo,1),'Legacy settings not transferred.');
orderingAssertSame([2,4],array_column(Assignment::personsForPdf($contactPdo,1,['contact_output_roles'=>[]]),'id'),'Offer-wide settings must override old block controls.');
Pdf::save($contactPdo,1,['offer_contact_pdf_present'=>1]);
orderingAssertSame([],Assignment::personsForPdf($contactPdo,1,['contact_output_roles'=>$all]),'All roles unchecked must suppress people even when block says show.');
Pdf::save($contactPdo,1,[]);
orderingAssertSame(0,array_sum(Pdf::stored($contactPdo,1)),'Absent form marker must retain settings.');
Pdf::save($contactPdo,1,['offer_contact_pdf_present'=>1,'offer_contact_pdf'=>['processor'=>1]]);
orderingAssertSame([1],array_column(Assignment::personsForPdf($contactPdo,1),'id'),'Re-enabling one role failed.');
orderingAssertSame($before,$contactPdo->query('SELECT * FROM offer_contact_assignments ORDER BY offer_id,contact_id')->fetchAll(),'Visibility changed person assignments.');
// Without old block overrides, unchanged checkboxes retain individual visibility flags.
$contactPdo->exec('DELETE FROM offer_block_instances WHERE id=901');
$contactPdo->exec('UPDATE offers SET contact_pdf_roles_json=NULL WHERE id=1');
Pdf::save($contactPdo,1,['offer_contact_pdf_present'=>1,'offer_contact_pdf'=>$all]);
orderingAssertSame([],Pdf::stored($contactPdo,1),'Unchanged role gates must retain individual defaults.');
orderingAssertSame([1,4],array_column(Assignment::personsForPdf($contactPdo,1,['contact_output_roles'=>$all]),'id'),'Legacy block overrides leaked back after offer settings were saved.');
Pdf::save($contactPdo,1,['offer_contact_pdf_present'=>1,'offer_contact_pdf'=>array_diff_key($all,['sales'=>1])]);
Pdf::save($contactPdo,1,['offer_contact_pdf_present'=>1,'offer_contact_pdf'=>$all]);
orderingAssertSame([2,1,4],array_column(Assignment::personsForPdf($contactPdo,1),'id'),'Explicit enable must override hidden sales but retain other defaults.');
orderingAssertSame(null,Pdf::stored($contactPdo,2),'Saving one offer changed another.');
$newRoles=Pdf::forForm($contactPdo,0);
orderingAssertSame(['area_lead'=>0],$newRoles,'New offers must default to hidden area leadership.');
$newControls=(new App\Views\ViewRenderer())->render('offers/contact/pdf-controls',['contactPdfRoles'=>$newRoles]);
$dom=new DOMDocument();@$dom->loadHTML($newControls);$posted=[];
foreach($dom->getElementsByTagName('input') as $input){
    if($input->getAttribute('type')==='checkbox' && $input->hasAttribute('checked')){
        // Nur Rollenfelder; die Funktionsauswahl (offer_contact_function) ist ein eigenes Feld.
        if(!preg_match('/^offer_contact_pdf\[([^]]+)\]$/',$input->getAttribute('name'),$match))continue;
        $posted[$match[1]]=1;
    }
}
orderingAssertSame(['processor'=>1,'sales'=>1,'dispatcher'=>1],$posted,'Only area leadership must start unchecked.');
Pdf::save($contactPdo,2,['offer_contact_pdf_present'=>1,'offer_contact_pdf'=>$posted]);
orderingAssertSame(['area_lead'=>0],Pdf::forForm($contactPdo,2),'New default must survive save and reload.');
orderingAssertSame(0,Pdf::forPdf($contactPdo,2,['contact_output_roles'=>$all])['area_lead'],'New default must override PDF block defaults.');
Pdf::save($contactPdo,2,['offer_contact_pdf_present'=>1,'offer_contact_pdf'=>$all]);
orderingAssertSame(1,Pdf::forForm($contactPdo,2)['area_lead'],'Area leadership must remain selectable.');
Pdf::save($contactPdo,1,['offer_contact_pdf_present'=>1,'offer_contact_pdf'=>$posted]);
orderingAssertSame(false,in_array(4,array_column(Assignment::personsForPdf($contactPdo,1),'id'),true),'Unchecked default must suppress the derived lead in PDF persons.');
Pdf::save($contactPdo,1,['offer_contact_pdf_present'=>1,'offer_contact_pdf'=>$all]);
orderingAssertSame(true,in_array(4,array_column(Assignment::personsForPdf($contactPdo,1),'id'),true),'Re-enabled leadership must return to PDF persons.');
$controls=(new App\Views\ViewRenderer())->render('offers/contact/pdf-controls',['contactPdfRoles'=>['sales'=>0,'processor'=>1]]);
orderingAssertSame(4,substr_count($controls,'name="offer_contact_pdf['),'Four PDF function controls required.');
orderingAssertSame(3,substr_count($controls,'name="offer_contact_function['),'Three function display controls required (Einleitung, Signatur, Kontaktbaustein).');
orderingAssertSame(true,str_contains($controls,'id="offer-contact-pdf"'),'Deep link target missing.');
echo "offer contact PDF controls tests passed\n";
