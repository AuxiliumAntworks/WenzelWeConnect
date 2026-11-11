<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Services\{OfferBlockPdfTemplatePanel,OfferPdfTemplateSettings};
use App\Tenancy\{PermissionFormContext,PermissionConflict,TenantCustomerDefaults};

final class OfferPdfTemplateSettingsController extends AbstractController
{
    public function save(): string
    {
        Auth::requireLogin();
        Auth::requirePermission('offers.blocks');
        \App\Http\OfferModuleAccess::requireReady();
        \App\Http\OfferBlockPrerequisites::requireBlocks();
        header('Cache-Control: no-store');
        if (Auth::isViewAsActive() || Auth::isImpersonating()) { http_response_code(403); return 'Vorlagenpflege im Ansichtswechsel gesperrt.'; }
        \csrf_check();
        // Paket C-II-c2b (T7): in a further tenant's workspace only its offer administration maintains its PDF templates.
        \App\Tenancy\TenantOfferTemplateMaintenance::requireAdministration();
        $json = str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json');
        $pdo = Database::pdo();
        $service = new OfferPdfTemplateSettings($pdo);
        $actor = (int)Auth::user()['id'];
        $context = null;
        $mode = $_POST['cover_intro_mode'] ?? null;
        $cover = $_POST['cover'] ?? null;
        $intro = $_POST['intro'] ?? null;
        $introContent = $_POST['intro_content'] ?? null;
        $company = $_POST['company_section_enabled'] ?? null;
        $contacts = $_POST['contact_blocks_mode'] ?? null;
        $contactDefaults = $_POST['contact_defaults'] ?? null;
        $salesPosition = $_POST['sales_order_mail_position'] ?? null;
        $salesMail = $_POST['sales_order_mail_default'] ?? null;
        $interleafTitleSize = $_POST['interleaf_title_size'] ?? null;
        $error = '';
        try {
            if (!$service->ready()) throw new \DomainException('Migration 417_offer_pdf_template_layout.sql erforderlich.');
            $tenant = (new TenantCustomerDefaults($pdo))->currentTenant();
            $service->authorize($actor, $tenant);
            if (!is_string($_POST['context'] ?? null) || !is_string($_POST['signature'] ?? null)) throw new \DomainException('Ungültiger Formularbezug.');
            $verified = PermissionFormContext::verify($_POST['context'], $_POST['signature'], $_SESSION['tenant_permission_form_key'] ?? '', $actor);
            if (($verified['type'] ?? null) !== 'pdf_template_layout' || ($verified['tenant'] ?? null) !== $tenant || !is_int($verified['block'] ?? null) || !is_int($verified['template'] ?? null) || !is_string($verified['revision'] ?? null)) throw new \DomainException('Der Formularbezug wurde geändert. Bitte neu laden.');
            $context = $verified;
            if (!is_string($mode)) throw new \InvalidArgumentException('Bitte eine Darstellung wählen.');
            if ($cover!==null && !is_array($cover)) throw new \InvalidArgumentException('Ungültige Deckblatteinstellungen.');
            if ($intro!==null && !is_array($intro)) throw new \InvalidArgumentException('Ungültige Einleitungseinstellungen.');
            if ($introContent!==null && !is_string($introContent)) throw new \InvalidArgumentException('Ungültiger Einleitungstext.');
            if ($contacts!==null && !is_string($contacts)) throw new \InvalidArgumentException('Ungültige PDF-Kontaktbausteineinstellung.');
            if($company!==null&&!in_array($company,['0','1'],true))throw new \InvalidArgumentException('Ungültige Unternehmensabschnitt-Einstellung.');
            if($contactDefaults!==null && (!is_array($contactDefaults) || array_diff(array_keys(\App\Services\OfferContactPdfDefaults::LABELS),array_keys($contactDefaults)))) throw new \InvalidArgumentException('Bitte alle Kontakt-Vorauswahlen übermitteln.');
            if($salesPosition!==null&&!is_string($salesPosition))throw new \InvalidArgumentException('Ungültige Auftragsmail-Position.');
            if($salesMail!==null&&!in_array($salesMail,['0','1'],true))throw new \InvalidArgumentException('Ungültige Auftragsmail-Vorauswahl.');
            $parsedInterleafTitleSize = $interleafTitleSize === null ? null : \App\Services\OfferPdfInterleafLayout::parseTitleSize($interleafTitleSize);
            $saved=$service->save($actor, $tenant, $context['template'], $mode, $context['revision'], $context['block'], $cover, $intro, $company===null?null:(int)$company, $contacts, $salesMail===null?null:(int)$salesMail, $salesPosition, $contactDefaults, $introContent, $parsedInterleafTitleSize);
            $form = OfferBlockPdfTemplatePanel::form($actor, $tenant, $context['block'], $saved, $_SESSION['tenant_permission_form_key']);
        } catch (PermissionConflict|\DomainException|\InvalidArgumentException $e) {
            http_response_code($e instanceof PermissionConflict ? 409 : 422);
            $error = $e->getMessage();
        }
        if ($json) {
            header('Content-Type: application/json; charset=utf-8');
            return json_encode(['ok'=>$error === '', 'message'=>$error ?: 'Vorlageneinstellung gespeichert.', 'form'=>$form ?? null], JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        }
        if (!$context) return \e($error);
        if ($error !== '') $_SESSION['pdf_template_layout_flash'] = ['contactDefaults'=>is_array($contactDefaults)?array_intersect_key(array_filter($contactDefaults,static fn($v)=>in_array($v,['','0','1'],true)),\App\Services\OfferContactPdfDefaults::LABELS)+(is_string($contactDefaults['processor_label']??null)?['processor_label'=>mb_substr(preg_replace('/[\x00-\x1F\x7F]/u','',$contactDefaults['processor_label'])??'',0,160)]:[]):null,'salesPosition'=>is_string($salesPosition)?$salesPosition:null,'salesMail'=>in_array($salesMail,['0','1'],true)?(int)$salesMail:null,'actor'=>$actor,'block'=>$context['block'],'template'=>$context['template'],'error'=>$error,'cover'=>is_array($cover)?$cover:null,'intro'=>is_array($intro)?$intro:null,'introContent'=>is_string($introContent)?$introContent:null,'company'=>in_array($company,['0','1'],true)?(int)$company:null,'contacts'=>is_string($contacts)?$contacts:null,'interleafTitleSize'=>is_string($interleafTitleSize)?mb_substr($interleafTitleSize,0,16):null,'mode'=>is_string($mode)?$mode:'','form'=>['context'=>$_POST['context'],'signature'=>$_POST['signature']]];
        $this->redirect('/system/offers/blocks/?edit='.$context['block'].'&pdf_template='.$context['template'].($error === '' ? '&saved=1' : '').'#block-pdf-settings',303);
    }
}
