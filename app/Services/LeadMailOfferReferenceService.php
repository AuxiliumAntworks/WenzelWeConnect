<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;

final class LeadMailOfferReferenceService
{
    public static function selectedId(array $input, ?array $draft, ?array $parent, int $customerId): int
    {
        if (array_key_exists('offer_id', $input)) {
            return max(0, (int)$input['offer_id']);
        }
        $source = $draft ?? $parent;
        return (int)($source['customer_id'] ?? 0) === $customerId ? max(0, (int)($source['offer_id'] ?? 0)) : 0;
    }

    public static function find(PDO $pdo, int $customerId, int $offerId): ?array
    {
        if ($customerId < 1 || $offerId < 1) return null;
        $where = ['o.id=:id', 'o.customer_id=:customer_id'];
        $params = [':id' => $offerId, ':customer_id' => $customerId];
        $leadAccess=\App\Tenancy\LeadRequestContext::access($pdo);
        $context = $leadAccess?['actor'=>$leadAccess->actor,'tenant'=>$leadAccess->tenant]:\App\Tenancy\TenantCustomerRelation::context($pdo);
        if ($leadAccess) {
            $scope=\App\Tenancy\OfferReadFilter::forAction($leadAccess->actor,$leadAccess->tenant,'action.offers.view','lead_mail_offer_');
            $where=array_merge($where,['o.hidden_at IS NULL'],$scope['where']);$params+=$scope['params'];
        } elseif ($context !== null) {
            if (!(new \App\Tenancy\TenantLeadLookupScope($pdo))->customerAllowed($context['tenant'], $customerId)) return null;
            $scope = \App\Tenancy\OfferReadFilter::forUser($context['actor'], $context['tenant']);
            $where = array_merge($where, ['o.hidden_at IS NULL'], $scope['where']);
            $params += $scope['params'];
        }
        $statement = $pdo->prepare('SELECT o.id,o.offer_number,o.title FROM offers o WHERE '.implode(' AND ', $where).' LIMIT 1');
        $statement->execute($params);
        return $statement->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public static function validatedId(PDO $pdo, int $customerId, int $offerId): ?int
    {
        if ($offerId < 1) return null;
        if (!self::find($pdo, $customerId, $offerId)) {
            throw new RuntimeException('Das ausgewählte Angebot gehört nicht zum Unternehmen oder ist nicht mehr verfügbar.');
        }
        return $offerId;
    }

    public static function label(?array $offer): string
    {
        if (!$offer) return '';
        return trim((string)$offer['offer_number'].' · '.(string)$offer['title'], ' ·') ?: 'Angebot #'.(int)$offer['id'];
    }
}
