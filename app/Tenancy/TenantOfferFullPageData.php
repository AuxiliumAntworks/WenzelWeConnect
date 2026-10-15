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
        $canViewOfferSalesPotential = Auth::can('offers.sales_potential');
        $canEditOfferSalesPotential = TenantOfferSalesPotential::globallyAllowed($actor)
            && !empty($rights['edit']) && OfferSalesPotentialService::ready($this->pdo)
            && empty($o['hidden_at']);
        $externalOrdersReady = OfferExternalOrderService::ready($this->pdo);
        $canEditExternalOrders = Auth::can('offers.edit')
            && !empty($rights['operational_data.edit']) && empty($o['hidden_at']);
        return $data + compact('o', 'offerCommentsHtml', 'offerBlockLockWarningHtml',
            'sentEditOverride', 'sentEditQuerySuffix', 'sentEditOverrideInput',
            'canViewOfferSalesPotential', 'canEditOfferSalesPotential',
            'externalOrdersReady', 'canEditExternalOrders')
            + ['id'=>$offer, 'debugShow'=>isset($query['debug'])];
    }
}
