<?php

namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Core\DatabaseSchema;
use App\Services\MailTemplateSettingsService;
use InvalidArgumentException;

final class MailTemplateSettingsController extends AbstractController
{
    public function index(): string
    {
        \require_login(); Auth::requirePermission('settings.mail'); \App\Http\OfferModuleAccess::requireReady();
        $pdo = Database::pdo();
        if (\App\Services\TenantMailTemplateStore::active($pdo)) return $this->tenantIndex($pdo);
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            \csrf_check();
            if (!DatabaseSchema::tableExists($pdo, 'offer_settings')) { http_response_code(503); return $this->render('settings/mail-templates-missing'); }
            try {
                MailTemplateSettingsService::save($pdo, $_POST, \current_user_id());
            } catch (\App\Tenancy\PermissionConflict|InvalidArgumentException $error) {
                http_response_code($error instanceof \App\Tenancy\PermissionConflict?409:422);
                return $this->render('settings/mail-templates', ['groups'=>MailTemplateSettingsService::pageData($pdo, $_POST), 'error'=>$error->getMessage(), 'documentRecipientError'=>$this->documentRecipientError($_POST)] + $this->footerData($pdo));
            }
            $this->redirect('/system/settings/mail-templates?saved=1');
        }
        return $this->render('settings/mail-templates', ['groups'=>MailTemplateSettingsService::pageData($pdo)] + $this->footerData($pdo));
    }
    private function documentRecipientError(array $input): string
    {
        try { \App\Services\PublicRequestSettingsService::validateDocumentRecipients($input['public_request_document_order_internal_to'] ?? ''); return ''; }
        catch (InvalidArgumentException $error) { return $error->getMessage(); }
    }

    private function footerData(\PDO $pdo): array
    {
        $catalog = new \App\Services\MailFooterCatalog($pdo);
        return ['footers'=>$catalog->all(), 'footersReady'=>$catalog->ready(),
            'manageFooters'=>\App\Auth\SysadminAccess::allows($pdo,(int)\current_user_id())];
    }

    private function tenantIndex(\PDO $pdo): string
    {
        header('Cache-Control: no-store');
        $actor=(int)\current_user_id();
        $service=new \App\Services\TenantMailTemplateAdministration($pdo);
        $contexts=$service->contexts($actor);
        $tenant=filter_var($_GET['tenant']??null,FILTER_VALIDATE_INT);
        if($tenant===false){
            $current=\App\Tenancy\TenantWorkspace::enabled()?(new \App\Tenancy\TenantWorkspace($pdo))->state($actor,$_SESSION)['current']:null;
            $tenant=(int)($current['id']??\App\Services\TenantMailTemplateStore::binding($pdo)['legacy_tenant_id']??0);
        }
        try{$panel=$service->load($actor,$tenant);}catch(\DomainException $e){http_response_code(403);return \e($e->getMessage());}
        $target=array_values(array_filter($contexts,static fn($r)=>(int)$r['id']===$tenant))[0];
        $_SESSION['tenant_permission_form_key']??=bin2hex(random_bytes(32));$secret=$_SESSION['tenant_permission_form_key'];
        $expected=$panel['revision'];$baseExpected=$panel['base_revision'];$error='';$posted=false;
        if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
            \csrf_check();$posted=true;
            try{
                if(\App\Auth\Auth::isViewAsActive()||\App\Auth\Auth::isImpersonating())throw new \DomainException('Speichern im Ansichtswechsel gesperrt.');
                if(!is_string($_POST['context']??null)||!is_string($_POST['signature']??null))throw new \App\Tenancy\PermissionConflict('Dieses Formular wurde vor der Mandantenumstellung geöffnet. Ihre Eingaben bleiben hier sichtbar; bitte den aktuellen Stand in einem weiteren Tab öffnen und vergleichen.');
                $c=\App\Tenancy\PermissionFormContext::verify($_POST['context'],$_POST['signature'],$secret,$actor);
                if(($c['type']??null)!=='mail_templates'||($c['tenant']??null)!==$tenant||!is_int($c['expected']??null)||!is_int($c['base_expected']??null))throw new \DomainException('Falscher Vorlagenbezug.');
                $expected=$c['expected'];$baseExpected=$c['base_expected'];
                $service->save($actor,$tenant,$expected,$baseExpected,$_POST);
                $this->redirect('/system/settings/mail-templates?'.http_build_query(['tenant'=>$tenant,'saved'=>1]),303);
            }catch(\App\Tenancy\PermissionConflict|\DomainException|\InvalidArgumentException $e){
                http_response_code($e instanceof \App\Tenancy\PermissionConflict?409:($e instanceof \DomainException?403:422));$error=$e->getMessage();
                // Never silently refresh an expired or unbound form into an overwrite permission.
                if(!isset($c)||($c['tenant']??null)!==$tenant){$expected=-1;$baseExpected=-1;}
            }
        }
        $groups=$panel['groups'];
        if($posted)foreach($groups as &$group)foreach($group['fields'] as $key=>&$field){
            if(is_string($_POST[$key]??null))$field['value']=$_POST[$key];
            if($tenant>0)$field['own']=($_POST['sources'][$key]??'own')==='own';
        }unset($field,$group);
        $fields=\App\Tenancy\PermissionFormContext::sign(['actor'=>$actor,'type'=>'mail_templates','tenant'=>$tenant,'expected'=>$expected,'base_expected'=>$baseExpected],$secret);
        return $this->render('settings/mail-templates',compact('groups','error','tenant','target','contexts','fields') + ['documentRecipientError'=>$posted?$this->documentRecipientError($_POST):''] + $this->footerData($pdo));
    }

}
