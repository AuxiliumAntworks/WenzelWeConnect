<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Services\{MailSignaturePreviewService, TenantMailConfiguration, TenantMailConfigurationAdministration};
use App\Tenancy\PermissionFormContext;
use DomainException;
use InvalidArgumentException;

final class MailSignaturePreviewController extends AbstractController
{
    public function preview(): string
    {
        Auth::requireLogin();
        Auth::requirePermission('settings.mail');
        \App\Http\OfferModuleAccess::requireReady();
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        \csrf_check();
        try {
            $pdo = Database::pdo();
            $user = Auth::user() ?: [];
            $tenant = null;
            $base = null;
            if (TenantMailConfiguration::active($pdo)) {
                $tenant = filter_var($_GET['tenant'] ?? null, FILTER_VALIDATE_INT);
                if ($tenant === false || $tenant < 0) throw new DomainException('Ungültiger Mandantenbezug.');
                $secret = (string)($_SESSION['tenant_permission_form_key'] ?? '');
                if ($secret === '' || !is_string($_POST['context'] ?? null) || !is_string($_POST['signature'] ?? null)) {
                    throw new DomainException('Bitte die Maileinstellungen neu öffnen.');
                }
                $context = PermissionFormContext::verify($_POST['context'], $_POST['signature'], $secret, (int)$user['id']);
                if (($context['type'] ?? null) !== 'mail_configuration' || ($context['tenant'] ?? null) !== $tenant) {
                    throw new DomainException('Falscher Mailformularbezug.');
                }
                // Uses the same live Sysadmin/member/account checks as the settings page.
                (new TenantMailConfigurationAdministration($pdo))->authorize((int)$user['id'], $tenant);
                if ($tenant > 0) $base = TenantMailConfiguration::set($pdo, 0)['values'];
            } elseif (array_key_exists('tenant', $_GET)) {
                throw new DomainException('Mandanten-Maileinstellungen sind nicht aktiv.');
            }
            $values = MailSignaturePreviewService::values($_POST, $base);
            return json_encode(['html'=>MailSignaturePreviewService::html($pdo, $tenant, $values, $user)], JSON_THROW_ON_ERROR);
        } catch (DomainException $error) {
            http_response_code(403);
        } catch (InvalidArgumentException $error) {
            http_response_code(422);
        }
        return json_encode(['error'=>$error->getMessage()], JSON_THROW_ON_ERROR);
    }
}
