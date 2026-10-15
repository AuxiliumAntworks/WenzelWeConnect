<?php
declare(strict_types=1);
require __DIR__.'/support/offer_text_content_bootstrap.php';

use App\Services\OfferTextVariableService as Variables;
use App\Services\OfferSignatureService as Signature;
use App\Services\OfferMailVariableMap as Mail;
use App\Services\EditorVariableCatalogService as Catalog;
use App\Views\OfferContentRenderer as Content;

$contactPdo->query('ALTER TABLE global_text_variables ADD COLUMN label TEXT');
$contactPdo->query('ALTER TABLE global_text_variables ADD COLUMN description TEXT');
$contactPdo->exec("UPDATE wenzel_contacts SET phone='+43 316 111', mobile='+43 664 222' WHERE id=2");
$contactPdo->exec("INSERT INTO offer_contact_assignments (offer_id,contact_id,assignment_role,show_on_pdf) VALUES (10,2,'processor',0)");
foreach(['offer-text','offer-mail','offer-sales','sales-reminder','approval-granted'] as $context) {
    $items=array_values(array_filter(Catalog::items($context),static fn($item)=>$item['token']==='{mandant_innendienst_mobil}'));
    contactRoleAssert(count($items)===1,'Picker must contain exactly one mobile entry in '.$context);
    orderingAssertSame('Innendienst – Mobiltelefon',$items[0]['label'],'Picker label wrong');
}
if($path=getenv('PROCESSOR_MOBILE_CATALOG'))file_put_contents($path,json_encode(Catalog::items('offer-text'),JSON_THROW_ON_ERROR));
$offer=textTestOffer();
$tokens=['{mandant_innendienst_mobil}','{{mandant_innendienst_mobil}}','{wenzel_innendienst_mobil}','{{wenzel_innendienst_mobil}}'];
foreach(['+43 664 222','',null,'   ','+43 664 333-44'] as $mobile) {
    $contactPdo->prepare('UPDATE wenzel_contacts SET mobile=? WHERE id=2')->execute([$mobile]);
    $expected=trim((string)$mobile)!=='' ? $mobile : '+43 316 111';
    $processor=Signature::contactForRole(10,'processor',104);
    $map=Variables::placeholderMap($offer,10,104);
    $mail=Mail::build($offer,[],'',$processor,null,'','',[],'','','','','',[]);
    foreach($tokens as $token) {
        orderingAssertSame($expected,$map[$token]??null,'Offer mobile missing: '.$token);
        orderingAssertSame($expected,$mail[$token]??null,'Mail mobile missing: '.$token);
        orderingAssertSame('Mobil: '.$expected,Variables::replace('Mobil: '.$token,$offer,10,104),'Text replacement wrong');
    }
    orderingAssertSame('+43 316 111',$map['{mandant_innendienst_telefon}'],'Existing phone changed');
    $html=Content::htmlForPdf('<p>Mobil: {mandant_innendienst_mobil}</p>',$offer,10,null,null,104);
    contactRoleAssert(!str_contains($html,'{mandant_innendienst_mobil}'),'Legacy PDF did not resolve mobile');
    contactRoleAssert(str_contains($html,$expected),'Legacy PDF lost mobile');
}
$contactPdo->exec("UPDATE wenzel_contacts SET mobile='<script>alert(1)</script> & Test' WHERE id=2");
$html=Content::htmlForPdf('<p>{mandant_innendienst_mobil}</p>',$offer,10,null,null,104);
contactRoleAssert(!str_contains($html,'<script>')&&str_contains($html,'&lt;script&gt;'),'Mobile injected HTML');
$contactPdo->exec("UPDATE wenzel_contacts SET mobile='', phone='<script>alert(1)</script> & Test' WHERE id=2");
$html=Content::htmlForPdf('<p>{mandant_innendienst_mobil}</p>',$offer,10,null,null,104);
contactRoleAssert(!str_contains($html,'<script>')&&str_contains($html,'&lt;script&gt;'),'Fallback phone injected HTML');
$contactPdo->exec("DELETE FROM offer_contact_assignments WHERE offer_id=10 AND assignment_role='processor'");
$fallback=Variables::placeholderMap($offer,10,104);
orderingAssertSame(Signature::contactMobileOrPhone(Signature::contactForRole(10,'processor',104)),$fallback[$tokens[0]],'Existing role fallback changed');
$empty=Mail::build($offer,[],'',null,null,'','',[],'','','','','',[]);
foreach($tokens as $token)orderingAssertSame('',$empty[$token],'Absent contact inherited mobile');
echo "Processor mobile fallback: text, mail, legacy PDF, four aliases, separate/empty values, escaping, role fallback and five editor contexts passed.\n";

foreach([null,[],['mobile'=>null,'phone'=>null],['mobile'=>'  ','phone'=>'  ']] as $emptyContact) orderingAssertSame('',Signature::contactMobileOrPhone($emptyContact),'Empty contact must stay empty');
orderingAssertSame('+43 316 111',Signature::contactMobileOrPhone(['phone'=>'+43 316 111']),'Missing mobile field must fall back');
orderingAssertSame('',Signature::contactValue(['mobile'=>'','phone'=>'+43 316 111'],'mobile'),'Other raw mobile variables changed');
