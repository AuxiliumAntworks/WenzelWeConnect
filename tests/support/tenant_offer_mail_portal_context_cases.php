<?php
// Runs only inside the marker-guarded, disposable workflow database.
use App\Tenancy\TenantOfferMailPortalContext as PortalContext;
use App\Services\{OfferMailTemplateDataService, OfferMailTemplateService, OfferPortalTokenService};

$_ENV['APP_ENV']='local'; $_ENV['TENANT_OFFER_READS']='1'; $_ENV['TENANT_PUBLIC_OFFER_LINKS']='1';
(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
$pdo->exec('ALTER TABLE offers ADD public_access_token CHAR(48), ADD public_access_enabled TINYINT DEFAULT 0');
foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__,2).'/tools/local-test/tenant-offer-public-links.sql')) as $sql)$pdo->exec($sql);
$portalToken=bin2hex(random_bytes(24));
$pdo->prepare('UPDATE offers SET public_access_token=?,public_access_enabled=1 WHERE id=1')->execute([$portalToken]);
$pdo->prepare('INSERT INTO tenant_offer_public_links(token_hash,tenant_id,offer_id,is_enabled) VALUES(?,?,1,1)')->execute([hash('sha256',$portalToken),$w]);
foreach(['customer_link.open','link.send'] as $action)$pdo->prepare("INSERT INTO tenant_role_action_permissions VALUES(?,1,'offers',?,1) ON DUPLICATE KEY UPDATE is_allowed=1")->execute([$w,'action.offers.'.$action]);
$offer=$pdo->query('SELECT * FROM offers WHERE id=1')->fetch();
$url='http://127.0.0.1:8088/angebot?token='.$portalToken;
$resolve=static fn(int $actor=1,string $action='pdf.send'):?string=>PortalContext::within($pdo,$actor,$w,1,$action,fn()=>PortalContext::url($pdo,$offer));
$state=static fn():array=>[$pdo->query('SELECT * FROM offers ORDER BY id')->fetchAll(),$pdo->query('SELECT * FROM tenant_offer_public_links ORDER BY token_hash')->fetchAll()];
$before=$state();
foreach(['pdf.send','link.send','internal.send'] as $action)repairAssert($resolve(1,$action)===$url,'Valid existing link missing for '.$action);
repairAssert(PortalContext::url($pdo,$offer)===null,'Context leaked beyond callback');
repairAssert(OfferPortalTokenService::url($pdo,1,['HTTP_HOST'=>'attacker.example'])==='','Global tenant token guard changed');
$_SERVER['HTTP_HOST']='attacker.example'; $_ENV['APP_URL']='https://attacker.example';
repairAssert($resolve()===$url,'Untrusted host changed the link origin');
repairAssert($state()===$before,'Read-only link preparation changed data');

foreach(['pdf.send','customer_link.open'] as $action){
    $pdo->prepare("INSERT INTO tenant_user_action_overrides VALUES(?,?,'offers',?,0)")->execute([1,$w,'action.offers.'.$action]);
    $fails(fn()=>$resolve());
    $pdo->prepare("DELETE FROM tenant_user_action_overrides WHERE user_id=1 AND tenant_id=? AND action_code=?")->execute([$w,'action.offers.'.$action]);
}
// Sysadmin needs neither membership nor individual grants; role removal and locking apply immediately.
$pdo->exec('INSERT INTO user_roles(user_id,role_id) VALUES(3,90)');
repairAssert($resolve(3)===$url,'Sysadmin without membership blocked');
$pdo->exec("UPDATE users SET status='locked' WHERE id=3");$fails(fn()=>$resolve(3));
$pdo->exec("UPDATE users SET status='active' WHERE id=3; DELETE FROM user_roles WHERE user_id=3");$fails(fn()=>$resolve(3));
$pdo->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w");$fails(fn()=>$resolve());
$pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=$w");
$fails(fn()=>PortalContext::within($pdo,1,$g,1,'pdf.send',fn()=>PortalContext::url($pdo,$offer)));
$fails(fn()=>PortalContext::within($pdo,1,$w,4,'pdf.send',fn()=>PortalContext::url($pdo,$offer)));
$fails(fn()=>PortalContext::within($pdo,1,$w,1,'view',fn()=>PortalContext::url($pdo,$offer)));
$fails(fn()=>PortalContext::within($pdo,1,$w,1,'pdf.send',fn()=>PortalContext::url($pdo,array_diff_key($offer,['tenant_id'=>true]))));
$pdo->exec('UPDATE tenant_offer_public_links SET is_enabled=0');repairAssert($resolve()==='','Revoked link exposed');
$pdo->exec('UPDATE tenant_offer_public_links SET is_enabled=1');
$pdo->exec('UPDATE offers SET public_access_enabled=0 WHERE id=1');repairAssert($resolve()==='','Disabled offer link exposed');
$pdo->exec('UPDATE offers SET public_access_enabled=1 WHERE id=1');
$pdo->prepare('UPDATE offers SET public_access_token=? WHERE id=1')->execute([bin2hex(random_bytes(24))]);repairAssert($resolve()==='','Unregistered rotated token exposed');
$pdo->exec('UPDATE offers SET public_access_token=NULL WHERE id=1');$missing=$state();repairAssert($resolve()===''&&$state()===$missing,'Missing token created implicitly');
$pdo->prepare('UPDATE offers SET public_access_token=? WHERE id=1')->execute([$portalToken]);
$pdo->exec("UPDATE tenant_offer_public_links SET tenant_id=$g,offer_id=4");repairAssert($resolve()==='','Foreign registry binding exposed');
$pdo->exec("UPDATE tenant_offer_public_links SET tenant_id=$w,offer_id=1");
$_ENV['TENANT_PUBLIC_OFFER_LINKS']='0';repairAssert($resolve()==='','Disabled public feature exposed');$_ENV['TENANT_PUBLIC_OFFER_LINKS']='1';
$pdo->exec("UPDATE offers SET hidden_at=NOW() WHERE id=1");$fails(fn()=>$resolve());$pdo->exec('UPDATE offers SET hidden_at=NULL WHERE id=1');
$pdo->exec("UPDATE tenant_workspace_releases SET is_ready=0 WHERE tenant_id=$w");$fails(fn()=>$resolve());$pdo->exec("UPDATE tenant_workspace_releases SET is_ready=1 WHERE tenant_id=$w");
$pdo->exec("UPDATE app_tenants SET access_enabled=0 WHERE id=$w");$fails(fn()=>$resolve());$pdo->exec("UPDATE app_tenants SET access_enabled=1 WHERE id=$w");
PortalContext::within($pdo,1,$w,1,'pdf.send',function()use($pdo,$offer,$w,$url,$fails):void{
    $fails(fn()=>PortalContext::within($pdo,3,$w,1,'pdf.send',fn()=>PortalContext::url($pdo,$offer)));
    repairAssert(PortalContext::url($pdo,$offer)===$url,'Nested failure lost outer context');
    $pdo->prepare("INSERT INTO tenant_user_action_overrides VALUES(1,?,'offers','action.offers.customer_link.open',0)")->execute([$w]);
    $fails(fn()=>PortalContext::url($pdo,$offer));
    $pdo->exec("DELETE FROM tenant_user_action_overrides WHERE user_id=1 AND action_code='action.offers.customer_link.open'");
});
repairAssert(PortalContext::url($pdo,$offer)===null,'Failed nested context leaked');
$pdo->beginTransaction();
try{$resolve();throw new RuntimeException('Accepted stale caller transaction');}catch(LogicException){}finally{$pdo->rollBack();}
$_ENV['TENANT_OFFER_READS']='0';$fails(fn()=>$resolve());$_ENV['TENANT_OFFER_READS']='1';
echo "Mail portal context: actor/action/object/tenant, live revocation, Sysadmin, current token/registry, disabled gates, nested cleanup and no writes passed.\n";

// A recipient/browser user is deliberately not the explicitly authorized actor.
function current_user_id(): ?int { return 3; }
$pdo->exec('CREATE TABLE offer_customer_contacts(id INT PRIMARY KEY,offer_id INT,customer_contact_id INT,is_primary TINYINT,receive_email TINYINT,sort_order INT)');
App\Core\DatabaseSchema::cachedColumns($pdo,'offer_customer_contacts',true);
// Exercise the real shared variable resolver; all existing aliases and internal fallback stay intact.
$values=PortalContext::within($pdo,1,$w,1,'pdf.send',fn()=>OfferMailTemplateDataService::values($offer,[]));
foreach(['offer_portal_url','offer.portal_url','offer_url','offer.url'] as $key)foreach(['{'.$key.'}','{{'.$key.'}}'] as $alias)repairAssert($values[$alias]===$url,'Portal alias changed: '.$alias);
$internal='http://127.0.0.1:8088/system/offers/show?id=1&tenant='.$w;
foreach(['offer_admin_url','offer.admin_url'] as $key)foreach(['{'.$key.'}','{{'.$key.'}}'] as $alias)repairAssert($values[$alias]===$internal,'Admin alias changed: '.$alias);
$plain=PortalContext::within($pdo,1,$w,1,'pdf.send',fn()=>OfferMailTemplateService::plain('Angebot {offer.number}: {{offer.portal_url}}',$offer,[]));
repairAssert($plain==='Angebot '.$offer['offer_number'].': '.$url,'Real plain template lost portal link');
$without=OfferMailTemplateDataService::values($offer,[]);
repairAssert($without['{offer.portal_url}']===''&&$without['{offer.url}']===$internal,'Unscoped resolver revealed link or lost internal fallback');
$pdo->exec('UPDATE tenant_offer_public_links SET is_enabled=0');
$revoked=PortalContext::within($pdo,1,$w,1,'pdf.send',fn()=>OfferMailTemplateDataService::values($offer,[]));
repairAssert($revoked['{offer.portal_url}']===''&&$revoked['{offer.url}']===$internal,'Revocation bypassed in actual template map');
$pdo->exec('UPDATE tenant_offer_public_links SET is_enabled=1');
echo "Real mail variables: all 12 URL aliases, plain template, internal fallback and unscoped token guard passed.\n";

$templates=['Angebot {offer.number}: {offer.portal_url}',
    '<p>Angebot <a href="{{offer.portal_url}}">öffnen</a></p>',
    json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'Angebot {offer.portal_url}']]],'version'=>'2.31.6'])];
foreach($templates as $template){
    $actual=PortalContext::within($pdo,1,$w,1,'pdf.send',fn()=>OfferMailTemplateService::html($template,$offer,[]));
    $expected=App\Services\MailSignatureService::apply(OfferMailTemplateService::renderHtml($template,$values),$offer,[]);
    repairAssert($actual===$expected&&str_contains($actual,$portalToken),'Existing HTML/editor markup changed');
}
$portalAliases=[];
foreach(['offer_portal_url','offer.portal_url','offer_url','offer.url'] as $key)foreach(['{'.$key.'}','{{'.$key.'}}'] as $alias)$portalAliases[$alias]=true;
repairAssert(array_diff_key($values,$portalAliases)===array_diff_key($without,$portalAliases),'Unrelated template variables changed');
$pdo->prepare('INSERT INTO offer_settings VALUES(?,?,1) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)')->execute(['offer_mail_signature_text','<p>Signatur <a href="{offer.portal_url}">Angebot öffnen</a></p>']);
(new ReflectionProperty(App\Services\SettingsReader::class,'cache'))->setValue(null,null);
$signature=PortalContext::within($pdo,1,$w,1,'pdf.send',fn()=>App\Services\MailSignatureService::html($offer,[]));
repairAssert(str_contains($signature,$portalToken),'Nested signature resolver lost explicit context');
repairAssert(!str_contains(App\Services\MailSignatureService::html($offer,[]),$portalToken),'Signature leaked context');
echo "Existing HTML/editor templates remain byte-identical with the authorized link map; unrelated variables and nested signature boundary passed.\n";

// Existing inline sanitizer strips anchors in Editor.js in both reference and adapter output.
// Record this separate compatibility limit; do not silently change global editor markup here.
$anchorJson=json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'<a href="{offer.portal_url}">Angebot öffnen</a>']]],'version'=>'2.31.6']);
$anchor=OfferMailTemplateService::renderHtml($anchorJson,$values);
repairAssert(!str_contains($anchor,$portalToken)&&str_contains($anchor,'Angebot öffnen'),'Existing editor anchor behavior changed');
echo "Known unchanged limit: Editor.js inline anchor targets are stripped by the shared renderer; controller activation remains blocked pending template inventory.\n";
