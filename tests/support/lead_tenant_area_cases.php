<?php
// Fachbereich Leads (Nutzerauftrag 25.11.2026): Benutzerlisten, Verantwortlicher, Bindung an den Arbeitsmandanten,
// Adresskarten und Bereichsgrenze. Läuft nur in der verifizierten, synthetischen Datenbank der Elternsuite.
$areaRefused=static function(callable $call,string $needle=''):bool{
    try{$call();return false;}catch(RuntimeException|LogicException|DomainException $e){return $needle==='' || str_contains($e->getMessage(),$needle);}
};
$_ENV['TENANT_LEAD_WORKFLOWS']='1';
$areaOld=['session'=>$_SESSION??[],'post'=>$_POST,'get'=>$_GET,'server'=>$_SERVER];
try{
    // 1. Eine Abfrage für alle Benutzer liefert exakt dieselbe Menge wie die Einzelprüfung (Lesen und Schreiben, beide Mandanten).
    $areaCheck=static function() use($pdo,$w,$g):void{
        foreach([$w,$g] as $tenant) foreach([2,3] as $level){
            $ids=\App\Tenancy\TenantScopeReadFilter::userIds($pdo,$tenant,'leads',$level);
            foreach($pdo->query('SELECT id FROM users')->fetchAll(PDO::FETCH_COLUMN) as $uid){
                $f=\App\Tenancy\TenantScopeReadFilter::forUser((int)$uid,$tenant,'leads','',$level);
                $s=$pdo->prepare('SELECT '.$f['where']);$s->execute($f['params']);
                repairAssert(isset($ids[(int)$uid])===(bool)$s->fetchColumn(),"userIds weicht ab: Benutzer $uid, Mandant $tenant, Stufe $level");
            }
        }
    };
    $areaCheck();
    $pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(1,$w,'leads',1)");$areaCheck();
    repairAssert(!isset(\App\Tenancy\TenantScopeReadFilter::userIds($pdo,$w,'leads')[1]),'Absenkende Einzelstufe in userIds ignoriert');
    $pdo->exec('DELETE FROM tenant_user_permission_overrides');
    $pdo->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w");$areaCheck();
    repairAssert(!isset(\App\Tenancy\TenantScopeReadFilter::userIds($pdo,$w,'leads')[1]),'Deaktivierte Mitgliedschaft in userIds');
    $pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=$w");
    $pdo->exec("UPDATE tenant_permission_scopes SET is_enabled=0 WHERE tenant_id=$w AND scope_code='leads'");$areaCheck();
    repairAssert(\App\Tenancy\TenantScopeReadFilter::userIds($pdo,$w,'leads')===[],'Ausgeschalteter Bereich liefert Benutzer');
    $pdo->exec("UPDATE tenant_permission_scopes SET is_enabled=1 WHERE tenant_id=$w AND scope_code='leads'");

    // 2. Verantwortlicher: neu gewählt nur mit Lead-Zugriff im Mandanten; gespeicherter unveränderter Wert bleibt zulässig.
    $allowedW=\App\Tenancy\TenantScopeReadFilter::userIds($pdo,$w,'leads');
    $withoutW=array_values(array_diff(array_map('intval',$pdo->query('SELECT id FROM users')->fetchAll(PDO::FETCH_COLUMN)),array_keys($allowedW)));
    $access=new \App\Tenancy\LeadRecordAccess($pdo,1,$w);
    $pdo->beginTransaction();
    $access->requireResponsible(1);
    $access->requireResponsible(999999,999999);
    repairAssert($areaRefused(fn()=>$access->requireResponsible(999999),'keinen Zugriff auf Leads'),'Unbekannter Verantwortlicher angenommen');
    if($withoutW)repairAssert($areaRefused(fn()=>$access->requireResponsible($withoutW[0]),'keinen Zugriff auf Leads'),'Verantwortlicher ohne Lead-Zugriff angenommen');
    $pdo->commit();

    // 3. Adresskarten: eigener Mandant; Karten ohne Mandant nur beim Bestandsmandanten; ohne Mandantenbetrieb unverändert.
    $legacy=(new \App\Tenancy\LeadTenantOwnership($pdo))->legacyTenant();
    repairAssert($legacy===$w,'Bestandsmandant der Testbasis ist nicht Wenzel');
    $la=new \App\Tenancy\LeadRecordAccess($pdo,1,$w);$ga=new \App\Tenancy\LeadRecordAccess($pdo,1,$g);
    $maps=\App\Services\LeadAddressMapService::class;
    repairAssert($maps::mapAllowed($pdo,null,['tenant_id'=>$g]),'Ohne Mandantenbetrieb Karte gesperrt');
    repairAssert($maps::mapAllowed($pdo,$la,['tenant_id'=>null]) && !$maps::mapAllowed($pdo,$ga,['tenant_id'=>null]),'Karte ohne Mandant falsch zugeordnet');
    repairAssert($maps::mapAllowed($pdo,$ga,['tenant_id'=>(string)$g]) && !$maps::mapAllowed($pdo,$ga,['tenant_id'=>$w]) && !$maps::mapAllowed($pdo,$la,['tenant_id'=>$g]),'Fremde Karte zugelassen');

    // 4. Anfrage an den Arbeitsmandanten gebunden (nur in weiteren Mandanten; Bestandsmandant unverändert).
    $_SESSION=['user_id'=>1];$_SERVER['HTTP_HOST']='127.0.0.1:8088';$_SERVER['REQUEST_METHOD']='GET';$_GET=['tenant'=>$w];$_POST=[];
    $request=\App\Tenancy\LeadRequestContext::class;
    $signedW=$request::formFields($pdo);preg_match_all('/name="([^"]+)" value="([^"]*)"/',$signedW,$m,PREG_SET_ORDER);
    $signed=[];foreach($m as $x)$signed[$x[1]]=html_entity_decode($x[2],ENT_QUOTES,'UTF-8');
    $areas=['customers'=>true,'offers'=>true,'tenders'=>true,'revenue'=>false,'leads'=>true];
    // Arbeitsbereich und Anfragekontext zeigen wie im echten Ablauf auf denselben Mandanten.
    $areaSelect=static function(int $tenant) use($pdo):void{$ws=new \App\Tenancy\TenantWorkspace($pdo);$st=$ws->state(1,$_SESSION);$ws->select(1,$tenant,$st['revision'],$_SESSION);};
    $areaSelect($g);
    \App\Tenancy\TenantRequestContext::reset(['tenant'=>$g,'name'=>'Global','legacy_owner'=>false,'areas'=>$areas],true);
    repairAssert($areaRefused(fn()=>$request::access($pdo),'anderen Mandanten'),'Link-Parameter wechselte aus weiterem Mandanten zu Wenzel');
    $_GET=[];repairAssert(!$areaRefused(fn()=>$request::access($pdo),'anderen Mandanten'),'Arbeitsmandant ohne Parameter fälschlich abgewiesen');
    $_SERVER['REQUEST_METHOD']='POST';$_POST=$signed;
    repairAssert($areaRefused(fn()=>$request::access($pdo),'anderen Mandanten'),'Signiertes Wenzel-Formular wirkte im Arbeitsbereich eines weiteren Mandanten');
    $_POST=[];
    repairAssert(!$areaRefused(fn()=>$request::access($pdo),'anderen Mandanten'),'Unsigniertes Formular fiel im weiteren Mandanten auf Wenzel zurück');
    $areaSelect($w);
    \App\Tenancy\TenantRequestContext::reset(['tenant'=>$w,'name'=>'Wenzel','legacy_owner'=>true,'areas'=>$areas],true);
    repairAssert($request::access($pdo)->tenant===$w,'Unsigniertes Formular beim Bestandsmandanten geändert');
    $_POST=$signed;repairAssert($request::access($pdo)->tenant===$w,'Signiertes Formular beim Bestandsmandanten abgewiesen');

    // 5. Bereichsgrenze: Lead-Routen nur bei freigegebenem Bereich; geschlossene Ausnahmen bleiben zu; Mailkonten Grundfunktion.
    $router=require dirname(__DIR__,2).'/app/Http/routes.php';
    \App\Tenancy\TenantRequestContext::reset(['tenant'=>$g,'name'=>'Global','legacy_owner'=>false,'areas'=>$areas],true);
    foreach(['/system/leads','/system/leads/show','/system/leads/create','/system/leads/calendar','/system/leads/pdf','/system/leads/outlook-inbox','/system/leads/mail-inbox/create','/system/leads/statistics'] as $path)
        repairAssert(\App\Http\TenantAreaBoundary::opens($path),"Freigegebene Lead-Route geschlossen: $path");
    foreach(['/system/leads/calendar/pull-all','/system/leads/calendar/sync-all','/system/leads/calendar/resync-appointments','/system/leads/introduction','/system/leads/microsoft/disconnect'] as $path)
        repairAssert(!\App\Http\TenantAreaBoundary::opens($path),"Nicht freigegebene Lead-Route offen: $path");
    repairAssert(\App\Http\TenantAreaBoundary::opens('/system/leads/mail-accounts'),'Mailkonten als Grundfunktion geschlossen');
    \App\Tenancy\TenantRequestContext::reset(['tenant'=>$g,'name'=>'Global','legacy_owner'=>false,'areas'=>['leads'=>false]+$areas],true);
    repairAssert(!\App\Http\TenantAreaBoundary::opens('/system/leads') && \App\Http\TenantAreaBoundary::opens('/system/leads/mail-accounts'),'Ohne Freigabe Lead-Route offen');
    \App\Tenancy\TenantRequestContext::reset(['tenant'=>$w,'name'=>'Wenzel','legacy_owner'=>true,'areas'=>['leads'=>false]+$areas],true);
    repairAssert(\App\Http\TenantAreaBoundary::opens('/system/leads/calendar/pull-all'),'Bestandsmandant verlor Lead-Route');
}finally{
    if($pdo->inTransaction())$pdo->rollBack();
    \App\Tenancy\TenantRequestContext::reset(null,false);
    $_SESSION=$areaOld['session'];$_POST=$areaOld['post'];$_GET=$areaOld['get'];$_SERVER=$areaOld['server'];unset($_ENV['TENANT_LEAD_WORKFLOWS']);
}
echo "Fachbereich Leads: Benutzermengen = Einzelprüfung, Verantwortlicher, Bindung an den Arbeitsmandanten, Adresskarten und Bereichsgrenze passed.\n";
