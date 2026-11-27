<?php
// Synthetic disposable database only; chained after the real portal-context cases.
use App\Tenancy\TenantOfferMailTemplates;
use App\Tenancy\TenantOfferMailPortalContext as PortalContext;
use App\Services\TenantMailTemplateStore;

foreach (App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__,2).'/_database/migrations/373_tenant_mail_templates.sql')) as $sql) $pdo->exec($sql);
$pdo->exec("INSERT INTO mail_template_binding(id,legacy_tenant_id,is_active) VALUES(1,$w,1)");
$activeTemplates = json_decode(file_get_contents(__DIR__.'/offer_mail_active_templates.json'),true,512,JSON_THROW_ON_ERROR);
$saveTemplates = static function(int $tenant,array $values) use($pdo):void {
    $pdo->prepare('INSERT INTO tenant_mail_templates(tenant_id,values_json) VALUES(?,?) ON DUPLICATE KEY UPDATE values_json=VALUES(values_json),revision=revision+1')->execute([$tenant,json_encode($values,JSON_THROW_ON_ERROR)]);
};
$saveTemplates($w,$activeTemplates);
$saveTemplates($g,['offer_mail_default_subject'=>'FOREIGN {offer.number}','offer_mail_default_body'=>'Foreign body']);
$saveTemplates(0,['offer_mail_default_subject'=>'BASE {offer.number}','offer_mail_default_body'=>'Base body']);
$templates = new TenantOfferMailTemplates($pdo);
$readTemplates = static fn(string $mode='pdf',int $actor=1,int $tenant=0,int $id=1):array => $templates->data($actor,$tenant?:$w,$id,$mode);
// Includes every table, row and schema so silent signature setup/backfills are caught.
$databaseState = static function() use($pdo):array {
    $state=[];
    foreach($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $table){
        $name='`'.str_replace('`','``',$table).'`';
        $rows=array_map(static fn(array $row):string=>json_encode($row,JSON_THROW_ON_ERROR),$pdo->query('SELECT * FROM '.$name)->fetchAll());
        sort($rows);
        $state[$table]=[$pdo->query('SHOW CREATE TABLE '.$name)->fetch(PDO::FETCH_NUM)[1],$rows];
    }
    ksort($state);return $state;
};
$stateBeforeTemplates=$databaseState();
foreach(['pdf'=>'default','link'=>'link','internal'=>'internal'] as $mode=>$key){
    $result=$readTemplates($mode);
    repairAssert($result['subjectTemplate']===$activeTemplates['offer_mail_'.$key.'_subject'],'Active subject changed: '.$mode);
    repairAssert($result['bodyTemplate']===$activeTemplates['offer_mail_'.$key.'_body'],'Active body/format changed: '.$mode);
    repairAssert($result['portalVariablesRequired']===($mode==='link'),'Wrong portal requirement: '.$mode);
    // Link mail (25.11.2026): the secure customer link is created when sending; the form keeps the placeholder.
    repairAssert($result['portalUrl']===($mode==='link'?App\Tenancy\TenantOfferMailMode::PLACEHOLDER:null),'Wrong authorized link: '.$mode);
}
repairAssert($databaseState()===$stateBeforeTemplates,'Template preparation wrote data/schema');
repairAssert(TenantMailTemplateStore::explicitTenant($pdo)===null,'Template tenant leaked');

$deny = static function(string $action)use($pdo,$w):void{
    $pdo->prepare("INSERT INTO tenant_user_action_overrides VALUES(1,?,'offers',?,0)")->execute([$w,'action.offers.'.$action]);
};
$restore = static function(string $action)use($pdo,$w):void{
    $pdo->prepare('DELETE FROM tenant_user_action_overrides WHERE user_id=1 AND tenant_id=? AND action_code=?')->execute([$w,'action.offers.'.$action]);
};
$deny('customer_link.open');
repairAssert($readTemplates('pdf')['portalUrl']===null,'PDF without link requires disclosure');
repairAssert($readTemplates('internal')['portalUrl']===null,'Internal admin link requires disclosure');
repairAssert($readTemplates('link')['portalUrl']===App\Tenancy\TenantOfferMailMode::PLACEHOLDER,'Link mail must not disclose an existing link');
// Both subject and body, all eight public aliases, plain and editor encodings.
$aliasCount=0;
foreach(['offer.portal_url','offer_portal_url','offer.url','offer_url'] as $alias)foreach(['{'.$alias.'}','{{'.$alias.'}}'] as $variable){
    foreach(['subject','body'] as $field)foreach([false,true] as $editor){
        $changed=$activeTemplates;
        $value='Angebot '.$variable;
        $changed['offer_mail_default_'.$field]=$editor?json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>$value]]]]):$value;
        $saveTemplates($w,$changed);
        $fails(fn()=>$readTemplates());
    }
    $aliasCount++;
}
foreach(['{offer.admin_url}','{{offer.admin_url}}','{offer_admin_url}','{{offer_admin_url}}'] as $variable){
    $changed=$activeTemplates;$changed['offer_mail_default_body']=$variable;$saveTemplates($w,$changed);
    repairAssert(!$readTemplates()['portalVariablesRequired'],'Admin-only alias overrestricted');
}
$saveTemplates($w,$activeTemplates);
// Even a failing inherited outer disclosure context must not affect a no-link template.
PortalContext::within($pdo,3,$w,1,'pdf.send',function()use($readTemplates):void{
    repairAssert($readTemplates()['portalUrl']===null,'Ambient portal authority affected PDF');
});
$restore('customer_link.open');
foreach(['pdf'=>'pdf.send','link'=>'link.send','internal'=>'internal.send'] as $mode=>$action){
    $deny($action);$fails(fn()=>$readTemplates($mode));$restore($action);
}
$fails(fn()=>$readTemplates('pdf',1,$g,1));
$fails(fn()=>$readTemplates('pdf',1,$w,4));
$fails(fn()=>$readTemplates('unknown'));
$pdo->exec("UPDATE users SET status='locked' WHERE id=1");$fails(fn()=>$readTemplates());$pdo->exec("UPDATE users SET status='active' WHERE id=1");
$pdo->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w");$fails(fn()=>$readTemplates());$pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=$w");
// Active global Sysadmin may use a foreign tenant without a membership or individual grant.
$pdo->exec('INSERT INTO user_roles(user_id,role_id) VALUES(3,90)');
$foreign=TenantMailTemplateStore::within($pdo,$w,fn()=>$readTemplates('pdf',3,$g,4));
repairAssert($foreign['subjectTemplate']==='FOREIGN {offer.number}','Browser/outer tenant replaced explicit record tenant');
$saveTemplates($g,[]);
repairAssert($readTemplates('pdf',3,$g,4)['subjectTemplate']==='BASE {offer.number}','Neutral inheritance lost');
repairAssert($readTemplates('link',3)['portalUrl']===App\Tenancy\TenantOfferMailMode::PLACEHOLDER,'Sysadmin link without membership blocked');
// Before template activation only the legacy owner may read global values.
$pdo->prepare('INSERT INTO offer_settings VALUES(?,?,1) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)')->execute(['offer_mail_default_subject','LEGACY-WENZEL-ONLY']);
$pdo->exec('UPDATE mail_template_binding SET is_active=0');
repairAssert($readTemplates()['subjectTemplate']==='LEGACY-WENZEL-ONLY','Legacy Wenzel content changed');
repairAssert(!str_contains($readTemplates('pdf',3,$g,4)['subjectTemplate'],'LEGACY-WENZEL-ONLY'),'Inactive binding leaked legacy template to foreign tenant');
$pdo->exec('UPDATE mail_template_binding SET is_active=1');

$pdo->exec("UPDATE users SET status='locked' WHERE id=3");$fails(fn()=>$readTemplates('link',3));
$pdo->exec("UPDATE users SET status='active' WHERE id=3; DELETE FROM user_roles WHERE user_id=3");$fails(fn()=>$readTemplates('link',3));

$pdo->exec('UPDATE tenant_offer_public_links SET is_enabled=0');
$revokedState=$databaseState();
repairAssert($readTemplates('link')['portalUrl']===App\Tenancy\TenantOfferMailMode::PLACEHOLDER,'Revoked token revealed');
repairAssert($databaseState()===$revokedState,'Revoked token recreated');
$pdo->exec('UPDATE tenant_offer_public_links SET is_enabled=1');
$pdo->exec('UPDATE offers SET public_access_token=NULL WHERE id=1');
$missingState=$databaseState();repairAssert($readTemplates('link')['portalUrl']===App\Tenancy\TenantOfferMailMode::PLACEHOLDER&&$databaseState()===$missingState,'Missing token generated');
$pdo->prepare('UPDATE offers SET public_access_token=? WHERE id=1')->execute([$portalToken]);
$pdo->beginTransaction();try{$readTemplates();throw new RuntimeException('Old transaction accepted');}catch(LogicException){}finally{$pdo->rollBack();}
$_ENV['APP_ENV']='production';$fails(fn()=>$readTemplates());$_ENV['APP_ENV']='local';
repairAssert(TenantMailTemplateStore::explicitTenant($pdo)===null&&PortalContext::url($pdo,$offer)===null,'Failure leaked context');
echo "Mail templates: six active templates unchanged, all eight public aliases in subject/body/plain/editor, four admin aliases, explicit tenant/inheritance, send/disclosure separation, Sysadmin/revocation, no schema/data/token writes passed.\n";
