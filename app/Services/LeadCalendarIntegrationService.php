<?php
declare(strict_types=1);
namespace App\Services;
use PDO;
use Throwable;

final class LeadCalendarIntegrationService
{
    public static function notifications(PDO $pdo, ?int $actorId, array $server, array $payload): void
    {
        \App\Services\LeadCalendarSchemaService::ensure($pdo);
        foreach (is_array($payload['value'] ?? null) ? $payload['value'] : [] as $notice) {
            if (!is_array($notice)) { continue; }
            $subscriptionId = (string) ($notice['subscriptionId'] ?? '');
            $clientState = (string) ($notice['clientState'] ?? '');
            if ($subscriptionId === '' || $clientState === '') {
                continue;
            }
            $statement = $pdo->prepare('SELECT * FROM lead_calendar_subscriptions WHERE subscription_id=:sid LIMIT 1');
            $statement->execute([':sid' => $subscriptionId]);
            $subscription = $statement->fetch();
            if (!$subscription || !hash_equals((string)$subscription['client_state'], $clientState)) {
                continue;
            }
            try {
                $context=LeadCalendarContext::forBinding($pdo,(int)$subscription['user_id'],(int)($subscription['binding_id']??0),$actorId);
                if($context->binding && ($context->binding['source_kind']!=='appointments' || $context->binding['source_id']!==$subscription['calendar_id']))continue;
                $context->write(fn()=>$pdo->prepare('UPDATE lead_calendar_subscriptions SET last_notification_at=NOW(),updated_at=NOW() WHERE id=:id AND subscription_id=:sid AND client_state=:state')->execute([':id'=>$subscription['id'],':sid'=>$subscriptionId,':state'=>$clientState]));
                \App\Services\LeadCalendarDeltaService::apply($actorId, $server, $pdo, (int) $subscription['user_id'], false, false, (int)($subscription['binding_id']??0));
            } catch (Throwable $ignored) {
            }
        }
    }

    public static function run(PDO $pdo, ?int $actorId, array $server, bool $force, ?float $deadline = null): array
    {
        $previous = GraphClient::deadline();
        GraphClient::setDeadline($deadline);
        try { return LeadCalendarAutoService::run($actorId, $server, $pdo, $force, $deadline); }
        finally { GraphClient::setDeadline($previous); }
    }
}
