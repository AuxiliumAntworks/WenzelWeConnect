<?php
// Both independently staged rollouts active in the same disposable database.
$_ENV['TENANT_LEAD_WORKFLOWS']='1';$combinedSession=$_SESSION??[];
try {
    $_SESSION=['user_id'=>1];
    $pdo->exec('ALTER TABLE customer_tenant_relations ADD COLUMN IF NOT EXISTS default_sales_contact_id INT');
    foreach(['277_newsletter_image_library.sql','295_newsletter_global_attachments.sql','298_newsletter_attachment_categories.sql'] as $file){
        foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__,2).'/_database/migrations/'.$file)) as $sql)
            if(preg_match('/\b(?:CREATE TABLE|ALTER TABLE)\b/i',$sql))$pdo->exec($sql);
    }
    $schema=new App\Tenancy\TenantNewsletterSchema($pdo,dirname(__DIR__,2));$schema->install();
    $pdo->exec('CREATE TABLE IF NOT EXISTS permissions(id INT UNSIGNED PRIMARY KEY,code VARCHAR(100)); CREATE TABLE IF NOT EXISTS role_permissions(role_id INT UNSIGNED,permission_id INT UNSIGNED)');
    $pdo->exec("INSERT INTO roles VALUES(97,'newsletter_test','Newsletter Test'); INSERT INTO user_roles VALUES(1,97); INSERT INTO permissions VALUES(9797,'newsletters.manage'); INSERT INTO role_permissions VALUES(97,9797)");
    // Only explicit synthetic side bindings are adopted; NULL legacy content stays Wenzel.
    $pdo->exec('UPDATE newsletter_campaigns c JOIN tenant_lead_newsletter_campaigns m ON m.campaign_id=c.id SET c.tenant_id=m.tenant_id,c.dispatch_actor_id=m.queued_by');
    $pdo->exec('UPDATE newsletter_campaign_templates t JOIN tenant_lead_newsletter_templates m ON m.template_id=t.id SET t.tenant_id=m.tenant_id');
    $pdo->prepare('INSERT INTO tenant_newsletter_binding(id,legacy_tenant_id,is_active) VALUES(1,?,1)')->execute([$w]);
    foreach([$w,$g] as $tenant)$pdo->prepare('INSERT INTO tenant_newsletter_policies(tenant_id,allowed_types_json,revision) VALUES(?,?,1)')->execute([$tenant,json_encode(array_keys(App\Tenancy\TenantNewsletterPolicy::TYPES))]);
    $pdo->prepare('INSERT INTO tenant_mail_settings(tenant_id,values_json) VALUES(?,?)')->execute([$g,json_encode($globalSettings)]);
    $pdo->prepare('INSERT INTO tenant_mail_configuration(tenant_id,values_json) VALUES(?,?)')->execute([$g,json_encode(['offer_mail_reply_to_mode'=>'user','system_mail_template_enabled'=>'0'])]);
    $combined=new App\Services\NewsletterService($pdo,$gAccess);
    $otherCombined=new App\Services\NewsletterService($pdo,$wAccess);
    $fresh=$combined->createCampaignTemplate(['name'=>'Combined Global presentation','category'=>'presentation','design_style'=>'info_mail','subject'=>'Combined test','content_json'=>'[{"type":"text","text":"Synthetic combined"}]'],1);
    repairAssert((int)$fresh['tenant_id']===$g && $policy->templateTenant($fresh)===$g,'Canonical and lead template owners diverged');
    repairAssert($otherCombined->findCampaignTemplate((int)$fresh['id'])===null,'Canonical template crossed tenant');
    $input=['title'=>'Combined Global draft','subject'=>'Combined draft','recipient_mode'=>'system','system_customer_id'=>1,'system_customer_contact_id'=>0,'preset'=>'company_presentation','presentation_template_id'=>$fresh['id'],'design_style'=>'info_mail','sender_mode'=>'weconnect','content_json'=>$fresh['content_json']];
    $combinedDraft=$combined->saveCampaign($input,1);$combinedId=(int)$combinedDraft['id'];
    require __DIR__.'/lead_newsletter_combined_form_cases.php';
    repairAssert((int)$combinedDraft['tenant_id']===$g && $policy->tenant($combinedDraft)===$g,'Canonical/lead draft owner mismatch');
    repairAssert($otherCombined->findCampaign($combinedId)===null,'Canonical draft crossed tenant');
    $pdo->prepare('UPDATE tenant_lead_newsletter_campaigns SET tenant_id=? WHERE campaign_id=?')->execute([$w,$combinedId]);
    repairAssert($refused(fn()=>$combined->findCampaign($combinedId)),'Contradictory owners accepted');
    repairAssert(!in_array($combinedId,array_map('intval',array_column($combined->dashboard()['campaigns'],'id')),true),'Contradictory owner visible in list');
    $pdo->prepare('UPDATE tenant_lead_newsletter_campaigns SET tenant_id=? WHERE campaign_id=?')->execute([$g,$combinedId]);
    $queued=$combined->queueCampaign($combinedId);
    repairAssert((int)$queued['dispatch_actor_id']===1 && $policy->deliveryActor($queued)===1 && $policy->tenant($queued)===$g,'Combined queue did not pin actor and owner');
    repairAssert((int)$pdo->query('SELECT tenant_id FROM leads WHERE id='.(int)$queued['system_lead_id'])->fetchColumn()===$g,'Combined deferred lead owner changed');
    $runnable=static function()use($pdo,$policy):array{$f=$policy->workerFilter();$q=$pdo->prepare('SELECT c.id FROM newsletter_campaigns c WHERE '.$f['where']);$q->execute($f['params']);return array_map('intval',$q->fetchAll(PDO::FETCH_COLUMN));};
    repairAssert(in_array($combinedId,$runnable(),true),'Combined queue not runnable');
    $pdo->prepare('UPDATE newsletter_campaigns SET dispatch_actor_id=2 WHERE id=?')->execute([$combinedId]);
    repairAssert(!in_array($combinedId,$runnable(),true),'Mismatched dispatch actor remained runnable');
    $pdo->prepare('UPDATE newsletter_campaigns SET dispatch_actor_id=1 WHERE id=?')->execute([$combinedId]);
    $pdo->exec("UPDATE tenant_user_permission_overrides SET access_level=2 WHERE user_id=1 AND tenant_id=$g AND scope_code='leads'");
    repairAssert(!in_array($combinedId,$runnable(),true),'Revoked Lead write access still runnable');
    $pdo->exec("UPDATE tenant_user_permission_overrides SET access_level=3 WHERE user_id=1 AND tenant_id=$g AND scope_code='leads'");
    $pdo->exec('DELETE FROM role_permissions WHERE role_id=97');
    repairAssert($refused(fn()=>$combined->saveCampaign($input,1)),'Newsletter permission revocation ignored');
    $pdo->exec('INSERT INTO role_permissions VALUES(97,9797)');
    require __DIR__.'/lead_newsletter_sender_cases.php';
} finally {$_SESSION=$combinedSession;unset($_ENV['TENANT_LEAD_WORKFLOWS']);}
echo "Combined Lead/newsletter rollout: canonical ownership, conflicting bindings, deferred creation, queue actor and independent permission revocation passed.\n";
