<?php
declare(strict_types=1);
namespace App\Views;
use App\Auth\Auth;
use App\Core\Database;
use App\Tenancy\{TenantWorkspace,PermissionFormContext};
final class TenantWorkspaceRenderer
{
    public static function render(array $user):string
    {
        if(!TenantWorkspace::enabled())return (new ViewRenderer())->render('tenancy/workspace-preview');
        if(Auth::isViewAsActive()||Auth::isImpersonating())return '<span class="wc-tenant-label">Mandantenwechsel gesperrt</span>';
        $actor=(int)$user['id'];
        try{$state=(new TenantWorkspace(Database::pdo()))->state($actor,$_SESSION);}
        catch(\Throwable){return '<span class="wc-tenant-label">Arbeitsmandant nicht verfügbar</span>';}
        $_SESSION['tenant_permission_form_key']??=bin2hex(random_bytes(32));
        $forms=[];
        foreach($state['available'] as $tenant)$forms[(int)$tenant['id']]=PermissionFormContext::sign(['actor'=>$actor,'tenant'=>(int)$tenant['id'],'scope'=>'workspace','type'=>'workspace_switch','subject'=>(int)$tenant['id'],'expected'=>$state['revision']],$_SESSION['tenant_permission_form_key']);
        // Grundmandant-Kontext „Verwaltung“ (ZM-2a, 30.11.2026): additional workspace choice for eligible users.
        if(!empty($state['base_available'])){$base=\App\Tenancy\TenantBaseContext::SESSION_TENANT;$forms[$base]=PermissionFormContext::sign(['actor'=>$actor,'tenant'=>$base,'scope'=>'workspace','type'=>'workspace_switch','subject'=>$base,'expected'=>$state['revision']],$_SESSION['tenant_permission_form_key']);}
        $designPreviews=[];
        try{$designPreviews=(new \App\Tenancy\TenantDashboardDesignPreview(Database::pdo()))->available($actor);}catch(\Throwable){}
        $previewTenant=\App\Tenancy\TenantDesignParameterContext::panel()['dashboard_preview']??null;
        // Verknüpfte Mandantenkonten (Nutzerauftrag 09.11.2026); ohne Migration 492 leer.
        $accountLinks=[];
        try{$accountLinks=(new \App\Auth\AccountLinkService(Database::pdo()))->linked($actor,isset($state['current']['id'])?(int)$state['current']['id']:null);}catch(\Throwable){}
        return (new ViewRenderer())->render('tenancy/workspace-switch',compact('state','forms','actor','designPreviews','previewTenant','accountLinks'));
    }
    public static function offersUrl(string $href,array $user):string
    {
        if(!TenantWorkspace::enabled()||!\App\Tenancy\OfferReadMode::enabled()||!in_array(parse_url($href,PHP_URL_PATH),['/system/offers','/system/offers/trash'],true))return $href;
        if(Auth::isViewAsActive()||Auth::isImpersonating())return '/system/tenant-home';
        $state=(new TenantWorkspace(Database::pdo()))->state((int)$user['id'],$_SESSION);
        if(!$state['current'])return '/system/tenant-home';
        parse_str((string)parse_url($href,PHP_URL_QUERY),$query);$query['tenant']=(int)$state['current']['id'];
        return parse_url($href,PHP_URL_PATH).'?'.http_build_query($query);
    }
}
