<?php
declare(strict_types=1);
namespace App\Tenancy;

/** Session-only failed inputs. Never an authorization, revision override or automatic replay. */
final class TenantOfferServiceGroupDraft
{
    private const FIELDS = ['action','kind','title','existing_group_id','block_id','group_id','before_id','template_id','undo_token','direction','revision','destination_group_choice','template_group_choice'];

    public static function remember(array &$session, array $scope, array $input): string
    {
        $values = array_intersect_key($input, array_flip(self::FIELDS));
        // Identical failed submissions reuse a slot; independent forms retain their own inputs.
        $token = hash('sha256', json_encode([$scope, $values], JSON_THROW_ON_ERROR));
        $session['tenant_offer_group_drafts'][$token] = ['scope'=>$scope, 'input'=>$values];
        return $token;
    }

    public static function read(array $session, array $scope, string $token): array
    {
        if (!preg_match('/^[a-f0-9]{64}$/D', $token)) return [];
        $draft = $session['tenant_offer_group_drafts'][$token] ?? null;
        return is_array($draft) && ($draft['scope'] ?? null) === $scope ? $draft['input'] : [];
    }

    public static function forget(array &$session, array $scope, string $token): void
    {
        if (self::read($session, $scope, $token)) unset($session['tenant_offer_group_drafts'][$token]);
    }

    public static function scope(int $actor, int $tenant, int $offer, string $workspace): array
    {
        return compact('actor','tenant','offer','workspace');
    }
}
