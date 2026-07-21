<?php
declare(strict_types=1);

namespace App\Http\Controller;

use App\Services\LeadInternalMailService;

final class LeadInternalMailController
{
    public function show(): void { (new LeadInternalMailService())->handle(); }
    public function send(): void { (new LeadInternalMailService())->handle(); }
}
