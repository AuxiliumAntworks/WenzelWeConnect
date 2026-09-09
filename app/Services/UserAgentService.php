<?php
declare(strict_types=1);

namespace App\Services;

final class UserAgentService
{
    public static function label(?string $ua): string {
        $ua = (string)$ua;
        if ($ua === '') { return 'Unbekannt'; }

        if (preg_match('/iPhone/i', $ua)) { $os = 'iOS'; }
        elseif (preg_match('/iPad/i', $ua)) { $os = 'iPadOS'; }
        elseif (preg_match('/Android/i', $ua)) { $os = 'Android'; }
        elseif (preg_match('/Windows NT/i', $ua)) { $os = 'Windows'; }
        elseif (preg_match('/Macintosh|Mac OS X/i', $ua)) { $os = 'macOS'; }
        elseif (preg_match('/Linux/i', $ua)) { $os = 'Linux'; }
        else { $os = 'Unbekanntes OS'; }

        if (preg_match('/EdgA?\//i', $ua)) { $browser = 'Edge'; }
        elseif (preg_match('/OPR\/|Opera/i', $ua)) { $browser = 'Opera'; }
        elseif (preg_match('/CriOS\//i', $ua)) { $browser = 'Chrome'; }
        elseif (preg_match('/FxiOS\//i', $ua)) { $browser = 'Firefox'; }
        elseif (preg_match('/Chrome\//i', $ua)) { $browser = 'Chrome'; }
        elseif (preg_match('/Firefox\//i', $ua)) { $browser = 'Firefox'; }
        elseif (preg_match('/Version\/.*Safari\//i', $ua)) { $browser = 'Safari'; }
        else { $browser = 'unbekannter Browser'; }

        return $os . ' · ' . $browser;
    }
}
