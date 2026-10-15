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
$contactPdo->exec("INSERT INTO offer_contact_assignments (offer_id,contact_id,assignment_role,show_on_pdf) VALUES (10,2,'sales',0)");
foreach(['offer-text','offer-mail','offer-sales','sales-reminder','approval-granted'] as $context) {
    $items=array_values(array_filter(Catalog::items($context),static fn($item)=>$item['token']==='{mandant_aussendienst_mobil}'));
    contactRoleAssert(count($items)===1,'Picker must contain exactly one mobile entry in '.$context);
    orderingAssertSame('Kundenbetreuer – Mobiltelefon',$items[0]['label'],'Picker label wrong');
}
if($path=getenv('SALES_MOBILE_CATALOG'))file_put_contents($path,json_encode(Catalog::items('offer-text'),JSON_THROW_ON_ERROR));
$offer=textTestOffer();
$tokens=['{mandant_aussendienst_mobil}','{{mandant_aussendienst_mobil}}','{wenzel_aussendienst_mobil}','{{wenzel_aussendienst_mobil}}'];
foreach(['+43 664 222','','+43 664 333-44'] as $mobile) {
    $contactPdo->prepare('UPDATE wenzel_contacts SET mobile=? WHERE id=2')->execute([$mobile]);
    $sales=Signature::contactForRole(10,'sales',104);
    $map=Variables::placeholderMap($offer,10,104);
    $mail=Mail::build($offer,[],'',null,$sales,'','',[],'','','','','',[]);
    foreach($tokens as $token) {
        orderingAssertSame($mobile,$map[$token]??null,'Offer mobile missing: '.$token);
        orderingAssertSame($mobile,$mail[$token]??null,'Mail mobile missing: '.$token);
        orderingAssertSame('Mobil: '.$mobile,Variables::replace('Mobil: '.$token,$offer,10,104),'Text replacement wrong');
    }
    orderingAssertSame('+43 316 111',$map['{mandant_aussendienst_telefon}'],'Existing phone changed');
    $html=Content::htmlForPdf('<p>Mobil: {mandant_aussendienst_mobil}</p>',$offer,10,null,null,104);
    contactRoleAssert(!str_contains($html,'{mandant_aussendienst_mobil}'),'Legacy PDF did not resolve mobile');
    if($mobile!=='')contactRoleAssert(str_contains($html,$mobile),'Legacy PDF lost mobile');
}
$contactPdo->exec("UPDATE wenzel_contacts SET mobile='<script>alert(1)</script> & Test' WHERE id=2");
$html=Content::htmlForPdf('<p>{mandant_aussendienst_mobil}</p>',$offer,10,null,null,104);
contactRoleAssert(!str_contains($html,'<script>')&&str_contains($html,'&lt;script&gt;'),'Mobile injected HTML');
$contactPdo->exec("DELETE FROM offer_contact_assignments WHERE offer_id=10 AND assignment_role='sales'");
$fallback=Variables::placeholderMap($offer,10,104);
orderingAssertSame(Signature::contactValue(Signature::contactForRole(10,'processor',104),'mobile'),$fallback[$tokens[0]],'Existing role fallback changed');
$empty=Mail::build($offer,[],'',null,null,'','',[],'','','','','',[]);
foreach($tokens as $token)orderingAssertSame('',$empty[$token],'Absent contact inherited mobile');
echo "Sales mobile: text, mail, legacy PDF, four aliases, separate/empty values, escaping, role fallback and five editor contexts passed.\n";
