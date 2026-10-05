<?php
declare(strict_types=1);

namespace App\Services;


final class MailTransportFactory
{
    public static function create(string $mode, ?array $m365Sender = null): MailTransport
    {
        $pdo=\App\Core\Database::optionalPdo();
        if($m365Sender===null&&$pdo&&TenantMailConfiguration::active($pdo))return new TenantConfiguredMailTransport($pdo,TenantMailConfiguration::tenant($pdo));
        if ($m365Sender !== null || in_array($mode, ['microsoft_graph_system', 'microsoft_graph_delegated'], true)) {
            return new GraphMailTransport($m365Sender);
        }
        return $mode === 'smtp' ? new SmtpMailTransport() : new PhpMailTransport();
    }

    public static function offerLabel(): string {
        return match (\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'offer_mail_transport', 'php_mail')) {
            'smtp' => 'SMTP',
            'microsoft_graph_system' => 'Microsoft Graph OAuth / Systemmail-Adresse',
            'microsoft_graph_delegated' => 'Microsoft Graph OAuth / Systemmail-Adresse',
            'smtp_oauth' => 'SMTP OAuth vorbereitet',
            default => 'PHP mail() / Systemmail',
        };
    }

    public static function label(string $transport): string {
        return match ($transport) {
            'smtp' => 'SMTP',
            'php_mail' => 'PHP mail() / Systemmail',
            'microsoft_graph_delegated' => 'Microsoft Graph vorbereitet',
            'smtp_oauth' => 'SMTP OAuth vorbereitet',
            default => $transport,
        };
    }
}
