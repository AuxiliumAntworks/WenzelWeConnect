<?php
declare(strict_types=1);

namespace App\Services;


final class M365ScopeService
{
    public static function standard(): string {
        return 'openid profile email offline_access User.Read Mail.Read Mail.ReadWrite Calendars.ReadWrite MailboxSettings.ReadWrite';
    }

    public static function personalMail(): string {
        // Nur für bewusst verbundene zusätzliche persönliche Mailkonten.
        return 'openid profile email offline_access User.Read Mail.Read Mail.ReadWrite Mail.Send';
    }

    public static function sharedMail(): string {
        // Nur bei ausdrücklicher Aktivierung von Shared-Mailbox-Funktionen.
        return 'openid profile email offline_access User.Read Mail.Read Mail.ReadWrite Mail.Send Mail.Read.Shared Mail.ReadWrite.Shared Mail.Send.Shared';
    }

    public static function forMode(string $mode): string {
        return match($mode) {
            'profile' => 'openid profile email offline_access User.Read',
            'contacts' => 'openid profile email offline_access User.Read Contacts.ReadWrite',
            'mail', 'personal_mail' => \App\Services\M365ScopeService::personalMail(),
            'shared_mail' => \App\Services\M365ScopeService::sharedMail(),
            default => \App\Services\M365ScopeService::standard(),
        };
    }

    public static function join(array $scopes): string {
        $out=[];
        foreach($scopes as $scope){
            foreach(preg_split('/\s+/',trim((string)$scope))?:[] as $part){
                $part=trim($part);if($part==='')continue;
                $key=mb_strtolower($part,'UTF-8');if(!isset($out[$key]))$out[$key]=$part;
            }
        }
        return implode(' ',array_values($out));
    }

    public static function has(string $scopeList,string $required): bool {
        $required=mb_strtolower(trim($required),'UTF-8');
        if($required==='')return false;
        $parts=preg_split('/\s+/',mb_strtolower(trim($scopeList),'UTF-8'))?:[];
        return in_array($required,$parts,true);
    }

    public static function calendar(): string { return \App\Services\M365ScopeService::standard(); }
}
