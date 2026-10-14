<?php
declare(strict_types=1);
namespace App\Views;

use App\Tenancy\TenantOfferServiceGroupFormContext;
use DomainException;
use App\Tenancy\TenantOfferServiceGroupDraft;

/** Presentation binding for an already authorized offer overview; never an access grant. */
final class OfferServiceGroupForms
{
    private function __construct(
        private readonly int $tenant,
        private readonly int $offer,
        private readonly string $revision,
        private readonly array $signed,
        private readonly array $scope,
        private readonly array $draft = [],
        private readonly string $draftToken = '',
    ) {}

    public static function fromOverview(array $overview, array $workspace, string $secret): ?self
    {
        $tenant = (int)($workspace['tenant'] ?? 0);
        $actor = (int)($workspace['actor'] ?? 0);
        $offer = (int)($overview['o']['id'] ?? 0);
        if ($tenant < 1 || $actor < 1 || $offer < 1 || (int)($overview['o']['tenant_id'] ?? 0) !== $tenant
            || !is_string($workspace['workspace'] ?? null) || $workspace['workspace'] === '') {
            throw new DomainException('Angebotsformular gehört nicht zum gewählten Arbeitsbereich.');
        }
        $ui = $overview['serviceGroupUi'] ?? [];
        if (!$ui || empty($ui['canEdit'])) return null;
        $revision = $ui['revision'] ?? '';
        if (!is_string($revision)) throw new DomainException('Angebotsversion fehlt.');
        return new self($tenant, $offer, $revision,
            TenantOfferServiceGroupFormContext::sign($actor, $tenant, $offer, $workspace['workspace'], $revision, $secret),
            TenantOfferServiceGroupDraft::scope($actor, $tenant, $offer, $workspace['workspace']));
    }

    /** Inputs are restored only into an already authorized editable overview. */
    public function withDraft(array $session, string $token): self
    {
        $draft = TenantOfferServiceGroupDraft::read($session, $this->scope, $token);
        return new self($this->tenant, $this->offer, $this->revision, $this->signed, $this->scope, $draft, $draft ? $token : '');
    }

    public function value(string $action, string $field): ?string
    {
        return ($this->draft['action'] ?? null) === $action ? ($this->draft[$field] ?? null) : null;
    }

    /** Retain a removed choice visibly; the writer still rejects unavailable targets. */
    public static function unavailableOption(?string $value, array $available, ?string $group = null): string
    {
        if ($value === null || in_array($value, array_map('strval', $available), true)) return '';
        $escape = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        return '<option value="'.$escape($value).'" selected'.($group !== null ? ' data-before-group="'.$escape($group).'"' : '').'>Nicht mehr verfügbar ('.$escape($value).')</option>';
    }

    /** Optional context preserves the existing legacy output verbatim. */
    public static function fields(?self $context, int $offer, string $revision): string
    {
        if (!$context) return '';
        $context->requireOffer($offer);
        if (!hash_equals($context->revision, $revision)) throw new DomainException('Angebotsversion und Formularbezug stimmen nicht überein.');
        return '<input type="hidden" name="tenant_context" value="'.htmlspecialchars($context->signed['context'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'">'
            .'<input type="hidden" name="tenant_signature" value="'.htmlspecialchars($context->signed['signature'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'">'
            .($context->draftToken !== '' ? '<input type="hidden" name="group_draft" value="'.$context->draftToken.'">' : '');
    }

    public static function url(?self $context, int $offer, string $action = '', int $subject = 0): string
    {
        if ($context) $context->requireOffer($offer);
        $url = '/system/offers/service-groups?offer_id='.$offer;
        $url .= match ($action) {
            '' => '',
            'assign' => '&action=assign&block_id='.$subject,
            'move_group','delete' => '&action='.$action.'&group_id='.$subject,
            default => throw new DomainException('Unbekannter Gruppendialog.'),
        };
        $url .= $context ? '&tenant='.$context->tenant : '';
        $draftAction = $action === '' ? 'create' : $action;
        if ($context && ($context->draft['action'] ?? null) === $draftAction
            && ($draftAction === 'create' || (int)($context->draft[$draftAction === 'assign' ? 'block_id' : 'group_id'] ?? 0) === $subject)) {
            $url .= '&group_draft='.$context->draftToken;
        }
        return $url;
    }

    private function requireOffer(int $offer): void
    {
        if ($offer !== $this->offer) throw new DomainException('Angebot und Formularbezug stimmen nicht überein.');
    }
}
