<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Services\OfferCompanyRuleViolation;
use App\Services\OfferServiceGroupService;
use App\Services\OfferServiceGroupPolicy;
use App\Tenancy\OfferReadMode;
use App\Tenancy\PermissionConflict;
use App\Tenancy\TenantCustomerRelation;
use App\Tenancy\TenantOfferServiceGroupForm;
use App\Tenancy\TenantOfferServiceGroupFormContext;
use App\Tenancy\TenantOfferServiceGroupDraft;
use DomainException;
use RuntimeException;
use Throwable;

/** Prepared route adapter. Register only together with the complete signed offer view. */
final class TenantOfferServiceGroupController extends AbstractController
{
    public function index(): string
    {
        Auth::requireLogin();
        header('Cache-Control: no-store');
        $offerId = 0;
        $serviceGroupReturnUrl = '/system/offers';
        try {
            if (!OfferReadMode::enabled()) throw new DomainException('Mandanten-Angebotsbetrieb ist nicht freigegeben.');
            if (Auth::isViewAsActive() || Auth::isImpersonating()) throw new DomainException('Ansichtswechsel erlaubt keine Angebotsänderung.');
            \App\Http\OfferModuleAccess::requireReady();
            $pdo = Database::pdo();
            if (!OfferServiceGroupPolicy::ready($pdo)) {
                http_response_code(409);
                return $this->render('offers/show-error', ['message'=>'Leistungsgruppen sind noch nicht aktiviert.']);
            }
            $actor = (int)(Auth::user()['id'] ?? 0);
            $posting = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
            $input = $posting ? $_POST : $_GET;
            foreach ($input as $value) if (!is_string($value)) throw new DomainException('Ungültige Formulareingabe.');
            if ($posting) {
                \csrf_check();
                $secret = $_SESSION['tenant_permission_form_key'] ?? '';
                $signed = TenantOfferServiceGroupFormContext::verifyForSubmission($input, is_string($secret) ? $secret : '', $actor);
                $context = TenantCustomerRelation::context($pdo, $signed['tenant'] ?? null, $signed['workspace'] ?? null);
                $offerId = $signed['subject'];
            } else {
                $context = TenantCustomerRelation::context($pdo, requireExplicitTenant: true);
                $offerId = (int)($input['offer_id'] ?? 0);
            }
            $tenant = (int)$context['tenant'];
            $serviceGroupReturnUrl = '/system/offers/show?tenant='.$tenant.'&id='.$offerId.'#offer-blocks';
            $action = $input['action'] ?? 'create';
            $dialogs = ['create','assign','move_group','delete'];
            if (!in_array($action, $posting ? [...$dialogs,'restore','remove_legacy','template','load_block','move_arrow','move_drop','copy_group'] : $dialogs, true)) {
                throw new DomainException('Unbekannte Gruppenaktion.');
            }
            $scope = TenantOfferServiceGroupDraft::scope($actor, $tenant, $offerId, $context['workspace']);
            $serviceGroupDraft = $input['group_draft'] ?? '';
            $serviceGroupInput = [];
            if (!$posting && $serviceGroupDraft !== '') {
                $draft = TenantOfferServiceGroupDraft::read($_SESSION, $scope, $serviceGroupDraft);
                $subjectField = $action === 'assign' ? 'block_id' : 'group_id';
                if (($draft['action'] ?? null) === $action
                    && ($action === 'create' || ($draft[$subjectField] ?? '') === ($input[$subjectField] ?? ''))) {
                    $serviceGroupInput = $draft;
                }
            }
            $form = new TenantOfferServiceGroupForm($pdo);
            // An independent fresh access check before display or mutation; the signature is not a grant.
            $data = $posting ? [] : $form->read($actor, $tenant, $offerId, $action, $input);
            $error = '';
            if ($posting) {
                try {
                    $data = $form->read($actor, $tenant, $offerId, $action, $input);
                    (new OfferServiceGroupService($pdo))->mutateForTenant($actor, $tenant, $offerId, $signed['expected'], $action, $input);
                    $savedDraft = TenantOfferServiceGroupDraft::read($_SESSION, $scope, $serviceGroupDraft);
                    $draftSubject = $action === 'assign' ? 'block_id' : 'group_id';
                    if (($savedDraft['action'] ?? null) === $action
                        && (!in_array($action, ['assign','move_group','delete'], true) || ($savedDraft[$draftSubject] ?? '') === ($input[$draftSubject] ?? ''))) {
                        TenantOfferServiceGroupDraft::forget($_SESSION, $scope, $serviceGroupDraft);
                    }
                    $this->redirect('/system/offers/show?tenant='.$tenant.'&id='.$offerId.'&saved=1#offer-blocks', 303);
                } catch (Throwable $e) {
                    $serviceGroupInput = $input;
                    $serviceGroupDraft = TenantOfferServiceGroupDraft::remember($_SESSION, $scope, $input);
                    $serviceGroupReturnUrl = '/system/offers/show?tenant='.$tenant.'&id='.$offerId.'&group_draft='.$serviceGroupDraft.'#offer-blocks';
                    $expected = $e instanceof DomainException || $e instanceof PermissionConflict || $e instanceof OfferCompanyRuleViolation;
                    $error = $expected ? $e->getMessage() : 'Die Änderung konnte nicht gespeichert werden. Bitte erneut versuchen.';
                    if (!$expected) error_log('Tenant offer service group mutation failed: '.$e->getMessage());
                    http_response_code($expected ? 409 : 500);
                    if (!in_array($action, $dialogs, true)) return $this->render('offers/service-groups/error', compact('offerId','error','serviceGroupReturnUrl'));
                    // Do not disclose a new form after account/permission revocation during the failed write.
                    $data = $form->read($actor, $tenant, $offerId, $action, $input);
                }
            }
            if (!is_string($_SESSION['tenant_permission_form_key'] ?? null) || strlen($_SESSION['tenant_permission_form_key']) < 64) {
                $_SESSION['tenant_permission_form_key'] = bin2hex(random_bytes(32));
            }
            $serviceGroupContext = TenantOfferServiceGroupFormContext::sign($actor, $tenant, $offerId,
                $context['workspace'], $data['revision'], $_SESSION['tenant_permission_form_key']);
            return $this->render('offers/service-groups/action', $data + compact('error','serviceGroupReturnUrl','serviceGroupContext','serviceGroupInput','serviceGroupDraft'));
        } catch (PermissionConflict $e) {
            http_response_code(409); $error = $e->getMessage();
        } catch (DomainException $e) {
            http_response_code(403); $error = $e->getMessage();
        } catch (RuntimeException $e) {
            if ($e->getCode() !== 403) throw $e;
            http_response_code(403); $error = $e->getMessage();
        }
        return $this->render('offers/service-groups/error', compact('offerId','error','serviceGroupReturnUrl'));
    }
}
