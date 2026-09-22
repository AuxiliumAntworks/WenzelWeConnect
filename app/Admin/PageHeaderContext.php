<?php
declare(strict_types=1);

namespace App\Admin;

/** Fachliche Dachzeilen für den gemeinsamen Seitenkopf. */
final class PageHeaderContext
{
    public static function kicker(string $uri, ?string $explicit = null): string
    {
        if ($explicit !== null) {
            return $explicit;
        }
        $path = (string)(parse_url($uri, PHP_URL_PATH) ?? '');
        $parts = explode('/', trim($path, '/'));
        if (!in_array($parts[0] ?? '', ['system', 'admin'], true)) {
            return 'WeConnect';
        }
        return match ($parts[1] ?? '') {
            '', 'dashboard', 'workspace', 'navigation' => 'Mein Arbeitsplatz',
            'leads', 'tenant-leads' => 'Leads',
            'offers', 'tenant-offers', 'tenant-offer-settings', 'tenant-actions', 'tenant-role-actions' => 'Angebote',
            'customers' => 'Kunden',
            'customer-contact', 'customer-contacts' => 'Ansprechpartner',
            'customer-address', 'customer-addresses' => 'Adressen',
            'tenders' => 'Ausschreibungen',
            'documents' => 'Dokumente',
            'newsletters' => 'Newsletter',
            'wemail' => 'WeMail',
            'revenue' => 'Umsatz',
            'users' => 'Benutzer',
            'roles' => 'Rollen & Rechte',
            'settings' => 'Einstellungen',
            'system' => 'Systemverwaltung',
            'tools' => 'Werkzeuge',
            'help' => 'Hilfe',
            'profile', 'signature', 'device-pairing' => 'Mein Profil',
            'tenant-home', 'tenant-switch', 'tenant-permissions' => 'Mandanten',
            'transport-requests' => 'Transportanfragen',
            'sales-assignment-requests' => 'Vertriebszuordnung',
            'intermodal' => 'Intermodal',
            'load-securing' => 'Ladungssicherung',
            'networks' => 'Netzwerke',
            'vat-checks' => 'UID-Prüfungen',
            'improvement-suggestions' => 'Verbesserungsvorschläge',
            'address-book-sync' => 'Adressbuch',
            default => 'WeConnect',
        };
    }
}
