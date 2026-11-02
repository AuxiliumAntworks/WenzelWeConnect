<?php
declare(strict_types=1);
function acceptanceContactRows(): array {
    $rows=pdfGenerationTestRows();
    $rows['blocks'][]=pdfDocumentTestBlock('wenzel.contact_group','Kontakt','contact_group',[],['id'=>11,'offer_id'=>10,'sort_order'=>100]);
    foreach(['wenzel.contact_placeholder','wenzel.contact_persons_placeholder','wenzel.booking_contact_placeholder'] as $i=>$code){
        $rows['blocks'][]=pdfDocumentTestBlock($code,['Unternehmen','Ansprechpartner','Auftragskontakt'][$i],'contact_placeholder',[],['id'=>12+$i,'offer_id'=>10,'structure_parent_id'=>11,'sort_order'=>110+$i]);
    }
    // Deliberately earlier raw position: the contact structure must put acceptance last.
    $rows['blocks'][]=pdfDocumentTestBlock('custom.acceptance_signature.annahme','Schriftliche Angebotsannahme','acceptance_signature',[],['id'=>15,'offer_id'=>10,'sort_order'=>105,'structure_parent_id'=>11,'structure_area_key'=>'contact_acceptance']);
    $rows['blocks']=App\Services\OfferBlockOrderingService::prepareInstances($rows['blocks']);
    return $rows;
}
