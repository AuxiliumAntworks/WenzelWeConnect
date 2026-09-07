<?php
declare(strict_types=1);

namespace App\Services;

interface SmtpConnection
{
    public function read(): string;
    public function write(string $data): void;
    public function startTls(): bool;
    public function close(): void;
}
