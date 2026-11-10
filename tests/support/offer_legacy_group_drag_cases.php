<?php
use App\Services\OfferStructureLayout;
use App\Services\OfferStructureService;
use App\Services\OfferServiceGroupPolicy as Policy;
use App\Services\OfferServiceGroupService as Groups;
use App\Services\OfferServiceGroupLayout as Layout;
// Runs inside the isolated MariaDB suite, with its synthetic authorization fixtures.
$pdo->exec("INSERT INTO offers VALUES(15,1,'draft',NULL,NULL)");
$insertLegacy=$pdo->prepare('INSERT INTO offer_block_instances(offer_id,block_id,block_code,title,content,data_json,sort_order,document_sort_order,group_code,structure_area,structure_parent_id,is_enabled,edit_status) VALUES(?,?,?,?,?,?,?,?,?,?,?,1,?)');
$insertLegacy->execute([15,1,'logistics.services','Bestehende Logistik-Leistungen','Eigener Gruppentext','{"preserve":true}',10,10,'logistics_container','logistics_container',null,'complete']);$legacyId=(int)$pdo->lastInsertId();
$insertLegacy->execute([15,2,'warehouse.logistics','Bisheriges Lager','Unveränderte Lagerpreise','{}',20,20,'warehouse','warehouse_logistics',$legacyId,'complete']);$oldChild=(int)$pdo->lastInsertId();
$insertLegacy->execute([15,5,'surcharge.fuel','Treibstoff mit langem individuellen Namen','Unveränderter Zuschlag','{"customer_price":"47.91"}',30,30,'charges','charges_surcharge',null,'complete']);$fuelId=(int)$pdo->lastInsertId();
$insertLegacy->execute([15,6,'terms.conditions','Eigene Bedingungen','Unveränderte Bedingungen','{}',40,40,'terms','terms',null,'complete']);$termsId=(int)$pdo->lastInsertId();
$beforeLegacy=$svc->rows(15);$projection=new OfferStructureLayout(array_column(OfferStructureService::defaultRules(),null,'area_key'));
$run('assign',['block_id'=>$fuelId,'group_id'=>$legacyId],1,15);
$afterLegacy=$svc->rows(15);
sgAssert($afterLegacy[0]===$beforeLegacy[0] && $afterLegacy[1]===$beforeLegacy[1],'Bestehende Gruppe oder bisheriges Kind verändert.');
sgAssert(!Policy::isGroup($afterLegacy[0]) && (int)$afterLegacy[2]['service_group_id']===$legacyId,'Gruppe umgewandelt oder Zuordnung fehlt.');
foreach(['title','content','data_json','edit_status'] as $field)sgAssert($afterLegacy[2][$field]===$beforeLegacy[2][$field],'Bausteininhalt verändert: '.$field);
$units=$projection->units($afterLegacy);
$unit=array_values(array_filter($units,fn($u)=>(int)$u['parent']['id']===$legacyId))[0];
sgAssert(array_column($unit['children'],'id')===[$oldChild,$fuelId],'Bisherige Kinder/Reihenfolge verloren: '.json_encode(array_column($unit['children'],'id')).' erwartet '.json_encode([$oldChild,$fuelId]));
$prepared=\App\Services\OfferBlockOrderingService::prepareInstances($afterLegacy,$projection);
$parent=array_values(array_filter($prepared,fn($b)=>(int)$b['id']===$legacyId))[0];
sgAssert(array_column(\App\Services\OfferLogisticsContextService::pdfChildren($prepared,$parent),'id')===[$oldChild,$fuelId],'PDF verliert oder sortiert zugeordneten Zuschlag um.');
sgAssert(count(array_filter(Layout::flatten($units),fn($r)=>(int)$r['id']===$fuelId))===1,'Baustein doppelt ausgegeben.');
$run('assign',['block_id'=>$termsId,'group_id'=>$legacyId],2,15);
$units=$projection->units($svc->rows(15));
sgAssert((int)end($units)['parent']['id']===$termsId && end($units)['parent']['_service_group_title']==='Bestehende Logistik-Leistungen','Bedingungen bleiben nicht am Angebotsende.');
sgReject(fn()=>$run('assign',['block_id'=>$fuelId,'group_id'=>$oldChild],1,15),'Normaler Baustein als Gruppe akzeptiert.');
sgReject(fn()=>$run('assign',['block_id'=>$oldChild,'group_id'=>$legacyId,'before_id'=>$termsId],1,15),'Falsche Einfügeposition akzeptiert.');
sgReject(fn()=>$run('assign',['block_id'=>$fuelId,'group_id'=>$legacyId],3,15),'Benutzer ohne Recht darf ziehen.');
sgReject(fn()=>$run('assign',['block_id'=>$fuelId,'group_id'=>$legacyId],4,15),'Gesperrter Sysadmin darf ziehen.');
$pdo->exec('DELETE FROM user_roles WHERE user_id=1');
sgReject(fn()=>$run('assign',['block_id'=>$fuelId,'group_id'=>$legacyId],1,15),'Rollenentzug ignoriert.');$pdo->exec('INSERT INTO user_roles VALUES(1,1)');
sgReject(fn()=>$run('assign',['block_id'=>$fuelId,'group_id'=>$legacyId],1,10),'Fremdes Angebot akzeptiert.');
sgReject(fn()=>$svc->mutate(1,15,Groups::revision($beforeLegacy),'assign',['block_id'=>$fuelId,'group_id'=>$legacyId]),'Veraltetes Formular schreibt.');
$unchanged=$svc->rows(15);$pdo->exec("CREATE TRIGGER legacy_drag_failure BEFORE INSERT ON offer_service_group_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic audit failure'");
try{$run('assign',['block_id'=>$oldChild,'group_id'=>$legacyId],1,15);throw new RuntimeException('Auditfehler fehlt.');}catch(PDOException){}$pdo->exec('DROP TRIGGER legacy_drag_failure');
sgAssert($unchanged===$svc->rows(15),'Fehlgeschlagene Zuordnung nicht zurückgerollt.');
// Moving between old/new groups and back must remain reversible.
$newTarget=$run('create',['kind'=>'warehouse'],1,15)['group_id'];
$run('assign',['block_id'=>$fuelId,'group_id'=>$newTarget],1,15);
$run('assign',['block_id'=>$fuelId,'group_id'=>$legacyId],1,15);
$copyMap=[];$pdo->exec("INSERT INTO offers VALUES(16,1,'draft',NULL,NULL)");
foreach($svc->rows(15) as $copy){$source=(int)$copy['id'];unset($copy['id']);$copy['offer_id']=16;$cols=array_keys($copy);$pdo->prepare('INSERT INTO offer_block_instances (`'.implode('`,`',$cols).'`) VALUES('.implode(',',array_fill(0,count($cols),'?')).')')->execute(array_values($copy));$copyMap[$source]=(int)$pdo->lastInsertId();}
Groups::remapClonedGroups($pdo,16,$copyMap);
$copyFuel=array_values(array_filter($svc->rows(16),fn($b)=>(int)$b['id']===$copyMap[$fuelId]))[0];
sgAssert((int)$copyFuel['service_group_id']===$copyMap[$legacyId],'Kopie verweist auf ursprüngliche Altgruppe.');
$_ENV['OFFER_SERVICE_GROUPS']='0';
$run('remove_legacy',['group_id'=>$copyMap[$legacyId]],1,16);
$_ENV['OFFER_SERVICE_GROUPS']='1';
$remaining=array_values(array_filter($svc->rows(16),fn($b)=>(int)$b['is_enabled']===1));
$projection->units($remaining);
sgAssert(count($remaining)===count($copyMap)-1 && (int)array_values(array_filter($remaining,fn($b)=>(int)$b['id']===$copyMap[$fuelId]))[0]['service_group_id']===0,'Altgruppe entfernen verliert Kind oder lässt ungültige Zuordnung.');
// "Baustein laden" offers and accepts the unchanged legacy heading as target (same rule as assign).
$targets=\App\Services\OfferServiceGroupViewData::forOffer($pdo,15,true)['targets'];
sgAssert((int)$targets[0]['id']===$legacyId && in_array((int)$newTarget,array_map('intval',array_column($targets,'id')),true),'Altgruppe fehlt in der Ladeauswahl oder steht nicht vor benannten Gruppen.');
sgAssert(!in_array($oldChild,array_map('intval',array_column($targets,'id')),true),'Normaler Baustein als Ladeziel angeboten.');
$beforeLoad=$svc->rows(15);
$loadedLegacy=$run('load_block',['block_id'=>5,'group_id'=>$legacyId],1,15);
$afterLoad=$svc->rows(15);$loadedRow=array_values(array_filter($afterLoad,fn($b)=>(int)$b['id']===(int)$loadedLegacy['block_id']))[0];
sgAssert(count($afterLoad)===count($beforeLoad)+1 && array_slice($afterLoad,0,count($beforeLoad))===$beforeLoad,'Laden in Altgruppe verändert bestehende Bausteine.');
sgAssert((int)$loadedRow['service_group_id']===$legacyId && (int)$loadedRow['structure_parent_id']===$legacyId && !Policy::isGroup($afterLoad[0]),'Geladener Baustein nicht der unveränderten Altgruppe zugeordnet.');
$loadUnit=array_values(array_filter($projection->units($afterLoad),fn($u)=>(int)$u['parent']['id']===$legacyId))[0];
sgAssert(in_array((int)$loadedLegacy['block_id'],array_map('intval',array_column($loadUnit['children'],'id')),true),'Geladener Baustein fehlt unter der Altgruppe.');
foreach([['block_id'=>1,'group_id'=>$legacyId],['block_id'=>5,'group_id'=>$oldChild],['block_id'=>5,'group_id'=>999999]] as $invalidLoad)
  sgReject(fn()=>$run('load_block',$invalidLoad,1,15),'Unzulässiges Ladeziel akzeptiert: '.json_encode($invalidLoad));
foreach([3,4] as $actor)sgReject(fn()=>$run('load_block',['block_id'=>5,'group_id'=>$legacyId],$actor,15),'Unberechtigtes Konto lädt in Altgruppe.');
sgAssert($svc->rows(15)===$afterLoad,'Abgelehntes Laden hinterlässt Änderungen.');
echo "PASS: Baustein laden in unveränderte Altgruppe; Zielauswahl, Zuordnung, Gruppen-/Bausteinablehnung, Rechte.\n";
echo "PASS: Ziehen in unveränderte Altgruppe; bisherige Kinder/Inhalte erhalten; PDF-Reihenfolge; Bedingungen am Ende; Rückverschieben; Kopierbezüge; Entfernen ohne Kinderverlust; Rechte, Rollenentzug, stale writes, Rollback.\n";
if($dragUi){
 $insertLegacy->execute([10,1,'logistics.services','Bestehende Logistik-Leistungen','Eigener Gruppentext','{}',10,10,'logistics_container','logistics_container',null,'complete']);
 $insertLegacy->execute([10,5,'surcharge.fuel','Treibstoff mit langem individuellen Namen','Unveränderter Zuschlag','{}',90,90,'charges','charges_surcharge',null,'complete']);
}
