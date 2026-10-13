<?php
declare(strict_types=1);
require __DIR__.'/support/offer_contact_bootstrap.php';
use App\Services\OfferStructureLayout;
use App\Services\OfferStructureService;
use App\Views\OfferContactRenderer;
$parent=['id'=>500,'block_code'=>'wenzel.contact_group','display_number'=>'4'];
$blocks=[$parent];
foreach([[501,'wenzel.contact_placeholder',30],[502,'wenzel.contact_persons_placeholder',20],[503,'wenzel.booking_contact_placeholder',10]] as [$id,$code,$rank]){
 $blocks[]=['id'=>$id,'block_code'=>$code,'structure_parent_id'=>500,'display_number'=>'4.'.($id-500),'data_json'=>json_encode(['offer_manual_order'=>$rank])];
}
$rows=['_contactPresentation'=>App\Services\OfferContactPresentationService::context($contactPdo,1)];
foreach($blocks as &$block)$block['_contactPresentation']=$rows['_contactPresentation'];unset($block);
$html=OfferContactRenderer::groupPdfHtml($blocks,['id'=>1],$rows,$parent,new OfferStructureLayout(OfferStructureService::rules()));
orderingAssertSame(true,str_contains($html,'4.1 Auftragskontakt')&&str_contains($html,'4.2 Ansprechpartner')&&str_contains($html,'4.3 Unternehmen'),'PDF contact headings ignore saved arrow order');
orderingAssertSame(true,strpos($html,'4.1 Auftragskontakt')<strpos($html,'4.2 Ansprechpartner')&&strpos($html,'4.2 Ansprechpartner')<strpos($html,'4.3 Unternehmen'),'PDF contact output order differs');
file_put_contents('/private/tmp/weconnect-order-arrows-20261013/contact-pdf.html',$html);
echo "PASS: actual contact PDF HTML follows manual section order and numbering.\n";
