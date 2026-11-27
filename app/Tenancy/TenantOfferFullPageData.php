<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Auth\Auth;
use App\Http\OfferEditAccess;
use App\Services\OfferExternalOrderService;
use App\Services\OfferSalesPotentialService;
use App\Views\OfferCommentRenderer;
use App\Views\OfferEditLockRenderer;
use DomainException;
use PDO;

/** Data contract for the unchanged full `offers/show` view; no HTTP entry yet. */
final class TenantOfferFullPageData
{
    public function __construct(private readonly PDO $pdo) {}

    public function data(int $actor, int $tenant, int $offer, array $workspace,
        array &$session, string $csrfField, array $query = [], string $requestUri = '',
        string $draftToken = ''): array
    {
        if (!OfferReadMode::enabled() || !TenantWorkspace::enabled()) {
            throw new DomainException('Mandanten-Angebotsbetrieb ist nicht freigegeben.');
        }
        if ($this->pdo->inTransaction()) {
            throw new \LogicException('Vollständige Angebotsansicht benötigt einen eigenen Datenstand.');
        }
        $data = (new TenantOfferShowActionContext($this->pdo))->data(
            $actor, $tenant, $offer, $workspace, $session, $draftToken);
        $o = $data['o'] ?? null;
        $rights = $data['offerActionRights'] ?? null;
        if (!is_array($o) || (int)($o['id'] ?? 0) !== $offer
            || (int)($o['tenant_id'] ?? 0) !== $tenant || !is_array($rights)) {
            throw new DomainException('Vollständiger Angebotsstand gehört nicht zum gewählten Arbeitsbereich.');
        }
        foreach (['items','blockInstances','availableBlocks','freightLines','serviceGroupUi',
            'offerNotes','offerCommentLeads','offerCustomerContacts','offerPreviousVersions',
            'approvalRows','offerRejectionReasons','offerStatusOptions','sectionErrors'] as $key) {
            if (!is_array($data[$key] ?? null)) {
                throw new DomainException('Angebotsbereich fehlt: '.$key);
            }
        }
        if (!is_array($data['check'] ?? null)) {
            // The delivered page shows a red diagnostic with section errors when validation
            // is unavailable; never fabricate a green result or hide the other sections.
            $data['check'] = ['required'=>[], 'warnings'=>[], 'ready'=>false, 'missing_count'=>0];
        }
        $canComments = !empty($rights['comments.view']);
        $offerCommentsHtml = $canComments
            ? OfferCommentRenderer::render($offer, $data['offerNotes'], $data['offerCommentLeads'], $csrfField,
                !empty($rights['notes.create']) && Auth::can('offers.edit'),
                !empty($rights['comment.create'])) : '';
        $offerBlockLockWarningHtml = !empty($data['offerBlocksLocked'])
            ? OfferEditLockRenderer::warning($offer, $o, $requestUri, true, $rights) : '';
        $sentEditOverride = !empty($rights['sent_edit.unlock'])
            && OfferEditAccess::confirmed($query, []);
        $sentEditQuerySuffix = $sentEditOverride ? '&confirm_sent_block_edit=1' : '';
        $sentEditOverrideInput = $sentEditOverride
            ? '<input type="hidden" name="confirm_sent_block_edit" value="1">' : '';
        // Decision A2 (26.11.2026): tenant rights "Umsatzpotenzial ansehen/bearbeiten" instead of the global permission.
        $salesPotentialRights = TenantOfferSalesPotential::rights($this->pdo, $actor, (int)$tenant);
        $canViewOfferSalesPotential = $salesPotentialRights['view'];
        $canEditOfferSalesPotential = $salesPotentialRights['edit']
            && !empty($rights['edit']) && OfferSalesPotentialService::ready($this->pdo)
            && empty($o['hidden_at']);
        $externalOrdersReady = OfferExternalOrderService::ready($this->pdo);
        $canEditExternalOrders = Auth::can('offers.edit')
            && !empty($rights['operational_data.edit']) && empty($o['hidden_at']);
        // Nutzerauftrag 25.11.2026: Der Mandanten-Papierkorbendpunkt nimmt nur signierte Felder an
        // (keine offer_id); die Angebotsseite erhält deshalb ihren signierten Formularbezug.
        $offerTrashFields = [];
        $trashRestore = !empty($o['hidden_at']);
        if (TenantOfferTrash::enabled() && \App\Auth\TrashPermission::can(\App\Auth\TrashPermission::OFFERS)
            && !empty($rights[$trashRestore ? 'trash.restore' : 'trash.move'])) {
            $offerTrashFields = (new TenantOfferTrash($this->pdo))->showFormFields(
                $actor, $tenant, $offer, $trashRestore, (string)($workspace['workspace'] ?? ''), $session);
        }
        // Nutzerentscheidung 27.11.2026: "Kundenlink" creates the real customer link; signed form reference only.
        $offerPortalFields = [];
        if (($data['offerPortalMode'] ?? '') === 'create') {
            $session['tenant_permission_form_key'] ??= bin2hex(random_bytes(32));
            $offerPortalFields = PermissionFormContext::sign(['actor'=>$actor, 'tenant'=>$tenant, 'scope'=>'offers',
                'type'=>'offer_customer_link_open', 'subject'=>$offer, 'workspace'=>(string)($workspace['workspace'] ?? '')],
                $session['tenant_permission_form_key']);
        }
        return $data + compact('o', 'offerCommentsHtml', 'offerBlockLockWarningHtml', 'offerPortalFields',
            'sentEditOverride', 'sentEditQuerySuffix', 'sentEditOverrideInput',
            'canViewOfferSalesPotential', 'canEditOfferSalesPotential',
            'externalOrdersReady', 'canEditExternalOrders', 'offerTrashFields')
            + ['id'=>$offer, 'debugShow'=>isset($query['debug'])];
    }
}
