<?php
declare(strict_types=1);
require __DIR__.'/support/offer_text_content_bootstrap.php';

use App\Services\OfferTextVariableService as Variables;
use App\Services\OfferSignatureService as Signature;
use App\Services\EditorVariableCatalogService as Catalog;

$contactPdo->query('ALTER TABLE global_text_variables ADD COLUMN label TEXT');
$contactPdo->query('ALTER TABLE global_text_variables ADD COLUMN description TEXT');
$contactPdo->query('ALTER TABLE wenzel_contacts ADD COLUMN salutation TEXT');
$contactPdo->exec("UPDATE wenzel_contacts SET name='Maria Muster',first_name='Maria',last_name='Muster',salutation='frau',role_title='Vertrieb' WHERE id=2");
$contactPdo->exec("INSERT INTO offer_contact_assignments (offer_id,contact_id,assignment_role,show_on_pdf) VALUES (10,2,'sales',0)");
$expected=['name'=>'Maria Muster','funktion'=>'Vertrieb','anrede'=>'Frau','nachname'=>'Muster','vorname'=>'Maria','email'=>'contact2@example.test'];
$map=Variables::placeholderMap(textTestOffer(),10,104);
foreach ($expected as $suffix=>$value) {
    $key='mandant_aussendienst_'.$suffix;
    orderingAssertSame($value,$map['{'.$key.'}'],'Sales value missing: '.$key);
    orderingAssertSame($value,$map['{{'.$key.'}}'],'Double-brace sales value missing: '.$key);
    foreach (['offer-text','offer-mail','offer-sales','sales-reminder','approval-granted'] as $context) {
        contactRoleAssert(in_array('{'.$key.'}',array_column(Catalog::items($context),'token'),true),'Sales picker missing '.$key.' in '.$context);
    }
}
$contactPdo->exec("DELETE FROM offer_contact_assignments WHERE offer_id=10 AND assignment_role='sales'");
$fallback=Variables::placeholderMap(textTestOffer(),10,104);
$processor=Signature::contactForRole(10,'processor',104);
foreach (['name'=>'name','funktion'=>'role_title','anrede'=>'salutation','nachname'=>'last_name','vorname'=>'first_name','email'=>'email'] as $suffix=>$field) {
    orderingAssertSame(Signature::contactValue($processor,$field),$fallback['{wenzel_aussendienst_'.$suffix.'}'],'Sales fallback changed: '.$suffix);
    orderingAssertSame('',Signature::contactValue(null,$field),'Missing contact must stay empty');
}
orderingAssertSame('',Signature::contactValue([],'salutation'),'Missing salutation must stay empty');
echo "offer sales variables test passed\n";
