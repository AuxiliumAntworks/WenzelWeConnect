<?php
declare(strict_types=1);

namespace App\Services;


final class M365UserOAuthConfig
{
    public static function redirectUri(array $server): string {
        $base=trim((string)offer_setting_value('app_url',''));
        if($base===''){
            $scheme=(!empty($server['HTTPS'])&&$server['HTTPS']!=='off')?'https':'http';
            $base=$scheme.'://'.($server['HTTP_HOST']??'localhost');
        }
        return rtrim($base,'/').'/admin/leads/microsoft/callback';
    }

    public static function clientId(): string { return trim((string)offer_setting_value('auth_m365_client_id','')); }

    public static function clientSecret(): string { return (string)offer_setting_value('auth_m365_client_secret',''); }

    public static function tenant(): string { $v=trim((string)offer_setting_value('auth_m365_tenant_id','common')); return $v!==''?$v:'common'; }
}
