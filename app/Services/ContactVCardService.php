<?php
declare(strict_types=1);

namespace App\Services;

final class ContactVCardService
{
    public static function filename(array $contact): string
    {
        $last = trim((string)($contact['last_name'] ?? ''));
        $first = trim((string)($contact['first_name'] ?? ''));
        if ($last === '' && $first === '') {
            $parts = preg_split('/\s+/u', trim((string)($contact['name'] ?? ''))) ?: [];
            $last = (string)array_pop($parts);
            $first = implode('', $parts);
        }
        // Keep Unicode names, but never path separators, controls or header syntax.
        $name = preg_replace('/[^\p{L}\p{M}\p{N}-]/u', '', $last.$first) ?? '';
        return (mb_strcut($name, 0, 180, 'UTF-8') ?: 'Kontakt').'.vcf';
    }

    public static function downloadDisposition(array $contact): string
    {
        $filename = self::filename($contact);
        $ascii = strtr($filename, ['Ä'=>'Ae','Ö'=>'Oe','Ü'=>'Ue','ä'=>'ae','ö'=>'oe','ü'=>'ue','ß'=>'ss']);
        $ascii = preg_replace('/[^A-Za-z0-9.-]/', '', $ascii) ?? '';
        if ($ascii === '.vcf') { $ascii = 'Kontakt.vcf'; }
        return 'attachment; filename="'.$ascii.'"; filename*=UTF-8\'\''.rawurlencode($filename);
    }

    public static function render(array $contact, ?array $portrait = null): string
    {
        $escape = self::escape(...);
        $first = (string)($contact['first_name'] ?? '');
        $last = (string)($contact['last_name'] ?? '');
        if ($first === '' && $last === '') { $last = (string)$contact['name']; }
        $lines = ['BEGIN:VCARD', 'VERSION:3.0',
            'N:'.$escape($last).';'.$escape($first).';;;',
            'FN:'.$escape((string)$contact['name']),
            'ORG:'.$escape((string)$contact['company_name'])];
        foreach (['function_title'=>'TITLE','role_title'=>'ROLE','email'=>'EMAIL;TYPE=INTERNET,WORK',
            'phone'=>'TEL;TYPE=WORK,VOICE','mobile'=>'TEL;TYPE=CELL,VOICE','website'=>'URL'] as $key=>$property) {
            if (trim((string)($contact[$key] ?? '')) !== '') { $lines[] = $property.':'.$escape((string)$contact[$key]); }
        }
        $secondaryEmail = trim((string)($contact['email_secondary'] ?? ''));
        if ($secondaryEmail !== '' && strcasecmp($secondaryEmail, trim((string)($contact['email'] ?? ''))) !== 0) {
            $lines[] = 'EMAIL;TYPE=INTERNET,WORK:'.$escape($secondaryEmail);
        }
        if (!empty($contact['street']) || !empty($contact['city']) || !empty($contact['zip']) || !empty($contact['country'])) {
            $lines[] = 'ADR;TYPE=WORK:;;'.$escape($contact['street'] ?? '').';'.$escape($contact['city'] ?? '')
                .';;'.$escape($contact['zip'] ?? '').';'.$escape($contact['country'] ?? '');
        }
        $notes = [];
        foreach (['salutation'=>'Anrede'] as $key=>$label) {
            if (!empty($contact[$key])) { $notes[] = $label.': '.$contact[$key]; }
        }
        if ($notes) { $lines[] = 'NOTE:'.$escape(implode("\n", $notes)); }
        if ($portrait !== null) {
            $type = ['image/jpeg'=>'JPEG','image/png'=>'PNG','image/gif'=>'GIF'][$portrait['mime']] ?? null;
            if ($type !== null) { $lines[] = 'PHOTO;ENCODING=b;TYPE='.$type.':'.base64_encode($portrait['bytes']); }
        }
        $lines[] = 'END:VCARD';
        return implode("\r\n", array_map(self::fold(...), $lines))."\r\n";
    }

    private static function escape(string $value): string
    {
        $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $value) ?? '';
        return str_replace(["\\", "\r\n", "\r", "\n", ';', ','], ['\\\\', '\\n', '\\n', '\\n', '\\;', '\\,'], $value);
    }

    private static function fold(string $line): string
    {
        $parts = [];
        $limit = 75;
        while (strlen($line) > $limit) {
            $part = mb_strcut($line, 0, $limit, 'UTF-8');
            $parts[] = $part;
            $line = substr($line, strlen($part));
            $limit = 74;
        }
        $parts[] = $line;
        return implode("\r\n ", $parts);
    }
}
