<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Services\Toll\{InternalCorrection,TenantTollSettings,OfficialTariffs,TariffPresentation};
use App\Tenancy\{PermissionConflict,PermissionFormContext};
use DomainException;
use InvalidArgumentException;

final class TollSettingsController extends AbstractController
{
    public function index(): string
    {
        Auth::requireLogin();
        Auth::requirePermission('settings.view');
        header('Cache-Control: no-store');
        $service = new TenantTollSettings(Database::pdo());
        $ready = $service->ready();
        if (!$ready) {
            http_response_code(503);
            return $this->render('settings/toll',['ready'=>false]);
        }
        $actor = (int)Auth::user()['id'];
        $viewRole = Auth::viewAsRoleId();
        try {
            $tenants = $service->contexts($actor,$viewRole);
            $tenant = filter_var($_GET['tenant'] ?? ($tenants[0]['id'] ?? 0),FILTER_VALIDATE_INT);
            if ($tenant === false || $tenant < 1) throw new DomainException('Kein freigegebener Mandant verfügbar.');
            $service->authorize($actor,$tenant,'settings.view',$viewRole);
            $values = $service->load($tenant);
            $amount = str_replace('.',',',InternalCorrection::euro($values['nl_correction_cents']));
            $tenantName = '';
            foreach ($tenants as $row) if ((int)$row['id'] === $tenant) $tenantName = $row['name'];
            $canEdit = !Auth::isViewAsActive() && !Auth::isImpersonating() && Auth::can('settings.edit');
            if ($canEdit) {
                try { $service->authorize($actor,$tenant,'settings.edit'); }
                catch (DomainException) { $canEdit = false; }
            }
            $_SESSION['tenant_permission_form_key'] ??= bin2hex(random_bytes(32));
            $secret = $_SESSION['tenant_permission_form_key'];
            $workspace = (string)($_SESSION['tenant_workspace']['revision'] ?? '');
            $fields = PermissionFormContext::sign(['actor'=>$actor,'tenant'=>$tenant,'type'=>'toll_settings',
                'workspace'=>$workspace,'expected'=>$values['revision']],$secret);
            $tariffStore = new OfficialTariffs(Database::pdo());
            $tariffs = TariffPresentation::page($_GET,$tariffStore);
            $canRefresh = $canEdit && Auth::isSysadmin() && $tariffs['ready'];
            $tariffFields = PermissionFormContext::sign(['actor'=>$actor,'tenant'=>$tenant,'type'=>'official_toll_refresh',
                'workspace'=>$workspace,'source'=>$tariffs['sourceId'],'expected'=>$tariffs['snapshot']['revision']??0],$secret);
            $tariffError = '';
            $error = ''; $fieldError = '';
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && ($_POST['action'] ?? '') === 'refresh_tariffs') {
                Auth::requirePermission('settings.edit');
                if (!$canRefresh) throw new DomainException('Die Aktualisierung amtlicher Tarife ist hier nicht erlaubt.');
                \csrf_check();
                if (!is_string($_POST['context']??null)||!is_string($_POST['signature']??null)) throw new DomainException('Ungültiger Formularbezug.');
                $context=PermissionFormContext::verify($_POST['context'],$_POST['signature'],$secret,$actor);
                self::verifyRefreshContext($context,$tenant,$workspace,$tariffs['sourceId']);
                try {
                    $success=$tariffStore->refresh($actor,$tenant,$tariffs['sourceId'],$context['expected']);
                    $this->redirect('/system/settings/toll?'.http_build_query(['tenant'=>$tenant,'country'=>$tariffs['country'],'source'=>$tariffs['sourceId'],'tariffs'=>$success?'updated':'error']).'#official-tariffs',303);
                } catch (PermissionConflict $e) { http_response_code(409);$tariffError=$e->getMessage(); }
            }
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && ($_POST['action'] ?? '') !== 'refresh_tariffs') {
                Auth::requirePermission('settings.edit');
                if (!$canEdit) throw new DomainException('Änderungen sind in dieser Ansicht nicht erlaubt.');
                \csrf_check();
                if (!is_string($_POST['context'] ?? null) || !is_string($_POST['signature'] ?? null)) throw new DomainException('Ungültiger Formularbezug.');
                $context = PermissionFormContext::verify($_POST['context'],$_POST['signature'],$secret,$actor);
                self::verifyContext($context,$tenant,$workspace);
                $fields = ['context'=>$_POST['context'],'signature'=>$_POST['signature']];
                $amount = is_string($_POST['nl_correction'] ?? null) ? $_POST['nl_correction'] : '';
                try {
                    $service->save($actor,$tenant,$context['expected'],$_POST['nl_correction'] ?? null);
                    $this->redirect('/system/settings/toll?tenant='.$tenant.'&saved=1',303);
                } catch (InvalidArgumentException $e) {
                    http_response_code(422); $fieldError = $e->getMessage();
                } catch (PermissionConflict $e) {
                    http_response_code(409); $error = $e->getMessage();
                }
            }
            return $this->render('settings/toll',compact('ready','tenants','tenant','tenantName','amount','canEdit','fields','error','fieldError','tariffs','tariffFields','tariffError','canRefresh'));
        } catch (PermissionConflict $e) {
            http_response_code(409);
            return $this->render('settings/toll-error',['title'=>'Formularstand geändert','message'=>$e->getMessage(),'returnUrl'=>'/system/settings/toll']);
        } catch (DomainException $e) {
            http_response_code(403);
            return $this->render('settings/toll-error',['title'=>'Kein Zugriff','message'=>$e->getMessage(),'returnUrl'=>'/system/settings/offers']);
        }
    }

    public static function verifyRefreshContext(array $context,int $tenant,string $workspace,string $source): void
    {
        if (($context['type']??null)!=='official_toll_refresh'||!is_int($context['expected']??null)||$context['expected']<0) throw new DomainException('Falscher Formularbezug.');
        if (($context['tenant']??null)!==$tenant||($context['workspace']??null)!==$workspace||($context['source']??null)!==$source) throw new PermissionConflict('Der Mandanten- oder Quellenbezug wurde geändert. Bitte neu laden.');
    }

    public static function verifyContext(array $context, int $tenant, string $workspace): void
    {
        if (($context['type'] ?? null) !== 'toll_settings' || !is_int($context['expected'] ?? null) || $context['expected'] < 0) {
            throw new DomainException('Falscher Formularbezug.');
        }
        if (($context['tenant'] ?? null) !== $tenant || ($context['workspace'] ?? null) !== $workspace) {
            throw new PermissionConflict('Der Mandantenbezug wurde geändert. Bitte das Formular neu laden.');
        }
    }
}
