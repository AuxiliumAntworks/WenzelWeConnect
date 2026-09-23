<?php
declare(strict_types=1);
namespace App\Tenancy;
use App\Core\Database;
use App\Auth\Auth;
use App\Http\Controller\TenantDesignController;

final class TenantMenuPresentation
{
    private static ?array $preview=null;
    public static function withPreview(array $values,callable $render): string
    {
        $previous=self::$preview;self::$preview=$values;
        try{return $render();}finally{self::$preview=$previous;}
    }
    public static function navigation(array $groups,?array $user): array
    {
        if(self::$preview!==null)return TenantMenuStructure::apply($groups,self::$preview);
        if(!$user||!TenantDesignController::enabled()||!TenantWorkspace::enabled()||Auth::isViewAsActive()||Auth::isImpersonating())return $groups;
        $state=(new TenantWorkspace(Database::pdo()))->state((int)$user['id'],$_SESSION);
        if(!$state['current'])return $groups;
        $panel=(new TenantMenuService(Database::pdo()))->read((int)$state['current']['id']);
        return TenantMenuStructure::apply($groups,$panel['values']);
    }
}
