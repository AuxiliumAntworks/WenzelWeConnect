<?php
declare(strict_types=1);

namespace App\Http\Controller;

use App\Services\LeadExternalMailService;

final class LeadExternalMailController
{
    public function show(): void { (new LeadExternalMailService())->handle(); }
    public function send(): void { (new LeadExternalMailService())->handle(); }
}
