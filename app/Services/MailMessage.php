<?php
declare(strict_types=1);

namespace App\Services;

/** Prepared content and envelope, independent of the selected delivery protocol. */
final class MailMessage
{
    public function __construct(
        public readonly string $to,
        public readonly string $subject,
        public readonly string $body,
        public readonly string $fromEmail,
        public readonly string $fromName,
        public readonly string $replyTo,
        public readonly string $cc = '',
        public readonly string $bcc = '',
        public readonly bool $html = false,
        public readonly array $attachments = [],
        public readonly string $format = 'text',
        public readonly ?int $tenantId = null,
    ) {}

    public function mime(bool $includeBcc): array
    {
        return match ($this->format) {
            'pdf' => MailMimeBuilder::pdf($this->to, $this->subject, $this->body, $this->fromEmail, $this->fromName,
                $this->replyTo, $this->attachments[0]['name'], $this->attachments[0]['content'], $this->cc, $this->bcc, $includeBcc, $this->html),
            'attachments' => MailMimeBuilder::attachments($this->to, $this->subject, $this->body, $this->fromEmail, $this->fromName,
                $this->replyTo, $this->attachments, $this->cc, $this->bcc, $includeBcc, $this->html),
            default => MailMimeBuilder::text($this->to, $this->subject, $this->body, $this->fromEmail, $this->fromName,
                $this->replyTo, $this->cc, $this->bcc, $includeBcc, $this->html),
        };
    }

    public function recipients(): array
    {
        return array_values(array_unique(array_merge(MailAddressService::parse($this->to),
            MailAddressService::parse($this->cc), MailAddressService::parse($this->bcc))));
    }
}
