<?php
declare(strict_types=1);
namespace App\Tenancy;

use DomainException;

/** A form identifies one actor, workspace, offer and exact group snapshot. It grants no access. */
final class TenantOfferServiceGroupFormContext
{
    public static function sign(int $actor, int $tenant, int $offer, string $workspace, string $revision, string $secret): array
    {
        self::secret($secret);
        if ($actor < 1 || $tenant < 1 || $offer < 1 || $workspace === '' || !preg_match('/^[a-f0-9]{64}$/D', $revision)) {
            throw new DomainException('Formularbezug ungültig. Bitte neu laden.');
        }
        return PermissionFormContext::sign(['type'=>'offer_service_groups', 'actor'=>$actor, 'tenant'=>$tenant,
            'subject'=>$offer, 'workspace'=>$workspace, 'expected'=>$revision], $secret);
    }

    public static function verify(array $input, string $secret, int $actor): array
    {
        self::secret($secret);
        foreach (['tenant_context','tenant_signature','offer_id','revision','action'] as $key) {
            if (!isset($input[$key]) || !is_string($input[$key])) throw new DomainException('Formularbezug ungültig. Bitte neu laden.');
        }
        $context = PermissionFormContext::verify($input['tenant_context'], $input['tenant_signature'], $secret, $actor);
        return self::validateClaims($input, $context);
    }

    /**
     * Approved open-form transition. Caller MUST recheck CSRF, current workspace,
     * offer ownership/access and the submitted revision inside the write transaction.
     * Missing both signature fields means an old form; partial/invalid signatures never do.
     * Expiry alone may be renewed. Signed actor/workspace/offer/revision remain binding.
     */
    public static function verifyForSubmission(array $input, string $secret, int $actor): array
    {
        foreach (['offer_id','revision','action'] as $key) {
            if (!isset($input[$key]) || !is_string($input[$key])) throw new DomainException('Formularbezug ungültig. Bitte neu laden.');
        }
        $offer = filter_var($input['offer_id'], FILTER_VALIDATE_INT);
        if ($actor < 1 || !$offer || $offer < 1 || (string)$offer !== $input['offer_id']
            || !preg_match('/^[a-f0-9]{64}$/D', $input['revision'])) {
            throw new DomainException('Formularbezug ungültig. Bitte neu laden.');
        }
        if (!array_key_exists('tenant_context', $input) && !array_key_exists('tenant_signature', $input)) {
            return ['subject'=>$offer, 'expected'=>$input['revision']];
        }
        self::secret($secret);
        if (!is_string($input['tenant_context'] ?? null) || !is_string($input['tenant_signature'] ?? null)
            || strlen($input['tenant_context']) > 2048
            || !hash_equals(hash_hmac('sha256', $input['tenant_context'], $secret), $input['tenant_signature'])) {
            throw new DomainException('Formularbezug ungültig. Bitte neu laden.');
        }
        $claims = json_decode(base64_decode($input['tenant_context'], true) ?: '', true);
        if (!is_array($claims) || ($claims['actor'] ?? null) !== $actor
            || !is_int($claims['expires'] ?? null) || $claims['expires'] < 1) {
            throw new DomainException('Formularbezug ungültig. Bitte neu laden.');
        }
        return self::validateClaims($input, $claims);
    }

    private static function validateClaims(array $input, array $context): array
    {
        if (($context['type'] ?? null) !== 'offer_service_groups'
            || !is_int($context['tenant'] ?? null) || $context['tenant'] < 1
            || !is_int($context['subject'] ?? null) || $context['subject'] < 1
            || !is_string($context['workspace'] ?? null) || $context['workspace'] === ''
            || !is_string($context['expected'] ?? null) || !preg_match('/^[a-f0-9]{64}$/D', $context['expected'])
            || (string)$context['subject'] !== $input['offer_id']
            || !hash_equals($context['expected'], $input['revision'])) {
            throw new DomainException('Formularbezug ungültig. Bitte neu laden.');
        }
        return $context;
    }

    private static function secret(string $secret): void
    {
        if (strlen($secret) < 64) throw new DomainException('Formularbezug ungültig. Bitte neu laden.');
    }
}
