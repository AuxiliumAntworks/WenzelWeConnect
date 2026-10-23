<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Tenancy\{OfferReadMode, PermissionConflict, TenantCustomerRelation, TenantOfferSourceMailForm, TenantOfferSourceMailImport};
use DomainException;
use Throwable;

final class TenantOfferSourceMailImportController extends AbstractController
{
    public function attach(): ?string
    {
        $post = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
        if (!OfferReadMode::enabled()) {
            if (!$post) { (new OfferController())->sourceMailAttach(); return null; }
            http_response_code(409);
            return $this->render('offers/source-mail-error', ['message'=>'Der Mandanten-Angebotsbetrieb ist nicht freigegeben. Bitte die Mailauswahl neu öffnen.']);
        }
        Auth::requireLogin(); Auth::requirePermission('offers.edit');
        \App\Http\OfferModuleAccess::requireReady();
        header('Cache-Control: private, no-store');
        try {
            if (Auth::isViewAsActive() || Auth::isImpersonating()) throw new DomainException('Mailzuordnung ist im Ansichtswechsel gesperrt.');
            $pdo = Database::pdo();
            if (!$post) {
                $context = TenantCustomerRelation::context($pdo);
                $input = [];
                foreach (['offer_id','connection_id','mailbox_id'] as $field) {
                    $input[$field] = filter_var($_GET[$field] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]) ?: 0;
                    if ($input[$field] < 1) throw new DomainException('Bitte die Mailquelle erneut auswählen.');
                }
                foreach (['mail_message_id','folder_id'] as $field) {
                    if (!is_string($_GET[$field] ?? null) || strlen($_GET[$field]) > 4096) throw new DomainException('Ungültige Mailauswahl.');
                    $input[$field] = $_GET[$field];
                }
                $source = (new TenantOfferSourceMailImport($pdo, dirname(__DIR__, 3)))->source($context['actor'], $context['tenant'], $input['offer_id'], $input['connection_id'], $input['mailbox_id']);
                TenantOfferSourceMailImport::fingerprint($source, $input['mail_message_id']);
                foreach (($_SESSION['tenant_source_mail_resume'] ?? []) as $key=>$old) if (($old['expires'] ?? 0) < time()) unset($_SESSION['tenant_source_mail_resume'][$key]);
                if (count($_SESSION['tenant_source_mail_resume'] ?? []) >= 20) array_shift($_SESSION['tenant_source_mail_resume']);
                $key = bin2hex(random_bytes(16));
                $_SESSION['tenant_source_mail_resume'][$key] = $input + $context + ['expires'=>time()+3600];
                unset($input['mail_message_id']);
                $target = '/system/leads/mail-inbox?'.http_build_query($input + ['target'=>'offer_document','tenant'=>$context['tenant'],'source_mail_resume'=>$key]);
            } else {
                \csrf_check();
                $form = TenantOfferSourceMailForm::verify((int)\current_user_id(), $_POST, (string)($_SESSION['tenant_permission_form_key'] ?? ''));
                $context = TenantCustomerRelation::context($pdo, $form['tenant'], $form['workspace']);
                (new TenantOfferSourceMailImport($pdo, dirname(__DIR__, 3)))->attach($context['actor'], $context['tenant'],
                    $form['offer'], $form['connection'], $form['mailbox'], $_POST['mail_message_id'], $form['source'], $form['request'],
                    $_SERVER['REMOTE_ADDR'] ?? null, $_SERVER['HTTP_USER_AGENT'] ?? null);
                $target = '/system/offers/documents?tenant='.$context['tenant'].'&id='.$form['offer'].'&mail_saved=1';
            }
        } catch (Throwable $error) {
            $known = $error instanceof DomainException || $error instanceof PermissionConflict;
            if (!$known) error_log('Tenant original mail import failed: '.get_class($error));
            http_response_code($error instanceof PermissionConflict ? 409 : 403);
            return $this->render('offers/source-mail-error', ['message'=>$known ? $error->getMessage() : 'Die Originalmail konnte nicht übernommen werden. Bitte die Mailauswahl erneut öffnen.']);
        }
        $this->redirect($target);
    }
}
