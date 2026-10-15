<?php
declare(strict_types=1);
require __DIR__.'/support/offer_text_content_bootstrap.php';

use App\Services\OfferSignatureService as Signature;
use App\Services\OfferTextVariableService as Variables;
use App\Services\OfferMailVariableMap;

foreach ([
    [null, ''],
    [[], ''],
    [['function_title'=>'Sales Manager','role_title'=>''], 'Sales Manager'],
    [['role_title'=>'Legacy function'], 'Legacy function'],
    [['function_title'=>null,'role_title'=>'Legacy function'], 'Legacy function'],
    [['function_title'=>'','role_title'=>'Obsolete function'], ''],
    [['function_title'=>'Sales Manager','role_title'=>'Obsolete function'], 'Sales Manager'],
] as [$contact,$expected]) {
    orderingAssertSame($expected,Signature::contactValue($contact,'role_title'),'Wrong function source or legacy fallback.');
}

$contactPdo->exec("UPDATE wenzel_contacts SET role_title='',function_title='Sales Manager' WHERE id=2");
$contactPdo->exec("UPDATE wenzel_contacts SET role_title='Old internal title',function_title='Vertrieb Innendienst' WHERE id=1");
$contactPdo->exec("INSERT INTO offer_contact_assignments (offer_id,contact_id,assignment_role,show_on_pdf) VALUES (10,2,'sales',0)");
$offer=textTestOffer();
$map=Variables::placeholderMap($offer,10,104);
$processor=Signature::contactForRole(10,'processor',104);
$sales=Signature::contactForRole(10,'sales',104);
$mail=OfferMailVariableMap::build($offer,[], '',$processor,$sales,'','',[],'','','','','',[]);
foreach (['mandant','wenzel'] as $prefix) {
    foreach (['aussendienst'=>'Sales Manager','innendienst'=>'Vertrieb Innendienst'] as $role=>$expected) {
        foreach (['{'.$prefix.'_'.$role.'_funktion}','{{'.$prefix.'_'.$role.'_funktion}}'] as $token) {
            orderingAssertSame($expected,$map[$token],'Offer function missing: '.$token);
            orderingAssertSame($expected,$mail[$token],'Mail function missing: '.$token);
            orderingAssertSame($expected,Variables::replace($token,$offer,10,104),'Text replacement failed: '.$token);
        }
    }
}
orderingAssertSame('contact2@example.test',$map['{mandant_aussendienst_email}'],'Email changed.');
$contactPdo->exec("DELETE FROM offer_contact_assignments WHERE offer_id=10 AND assignment_role='sales'");
$fallback=Variables::placeholderMap($offer,10,104);
orderingAssertSame('Vertrieb Innendienst',$fallback['{mandant_aussendienst_funktion}'],'Sales fallback uses a different function source.');
echo "Contact function variables: field precedence, intentional empty value, legacy fallback, both roles, aliases, offer text and mail passed.\n";
