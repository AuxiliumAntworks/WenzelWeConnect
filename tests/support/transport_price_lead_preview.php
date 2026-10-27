<?php
/** Synthetic DB and session are established by customer_transport_prices_http.php. */
$pdo=$p;$leadId=(int)($_GET['id']??51);
$q=$pdo->prepare('SELECT * FROM leads WHERE id=?');$q->execute([$leadId]);$lead=$q->fetch();if(!$lead){http_response_code(404);return;}
$lead+=['subject'=>'Synthetischer Transportauftrag','description'=>'Transportauftrag mit gespeicherten Preis- und Auftragsinformationen.','customer_name'=>'Synthetischer Kunde GmbH','customer_contact_id'=>null,'contact_id'=>null,'contact_name'=>'','customer_email'=>'','customer_phone'=>'','responsible_user_id'=>2,'user_name'=>'Testperson 2','offer_id'=>null,'offer_number'=>'','tender_id'=>null,'lead_type_code'=>'request','follow_up_at'=>null,'end_at'=>null,'location'=>'','result_text'=>''];
// Route surrounding data is synthetic; the entire existing lead view is rendered unchanged.
$lead['source']='manual';
$leadEntries=App\Services\LeadDataService::entries($pdo,$leadId,true);$leadEntryComments=[];$leadDocuments=[];$leadImportedMails=[];
$detailAttendees=[];$followupUsers=[];$followupAddressOptions=[];$leadStatusLabels=App\Services\LeadCatalogService::defaultStatuses();$leadStatusOptions=$leadStatusLabels;$leadTypes=App\Services\LeadCatalogService::types();$leadCalendarEligible=false;
$leadSalesPotential=[];$leadReportOptions=[];$leadAddressMapData=[];
page_back_action('/system/leads','Zur Übersicht');page_start($lead['subject'],'Lead-Detail',kicker:$lead['customer_name']);
require $root.'/app/Admin/lead_detail_view.php';page_end();
