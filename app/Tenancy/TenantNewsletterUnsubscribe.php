<?php
declare(strict_types=1);
namespace App\Tenancy;
use PDO;
/** Public capability resolves its tenant from the token; request/session IDs cannot choose it. */
final class TenantNewsletterUnsubscribe
{
    public static function apply(PDO $pdo,string $token,int $legacy):bool
    {
        if(!preg_match('/^[a-f0-9]{64}$/D',$token))return false;
        $s=$pdo->prepare('SELECT r.email,COALESCE(l.tenant_id,?) tenant_id,NULL campaign_id FROM newsletter_recipients r JOIN newsletter_recipient_lists l ON l.id=r.list_id WHERE r.unsubscribe_token=? UNION ALL SELECT d.email,COALESCE(c.tenant_id,?),c.id FROM newsletter_deliveries d JOIN newsletter_campaigns c ON c.id=d.campaign_id WHERE d.unsubscribe_token=? LIMIT 1');
        $s->execute([$legacy,$token,$legacy,$token]);$row=$s->fetch(PDO::FETCH_ASSOC);if(!$row)return false;
        $tenant=(int)$row['tenant_id'];$email=strtolower(trim($row['email']));
        $pdo->beginTransaction();
        try{
            if($tenant===$legacy)$pdo->prepare('INSERT INTO newsletter_suppressions(email,reason,source_campaign_id,created_at) VALUES(?,"unsubscribe",?,NOW()) ON DUPLICATE KEY UPDATE reason="unsubscribe"')->execute([$email,$row['campaign_id']]);
            else $pdo->prepare('INSERT INTO tenant_newsletter_suppressions(tenant_id,email,reason,source_campaign_id,created_at) VALUES(?,?,"unsubscribe",?,NOW()) ON DUPLICATE KEY UPDATE reason="unsubscribe"')->execute([$tenant,$email,$row['campaign_id']]);
            $pdo->prepare('UPDATE newsletter_recipients r JOIN newsletter_recipient_lists l ON l.id=r.list_id SET r.status="suppressed" WHERE LOWER(TRIM(r.email))=? AND COALESCE(l.tenant_id,?)=?')->execute([$email,$legacy,$tenant]);
            $pdo->prepare('UPDATE newsletter_deliveries d JOIN newsletter_campaigns c ON c.id=d.campaign_id SET d.status="suppressed",d.updated_at=NOW() WHERE LOWER(TRIM(d.email))=? AND COALESCE(c.tenant_id,?)=? AND d.status="pending" AND c.design_style<>"info_mail"')->execute([$email,$legacy,$tenant]);
            $pdo->commit();return true;
        }catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }
}
