<?php
declare(strict_types=1);

namespace App\Services;


final class MailSenderService
{
    public static function replyTo(array $user): string {
        $mode = \App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'offer_mail_reply_to_mode', 'user');
        if ($mode === 'fixed') {
            return trim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'offer_mail_reply_to_email', ''));
        }
        if ($mode === 'empty') {
            return '';
        }
        $userReply = \App\Services\MailAddressService::validOrEmpty((string)($user['reply_to_email'] ?? ''));
        if ($userReply !== '') { return $userReply; }
        return trim((string)($user['email'] ?? ''));
    }

    public static function sendAs(array $user): string {
        $transport = \App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'offer_mail_transport', 'php_mail');
        if (!in_array($transport, ['microsoft_graph_system','microsoft_graph_delegated'], true)) {
            return '';
        }
        return \App\Services\MailAddressService::validOrEmpty((string)($user['send_as_email'] ?? ''));
    }

    public static function context(array $user = []): array {
        $systemEmail = trim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'offer_mail_from_email','angebote@wenzel-logistics.com'));
        $systemName = trim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'offer_mail_from_name','Wenzel Logistics'));
        $sendAs = \App\Services\MailSenderService::sendAs($user);
        if ($sendAs !== '') {
            $sendAsName = trim((string)($user['send_as_name'] ?? ''));
            return [$sendAs, ($sendAsName !== '' ? $sendAsName : (trim((string)($user['name'] ?? '')) ?: $systemName)), \App\Services\MailSenderService::replyTo($user)];
        }
        return [$systemEmail, $systemName, \App\Services\MailSenderService::replyTo($user)];
    }
}
