<?php

namespace App\Http\Controller;

use App\Services\RouteHandlerService;

final class UserAdministrationController
{
    private RouteHandlerService $service;
    public function __construct() { $this->service = new RouteHandlerService(); }
    public function microsoftPhoto(): void { $this->service->handle('profile-microsoft-photo'); }
    public function profile(): void { $this->service->handle('profile'); }
    public function invite(): void { $this->service->handle('users-invite'); }
    public function reassignRecords(): void { $this->service->handle('users-reassign-records'); }
    public function edit(): void { $this->service->handle('users-edit'); }
    public function editRole(): void { $this->service->handle('roles-edit'); }
}
