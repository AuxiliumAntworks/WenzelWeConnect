<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Core\DatabaseSchema;
use App\Tenancy\{TenantCustomerDefaults,PermissionFormContext,PermissionConflict};
use DomainException;
use InvalidArgumentException;

final class CustomerDefaultsController extends AbstractController
{
    public function index(): string
    {
        Auth::requireLogin();
        Auth::requirePermission('settings.view');
        header('Cache-Control: no-store');
        $pdo = Database::pdo();
        if (!DatabaseSchema::cachedTableExists($pdo, 'customer_default_base')) {
            http_response_code(503);
            return $this->render('settings/migration-required', ['title'=>'Unternehmen · Standardwerte', 'subtitle'=>'Mandantenbezogene Standardwerte benötigen ein Datenbankupdate.', 'migration'=>'348_customer_default_base.sql']);
        }
        $actor = (int)Auth::user()['id'];
        $service = new TenantCustomerDefaults($pdo);
        $_SESSION['tenant_permission_form_key'] ??= bin2hex(random_bytes(32));
        $secret = $_SESSION['tenant_permission_form_key'];
        try {
            $tenants = $service->contexts($actor);
            $tenant = filter_var($_GET['tenant'] ?? ($tenants[0]['id'] ?? 0), FILTER_VALIDATE_INT);
            if ($tenant === false || $tenant < 0) throw new DomainException('Kein freigegebener Mandant verfügbar.');
            $service->authorize($actor, $tenant);
            $workspaceRevision = (string)($_SESSION['tenant_workspace']['revision'] ?? '');
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
                Auth::requirePermission('settings.edit');
                if (Auth::isViewAsActive() || Auth::isImpersonating()) throw new DomainException('Änderungen sind im Ansichtswechsel gesperrt.');
                \csrf_check();
                foreach (['context', 'signature'] as $key) if (!is_string($_POST[$key] ?? null)) throw new InvalidArgumentException('Ungültiges Formular.');
                $context = PermissionFormContext::verify($_POST['context'], $_POST['signature'], $secret, $actor);
                self::verifyContext($context, $tenant, $workspaceRevision);
                if (!is_int($context['base_revision'] ?? null)) throw new DomainException('Formular bitte neu laden.');
                $source = $_POST['value_source'] ?? 'own';
                if (!is_string($source) || !in_array($source, ['own','base'], true)) throw new InvalidArgumentException('Ungültige Vorgabe.');
                $service->save($actor, $tenant, $context['expected'], $_POST, $context['base_revision'], $source === 'base');
                $this->redirect('/system/settings/customer-defaults?tenant='.$tenant.'&saved=1', 303);
            }
            $values = $service->load($tenant);
            $baseValues = $service->load(0);
            $inherited = $values['inherited'];
            $paymentTermsDays = $values[TenantCustomerDefaults::KEYS[0]];
            $invoiceCycleDays = $values[TenantCustomerDefaults::KEYS[1]];
            $introPaymentNote = $values[TenantCustomerDefaults::NOTE_KEY];
            $noteReady = $service->noteReady();
            $tenantName = '';
            foreach ($tenants as $row) if ((int)$row['id'] === $tenant) $tenantName = $row['name'];
            $fields = PermissionFormContext::sign(['actor'=>$actor, 'tenant'=>$tenant, 'type'=>'customer_defaults', 'workspace'=>$workspaceRevision, 'expected'=>$values['revision'], 'base_revision'=>$values['base_revision']], $secret);
            return $this->render('system/customer-defaults', compact('tenants','tenant','tenantName','paymentTermsDays','invoiceCycleDays','fields','inherited','baseValues','introPaymentNote','noteReady'));
        } catch (PermissionConflict $e) { http_response_code(409); return \e($e->getMessage()); }
        catch (DomainException $e) { http_response_code(403); return \e($e->getMessage()); }
        catch (InvalidArgumentException $e) { http_response_code(422); return \e($e->getMessage()); }
    }

    public static function verifyContext(array $context, int $tenant, string $workspace): void
    {
        if (($context['type'] ?? null) !== 'customer_defaults' || !is_int($context['expected'] ?? null)) throw new DomainException('Falscher Formularbezug.');
        if (($context['tenant'] ?? null) !== $tenant || ($context['workspace'] ?? null) !== $workspace) throw new PermissionConflict('Arbeitsmandant wurde gewechselt. Bitte neu laden.');
    }
}
