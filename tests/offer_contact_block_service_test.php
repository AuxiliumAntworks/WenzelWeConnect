<?php
declare(strict_types=1);
require __DIR__.'/support/offer_contact_bootstrap.php';

use App\Services\OfferContactBlockService as Contact;
use App\Services\OfferBlockOrderingService as Ordering;

orderingAssertSame(['processor'=>1,'sales'=>1,'dispatcher'=>1,'area_lead'=>1], Contact::outputRoles([]), 'Legacy role defaults changed.');
orderingAssertSame(['processor'=>0,'sales'=>0,'dispatcher'=>0,'area_lead'=>0], Contact::outputRoles(['contact_output_roles'=>[]]), 'Explicitly empty output selection was replaced by defaults.');
orderingAssertSame(['processor'=>0,'sales'=>1,'dispatcher'=>0,'area_lead'=>0], Contact::outputRoles([], ['sales'=>1]), 'Legacy role overrides changed.');
orderingAssertSame(['processor'=>0,'sales'=>0,'dispatcher'=>1,'area_lead'=>0], Contact::outputRoles(['contact_output_roles'=>['dispatcher'=>'1','mailbox'=>1]]), 'Unsupported output role survived.');
foreach (['wenzel.contact_placeholder'=>'company_contact', 'wenzel.contact_persons_placeholder'=>'contact_persons', 'wenzel.booking_contact_placeholder'=>'booking_contact'] as $code=>$source) {
    $block = ['block_code'=>$code,'data_json'=>'{"placeholder_source":"company_contact"}'];
    orderingAssertSame($source, Contact::placeholderSource($block, ['placeholder_source'=>'other']), 'Canonical contact code lost precedence over stale data.');
    orderingAssertSame($source === 'company_contact', Contact::isCompany($block), 'Company classifier changed.');
    orderingAssertSame($source === 'contact_persons', Contact::isPersons($block), 'Persons classifier changed.');
    orderingAssertSame($source === 'booking_contact', Contact::isBooking($block), 'Booking classifier changed.');
}
orderingAssertSame(false, Contact::isCompany(['block_code'=>'terms.a']), 'Unrelated block became a contact placeholder.');
orderingAssertSame([12=>true,13=>true], Contact::selectedChildIds(['block_code'=>'wenzel.contact_group','data_json'=>'{"contact_child_ids":[12,"13",12,0,-1]}']), 'Legacy child IDs were not normalized.');

$blocks = [orderingTestBlock(10,'wenzel.contact_group',10),orderingTestBlock(11,'wenzel.contact_placeholder',11,10),orderingTestBlock(12,'wenzel.contact_persons_placeholder',12,10),orderingTestBlock(13,'wenzel.booking_contact_placeholder',13,10),
    orderingTestBlock(20,'wenzel.contact_group',20),orderingTestBlock(21,'wenzel.contact_placeholder',21,20),orderingTestBlock(22,'wenzel.contact_persons_placeholder',22,20),orderingTestBlock(23,'wenzel.booking_contact_placeholder',23,20)];
$prepared = Ordering::prepareInstances($blocks);
foreach ([0=>[11,12,13],4=>[21,22,23]] as $index=>$ids) {
    $sections = Contact::sectionsForOutput($prepared,$prepared[$index]);
    orderingAssertSame($ids, array_column(array_merge(...array_values($sections)),'id'), 'Visible contact number filter mixed groups.');
}
$legacySections = Contact::sectionsForOutput($blocks, ['display_number'=>'']);
orderingAssertSame([11,21], array_column($legacySections['company'],'id'), 'Legacy missing-number fallback changed.');
orderingAssertSame([11=>true,12=>true,13=>true,21=>true,22=>true,23=>true], Contact::childIds($blocks), 'Contact child lookup changed.');

logisticsTestBlock(100,'wenzel.contact_group',['contact_child_suppressed_sources'=>['contact_persons','booking_contact']],0,1);
logisticsTestBlock(110,'wenzel.contact_placeholder',[],0,1,null,0);
orderingAssertSame(true, Contact::childDeletedOrSuppressed($contactPdo,1,'persons'), 'Explicitly suppressed persons section was revived.');
orderingAssertSame(true, Contact::childDeletedOrSuppressed($contactPdo,1,'auftragskontakt'), 'Booking suppression alias changed.');
orderingAssertSame(true, Contact::childDeletedOrSuppressed($contactPdo,1,'company'), 'Disabled company child was revived.');
orderingAssertSame(false, Contact::childDeletedOrSuppressed($contactPdo,2,'persons'), 'Suppression crossed offer boundary.');
orderingAssertSame(false, Contact::childDeletedOrSuppressed($contactPdo,0,'persons'), 'Invalid offer acquired suppression.');
orderingAssertSame(false, Contact::childDeletedOrSuppressed($contactPdo,1,'unknown'), 'Unknown key acquired suppression.');
logisticsTestBlock(200,'wenzel.contact_group',['contact_child_suppressed_sources'=>[]],0,1);
orderingAssertSame(false, Contact::childDeletedOrSuppressed($contactPdo,1,'persons'), 'Latest active legacy group no longer controls suppression.');
echo "offer contact block service test passed\n";
