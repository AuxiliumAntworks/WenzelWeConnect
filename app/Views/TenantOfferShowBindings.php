<?php
declare(strict_types=1);
namespace App\Views;

use DomainException;

/** Bind both existing block action components to one authorized offer snapshot. */
final class TenantOfferShowBindings
{
    public static function fromOverview(array $overview, array $workspace, array &$session, string $draftToken = ''): array
    {
        $offer = (int)($overview['o']['id'] ?? 0);
        $tenant = (int)($overview['o']['tenant_id'] ?? 0);
        if ($offer < 1 || $tenant < 1 || !is_int($workspace['actor'] ?? null)
            || $workspace['actor'] < 1 || !is_int($workspace['tenant'] ?? null)
            || $workspace['tenant'] !== $tenant || !is_string($workspace['workspace'] ?? null)
            || $workspace['workspace'] === '') {
            throw new DomainException('Angebotsansicht gehört nicht zum gewählten Arbeitsbereich.');
        }
        $groups = $overview['serviceGroupUi'] ?? null;
        $removal = $overview['blockRemovalUi'] ?? null;
        if (!is_array($groups) || !is_array($removal)
            || !is_string($removal['revision'] ?? null)
            || !preg_match('/^[a-f0-9]{64}$/D', $removal['revision'])
            || !is_array($removal['instance_ids'] ?? null)
            || ($groups !== [] && (!is_string($groups['revision'] ?? null)
                || !hash_equals($groups['revision'], $removal['revision'])))) {
            throw new DomainException('Angebotsbausteine und Formulare haben keinen gemeinsamen Datenstand.');
        }
        if (!is_string($session['tenant_permission_form_key'] ?? null)
            || strlen($session['tenant_permission_form_key']) < 64) {
            $session['tenant_permission_form_key'] = bin2hex(random_bytes(32));
        }
        $secret = $session['tenant_permission_form_key'];
        $serviceGroupForms = OfferServiceGroupForms::fromOverview($overview, $workspace, $secret);
        if ($serviceGroupForms && $draftToken !== '') {
            $serviceGroupForms = $serviceGroupForms->withDraft($session, $draftToken);
        }
        $blockRemovalLinks = OfferBlockRemovalLinks::fromOverview($overview, $workspace, $secret);
        return compact('serviceGroupForms', 'blockRemovalLinks');
    }
}
