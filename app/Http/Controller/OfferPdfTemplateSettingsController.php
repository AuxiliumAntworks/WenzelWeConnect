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
        $json = str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json');
        $pdo = Database::pdo();
        $service = new OfferPdfTemplateSettings($pdo);
        $actor = (int)Auth::user()['id'];
        $context = null;
        $mode = $_POST['cover_intro_mode'] ?? null;
        $cover = $_POST['cover'] ?? null;
        $intro = $_POST['intro'] ?? null;
        $company = $_POST['company_section_enabled'] ?? null;
        $contacts = $_POST['contact_blocks_mode'] ?? null;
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
            if ($contacts!==null && !is_string($contacts)) throw new \InvalidArgumentException('Ungültige PDF-Kontaktbausteineinstellung.');
            if($company!==null&&!in_array($company,['0','1'],true))throw new \InvalidArgumentException('Ungültige Unternehmensabschnitt-Einstellung.');
            $saved=$service->save($actor, $tenant, $context['template'], $mode, $context['revision'], $context['block'], $cover, $intro, $company===null?null:(int)$company, $contacts);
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
        if ($error !== '') $_SESSION['pdf_template_layout_flash'] = ['actor'=>$actor,'block'=>$context['block'],'template'=>$context['template'],'error'=>$error,'cover'=>is_array($cover)?$cover:null,'intro'=>is_array($intro)?$intro:null,'company'=>in_array($company,['0','1'],true)?(int)$company:null,'contacts'=>is_string($contacts)?$contacts:null,'mode'=>is_string($mode)?$mode:'','form'=>['context'=>$_POST['context'],'signature'=>$_POST['signature']]];
        $this->redirect('/system/offers/blocks/?edit='.$context['block'].'&pdf_template='.$context['template'].($error === '' ? '&saved=1' : '').'#block-pdf-settings',303);
    }
}
