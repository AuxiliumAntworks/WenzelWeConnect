<?php
declare(strict_types=1);
require __DIR__.'/support/offer_contact_roles_bootstrap.php';
use App\Services\SalesAssignmentService as Sales;
use App\Services\CustomerOfferContactService as CustomerContacts;
use App\Services\OfferContactAssignmentService as Contacts;

$pdo=$contactPdo;
function salesDenied(callable $operation): void {
    try{$operation();}catch(RuntimeException){return;}
    throw new RuntimeException('Expected assignment denial.');
}
// A second valid sales contact and an inactive one.
$pdo->exec('UPDATE wenzel_contacts SET is_sales=1 WHERE id IN (8,7)');
$forged=['wenzel_contacts_present'=>'1','wenzel_contacts'=>['sales'=>[8]],'wenzel_sales_contact_id'=>8];
Sales::fromOfferForm($pdo,10,10,$forged,false,true);
orderingAssertSame([2],Sales::offerSalesIds($pdo,10),'Customer sales must override forged new-offer fields.');
$pdo->exec('UPDATE offer_contact_assignments SET show_on_pdf=0,sort_order=73 WHERE offer_id=10');
$original=contactAssignmentRows(10);
Sales::fromOfferForm($pdo,10,10,$forged,false,false);
Sales::fromOfferForm($pdo,10,10,['wenzel_contacts_present'=>1],false,false);
Contacts::saveAssignments($pdo,10,[['role'=>'sales','contact_id'=>8,'show_on_pdf'=>1]]);
orderingAssertSame($original,contactAssignmentRows(10),'Unprivileged replacement/removal must preserve complete saved sales rows.');
salesDenied(fn()=>Sales::saveOffer($pdo,10,[8],false));
salesDenied(fn()=>Sales::saveCustomer($pdo,10,8,false));
Sales::fromOfferForm($pdo,10,10,$forged,true,false);
orderingAssertSame([8],Sales::offerSalesIds($pdo,10),'Explicitly permitted offer edit failed.');
Sales::fromOfferForm($pdo,11,10,$forged,true,true);
orderingAssertSame([2],Sales::offerSalesIds($pdo,11),'Privileged new offer must also inherit its customer.');
Sales::fromOfferForm($pdo,10,12,$forged,false,false,true);
orderingAssertSame([],Sales::offerSalesIds($pdo,10),'Changing to an unassigned customer must remove the previous customer sales.');
Sales::fromOfferForm($pdo,10,10,$forged,false,false,true);
orderingAssertSame([2],Sales::offerSalesIds($pdo,10),'Customer change must inherit the new customer sales.');
Sales::fromOfferForm($pdo,13,12,$forged,false,true);
orderingAssertSame([],Sales::offerSalesIds($pdo,13),'No default must not authorize an arbitrary submitted sales contact.');
Sales::fromOfferForm($pdo,14,11,[],false,true);
orderingAssertSame([],Sales::offerSalesIds($pdo,14),'A customer default with the wrong role must not be inherited.');
Sales::fromOfferForm($pdo,15,10,[],false,false);
orderingAssertSame([2],Sales::offerSalesIds($pdo,15),'Missing assignment on an existing offer must inherit.');
salesDenied(fn()=>Sales::saveOffer($pdo,10,[7],true));
orderingAssertSame([2],Sales::offerSalesIds($pdo,10),'Invalid change must retain the original assignment.');
Sales::saveOffer($pdo,10,[8,8,2],true);
orderingAssertSame([2,8],Sales::offerSalesIds($pdo,10),'Valid multiple assignments must be deduplicated.');
CustomerContacts::save($pdo,10,['default_processor_contact_id'=>1,'default_sales_contact_id'=>8],false,101);
orderingAssertSame(2,Sales::customerSalesId($pdo,10),'Forged customer contact action changed sales.');
orderingAssertSame(1,(int)$pdo->query('SELECT default_processor_contact_id FROM customers WHERE id=10')->fetchColumn(),'Innendienst must remain editable.');
CustomerContacts::save($pdo,10,['default_processor_contact_id'=>1,'default_sales_contact_id'=>8],true,101);
orderingAssertSame(8,Sales::customerSalesId($pdo,10),'Authorized customer update failed.');
CustomerContacts::save($pdo,10,['default_processor_contact_id'=>1],false,101);
orderingAssertSame(8,Sales::customerSalesId($pdo,10),'Omitted disabled customer input cleared sales.');
Sales::fromOfferForm($pdo,10,10,['wenzel_contacts_present'=>1],true,false);
orderingAssertSame([],Sales::offerSalesIds($pdo,10),'Authorized explicit removal failed.');
echo "sales assignment service test passed\n";
