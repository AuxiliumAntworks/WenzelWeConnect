<?php
declare(strict_types=1);

namespace App\Http\Controller;

use App\Services\LeadEmailImportService;

final class LeadEmailImportController
{
    public function show(): void { (new LeadEmailImportService())->handle(); }
    public function import(): void { (new LeadEmailImportService())->handle(); }
}
