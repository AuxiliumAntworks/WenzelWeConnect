<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Http\OfferModuleAccess;
use App\Services\CooperationIntroEditor;
use App\Tenancy\{PermissionFormContext, PermissionConflict};
use DomainException;
use InvalidArgumentException;
use Throwable;

final class CooperationEditController extends AbstractController
{
    public function edit(): string
    {
        Auth::requireLogin();
        Auth::requirePermission('offers.edit');
        OfferModuleAccess::requireReady();
        header('Cache-Control: private, no-store');
        $post = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
        if ($post) \csrf_check();
        $source = $post ? $_POST : $_GET;
        $offerId = filter_var($source['offer_id'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]) ?: 0;
        $agreementId = filter_var($source['agreement_id'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]) ?: 0;
        if (!$offerId || !$agreementId) { http_response_code(400); return \e('Kooperationsvereinbarung fehlt.'); }
        $editor = new CooperationIntroEditor(Database::pdo());
        $actor = (int)(Auth::user()['id'] ?? 0);
        try { $editContext = $editor->load($actor, $offerId, $agreementId); }
        catch (DomainException $error) { http_response_code(403); return \e($error->getMessage()); }
        $introText = $post && is_string($_POST['intro_text'] ?? null)
            ? $_POST['intro_text'] : (string)($editContext['agreement']['intro_text'] ?? '');
        $error = '';
        $blocked = false;
        $_SESSION['tenant_permission_form_key'] ??= bin2hex(random_bytes(32));
        $secret = $_SESSION['tenant_permission_form_key'];
        $binding = ['type'=>'cooperation_intro_edit','actor'=>$actor,'subject'=>$offerId,
            'agreement'=>$agreementId,'tenant'=>$editContext['tenant'],'workspace'=>$editContext['workspace'],
            'expected'=>$editContext['fingerprint']];
        // Never refresh a stale/tampered POST into a newly authorized overwrite.
        $fields = $post ? ['context'=>is_string($_POST['context'] ?? null) ? $_POST['context'] : '',
            'signature'=>is_string($_POST['signature'] ?? null) ? $_POST['signature'] : '']
            : PermissionFormContext::sign($binding, $secret);
        if ($post) {
            try {
                $binding = PermissionFormContext::verify($fields['context'], $fields['signature'], $secret, $actor);
                if (($binding['type'] ?? null) !== 'cooperation_intro_edit'
                    || ($binding['subject'] ?? null) !== $offerId
                    || ($binding['agreement'] ?? null) !== $agreementId) {
                    throw new DomainException('Ungültiger Formularbezug. Bitte neu öffnen.');
                }
                $editor->save($actor, $offerId, $agreementId, $binding, $_POST['intro_text'] ?? null);
                $this->redirect('/system/offers/show?id='.$offerId.'&cooperation_saved=1', 303);
            } catch (PermissionConflict|DomainException $failure) {
                $blocked = true; $error = $failure->getMessage(); http_response_code(409);
            } catch (InvalidArgumentException $failure) {
                $error = $failure->getMessage(); http_response_code(422);
            } catch (Throwable $failure) {
                $error = 'Der Einleitungstext konnte nicht gespeichert werden. Ihre Eingabe bleibt erhalten.';
                http_response_code(503);
                error_log('Cooperation introduction save: '.get_class($failure));
            }
        }
        return $this->render('offers/cooperation-edit', compact('editContext','offerId','agreementId','introText','fields','error','blocked'));
    }
}
