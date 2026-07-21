<?php
declare(strict_types=1);

namespace App\Http\Controller;

use App\Services\LeadLinkSearchService;

final class LeadLinkController
{
    public function search(): void { (new LeadLinkSearchService())->search(); }
}
