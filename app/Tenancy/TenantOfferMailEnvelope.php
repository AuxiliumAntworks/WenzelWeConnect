<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\MailAddressService;
use InvalidArgumentException;

/** Existing mail-form address fields; tenant sender and archive BCC are resolved separately. */
final class TenantOfferMailEnvelope
{
    public static function fromInput(array $input): array
    {
        $values=[];
        foreach(['cc_email','bcc_email','reply_to_email'] as $field) {
            $value=$input[$field]??'';
            if(!is_string($value))throw new InvalidArgumentException('Ungültige Versandadresse.');
            $values[$field]=trim($value);
        }
        // Reuse the existing transports' address rules, including comma/semicolon lists.
        return [
            'cc'=>MailAddressService::merge($values['cc_email']),
            'bcc'=>MailAddressService::merge($values['bcc_email']),
            'reply_to'=>MailAddressService::validOrEmpty($values['reply_to_email']),
        ];
    }

    public static function payload(array $base,array $envelope): string
    {
        // Keep previously signed requests with no optional addresses replay-compatible.
        if($envelope['cc']!==''||$envelope['bcc']!==''||$envelope['reply_to']!=='')$base[]=$envelope;
        return hash('sha256',json_encode($base,JSON_THROW_ON_ERROR));
    }
}
