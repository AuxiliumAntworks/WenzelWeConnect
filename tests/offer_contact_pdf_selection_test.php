<?php
declare(strict_types=1);
require __DIR__.'/support/offer_contact_bootstrap.php';

use App\Services\OfferContactAssignmentService as Assignment;

orderingAssertSame([1,4], array_column(Assignment::personsForPdf($contactPdo,1),'id'), 'PDF visibility, inactive contacts or derived area lead changed.');
orderingAssertSame([2,1], array_column(Assignment::personsForPdf($contactPdo,1,['contact_output_roles'=>['sales'=>1,'processor'=>1]]),'id'), 'Explicit output roles did not override legacy PDF flags or suppress other roles.');
orderingAssertSame([], Assignment::personsForPdf($contactPdo,1,['contact_output_roles'=>[]]), 'Explicit empty output selection fell back to contacts.');
orderingAssertSame([9], array_column(Assignment::personsForPdf($contactPdo,2),'id'), 'Person selection crossed offer boundary.');
orderingAssertSame([], Assignment::personsForPdf($contactPdo,99), 'Offer without assignments fell back to unrelated master contacts.');
$contactPdo->exec("INSERT INTO offer_contact_assignments (offer_id,contact_id,assignment_role,show_on_pdf) VALUES (1,8,'sales',1)");
orderingAssertSame([1,4], array_column(Assignment::personsForPdf($contactPdo,1),'id'), 'Invalid role assignment bypassed validation.');
logisticsTestBlock(4500,'freight.spot',[],0,1);
$contactPdo->exec('UPDATE offer_block_instances SET block_id=45 WHERE id=4500');
orderingAssertSame([1], array_column(Assignment::personsForPdf($contactPdo,1),'id'), 'Pure daily-price offer acquired an area lead.');
orderingAssertSame([2,1], array_column(Assignment::personsForPdf($contactPdo,1,['contact_output_roles'=>['processor'=>1,'sales'=>1,'dispatcher'=>1,'area_lead'=>1]]),'id'), 'Daily-price output included dispatcher or area lead.');
$contactPdo->exec('DELETE FROM offer_block_instances WHERE id=4500');
orderingAssertSame([2,1], array_column(Assignment::personsForPdf($contactPdo,null),'id'), 'Contextless preview lost active PDF defaults.');
$contactPdo->exec('UPDATE wenzel_contacts SET show_on_pdf_default=0');
$previewIds = array_column(Assignment::personsForPdf($contactPdo,null),'id');
orderingAssertSame(true, in_array(8,$previewIds,true) && !in_array(7,$previewIds,true), 'Empty-default preview fallback included inactive or omitted active contacts.');
orderingAssertSame([], Assignment::personsForPdf($contactPdo,99), 'Preview fallback leaked into a real offer.');

// Historical visibility column and function-title fallback remain readable.
$contactPdo->query('ALTER TABLE offer_contact_assignments DROP COLUMN show_on_pdf');
$contactPdo->query('ALTER TABLE wenzel_contacts DROP COLUMN function_title');
$rows = Assignment::personsForPdf($contactPdo,1);
orderingAssertSame([1,4],array_column($rows,'id'),'Legacy show_on_offer visibility changed.');
orderingAssertSame('Role 1',$rows[0]['function_title'],'Missing function_title did not use role_title.');

// Department order mail takes precedence over historical manual/area mailboxes,
// even when the selected dispatcher is hidden in the persons section.
$contactPdo->exec('UPDATE wenzel_contact_departments SET order_mail_contact_id=6 WHERE id=10');
$booking = Assignment::dispatcherBookingContacts(1);
orderingAssertSame(['contact6@example.test'],array_column($booking,'email'),'Department mail precedence or duplicate handling changed.');
$contactPdo->exec('UPDATE wenzel_contact_departments SET order_mail_contact_id=NULL WHERE id=10');
$booking = Assignment::dispatcherBookingContacts(1);
orderingAssertSame(true,in_array('contact5@example.test',array_column($booking,'email'),true),'Legacy mailbox fallback disappeared.');
orderingAssertSame([],Assignment::dispatcherBookingContacts(99),'Booking contacts crossed offer boundary.');
orderingAssertSame([],Assignment::dispatcherBookingContacts(0),'Invalid offer acquired booking contacts.');
$contactPdo->exec("DELETE FROM offer_contact_assignments WHERE offer_id=1 AND assignment_role='area_lead'");
orderingAssertSame([4],array_column(Assignment::personsForPdf($contactPdo,1,['contact_output_roles'=>['area_lead'=>1]]),'id'),'Derived lead lookup failed when assignment sort_order exists but the lead assignment is missing.');
echo "offer contact PDF selection test passed\n";
