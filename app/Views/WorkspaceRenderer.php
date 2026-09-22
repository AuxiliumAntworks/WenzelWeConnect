<?php
declare(strict_types=1);
namespace App\Views;
use App\Auth\Auth;
use App\Core\Database;
use App\Tenancy\TenantCustomerRelation;

final class WorkspaceRenderer
{
    public static function render(): void
    {
        if(!Auth::user()||Auth::isViewAsActive()||Auth::isImpersonating())return;
        try{$context=TenantCustomerRelation::context(Database::pdo());}
        catch(\Throwable){return;}
        $tenant=$context['tenant']??0;$workspace=$context['workspace']??'legacy';
        $root=dirname(__DIR__,2).'/public/assets/admin/';
        $version=(string)max((int)filemtime($root.'workspace.js'),(int)filemtime($root.'workspace.css'));
        echo (new ViewRenderer())->render('workspace/shell',compact('tenant','workspace','version'));
    }
}
