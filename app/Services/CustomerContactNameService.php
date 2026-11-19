<?php
declare(strict_types=1);

namespace App\Services;


final class CustomerContactNameService
{
    public static function display(array $contact): string {
        // Funktionspostfach (Nutzerauftrag 19.11.2026): Bezeichnung statt Personenname.
        if (\App\Services\PersonNameService::isFunctionMailbox($contact)) { return \App\Services\PersonNameService::functionMailboxLabel($contact) ?: 'Kundenkontakt'; }
        $name = trim((string)(($contact['title'] ?? '') !== '' ? (string)$contact['title'].' ' : '') . (string)($contact['first_name'] ?? '') . ' ' . (string)($contact['last_name'] ?? ''));
        return $name !== '' ? $name : 'Kundenkontakt';
    }

    public static function formalSalutation(array $contact): string {
        if (\App\Services\PersonNameService::isFunctionMailbox($contact)) { return 'Sehr geehrte Damen und Herren'; }
        $last = trim((string)($contact['last_name'] ?? ''));
        $title = trim((string)($contact['title'] ?? ''));
        $salutation = strtolower(trim((string)($contact['salutation'] ?? '')));
        $name = trim(($title !== '' ? $title.' ' : '') . $last);
        if ($salutation === 'frau') { return 'Sehr geehrte Frau ' . ($name !== '' ? $name : \App\Services\CustomerContactNameService::display($contact)); }
        if ($salutation === 'herr') { return 'Sehr geehrter Herr ' . ($name !== '' ? $name : \App\Services\CustomerContactNameService::display($contact)); }
        return 'Sehr geehrte Damen und Herren';
    }
}
