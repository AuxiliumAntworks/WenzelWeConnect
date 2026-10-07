<?php
declare(strict_types=1);
namespace App\Services;

use App\Tenancy\LeadRecordAccess;

/** Preserve the captured workspace in existing newsletter links and redirects. */
final class LeadNewsletterNavigation
{
    public static function url(string $url,?LeadRecordAccess $access): string
    {
        if(!$access || !preg_match('~^/system/(?:newsletters|leads|settings/newsletters)(?:[/?#]|$)~',$url))return $url;
        return \App\Tenancy\LeadRequestContext::urlFor($url,$access);
    }
}
