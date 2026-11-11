<?php
declare(strict_types=1);
namespace App\Services;

use App\Auth\Auth;
use App\Tenancy\{PermissionFormContext,TenantCustomerDefaults};
use PDO;

/** Presents stored template settings inside the existing block editor. */
final class OfferBlockPdfTemplatePanel
{
    public static function supports(?array $block): bool
    {
        if (!$block) return false;
        return OfferContactBlockService::isGroup($block)
            || ($block['code'] ?? '') === 'cover.customer'
            || OfferPdfDocumentService::isIntroBlock($block + ['block_code'=>$block['code'] ?? ''])
            || OfferBlockEditorRegistry::isInterleaf($block);
    }

    public static function load(PDO $pdo, ?array $block): array
    {
        if (!self::supports($block)) return [];
        if (Auth::isViewAsActive() || Auth::isImpersonating()) return ['notice'=>'Vorlagenpflege im Ansichtswechsel gesperrt.'];
        $service = new OfferPdfTemplateSettings($pdo);
        if (!$service->ready()) return ['notice'=>'Vorlageneinstellungen benötigen die Migration 417_offer_pdf_template_layout.sql.'];
        try {
            $tenant = (new TenantCustomerDefaults($pdo))->currentTenant();
            $actor = (int)Auth::user()['id'];
            $templates = $service->rows($actor, $tenant);
        } catch (\DomainException $e) { return ['notice'=>$e->getMessage()]; }
        $_SESSION['tenant_permission_form_key'] ??= bin2hex(random_bytes(32));
        foreach ($templates as &$template) {
            $template['form'] = self::form($actor, $tenant, (int)$block['id'], $template, $_SESSION['tenant_permission_form_key']);
        }
        unset($template);
        $selected = (int)($_GET['pdf_template'] ?? 0);
        if (!in_array($selected, array_map(static fn(array $row): int => (int)$row['id'], $templates), true)) $selected = 0;
        $flash = $_SESSION['pdf_template_layout_flash'] ?? null;
        unset($_SESSION['pdf_template_layout_flash']);
        if (!is_array($flash) || ($flash['actor'] ?? null) !== $actor || ($flash['block'] ?? null) !== (int)$block['id']) $flash = null;
        if ($flash) foreach ($templates as &$template) {
            if ((int)$template['id'] !== ($flash['template'] ?? 0)) continue;
            if(is_array($flash['contactDefaults']??null)) $template['pdf_contact_defaults_json']=json_encode($flash['contactDefaults'],JSON_THROW_ON_ERROR);
            if(isset($flash['salesPosition'])) $template['pdf_sales_order_mail_position']=$flash['salesPosition'];
            if(isset($flash['salesMail'])) $template['pdf_sales_order_mail_default']=$flash['salesMail'];
            $template['error'] = $flash['error'];
            if (is_string($flash['contacts']??null) && array_key_exists($flash['contacts'],OfferPdfContactVisibility::OPTIONS)) $template['pdf_contact_blocks_mode']=$flash['contacts'];
            $template['intro_input'] = $flash['intro']??null;
            if (array_key_exists('introContent',$flash) && $flash['introContent']!==null) $template['pdf_intro_content']=$flash['introContent'];
            $template['cover_input'] = $flash['cover']??null;
            if(isset($flash['company']))$template['pdf_company_section_enabled']=$flash['company'];
            if(is_string($flash['interleafTitleSize']??null))$template['interleaf_input']=$flash['interleafTitleSize'];
            $template['form'] = $flash['form'];
            if (array_key_exists($flash['mode'], OfferPdfTemplateLayout::OPTIONS)) $template['pdf_cover_intro_mode'] = $flash['mode'];
        }
        unset($template);
        $coverReady=$service->coverReady();$introReady=$service->introReady();
        $introContentReady=$service->introContentReady();
        $contactsReady=$service->contactsReady();
        $salesMailReady=$service->salesMailReady();
        $contactDefaultsReady=$service->contactDefaultsReady();
        $companyReady=$service->companyReady();
        $interleafReady=$service->interleafReady();
        return compact('templates','selected','coverReady','introReady','introContentReady','contactsReady','companyReady','salesMailReady','contactDefaultsReady','interleafReady');
    }

    public static function form(int $actor, int $tenant, int $block, array $template, string $secret): array
    {
        return PermissionFormContext::sign(['actor'=>$actor,'type'=>'pdf_template_layout','tenant'=>$tenant,'block'=>$block,'template'=>(int)$template['id'],'revision'=>OfferPdfTemplateSettings::revision($template)], $secret);
    }
}
