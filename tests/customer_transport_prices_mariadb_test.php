<?php
declare(strict_types=1);
require __DIR__.'/support/customer_transport_prices_fixture.php';
use App\Services\CustomerTransportPrices as Prices;
use App\Tenancy\LeadRecordAccess;
$p=transportPdo();$db='wc_transport_prices_'.bin2hex(random_bytes(5));$p->exec('CREATE DATABASE `'.$db.'` CHARACTER SET utf8mb4');
function priceReject(callable $fn,int $status): void {try {$fn();}catch(RuntimeException $e){transportCheck($e->getCode()===$status,'Unexpected rejection '.$e->getMessage());return;}throw new RuntimeException('Forbidden operation accepted');}
try {
 $p->exec('USE `'.$db.'`');priceSchema($p);$_SESSION=['user_id'=>1];$_ENV['TENANT_LEAD_WORKFLOWS']='0';$_ENV['TENANT_WORKSPACE']='0';
 $s=new Prices($p,1,null);transportCheck(App\Services\TransportPriceLeadService::forLead($p,51)===null,'Summary failed without migration');transportCheck(!$s->page(1)['ready'],'Missing migration not handled');
 $sql=file_get_contents(__DIR__.'/../_database/migrations/467_customer_transport_prices.sql');$p->exec($sql);$p->exec($sql);
 $measurements=[];foreach([25,100] as $size){$q0=(int)$p->query("SHOW SESSION STATUS LIKE 'Questions'")->fetch()['Value'];$t0=hrtime(true);$measured=$s->page(1,1,$size);$ms=(hrtime(true)-$t0)/1e6;$q1=(int)$p->query("SHOW SESSION STATUS LIKE 'Questions'")->fetch()['Value'];$measurements[]=['size'=>$size,'rows'=>count($measured['rows']),'statements'=>$q1-$q0-1,'ms'=>round($ms,2)];}
 transportCheck($measurements[0]['statements']===$measurements[1]['statements'],'Per-row queries introduced');
 $plan=$p->query("EXPLAIN SELECT r.id,p.price_eur FROM leads l JOIN public_lead_requests r ON r.lead_id=l.id LEFT JOIN customer_transport_prices p ON p.request_id=r.id WHERE l.customer_id=1 AND l.deleted_at IS NULL AND r.request_kind='order' ORDER BY r.id DESC LIMIT 25")->fetchAll();
 $beforeLeads=$p->query('SELECT id,customer_id,tenant_id,deleted_at,start_at,created_at,source,metadata_json,status_code,completed_at FROM leads ORDER BY id')->fetchAll();
 $before=$p->query('SELECT * FROM public_lead_requests ORDER BY id')->fetchAll();$beforeParts=$p->query('SELECT * FROM public_transport_order_parts ORDER BY id')->fetchAll();
 $start=hrtime(true);$page=$s->page(1);$elapsed=(hrtime(true)-$start)/1e6;
 transportCheck($page['total']===52 && count($page['rows'])===25,'List omits orders or includes deleted/request/other customer');
 $group=array_values(array_filter($page['rows'],fn($r)=>(int)$r['id']===51))[0];transportCheck(count($group['stops'])===2 && $group['stops'][1]['delivery_zip']==='6068','Second unloading stop lost');
 transportCheck($group['stops'][0]['order_document_id']===10 && $group['stops'][1]['delivery_document_id']===21,'Document metadata lost');
 $p->exec('UPDATE lead_documents SET lead_id=55 WHERE id=10');$scoped=array_values(array_filter($s->page(1)['rows'],fn($r)=>(int)$r['id']===51))[0];transportCheck($scoped['stops'][0]['order_document_id']===0,'Foreign document linked');$p->exec('UPDATE lead_documents SET lead_id=51 WHERE id=10');
 transportCheck(App\Services\LeadDateService::activity($group)?->format('d.m.Y')==='21.10.2026','Lead activity date not retained');
 transportCheck(App\Services\LeadDateService::activity($page['rows'][0])?->format('d.m.Y')==='23.10.2026','Lead creation fallback not retained');
 transportCheck(count($s->page(1,3)['rows'])===2,'Older orders not reachable');
 $save=$s->save(1,51,0,['internal_order_number'=>' INT-123 ','price_eur'=>'1.234,50']);transportCheck($save['ok']&&$save['price_eur']==='1234.50','Decimal roundtrip failed');
 $firstEntry=$p->query('SELECT * FROM lead_entries WHERE lead_id=51')->fetch();transportCheck($firstEntry && (int)$firstEntry['user_id']===1 && str_contains($firstEntry['entry_text'],'1.234,50 €') && str_contains($firstEntry['entry_text'],'INT-123') && str_contains($firstEntry['entry_text'],'ORD-TEST-51'),'Price snapshot missing in lead history');
 $reload=$p->query('SELECT * FROM customer_transport_prices WHERE request_id=51')->fetch();transportCheck($reload['internal_order_number']==='INT-123'&&$reload['price_eur']==='1234.50','Reload lost fields');
 priceReject(fn()=>$s->save(1,51,0,['price_eur'=>'77']),409);
 foreach(['-1','1.234','1e3','NaN','1,234','10000000000','abc',[]] as $bad) transportCheck(isset($s->save(1,51,1,['price_eur'=>$bad])['errors']['price_eur']),'Invalid price accepted');
 transportCheck(isset($s->save(1,51,1,['internal_order_number'=>str_repeat('x',121)])['errors']['internal_order_number']),'Long number accepted');
 priceReject(fn()=>$s->save(2,51,1,[]),404);priceReject(fn()=>$s->save(1,53,0,[]),404);priceReject(fn()=>$s->save(1,52,0,[]),404);
 $p->exec("CREATE TRIGGER reject_price_audit BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic failure'");
 try{$s->save(1,51,1,['price_eur'=>'9']);throw new LogicException('Audit failure accepted');}catch(PDOException){}
 transportCheck($p->query('SELECT price_eur FROM customer_transport_prices WHERE request_id=51')->fetchColumn()==='1234.50','Audit failure did not roll back');$p->exec('DROP TRIGGER reject_price_audit');
 $p->exec("CREATE TRIGGER reject_price_history BEFORE INSERT ON lead_entries FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic history failure'");
 try{$s->save(1,51,1,['price_eur'=>'8']);throw new LogicException('History failure accepted');}catch(PDOException){}
 transportCheck($p->query('SELECT price_eur FROM customer_transport_prices WHERE request_id=51')->fetchColumn()==='1234.50' && (int)$p->query('SELECT COUNT(*) FROM lead_entries')->fetchColumn()===1 && (int)$p->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn()===1,'History failure did not roll back');$p->exec('DROP TRIGGER reject_price_history');
 $s->save(1,51,1,['price_eur'=>'0']);transportCheck($p->query('SELECT price_eur FROM customer_transport_prices WHERE request_id=51')->fetchColumn()==='0.00','Zero price lost');
 $s->save(1,51,2,[]);transportCheck($p->query('SELECT price_eur FROM customer_transport_prices WHERE request_id=51')->fetchColumn()===null,'Cleared price not NULL');
 $_SESSION['user_id']=2;$editor=new Prices($p,2,new LeadRecordAccess($p,2,1));transportCheck($editor->page(1)['total']===51,'Foreign tenant row visible');$editor->save(1,51,3,['price_eur'=>'98,75']);
 priceReject(fn()=>$editor->save(1,54,0,[]),404);
 $history=App\Services\LeadDataService::entries($p,51,true,new LeadRecordAccess($p,2,1));transportCheck(count($history)===4 && $history[3]['entry_text']===$firstEntry['entry_text'] && (int)$history[0]['user_id']===2 && str_contains($history[0]['entry_text'],'98,75 €') && str_contains($history[2]['entry_text'],'Bisherige interne Auftragsnummer: INT-123') && str_contains($history[2]['entry_text'],'Bisheriger Preis: 1.234,50 €') && str_contains($history[1]['entry_text'],'Bisheriger Preis: 0,00 €'),'Overwrite/clear history lost');
 transportCheck($p->query('SELECT status_code FROM leads WHERE id=51')->fetchColumn()==='completed','Price save reopened lead');
 $summary=App\Services\TransportPriceLeadService::forLead($p,51,new LeadRecordAccess($p,2,1));transportCheck($summary['price_eur']==='98.75' && $summary['updated_by_name']==='Testperson 2','Lead summary not current');
 transportCheck(App\Services\TransportPriceLeadService::forLead($p,54,new LeadRecordAccess($p,2,1))===null,'Foreign tenant price leaked');
 $_SESSION['user_id']=3;$reader=new Prices($p,3,new LeadRecordAccess($p,3,1));transportCheck(!$reader->page(1)['editable'],'Reader has editors');priceReject(fn()=>$reader->save(1,51,4,[]),403);transportCheck(App\Services\TransportPriceLeadService::forLead($p,51,new LeadRecordAccess($p,3,1))['price_eur']==='98.75','Reader cannot see current price');
 $_SESSION['user_id']=1;$admin=new Prices($p,1,new LeadRecordAccess($p,1,2));transportCheck($admin->page(1)['total']===1,'Sysadmin without membership cannot read tenant');$admin->save(1,54,0,['price_eur'=>'7']);transportCheck(App\Services\TransportPriceLeadService::forLead($p,54,new LeadRecordAccess($p,1,2))['price_eur']==='7.00','Sysadmin summary without membership denied');
 $p->exec("UPDATE users SET status='blocked' WHERE id=1");priceReject(fn()=>$admin->save(1,54,1,[]),403);transportCheck(App\Services\TransportPriceLeadService::forLead($p,54,new LeadRecordAccess($p,1,2))===null,'Inactive/revoked actor reads summary');$p->exec("UPDATE users SET status='active' WHERE id=1;DELETE FROM user_roles WHERE user_id=1");priceReject(fn()=>$admin->save(1,54,1,[]),403);transportCheck(App\Services\TransportPriceLeadService::forLead($p,54,new LeadRecordAccess($p,1,2))===null,'Inactive/revoked actor reads summary');
 $p->exec('INSERT INTO user_roles VALUES(1,1)');$_SESSION['superadmin_view_role_id']=3;transportCheck(!(new Prices($p,1,null))->page(1)['editable'],'Role view bypass');unset($_SESSION['superadmin_view_role_id']);
 transportCheck(count(App\Services\LeadDataService::entries($p,51,true,new LeadRecordAccess($p,1,1)))===4,'Rejected writes created history');
 transportCheck($before===$p->query('SELECT * FROM public_lead_requests ORDER BY id')->fetchAll() && $beforeParts===$p->query('SELECT * FROM public_transport_order_parts ORDER BY id')->fetchAll(),'Original customer data changed');
 $p->exec("INSERT INTO customer_transport_prices VALUES(49,'ALT-49',995.00,7,1,'2026-10-22 12:00:00')");$_SESSION['user_id']=2;$editor->save(1,49,7,['internal_order_number'=>'NEU-49','price_eur'=>'1035']);
 $legacyEntry=$p->query('SELECT entry_text FROM lead_entries WHERE lead_id=49')->fetchColumn();transportCheck(str_contains($legacyEntry,'ALT-49') && str_contains($legacyEntry,'995,00 €') && str_contains($legacyEntry,'NEU-49') && str_contains($legacyEntry,'1.035,00 €') && str_contains($legacyEntry,'Testperson 1') && str_contains($legacyEntry,'Testperson 2') && str_contains($legacyEntry,'22.10.2026 12:00'),'Pre-existing price lost on first overwrite');
 $_SESSION['user_id']=1;
 transportCheck($beforeLeads===$p->query('SELECT id,customer_id,tenant_id,deleted_at,start_at,created_at,source,metadata_json,status_code,completed_at FROM leads ORDER BY id')->fetchAll(),'Unrelated lead fields changed');
 echo json_encode(['ok'=>true,'first_page_ms'=>round($elapsed,2),'peak_mib'=>memory_get_peak_usage(true)/1048576,'page_measurements'=>$measurements,'explain'=>$plan,'checks'=>'pagination, all stops, decimals, save/reload, stale write, invalid input, foreign customer/tenant, active sysadmin, editor, reader, account block, role revoke/view, audit/history rollback, immutable original orders, lead snapshots, actor identities, overwrite/clear, legacy first overwrite, unchanged completion, scoped read'],JSON_PRETTY_PRINT)."\n";
 if(in_array('--keep',$argv,true)){file_put_contents(dirname(__DIR__).'/tmp-price-db.txt',$db);$db='';}
}finally{if($db!=='')$p->exec('DROP DATABASE `'.$db.'`');}
