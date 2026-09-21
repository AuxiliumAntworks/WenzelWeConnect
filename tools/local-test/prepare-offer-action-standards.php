<?php
declare(strict_types=1);
// Isolated local setup only, after explicit agreement of the five role standards.
require __DIR__.'/prepare-role-action-ui.php';
require_once dirname(__DIR__,2).'/app/Tenancy/AccessLevel.php';
$pdo->beginTransaction();$inserted=0;
try {
    $stmt=$pdo->prepare("SELECT id FROM app_tenants WHERE id=? AND code='wenzel' FOR UPDATE");$stmt->execute([$w]);
    if(!$stmt->fetchColumn())throw new RuntimeException('Local Wenzel tenant missing');
    $pdo->prepare("INSERT INTO tenant_action_policies (tenant_id,scope_code,is_enabled) SELECT ?,'offers',1 WHERE NOT EXISTS (SELECT 1 FROM tenant_action_policies WHERE tenant_id=? AND scope_code='offers')")->execute([$w,$w]);
    foreach(App\Tenancy\OfferRoleDraftCatalog::ROLES as $code=>$name){
        $stmt=$pdo->prepare('SELECT id FROM tenant_roles WHERE tenant_id=? AND code=?');$stmt->execute([$w,$code]);$role=(int)$stmt->fetchColumn();
        if(!$role)throw new RuntimeException('Expected local role missing');
        // Required data tier only; no user assignment or object visibility is inferred.
        $level=$code==='viewer'?2:3;
        $stmt=$pdo->prepare("SELECT access_level FROM tenant_role_permissions WHERE tenant_id=? AND role_id=? AND scope_code='offers'");$stmt->execute([$w,$role]);$old=$stmt->fetchColumn();
        if($old!==false && (int)$old!==$level)throw new RuntimeException('Existing local data level differs; manual review required');
        if($old===false)$pdo->prepare("INSERT INTO tenant_role_permissions VALUES (?,?,'offers',?)")->execute([$w,$role,$level]);
        foreach(App\Tenancy\OfferRoleDraftCatalog::proposed($code) as $key=>$decision){
            $action='action.offers.'.$key;$value=(int)($decision==='allow');
            $stmt=$pdo->prepare("SELECT is_allowed FROM tenant_role_action_permissions WHERE tenant_id=? AND role_id=? AND scope_code='offers' AND action_code=?");$stmt->execute([$w,$role,$action]);$old=$stmt->fetchColumn();
            if($old!==false && (int)$old!==$value)throw new RuntimeException('Existing local action differs; manual review required');
            if($old===false){$pdo->prepare("INSERT INTO tenant_role_action_permissions VALUES (?,?,'offers',?,?)")->execute([$w,$role,$action,$value]);$inserted++;}
        }
    }
    $pdo->commit();
} catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
$report=['time_utc'=>gmdate('c'),'tenant'=>'wenzel','roles'=>5,'action_values_inserted'=>$inserted,'user_assignments_added'=>0,'operative_routes_connected'=>false];
file_put_contents($runtime.'/logs/offer-action-standards.jsonl',json_encode($report,JSON_UNESCAPED_SLASHES)."\n",FILE_APPEND|LOCK_EX);
echo json_encode($report,JSON_PRETTY_PRINT)."\n";
