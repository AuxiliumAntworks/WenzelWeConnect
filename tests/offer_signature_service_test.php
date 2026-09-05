<?php
declare(strict_types=1);
require __DIR__.'/support/offer_signature_bootstrap.php';

use App\Services\OfferSignatureService as Signature;

$pdo = $contactPdo;
orderingAssertSame('',Signature::contactValue(null,'name'),'Missing contact has a value.');
orderingAssertSame('123',Signature::contactValue(['phone'=>'','mobile'=>'123'],'phone'),'Mobile fallback changed.');
orderingAssertSame('',Signature::contactValue(['department'=>'Sales'],'department'),'Hidden department label was restored.');
orderingAssertSame("One\nTwo\n\nThree",Signature::preserveLines(" <p>One<br>Two</p><p><br></p><p>Three</p> "),'HTML paragraphs lost their line breaks.');
orderingAssertSame("A & B\nC",Signature::preserveLines(" A&nbsp; &amp; B \r\n C "),'Entities or CRLF normalization changed.');
orderingAssertSame('mail@example.test',Signature::normalizeText('[Name](mailto:mail@example.test)'),'Markdown mail link lost its address.');
orderingAssertSame('Website',Signature::normalizeText('[Website](https://example.test/)'),'Markdown website label changed.');
$editor = json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'Hello <b>World</b>']],['type'=>'list','data'=>['items'=>['First',['content'=>'Second<br>Line']]]]]],JSON_THROW_ON_ERROR);
orderingAssertSame("Hello World\n• First\n• Second\nLine",Signature::preserveLines($editor),'Editor.js paragraph/list normalization changed.');

// Direct text wins; explicit identity is used only when the user row omits an ID.
$_SESSION['user_id'] = 102;
orderingAssertSame('Direct',Signature::effectiveUserPlain(['id'=>101,'signature_text'=>'<p>Direct</p>'],102),'Direct signature lost precedence.');
orderingAssertSame('Author signature',Signature::effectiveUserPlain([],101),'Explicit user ID was ignored.');
orderingAssertSame('Author signature',Signature::effectiveUserPlain(['id'=>101],102),'Provided user row lost precedence over fallback identity.');
orderingAssertSame('Linked contact signature',Signature::effectiveUserPlain(['id'=>103],null),'Linked-contact signature fallback failed.');
orderingAssertSame('Linked contact signature',Signature::effectiveUserPlain(['id'=>104],null),'Contact email fallback failed.');
orderingAssertSame('Author signature',Signature::effectiveUserPlain(['id'=>0,'email'=>' CONTACT1@EXAMPLE.TEST '],null),'User lookup by trimmed email failed.');
orderingAssertSame('',Signature::effectiveUserPlain([],null),'Missing identity fell back to the ambient session.');

$pdo->exec("INSERT INTO users (id,wenzel_contact_id,name,email,signature_text,status) VALUES (201,9,'A locked','locked@example.test','Locked text','locked'),(202,9,'Z active','active@example.test','Active text','active')");
$contact = signatureTestContact(9);
$contact['signature_text'] = 'Contact text';
orderingAssertSame('Active text',Signature::linkedUserPlain($contact),'Linked user status precedence changed.');
orderingAssertSame('Active text',Signature::effectiveContactPlain($contact),'Contact text replaced an available linked user signature.');
orderingAssertSame('Contact only',Signature::effectiveContactPlain(['id'=>0,'signature_text'=>'Contact only']),'Unlinked contact text missing.');
orderingAssertSame('',Signature::effectiveContactPlain(null),'Missing contact produced signature text.');

// Explicit role variables ignore contact-block visibility and remain offer-bound.
orderingAssertSame(2,Signature::contactForRole(1,'sales',104)['id'],'Hidden sales contact missing from explicit signature variable.');
orderingAssertSame(9,Signature::contactForRole(2,'sales',104)['id'],'Missing sales contact did not fall back to the same offer processor.');
orderingAssertSame(null,Signature::contactForRole(1,'dispatcher',104),'Unsupported signature role accepted.');
orderingAssertSame([1],array_column(array_column(Signature::visibleContacts(1),'contact'),'id'),'Combined signature ignored visibility or included an inactive contact.');
$foreign = contactAssignmentRows(2);
orderingAssertSame(1,Signature::contactForRole(10,'sales',104)['id'],'Missing assignment lost the author fallback.');
orderingAssertSame([1],array_column(contactAssignmentRows(10),'contact_id'),'Author fallback did not persist processor assignment.');
orderingAssertSame($foreign,contactAssignmentRows(2),'Author fallback touched another offer.');
$audit = $pdo->query('SELECT * FROM audit_logs ORDER BY id DESC LIMIT 1')->fetch();
contactRoleAssert($audit['user_id'] === 104 && $audit['entity_id'] === '10' && $audit['event_type'] === 'offer.processor.auto_assigned','Author assignment lost explicit audit identity.');
Signature::contactForRole(10,'processor',102);
orderingAssertSame(1,(int)$pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn(),'Repeated signature resolution generated duplicate audit entries.');
orderingAssertSame(0,Signature::contactForRole(13,'processor',104)['id'],'Synthetic author display fallback disappeared.');
orderingAssertSame([],contactAssignmentRows(13),'Synthetic author was inserted as a real contact.');

// Optional legacy columns may be absent without preventing email resolution.
$pdo->query('ALTER TABLE users DROP COLUMN wenzel_contact_id');
orderingAssertSame('Sales signature',Signature::effectiveUserPlain(['id'=>105],null),'Legacy user schema lost email fallback.');
orderingAssertSame('Legacy text',Signature::effectiveContactPlain(['id'=>30,'signature_text'=>'Legacy text']),'Legacy schema prevented contact-text fallback.');
echo "offer signature service test passed\n";
