<?php
declare(strict_types=1);

namespace App\Http\Controller;

/** Adapts the existing authentication entry points without duplicating their checks. */
final class DirectAuthenticationController
{
    public function login(): void { require dirname(__DIR__, 3).'/public/admin/login/index.php'; }
    public function password(): void { require dirname(__DIR__, 3).'/public/admin/login/password/index.php'; }
    public function twoFactor(): void { require dirname(__DIR__, 3).'/public/admin/2fa/index.php'; }
    public function deviceVerify(): void { require dirname(__DIR__, 3).'/public/admin/device-verify/index.php'; }
    public function browserTestAccess(): void { require dirname(__DIR__, 3).'/public/admin/browser-test-access/index.php'; }
}
