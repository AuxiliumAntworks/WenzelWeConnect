<?php
declare(strict_types=1);

namespace App\Http\Controller;

use App\Services\LeadCalendarIntegrationService;

final class LeadCalendarIntegrationController
{
    public function webhook(): void { (new LeadCalendarIntegrationService())->webhook(); }
    public function cron(): void { (new LeadCalendarIntegrationService())->cron(); }
}
