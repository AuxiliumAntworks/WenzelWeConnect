<?php
declare(strict_types=1);

namespace App\Services;

use Closure;

final class PhpMailTransport implements MailTransport
{
    private Closure $sendMail;

    public function __construct(?callable $sendMail = null, private readonly ?MailLogService $logger = null)
    {
        $this->sendMail = Closure::fromCallable($sendMail ?? 'mail');
    }

    public function send(MailMessage $message): bool
    {
        return ($this->logger ?? new MailLogService())->send($message, 'php_mail', fn(?MailMessage $prepared = null): bool => $this->deliver($prepared ?? $message));
    }

    private function deliver(MailMessage $message): bool
    {
        [$headers, $mime] = $message->mime(true);
        $headers = array_values(array_filter($headers, static fn(string $header): bool =>
            !str_starts_with($header, 'Subject: ') && !str_starts_with($header, 'To: ')));
        return ($this->sendMail)($message->to, mb_encode_mimeheader($message->subject, 'UTF-8'),
            preg_replace('/^.*?\r\n\r\n/s', '', $mime, 1), implode("\r\n", $headers));
    }
}
