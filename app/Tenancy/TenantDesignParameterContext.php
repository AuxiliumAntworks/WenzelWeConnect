<?php
declare(strict_types=1);
namespace App\Tenancy;

/** Request-local values while rendering authorized settings, dashboard preview or the current WeMail workspace. */
final class TenantDesignParameterContext
{
    private static ?array $state=null;
    public static function within(int $scope,array $values,callable $render,array $panel=[]): mixed
    {
        $previous=self::$state;
        self::$state=['scope'=>$scope,'values'=>$values,'panel'=>$panel];
        try{return $render();}finally{self::$state=$previous;}
    }
    public static function panel(): array {return self::$state['panel']??[];}
    public static function active(): bool {return self::$state!==null;}
    public static function scope(): ?int {return self::$state['scope']??null;}
    public static function contains(string $key): bool {return self::$state!==null&&isset(TenantDesignParameterCatalog::fields()[$key]);}
    public static function value(string $key,string $fallback=''): string {return (string)(self::$state['values'][$key]??$fallback);}
    public static function layout(array $settings): array
    {
        if(self::$state===null)return $settings;
        foreach(TenantDesignParameterCatalog::fields() as $key=>$field){
            if($field['table']==='design_settings'||in_array($key,TenantDesignParameterCatalog::ACTIONS,true)){
                // Imported absence uses the caller's neutral/static fallback, not another profile.
                if((self::$state['values'][$key]??null)!==null)$settings[$key]=(string)self::$state['values'][$key];
            }
        }
        return $settings;
    }
    public static function assetUrl(string $key): string
    {
        if (!empty(self::panel()['wemail_design'])) return '/mail/design-media?'.http_build_query(['tenant'=>self::scope(),'key'=>$key,'v'=>self::value('asset:'.$key)]);
        return '/system/settings/design-media?'.http_build_query(['scope'=>self::scope(),'key'=>$key,'v'=>self::value('asset:'.$key)]);
    }
}
