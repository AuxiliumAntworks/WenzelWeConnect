<?php
// Nutzerauftrag 10.11.2026: „Vorlage laden“ wahlweise in EINE vorhandene Leistungsgruppe.
// Requires the fixtures of offer_service_groups_mariadb_test.php (template 1: Lager 2,3,6 + FTL 9,6).
$pdo->exec("INSERT INTO offers VALUES(915,1,'draft',NULL,NULL),(916,1,'draft',NULL,NULL)");
$events=fn()=>(int)$pdo->query('SELECT COUNT(*) FROM offer_service_group_events')->fetchColumn();
$lager=$run('create',['kind'=>'warehouse','title'=>'Lager Ost'],1,915)['group_id'];
$stueck=$run('create',['kind'=>'piece_goods','title'=>'Stückgut'],1,915)['group_id'];
$groupsOf=fn(int $offer)=>array_values(array_filter($svc->rows($offer),fn($r)=>\App\Services\OfferServiceGroupPolicy::isGroup($r)&&(int)$r['is_enabled']===1));
$before=$svc->rows(915);$eventsBefore=$events();
$into=$run('template',['template_id'=>1,'template_group_choice'=>'existing','group_id'=>$lager],1,915);
$after=$svc->rows(915);
sgAssert(array_slice($after,0,count($before))===$before,'Einfügen in vorhandene Gruppe verändert Bestand.');
sgAssert(count($groupsOf(915))===2,'Einfügen in vorhandene Gruppe legt neue Gruppe an.');
$added=array_slice($after,count($before));
sgAssert(count($added)===5&&array_map(fn($r)=>(int)$r['block_id'],$added)===[2,3,6,9,6],'Vorlagenbausteine fehlen oder Reihenfolge falsch.');
foreach($added as $r)sgAssert((int)$r['service_group_id']===$lager&&(int)$r['structure_parent_id']===$lager,'Baustein nicht in gewählter Gruppe.');
sgAssert($into['into_existing']===true&&$into['group_id']===$lager&&$events()===$eventsBefore+1,'Protokoll fehlt.');
$orders=array_map(fn($r)=>(int)$r['service_group_order'],$added);sgAssert($orders===[10,20,30,40,50],'Gruppeninterne Reihenfolge falsch: '.implode(',',$orders));
// Repeated load inserts again (decision 10.11.2026) and continues the order.
$run('template',['template_id'=>1,'template_group_choice'=>'existing','group_id'=>$lager],1,915);
$again=array_slice($svc->rows(915),count($after));
sgAssert(count($again)===5&&min(array_map(fn($r)=>(int)$r['service_group_order'],$again))===60,'Wiederholtes Laden fügt nicht erneut an.');
// Unsuitable target, missing/foreign group, invalid choice: atomic rejection without event.
$stable=$svc->rows(915);$eventsStable=$events();
sgReject(fn()=>$run('template',['template_id'=>1,'template_group_choice'=>'existing','group_id'=>$stueck],1,915),'Lagerbausteine in Stückgut akzeptiert.');
try{$run('template',['template_id'=>1,'template_group_choice'=>'existing','group_id'=>$stueck],1,915);}catch(DomainException $e){sgAssert(str_contains($e->getMessage(),'Es wurde nichts eingefügt.'),'Fehlermeldung unklar: '.$e->getMessage());}
foreach([[],['group_id'=>0],['group_id'=>-1],['group_id'=>$warehouse]] as $bad)
  sgReject(fn()=>$run('template',['template_id'=>1,'template_group_choice'=>'existing']+$bad,1,915),'Fehlende/fremde Zielgruppe akzeptiert.');
$plainBlock=(int)$added[0]['id'];
sgReject(fn()=>$run('template',['template_id'=>1,'template_group_choice'=>'existing','group_id'=>$plainBlock],1,915),'Normaler Baustein als Zielgruppe akzeptiert.');
sgReject(fn()=>$run('template',['template_id'=>1,'template_group_choice'=>'merge','group_id'=>$lager],1,915),'Ungültige Auswahl akzeptiert.');
sgReject(fn()=>$run('template',['template_id'=>1,'template_group_choice'=>'existing','group_id'=>$lager],3,915),'Benutzer ohne Recht schreibt.');
sgAssert($svc->rows(915)===$stable&&$events()===$eventsStable,'Abgelehnter Vorlagenaufruf hinterlässt Änderungen.');
// "new" and missing choice (forms opened before the update) keep the previous behaviour.
foreach([['template_group_choice'=>'new'],[]] as $legacyInput){
  $count=count($groupsOf(915));$res=$run('template',['template_id'=>1]+$legacyInput,1,915);
  sgAssert(count($res['group_ids'])===2&&count($groupsOf(915))===$count+2,'Neue Leistungsgruppe wird nicht wie bisher angelegt.');
}
// Unchanged legacy logistics heading accepts non-basis blocks as target.
$pdo->exec("INSERT INTO offer_block_instances(offer_id,block_id,block_code,title,content,data_json,sort_order,document_sort_order,group_code,structure_area,is_enabled) VALUES(916,1,'logistics.services','Altgruppe','Text','{}',10,10,'logistics_container','logistics_container',1)");
$legacyHead=(int)$pdo->lastInsertId();
$run('template',['template_id'=>1,'template_group_choice'=>'existing','group_id'=>$legacyHead],1,916);
$legacyRows=$svc->rows(916);sgAssert(count($legacyRows)===6&&count(array_filter($legacyRows,fn($r)=>(int)$r['service_group_id']===$legacyHead))===5&&!$groupsOf(916),'Laden in Altgruppe fehlerhaft.');
echo "PASS: Vorlage in vorhandene Leistungsgruppe (auch Altgruppe); Reihenfolge; Wiederholung fügt erneut ein; unpassende/fehlende/fremde Ziele atomar abgelehnt; Rechte; „neu“ und Altformulare unverändert.\n";
