<?php
declare(strict_types=1);

namespace App\Http\Controller;

use App\Services\LeadMicrosoftOAuthService;

final class LeadMicrosoftOAuthController
{
    public function connect(): void
    {
        (new LeadMicrosoftOAuthService())->connect();
    }

    public function callback(): void
    {
        (new LeadMicrosoftOAuthService())->callback();
    }

    public function disconnect(): void
    {
        (new LeadMicrosoftOAuthService())->disconnect();
    }
}
