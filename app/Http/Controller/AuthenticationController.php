<?php

namespace App\Http\Controller;

use App\Services\RouteHandlerService;

final class AuthenticationController
{
    private RouteHandlerService $service;
    public function __construct() { $this->service = new RouteHandlerService(); }
    public function microsoftStart(): void { $this->service->handle('microsoft-login-start'); }
    public function microsoftCallback(): void { $this->service->handle('microsoft-login-callback'); }
    public function twoFactor(): void { $this->service->handle('two-factor-redirect'); }
    public function logout(): void { $this->service->handle('logout'); }
    public function inviteLogin(): void { $this->service->handle('login-invite'); }
    public function devicePairing(): void { $this->service->handle('device-pairing'); }
}
