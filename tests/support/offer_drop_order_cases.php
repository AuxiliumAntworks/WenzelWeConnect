<?php
use App\Services\OfferServiceGroupService as Groups;
// Maus-Ablage innerhalb einer Leistungsgruppe und zwischen Gruppen (Aktion move_drop).
// Läuft in der synthetischen, socket-only Leistungsgruppen-Suite.
\App\Services\OfferStructureService::rules(true);
$pdo->exec("INSERT INTO offers VALUES(30,1,'draft',NULL,NULL)");
$g=$run('create',['kind'=>'piece_goods','title'=>'Stückgut Drop'],1,30)['group_id'];
$a=$run('load_block',['block_id'=>4,'group_id'=>$g],1,30)['block_id'];
$b=$run('load_block',['block_id'=>5,'group_id'=>$g],1,30)['block_id'];
$c=$run('load_block',['block_id'=>9,'group_id'=>$g],1,30)['block_id'];
$t=$run('load_block',['block_id'=>6,'group_id'=>$g],1,30)['block_id'];
$active=fn()=>array_values(array_filter($svc->rows(30),fn($r)=>(int)$r['is_enabled']===1));
$visible=fn()=>array_map('intval',array_column(\App\Services\OfferBlockOrderingService::prepareInstances($active()),'id'));
$kids=fn()=>array_values(array_filter($visible(),fn($id)=>in_array($id,[$a,$b,$c],true)));
$drop=fn($id,$target,$position,$actor=1)=>$run('move_drop',['block_id'=>$id,'target_id'=>$target,'position'=>$position],$actor,30);
[$k1,$k2,$k3]=$kids();$contentBefore=array_column($svc->rows(30),'content','id');
// Bisherige Aktion "assign" ändert die sichtbare Reihenfolge innerhalb der Gruppe nicht (reproduzierter Ausgangsfehler).
$run('assign',['block_id'=>$k3,'group_id'=>$g,'before_id'=>$k1],1,30);sgAssert($kids()===[$k1,$k2,$k3],'Ausgangsbefund nicht reproduziert.');
$r=$drop($k3,$k1,'before');sgAssert($r['moved']&&$kids()===[$k3,$k1,$k2],'Ablegen vor dem ersten Baustein fehlgeschlagen.');
$drop($k3,$k2,'after');sgAssert($kids()===[$k1,$k2,$k3],'Ablegen hinter dem letzten Baustein fehlgeschlagen.');
$drop($k1,$k2,'after');sgAssert($kids()===[$k2,$k1,$k3],'Ablegen hinter Nachbar fehlgeschlagen.');
$stable=$svc->rows(30);$r=$drop($k2,$k1,'before');sgAssert(!$r['moved']&&$stable===$svc->rows(30),'Ablage auf gleicher Position verändert Daten.');
$parent=array_values(array_filter($svc->rows(30),fn($r)=>(int)$r['id']===$g))[0];
sgAssert(array_values(array_filter(array_map('intval',array_column(\App\Services\OfferLogisticsContextService::pdfChildren($svc->rows(30),$parent),'id')),fn($id)=>in_array($id,[$a,$b,$c],true)))===$kids(),'PDF-Reihenfolge weicht ab.');
sgAssert($contentBefore===array_column($svc->rows(30),'content','id'),'Verschieben verändert Inhalte.');
sgAssert(in_array($t,$visible(),true)&&array_search($t,$visible())>array_search($k3,$visible()),'Bedingungen nicht mehr am Ende.');
// Pfeile und Maus teilen dieselbe gespeicherte Reihenfolge.
$run('move_arrow',['block_id'=>$k3,'direction'=>'up'],1,30);sgAssert($kids()===[$k2,$k3,$k1],'Pfeil nach Maus-Ablage inkonsistent.');
// Grenzen: andere Gruppe, Bedingungen, Gruppe auf Baustein, ungültige Eingaben.
$g2=$run('create',['kind'=>'warehouse','title'=>'Lager Drop'],1,30)['group_id'];
$w=$run('load_block',['block_id'=>2,'group_id'=>$g2],1,30)['block_id'];
sgReject(fn()=>$drop($k1,$w,'before'),'Ablage in fremde Gruppe über move_drop akzeptiert.');
sgReject(fn()=>$drop($t,$g,'before'),'Bedingungen frei verschoben.');
sgReject(fn()=>$drop($g,$k1,'before'),'Gruppe auf Baustein abgelegt.');
sgReject(fn()=>$drop($k1,$k1,'before'),'Ablage auf sich selbst akzeptiert.');
sgReject(fn()=>$drop($k1,$k2,'middle'),'Ungültige Position akzeptiert.');
sgReject(fn()=>$drop(999999,$k2,'before'),'Fremder Baustein akzeptiert.');
// Ganze Gruppen: vor und hinter andere Gruppen.
$groups=fn()=>array_values(array_filter($visible(),fn($id)=>in_array($id,[$g,$g2],true)));
sgAssert($groups()===[$g,$g2],'Gruppen-Ausgangsreihenfolge unerwartet.');
$drop($g2,$g,'before');sgAssert($groups()===[$g2,$g],'Gruppe vor Gruppe fehlgeschlagen.');
$drop($g2,$g,'after');sgAssert($groups()===[$g,$g2],'Gruppe hinter Gruppe fehlgeschlagen.');
sgAssert(array_search($t,$visible())>array_search($w,$visible()),'Bedingungen nach Gruppenverschiebung nicht am Ende.');
// Rechte, veralteter Stand, Rollenentzug, gesperrtes Konto, atomarer Rollback.
$old=$svc->rows(30);$drop($k1,$k2,'before');
sgReject(fn()=>$svc->mutate(1,30,Groups::revision($old),'move_drop',['block_id'=>$k2,'target_id'=>$k1,'position'=>'before']),'Veralteter Stand akzeptiert.');
$drop($k1,$k2,'after',2);
sgReject(fn()=>$drop($k1,$k2,'before',3),'Benutzer ohne Recht verschiebt.');
sgReject(fn()=>$drop($k1,$k2,'before',4),'Gesperrtes Konto verschiebt.');
$pdo->exec('DELETE FROM user_roles WHERE user_id=1');sgReject(fn()=>$drop($k1,$k2,'before'),'Rollenentzug ignoriert.');$pdo->exec('INSERT INTO user_roles VALUES(1,1)');
sgReject(fn()=>$run('move_drop',['block_id'=>$k1,'target_id'=>$k2,'position'=>'before'],1,10),'Angebotsfremde Ablage akzeptiert.');
$stable=$svc->rows(30);
$pdo->exec("CREATE TRIGGER drop_order_failure BEFORE INSERT ON offer_service_group_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic audit failure'");
try{$drop($k1,$k2,'before');throw new RuntimeException('Protokollfehler erwartet.');}catch(PDOException){}finally{$pdo->exec('DROP TRIGGER drop_order_failure');}
sgAssert($stable===$svc->rows(30),'Rollback unvollständig.');
$ev=$pdo->query("SELECT details_json FROM offer_service_group_events WHERE offer_id=30 AND action='move_drop' ORDER BY id DESC LIMIT 1")->fetchColumn();
sgAssert(is_string($ev)&&str_contains($ev,'"position":"after"'),'Protokolleintrag fehlt.');
echo "PASS: Maus-Ablage innerhalb der Gruppe (vor/hinter, Anfang/Ende), Neuladen, PDF, Inhalte, Bedingungen am Ende, Pfeil-Konsistenz, Gruppen vor/hinter, Grenzen, Rechte, Sperre, Rollenentzug, veralteter Stand, Protokoll und Rollback.\n";
