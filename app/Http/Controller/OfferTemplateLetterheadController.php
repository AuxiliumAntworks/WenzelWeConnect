<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Services\OfferTemplateLetterheadService;
use App\Tenancy\{PermissionConflict,PermissionFormContext};

final class OfferTemplateLetterheadController extends AbstractController
{
    public function index(): string
    {
        Auth::requireLogin(); Auth::requirePermission('offers.templates');
        \App\Http\OfferModuleAccess::requireReady();
        header('Cache-Control: no-store');
        if (Auth::isViewAsActive() || Auth::isImpersonating()) { http_response_code(403); return 'Vorlagenpflege im Ansichtswechsel gesperrt.'; }
        $pdo=Database::pdo();$service=new OfferTemplateLetterheadService($pdo);$actor=(int)Auth::user()['id'];
        // Paket C-II-c1/T8: tenant tabs; the selected tenant's offer administration maintains its letterhead (T7).
        try {
            $tenantContexts=\App\Tenancy\TenantOfferTemplateMaintenance::contexts($pdo,$actor);
            $tenant=\App\Tenancy\TenantOfferTemplateMaintenance::selected($pdo,$actor,$tenantContexts);
        } catch (\DomainException $e) { http_response_code(403); return \e($e->getMessage()); }
        \App\Tenancy\TenantOfferTemplateMaintenance::requireTenant($pdo,$actor,$tenant);
        \page_back_action('/system/settings/offers','Zurück zu den Einstellungen',['data-settings-back'=>'1']);
        if (!$service->ready()) return $this->render('settings/migration-required',['title'=>'PDF-Vorlagen','subtitle'=>'Briefpapier je PDF-Vorlage verwalten.','migration'=>'418_offer_template_letterheads.sql']);
        $error='';
        try {
            $template=$service->annual($actor,$tenant);$templateId=(int)$template['id'];
            $_SESSION['tenant_permission_form_key']??=bin2hex(random_bytes(32));$secret=$_SESSION['tenant_permission_form_key'];
            if (($_SERVER['REQUEST_METHOD']??'GET')==='POST') {
                \csrf_check();
                try {
                    if (!is_string($_POST['context']??null) || !is_string($_POST['signature']??null)) throw new \DomainException('Ungültiger Formularbezug.');
                    $context=PermissionFormContext::verify($_POST['context'],$_POST['signature'],$secret,$actor);
                    if (($context['type']??null)!=='pdf_template_letterhead' || ($context['tenant']??null)!==$tenant || ($context['template']??null)!==$templateId || !is_int($context['revision']??null)) throw new \DomainException('Vorlage oder Arbeitsmandant wurde geändert. Bitte neu laden.');
                    $action=$_POST['action']??'';
                    if (!in_array($action,['upload','remove'],true)) throw new \InvalidArgumentException('Ungültige Briefpapieraktion.');
                    $upload=null;
                    if ($action==='upload') {
                        $upload=[];
                        foreach (['first','following'] as $kind) {
                            $file=$_FILES['letterhead_'.$kind]??null;
                            if (is_array($file) && ($file['error']??null)!==UPLOAD_ERR_NO_FILE) $upload[$kind]=OfferTemplateLetterheadService::uploaded($file);
                        }
                    }
                    $service->save($actor,$tenant,$templateId,$context['revision'],$upload);
                    $this->redirect('/system/settings/pdf-templates?tenant='.$tenant.'&saved=1',303);
                } catch (PermissionConflict|\DomainException|\InvalidArgumentException $e) {
                    http_response_code($e instanceof PermissionConflict?409:422);$error=$e->getMessage();
                }
            }
            $metadata=$service->metadata($tenant,$templateId);
            if (($_SERVER['REQUEST_METHOD']??'GET')==='GET' && in_array($_GET['download']??'',['first','following'],true)) {
                $kind=$_GET['download'];$bytes=$service->download($actor,$tenant,$kind);
                header('Content-Type: application/pdf');header('X-Content-Type-Options: nosniff');
                header('Content-Disposition: attachment; filename="jahresofferte-'.($kind==='first'?'erste-seite':'folgeseiten').'.pdf"');
                return $bytes;
            }
            $q=$pdo->prepare('SELECT name FROM app_tenants WHERE id=?');$q->execute([$tenant]);$tenantName=(string)$q->fetchColumn();
            $fields=PermissionFormContext::sign(['actor'=>$actor,'tenant'=>$tenant,'type'=>'pdf_template_letterhead','template'=>$templateId,'revision'=>(int)$metadata['revision']],$secret);
            $tenantTabs=\App\Tenancy\TenantOfferTemplateMaintenance::tabs($tenantContexts,$tenant,'/system/settings/pdf-templates','Mandanten');
            return $this->render('settings/pdf-template-letterhead',compact('template','metadata','tenantName','fields','error','tenantTabs','tenant'));
        } catch (\DomainException $e) { http_response_code(403);return \e($e->getMessage()); }
    }
}
