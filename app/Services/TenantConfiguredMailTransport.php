<?php
declare(strict_types=1);
namespace App\Services;
use PDO;
final class TenantConfiguredMailTransport implements MailTransport
{
    public function __construct(private readonly PDO $pdo,private readonly int $tenant) {}
    public function send(MailMessage $mail): bool { return \App\Tenancy\TenantMailDelivery::send($this->pdo,$this->tenant,$mail,true); }
}
