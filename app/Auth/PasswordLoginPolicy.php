<?php
declare(strict_types=1);
namespace App\Auth;

use App\Services\MicrosoftLoginConfig;
use PDO;

/**
 * Nutzerentscheidung 23.11.2026 (Gesamtprüfung): Ist der Microsoft-365-Login aktiv, ist die Passwortanmeldung nur
 * noch für aktive globale Sysadmins als Notzugang zulässig (live über SysadminAccess, nicht aus der Session).
 * Gilt systemweit (Einstellung auth_m365_enabled). 2FA, Geräteprüfung und Drosselung bleiben unverändert.
 * Aufruf erst nach erfolgreicher Passwortprüfung innerhalb der Login-Transaktion, damit die Antwort keine
 * Rückschlüsse auf Rollen oder Konten erlaubt.
 */
final class PasswordLoginPolicy
{
    public static function allows(PDO $pdo, int $userId): bool
    {
        if (!MicrosoftLoginConfig::isEnabled($pdo)) return true;
        return SysadminAccess::allows($pdo, $userId, true);
    }
}
