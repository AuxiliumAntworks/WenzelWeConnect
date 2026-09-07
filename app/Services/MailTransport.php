<?php
declare(strict_types=1);

namespace App\Services;

interface MailTransport
{
    public function send(MailMessage $message): bool;
}
