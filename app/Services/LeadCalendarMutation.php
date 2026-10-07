<?php
declare(strict_types=1);
namespace App\Services;
use App\Tenancy\{LeadRecordAccess,LeadTenantMode,LeadTenantOwnership};
use PDO;
use RuntimeException;

/** Local calendar changes never use an earlier authorization snapshot. */
final class LeadCalendarMutation
{
    public static function run(PDO $pdo,?int $actor,int $leadId,callable $change,?LeadCalendarContext $context=null): mixed
    {
        if(!LeadTenantMode::enabled())return $change();
        $owns=!$pdo->inTransaction();if($owns)$pdo->beginTransaction();
        try {
            $tenant=(new LeadTenantOwnership($pdo))->fromLead($leadId);
            $s=$pdo->prepare('SELECT responsible_user_id FROM leads WHERE id=?');$s->execute([$leadId]);$responsible=(int)$s->fetchColumn();
            $user=$actor?:($context?->user?:$responsible);
            if(!$user)throw new RuntimeException('Verantwortlicher Benutzer fehlt.');
            (new LeadRecordAccess($pdo,$user,$tenant))->requireRecord($leadId,true,true);
            if($context){$context->revalidate();if($context->binding && (int)$context->binding['tenant_id']!==$tenant)throw new RuntimeException('Kalender und Lead gehören unterschiedlichen Mandanten.');}
            $result=$change();if($owns)$pdo->commit();return $result;
        }catch(\Throwable $error){if($owns&&$pdo->inTransaction())$pdo->rollBack();throw $error;}
    }

    public static function execute(PDO $pdo,?int $actor,int $leadId,string $sql,array $params,?LeadCalendarContext $context=null): bool
    {
        return self::run($pdo,$actor,$leadId,fn()=>$pdo->prepare($sql)->execute($params),$context);
    }

    public static function authorize(PDO $pdo,?int $actor,int $leadId,?LeadCalendarContext $context=null): void
    {
        self::run($pdo,$actor,$leadId,static fn()=>null,$context);
    }
}
