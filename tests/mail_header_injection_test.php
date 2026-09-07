<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/bootstrap.php';

use App\Services\MailHeaderSanitizer;

function assertTrue(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$payload = "legitim@example.test\r\nBcc: injected@example.test";
assertTrue(
    MailHeaderSanitizer::sanitize($payload) === 'legitim@example.testBcc: injected@example.test',
    'CR und LF müssen entfernt werden, ohne einen neuen Header zu erzeugen.'
);

$fieldArguments = [
    'subject' => ['to@example.test', $payload, 'Body', 'from@example.test', 'Absender', 'reply@example.test', [], 'cc@example.test', 'bcc@example.test'],
    'fromName' => ['to@example.test', 'Betreff', 'Body', 'from@example.test', $payload, 'reply@example.test', [], 'cc@example.test', 'bcc@example.test'],
    'replyTo' => ['to@example.test', 'Betreff', 'Body', 'from@example.test', 'Absender', $payload, [], 'cc@example.test', 'bcc@example.test'],
    'cc' => ['to@example.test', 'Betreff', 'Body', 'from@example.test', 'Absender', 'reply@example.test', [], $payload, 'bcc@example.test'],
    'bcc' => ['to@example.test', 'Betreff', 'Body', 'from@example.test', 'Absender', 'reply@example.test', [], 'cc@example.test', $payload],
];

foreach ($fieldArguments as $field => $arguments) {
    [$headers] = \App\Services\MailMimeBuilder::attachments(...$arguments);
    foreach ($headers as $header) {
        assertTrue(!str_contains($header, "\r") && !str_contains($header, "\n"), $field . ' darf keinen Headerumbruch enthalten.');
    }
    $injectedHeaders = array_filter($headers, static fn(string $header): bool => $header === 'Bcc: injected@example.test');
    assertTrue($injectedHeaders === [], $field . ' darf keinen zusätzlichen Bcc-Header erzeugen.');
}

assertTrue(
    str_contains((string)file_get_contents(__DIR__.'/../app/Services/MailMimeBuilder.php'), "MailHeaderSanitizer::class, 'sanitize'") && str_contains((string)file_get_contents(__DIR__.'/../app/Services/MailDeliveryService.php'), "MailHeaderSanitizer::class, 'sanitize'"),
    'MIME-Builder und gemeinsamer Versandweg müssen die zentrale Bereinigung verwenden.'
);

echo "mail_header_injection_test: OK\n";
