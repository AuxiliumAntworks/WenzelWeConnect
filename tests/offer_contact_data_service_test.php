<?php
declare(strict_types=1);
require __DIR__.'/support/offer_contact_bootstrap.php';

use App\Services\OfferContactDataService as Data;

contactTestSettings(['wenzel_company_contact_central_json'=>'{"company_name":"Example & Co","unknown":"ignore","zip":"00100"}',
    'wenzel_company_contact_branches_json'=>'[null,{}, {"name":" South ","zip":" 00200 ","phone":" 123 "}]']);
$company = Data::companyData();
orderingAssertSame('00100',$company['central']['zip'],'Company postal zero lost.');
orderingAssertSame(false,array_key_exists('unknown',$company['central']),'Unknown company property survived.');
orderingAssertSame([['name'=>'South','street'=>'','zip'=>'00200','city'=>'','country'=>'','phone'=>'123','email'=>'']],$company['branches'],'Branch normalization changed.');
contactTestSettings(['wenzel_company_contact_central_json'=>'broken','wenzel_company_contact_branches_json'=>'null']);
orderingAssertSame(['central'=>Data::companyDefaults(),'branches'=>[]],Data::companyData(),'Malformed legacy company data lost defaults.');
Data::saveCompany(['company_name'=>'Saved <Company>','legal_notes'=>"First\nSecond"],[4=>['name'=>'Branch']]);
Data::saveCompanyPdfSettings('  ', 'invalid');
contactTestRefreshSettings();
orderingAssertSame('Saved <Company>',Data::companyData()['central']['company_name'],'Company setting was not persisted.');
orderingAssertSame("First\nSecond",Data::companyData()['central']['legal_notes'],'Multiline company text changed.');
orderingAssertSame('Firmenkontaktdaten Wenzel',Data::companyPdfSettings()['title'],'Blank PDF title fallback changed.');
orderingAssertSame('none',Data::companyPageFlowMode(),'Invalid page flow fallback changed.');
Data::saveCompanyPdfSettings('New title','before');
contactTestRefreshSettings();
orderingAssertSame('New title',Data::companyPdfSettings()['title'],'Settings upsert did not update title.');
orderingAssertSame('before',Data::companyPageFlowMode(),'Settings upsert did not update page flow.');

Data::saveBooking([null, ['title'=>'Empty'], ['phone'=>' 123 ','area_name'=>' Road ','sort_order'=>20,'is_active'=>1], ['email'=>' mail@example.test ','title'=>' First ','sort_order'=>10,'is_active'=>1], ['email'=>'hidden@example.test','is_active'=>0]]);
contactTestRefreshSettings();
$booking = Data::bookingData();
orderingAssertSame(['First','Road','Allgemein'],array_column($booking,'title'),'Booking cleanup/default titles or order changed.');
orderingAssertSame(['mail@example.test',''],array_column(Data::bookingRowsForPdf(null),'email'),'Inactive central booking row was printed.');
Data::saveBooking([['email'=>'replacement@example.test','is_active'=>1]]);
contactTestRefreshSettings();
orderingAssertSame(['replacement@example.test'],array_column(Data::bookingData(),'email'),'Booking upsert retained obsolete rows.');

logisticsTestBlock(10,'warehouse.logistics',['warehouse_order_email'=>'store@example.test','warehouse_location'=>'Graz'],0,3);
logisticsTestBlock(11,'warehouse.logistics',['warehouse_order_email'=>'STORE@example.test','warehouse_location'=>'Graz'],0,3);
logisticsTestBlock(12,'warehouse.logistics',['warehouse_order_email'=>'hidden@example.test'],0,3,null,0);
logisticsTestBlock(13,'warehouse.logistics',['warehouse_order_email'=>'other@example.test'],0,4);
orderingAssertSame(['store@example.test'],array_column(Data::warehouseBookingContacts(3),'email'),'Warehouse offer/active boundary or deduplication changed.');
orderingAssertSame(['store@example.test'],array_column(Data::bookingRowsForPdf(3),'email'),'Offer-specific warehouse mail did not replace central defaults.');
orderingAssertSame([],Data::warehouseBookingContacts(0),'Invalid offer acquired warehouse contacts.');

// Use the real offer profile when no offer-specific mail exists; retain the
// existing fallback when none of the configured contacts matches that profile.
$contactPdo->exec("INSERT INTO offer_blocks (id,code,name,structure_area_key) VALUES (5,'warehouse.logistics','Lagerlogistik','warehouse_logistics')");
logisticsTestBlock(50,'warehouse.logistics',[],0,5);
$contactPdo->exec('UPDATE offer_block_instances SET block_id=5 WHERE id=50');
contactTestSettings(['wenzel_booking_contacts_json'=>json_encode([
    ['title'=>'Warehouse','area_name'=>'Lagerlogistik','email'=>'warehouse@example.test','is_active'=>1],
    ['title'=>'Sea','area_name'=>'Seefracht','email'=>'sea@example.test','is_active'=>1],
],JSON_THROW_ON_ERROR)]);
orderingAssertSame(['warehouse@example.test'],array_column(Data::bookingRowsForPdf(5),'email'),'Offer profile did not filter central booking contacts.');
contactTestSettings(['wenzel_booking_contacts_json'=>'[{"title":"Sea","area_name":"Seefracht","email":"sea@example.test","is_active":1}]']);
orderingAssertSame(['sea@example.test'],array_column(Data::bookingRowsForPdf(5),'email'),'Legacy profile mismatch removed all active booking contacts.');
echo "offer contact data service test passed\n";
