<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Tenancy\{TenantNewsletterPolicy, PermissionFormContext, PermissionConflict};
use DomainException;
use InvalidArgumentException;

final class TenantNewsletterPolicyController extends AbstractController
{
    public function index(): string
    {
        Auth::requireLogin();
        header('Cache-Control: no-store');
        if (Auth::isViewAsActive() || Auth::isImpersonating()) {
            http_response_code(403);
            return 'Diese Einstellungen sind im Ansichtswechsel gesperrt.';
        }
        $actor = (int)Auth::user()['id'];
        $pdo = Database::pdo();
        $service = new TenantNewsletterPolicy($pdo);
        $error = '';
        try {
            $service->authorizeAdministrator($actor);
            if (\App\Core\Env::get('TENANT_NEWSLETTER_POLICY_UI') !== '1' || !TenantNewsletterPolicy::ready($pdo)) {
                http_response_code(503);
                return 'Diese Einstellungen sind noch nicht eingerichtet.';
            }
            $tenant = filter_var($_GET['tenant'] ?? 0, FILTER_VALIDATE_INT);
            if ($tenant === false || $tenant < 0) throw new InvalidArgumentException('Ungültiger Mandantenbezug.');
            if ($tenant === 0) $tenant = (int)$pdo->query('SELECT id FROM app_tenants ORDER BY id LIMIT 1')->fetchColumn();
            $_SESSION['tenant_permission_form_key'] ??= bin2hex(random_bytes(32));
            $secret = $_SESSION['tenant_permission_form_key'];
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
                \csrf_check();
                if (!is_string($_POST['context'] ?? null) || !is_string($_POST['signature'] ?? null) || !is_array($_POST['types'] ?? [])) {
                    throw new InvalidArgumentException('Ungültiges Formular.');
                }
                $context = PermissionFormContext::verify($_POST['context'], $_POST['signature'], $secret, $actor);
                if (($context['type'] ?? null) !== 'tenant_newsletter_policy' || ($context['tenant'] ?? null) !== $tenant || !is_int($context['expected'] ?? null)) {
                    throw new DomainException('Falscher Mandanten- oder Formularbezug.');
                }
                try {
                    $service->save($actor, $tenant, $context['expected'], $_POST['types'] ?? []);
                    $this->redirect('/system/settings/newsletter-types?tenant='.$tenant.'&saved=1', 303);
                } catch (PermissionConflict $e) {
                    http_response_code(409);
                    $error = $e->getMessage();
                }
            }
            $panel = $service->load($actor, $tenant);
            $fields = PermissionFormContext::sign([
                'actor' => $actor, 'tenant' => $tenant, 'type' => 'tenant_newsletter_policy',
                'expected' => $panel['target']['revision'],
            ], $secret);
            return $this->render('settings/newsletter-types', compact('panel', 'tenant', 'fields', 'error'));
        } catch (DomainException $e) {
            http_response_code(403);
            return \e($e->getMessage());
        } catch (InvalidArgumentException $e) {
            http_response_code(400);
            return \e($e->getMessage());
        }
    }
}
