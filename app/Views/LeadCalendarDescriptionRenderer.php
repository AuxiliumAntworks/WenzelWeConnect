<?php
declare(strict_types=1);

namespace App\Views;

/** Compact plain text for Outlook event bodies, including absolute WeConnect links. */
final class LeadCalendarDescriptionRenderer
{
    public static function contacts(array $data, int $leadId, string $baseUrl, ?int $tenant=null): string
    {
        $base = rtrim($baseUrl, '/');
        $company = $data['company'] ?? [];
        $contact = $data['contact'] ?? [];
        $lines = ['Unternehmen: '.(self::value($company, 'name') ?: 'Kein Unternehmen zugeordnet')];
        if ($company) {
            $address = self::join([
                self::value($company, 'street'),
                self::join([self::value($company, 'zip'), self::value($company, 'city')], ' '),
                \App\Services\CountryDisplayService::name(self::value($company, 'country_code')),
            ]);
            if ($address !== '') { $lines[] = $address; }
            self::contactLines($lines, $company);
            if (self::value($company, 'website') !== '') { $lines[] = 'Web: '.self::value($company, 'website'); }
            $lines[] = 'Unternehmen öffnen: '.$base.'/system/customers/show?id='.(int)$company['id'];
        }
        $lines[] = '';
        $name = self::join([self::value($contact, 'title'), self::value($contact, 'first_name'), self::value($contact, 'last_name')], ' ');
        $lines[] = 'Ansprechperson: '.($name ?: ($contact ? 'Zugeordneter Kontakt' : 'Keine Ansprechperson zugeordnet'));
        if ($contact) {
            $role = self::join([self::value($contact, 'position'), self::value($contact, 'department')]);
            if ($role !== '') { $lines[] = $role; }
            self::contactLines($lines, $contact);
            if (self::value($contact, 'mobile') !== '') { $lines[] = 'Mobil: '.self::value($contact, 'mobile'); }
            $lines[] = 'Ansprechpartner öffnen: '.$base.'/system/customer-contact/edit?id='.(int)$contact['id'];
        }
        $lines[] = '';
        $lines[] = 'Lead öffnen: '.$base.'/system/leads/show?id='.$leadId.($tenant?'&tenant='.$tenant:'');
        return implode("\n", $lines);
    }

    private static function contactLines(array &$lines, array $row): void
    {
        $values = [];
        foreach (['phone'=>'Tel.', 'email'=>'E-Mail'] as $key=>$label) {
            $value = self::value($row, $key);
            if ($value !== '') { $values[] = $label.': '.$value; }
        }
        if ($values) { $lines[] = self::join($values); }
    }

    private static function value(array $row, string $key): string
    {
        return trim(preg_replace('/\s+/u', ' ', (string)($row[$key] ?? '')) ?? '');
    }

    private static function join(array $values, string $separator = ' · '): string
    {
        return implode($separator, array_filter($values, static fn(string $value): bool => $value !== ''));
    }
}
