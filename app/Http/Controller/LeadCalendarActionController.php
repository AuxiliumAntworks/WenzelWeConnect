<?php
declare(strict_types=1);

namespace App\Http\Controller;

use App\Services\LeadCalendarActionService;

final class LeadCalendarActionController
{
    public function pullAll(): void { (new LeadCalendarActionService())->pullAll(); }
    public function pull(): void { (new LeadCalendarActionService())->pull(); }
    public function syncAll(): void { (new LeadCalendarActionService())->syncAll(); }
    public function resyncAppointments(): void { (new LeadCalendarActionService())->resyncAppointments(); }
    public function sync(): void { (new LeadCalendarActionService())->sync(); }
    public function recreateOutlook(): void { (new LeadCalendarActionService())->recreateOutlook(); }
}
