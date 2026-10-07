<?php
declare(strict_types=1);
namespace App\Services;

use App\Tenancy\{LeadRequestContext,LeadRecordAccess,TenantM365SenderAccess};
use PDO;

/** The mailbox grant governs sending; Outlook import bindings do not. */
final class LeadMailSenderService
{
    public static function options(PDO $pdo,int $actor): array
    {
        $access=LeadRequestContext::access($pdo);
        return $access ? (new TenantM365SenderAccess($pdo))->options($access->actor,$access->tenant)
            : M365SenderService::options($pdo,$actor);
    }

    public static function selection(PDO $pdo,int $actor,int $mailbox=0): ?array
    {
        $access=LeadRequestContext::access($pdo);
        if(!$access)return M365SenderService::selection($pdo,$actor,$mailbox,false);
        return self::forAccess($pdo,$access,$mailbox);
    }

    public static function forAccess(PDO $pdo,LeadRecordAccess $access,int $mailbox=0): ?array
    {
        $grants=new TenantM365SenderAccess($pdo);
        // An explicit obsolete/foreign selection must never become a different sender.
        if($mailbox>0)return $grants->requireSender($access->actor,$access->tenant,$mailbox);
        $options=$grants->options($access->actor,$access->tenant);
        if(!$options)return null;
        // Read preferences without the legacy helper's schema/migration side effects.
        $s=$pdo->prepare('SELECT last_sender_mailbox_id,default_sender_mailbox_id FROM user_m365_mail_preferences WHERE user_id=?');
        $s->execute([$access->actor]);$preference=$s->fetch(PDO::FETCH_ASSOC)?:[];
        $preferred=(int)($preference['last_sender_mailbox_id']??$preference['default_sender_mailbox_id']??0);
        foreach($options as $option)if((int)$option['id']===$preferred)return $option;
        return $options[0];
    }

    /** Keep the existing last-sender preference; this short transaction ends before delivery. */
    public static function remember(PDO $pdo,LeadRecordAccess $access,int $mailbox): void
    {
        if($pdo->inTransaction())throw new \LogicException('Absenderpräferenz benötigt eine abgeschlossene Vorbereitung.');
        $pdo->beginTransaction();
        try {
            (new TenantM365SenderAccess($pdo))->requireSender($access->actor,$access->tenant,$mailbox,true);
            $pdo->prepare('INSERT INTO user_m365_mail_preferences(user_id,last_sender_mailbox_id,created_at,updated_at) VALUES(?,?,NOW(),NOW()) ON DUPLICATE KEY UPDATE last_sender_mailbox_id=VALUES(last_sender_mailbox_id),updated_at=NOW()')->execute([$access->actor,$mailbox]);
            $pdo->commit();
        } catch(\Throwable $error) {
            if($pdo->inTransaction())$pdo->rollBack();throw $error;
        }
    }
}
