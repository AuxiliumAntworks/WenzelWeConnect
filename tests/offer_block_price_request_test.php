<?php
declare(strict_types=1);
require __DIR__.'/support/offer_freight_spot_bootstrap.php';
use App\Services\OfferBlockPriceRequestService as Source;
use App\Services\OfferFreightSpotService as Spot;
$check = static function(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); };
$block=['id'=>4850,'offer_id'=>331,'customer_id'=>7,'customer_contact_id'=>8];
$relation=['spot_type'=>'piecegut','sender_stops'=>[['country'=>'AT','zip'=>'8401','schedule_note'=>'Ab 08 Uhr']], 'recipient_stops'=>[['country'=>'DE','zip'=>'80331']], 'adr'=>'1', 'positions'=>[['quantity'=>'2','loading_unit_code'=>'EUR','weight_kg'=>'500','price'=>'200']]];
$data=['spot_rows'=>Spot::rowsFromPost(['spot_ltl_relations'=>[$relation]],['EUR'=>'Europalette']), 'spot_service_date_from'=>'2026-10-02','spot_transit_time'=>'24h','spot_service_description'=>'Testtransport'];
$prefill=Source::prefill($block,$data);
$check($prefill['type']==='piecegut' && $prefill['customer_id']===7 && $prefill['contact_id']===8,'Customer/contact/type context');
$check($prefill['ltl'][0]['positions'][0]['quantity']==='2' && $prefill['ltl'][0]['positions'][0]['weight_kg']==='500','LTL positions');
$check($prefill['ltl'][0]['positions'][0]['price']==='' && $prefill['ltl'][0]['total_price']==='', 'Offer prices must not pre-answer request');
$check($prefill['ltl'][0]['sender_stops'][0]['zip']==='8401' && $prefill['ltl'][0]['adr']==='1','Route and options');
$check($prefill['loading_date_from']==='2026-10-02' && $prefill['transit_time']==='24h' && $prefill['note']==='Testtransport','Dates and notes');
$ftl=$relation; $ftl['positions']=[['quantity'=>'2','trailer'=>'Megatrailer','loading_type'=>'rear','price'=>'900'],['quantity'=>'1','trailer'=>'Planentrailer','loading_type'=>'side','price'=>'700']];
$ftlData=['spot_rows'=>Spot::rowsFromPost(['spot_ftl_relations'=>[$ftl]],[])];
$ftlPrefill=Source::prefill($block,$ftlData);
$check($ftlPrefill['type']==='ftl' && count($ftlPrefill['ftl'][0]['positions'])===2,'FTL groups and positions');
$check($ftlPrefill['ftl'][0]['positions'][0]['trailer']==='Megatrailer' && $ftlPrefill['ftl'][0]['positions'][1]['price']==='', 'FTL trailer, no inherited prices');
$check(Source::prefill($block,[])['ltl']===[], 'Empty block remains valid');
$pdo=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$pdo->exec('CREATE TABLE offers (id INTEGER,customer_id INTEGER,customer_contact_id INTEGER); CREATE TABLE offer_blocks (id INTEGER,code TEXT,name TEXT,block_type TEXT,config_json TEXT); CREATE TABLE offer_block_instances (id INTEGER,offer_id INTEGER,block_id INTEGER,is_enabled INTEGER,data_json TEXT);');
$pdo->exec("INSERT INTO offers VALUES (331,7,8); INSERT INTO offer_blocks VALUES (1,'freight.spot','Spot','text','{}'),(2,'text','Text','text','{}'); INSERT INTO offer_block_instances VALUES (4850,331,1,1,'{}'),(4851,331,1,0,'{}'),(4852,331,2,1,'{}');");
$check(Source::load($pdo,[])===null,'Standalone creation unchanged');
$check(Source::load($pdo,['source_offer_id'=>331,'source_block_instance_id'=>4850])['block_instance_id']===4850,'Valid context loaded');
foreach ([[332,4850],[331,4851],[331,4852],[331,0],[0,4850]] as [$offer,$id]) {
    try { Source::load($pdo,['source_offer_id'=>$offer,'source_block_instance_id'=>$id]); throw new RuntimeException('Invalid context accepted'); } catch (DomainException) {}
}
$_ENV['APP_ENV']='local';$_ENV['TENANT_OFFER_READS']='1';
try { Source::load($pdo,['source_offer_id'=>331,'source_block_instance_id'=>4850]); throw new RuntimeException('Tenant boundary missing'); } catch (DomainException) {}
echo "offer block price request tests passed\n";
