<?php
declare(strict_types=1);

namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Http\OfferModuleAccess;
use App\Tenancy\OfferReadMode;
use App\Tenancy\PermissionConflict;
use App\Tenancy\PermissionFormContext;
use App\Tenancy\TenantCustomerRelation;
use App\Tenancy\TenantOfferContentSnapshot;
use App\Tenancy\TenantOfferCooperationCreate;
use App\Tenancy\TenantOfferCooperationPage;
use DomainException;
use RuntimeException;

/** Prepared tenant KV form, left unregistered until the shared offer-route switch. */
final class TenantOfferCooperationCreateController extends AbstractController
{
    public function create(): ?string
    {
        if (!OfferReadMode::enabled()) {
            (new OfferController())->cooperationCreate();
            return null;
        }
        Auth::requireLogin();
        Auth::requirePermission('offers.edit');
        OfferModuleAccess::requireReady();
        header('Cache-Control: private, no-store');
        if (Auth::isViewAsActive() || Auth::isImpersonating()) {
            http_response_code(403);
            return \e('Kooperationsanlage ist im Ansichtswechsel gesperrt.');
        }
        $isPost = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
        if ($isPost) \csrf_check();
        if ($isPost) {
            foreach (['intro_text','customer_contact_id','wenzel_contact_id',
                'customer_signatory_manual','wenzel_signatory_manual'] as $field) {
                if (isset($_POST[$field]) && !is_scalar($_POST[$field])) {
                    http_response_code(422);
                    return \e('Ungültige Formulareingabe.');
                }
            }
        }
        $offerId = filter_var(($isPost ? $_POST['offer_id'] ?? null : $_GET['offer_id'] ?? null),
            FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]) ?: 0;
        if (!$offerId) { http_response_code(400); return \e('Angebot fehlt.'); }
        try {
            $pdo = Database::pdo();
            $actor = (int)(Auth::user()['id'] ?? 0);
            $signed = null;
            $formError = '';
            if ($isPost && (isset($_POST['tenant_context']) || isset($_POST['tenant_signature']))) {
                try {
                    $key = $_SESSION['tenant_permission_form_key'] ?? null;
                    if (!is_string($key) || strlen($key) < 64
                        || !is_string($_POST['tenant_context'] ?? null)
                        || !is_string($_POST['tenant_signature'] ?? null)) {
                        throw new DomainException('Formularbezug ungültig. Bitte neu laden.');
                    }
                    $signed = PermissionFormContext::verify($_POST['tenant_context'],
                        $_POST['tenant_signature'], $key, $actor);
                    if (($signed['type'] ?? null) !== 'offer_cooperation_create'
                        || ($signed['subject'] ?? null) !== $offerId
                        || !is_int($signed['tenant'] ?? null)
                        || !is_string($signed['workspace'] ?? null)
                        || !is_string($signed['expected'] ?? null)) {
                        throw new DomainException('Formularbezug ungültig. Bitte neu laden.');
                    }
                } catch (DomainException $error) {
                    $formError = $error->getMessage();
                }
            }
            $context = $signed && $formError === ''
                ? TenantCustomerRelation::context($pdo, $signed['tenant'], $signed['workspace'])
                : TenantCustomerRelation::context($pdo);
            $tenant = (int)$context['tenant'];
            $page = new TenantOfferCooperationPage($pdo);
            $data = $page->data($actor, $tenant, $offerId, Auth::user() ?: [],
                $isPost ? $_POST : [], $isPost);
            if ($isPost && $data['state'] === 'create') {
                if ($formError !== '') {
                    http_response_code(409);
                    array_unshift($data['errors'], $formError);
                } elseif (!$data['errors']) {
                    try {
                        // Legacy forms were opened without a signature. Bind them to the
                        // current authorized offer version before the transactional write.
                        $expected = $signed['expected'] ?? (new TenantOfferContentSnapshot($pdo))->fingerprint($tenant, $offerId);
                        $number = (new TenantOfferCooperationCreate($pdo))->create($actor, $tenant,
                            $offerId, $_POST, $_SERVER['REMOTE_ADDR'] ?? null,
                            $_SERVER['HTTP_USER_AGENT'] ?? null, $expected);
                        $this->redirect('/system/offers/cooperation-pdf?number='.rawurlencode($number).'&v='.time());
                    } catch (PermissionConflict $error) {
                        http_response_code(409);
                        $data['errors'][] = $error->getMessage();
                    } catch (DomainException $error) {
                        throw $error;
                    }
                } else {
                    http_response_code(422);
                }
            }
            if ($data['state'] === 'unavailable') return $this->render('offers/tenant-cooperation-unavailable', $data);
            if ($data['state'] === 'existing') return $this->render('offers/tenant-cooperation-existing', $data);
            $_SESSION['tenant_permission_form_key'] ??= bin2hex(random_bytes(32));
            $fields = PermissionFormContext::sign(['type'=>'offer_cooperation_create',
                'actor'=>$actor, 'tenant'=>$tenant, 'subject'=>$offerId,
                'workspace'=>$context['workspace'],
                'expected'=>(new TenantOfferContentSnapshot($pdo))->fingerprint($tenant, $offerId)],
                $_SESSION['tenant_permission_form_key']);
            return $this->render('offers/tenant-cooperation-create', $data + [
                'tenantFormFields'=>['tenant_context'=>$fields['context'],
                    'tenant_signature'=>$fields['signature']],
            ]);
        } catch (PermissionConflict $error) {
            http_response_code(409);
            return \e($error->getMessage());
        } catch (DomainException $error) {
            http_response_code(403);
            return \e($error->getMessage());
        } catch (RuntimeException $error) {
            http_response_code($error->getCode() === 403 ? 403 : 503);
            return \e($error->getMessage());
        }
    }
}
