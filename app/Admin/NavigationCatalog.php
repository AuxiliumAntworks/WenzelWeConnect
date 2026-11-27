<?php
declare(strict_types=1);
namespace App\Admin;
use App\Auth\Auth;

/** Existing permission-filtered navigation; tenant preferences cannot add destinations. */
final class NavigationCatalog
{
    public static function groups(?array $user): array
    {
        $isSysadmin = $user && Auth::isSysadmin((int)($user['id'] ?? 0));
        $isSuperadmin = $user && Auth::isSuperadmin((int)($user['id'] ?? 0));
        $mainItems = [
            ['/system', 'Dashboard', 'home'],
        ];
        if (Auth::can('customers.edit')) {
            $mainItems[] = ['/mail', 'WeMail', 'mail'];
        }
        // Nutzerauftrag 18.11.2026: Hauptpunkt „Controlling“ mit den Unterpunkten „Budget“ und „Umsätze“;
        // jeder sieht nur die Bereiche, für die er berechtigt ist.
        $controllingItems = [];
        if (\App\Services\BudgetAccess::menuVisible()) {
            $controllingItems[] = ['/system/controlling/budget', 'Budget', 'table'];
        }
        if (Auth::can('revenue.view')) {
            $controllingItems[] = ['/system/revenue', 'Umsätze', 'database'];
        }
        $customerItems = [
            ['/system/customers', 'Unternehmen', 'database'],
            ['/system/customer-contacts', 'Ansprechpartner', 'user'],
            ['/system/customer-addresses', 'Adressen', 'location'],
        ];

        $toolItems = [
            ['/system/tools/excel-compare', 'Excel-Vergleicher', 'copy'],
            ...($isSysadmin ? [[
                '/system/tools/trailer-loading', 'Trailerauslastung', 'grid',
            ]] : []),
            ['/system/tools/fuel-table', 'Treibstofftabelle', 'bolt'],
            ['/system/tools/exchange-rates', 'Währungs-Wechselkurse', 'refresh'],
            ['/system/tools/european-holidays', 'Europäische Feiertage', 'calendar'],
            ...(Auth::can('customers.view') ? [['/system/tools/route-distance', 'Entfernungsberechnung', 'world']] : []),
        ];
        if (\App\Services\FreightConverterAccess::menu($user)) {
            $toolItems[] = ['/system/tools/freight-converter', 'Frachtdaten-Konverter', 'file-edit'];
        }
        if (Auth::can('customers.view')) {
            $toolItems[] = ['/system/tools/address-map', 'Adresskarte', 'location'];
        }
        if (Auth::can('transport.manage')) {
            $toolItems[] = ['/system/tools/transport-vehicles', 'Transportverwaltung', 'settings'];
        }
        if (Auth::can('customer_reconciliation.view')) {
            $toolItems[] = ['/system/tools/customer-reconciliation', 'Excel-Abgleich', 'upload'];
        }
        if (Auth::can('newsletters.manage') && ($newsletterTypes=\App\Tenancy\NewsletterTenantScope::menuTypes())!==[]) {
            $toolItems[] = ['/system/newsletters', $newsletterTypes===['presentation']?'Firmenvorstellungen':'Newsletter', 'mail'];
        }
        if (\App\Services\SmsAccess::menu()) { $toolItems[] = ['/system/tools/sms', 'SMS', 'comment']; }
        $toolItems[] = ['/anfrage', 'Anfrageformular', 'file-edit'];
        if (Auth::can('customers.view') && Auth::can('customers.edit') && Auth::can('offers.mail')) {
            $toolItems[] = ['/system/transport-requests/create', 'Interne Transportanfrage', 'file-edit'];
        }

        $leadSections = [
            'Leads' => [
                ['/system/leads', 'Alle Leads', 'comments'],
                ['/system/leads?scope=mine', 'Meine Leads', 'user'],
                ['/system/leads/calendar', 'Kalender', 'calendar'],
            ],
            '' => [
                ['/system/documents', 'Dokumente', 'file-text'],
                ['/system/leads/mail-inbox', 'E-Mail einlesen', 'mail'],
                ['/system/leads/outlook-inbox', 'Outlook-Termine', 'calendar'],
            ],
        ];
        if (Auth::can('customers.view') && Auth::can('customers.edit') && Auth::can('newsletters.manage') && in_array('presentation',\App\Tenancy\NewsletterTenantScope::menuTypes(),true)) {
            $leadSections['Leads'][] = ['/system/leads/introduction', 'Vorstellung senden', 'forward'];
        }
        $leadItems = array_merge(...array_values($leadSections));

        $tenderStatuses = class_exists(\App\Services\TenderCatalogService::class) ? \App\Services\TenderCatalogService::statuses(false) : [];
        $tenderItems = [
            ['/system/tenders', 'Alle Ausschreibungen', 'file-text'],
            ['/system/tenders/portals', 'Portalliste', 'link'],
            ['/system/tenders?status=price_requests', (string)($tenderStatuses['price_requests'] ?? 'Preisabfrage läuft'), 'comments'],
            ['/system/tenders?status=approval', (string)($tenderStatuses['approval'] ?? 'Zur Freigabe gesendet'), 'check'],
            ['/system/tenders/create', 'Neue Ausschreibung', 'plus-circle'],
        ];

        // v1372: Angebote, Preisanfragen und Ausschreibungen bilden einen gemeinsamen
        // fachlichen Navigationsbereich. Der Papierkorb bleibt der letzte Eintrag
        // innerhalb der Angebotsspalte; sämtliche Ausschreibungs-Unterpunkte werden
        // als eigene dritte Spalte im Angebots-Mega-Menü geführt.
        $offerSections = [
            'Angebote' => [
                ['/system/offers?scope=all', 'Alle Angebote', 'list'],
                ['/system/offers?scope=mine', 'Meine Angebote', 'user'],
                ['/system/offers/cooperations', 'Kooperationsvereinbarungen', 'file-text'],
                ['/system/offers?scope=approvals', 'Meine Freigaben', 'check'],
                ['/system/offers/create', 'Neues Angebot', 'plus-circle'],
                // Nutzerauftrag 09.11.2026: Papierkorb nur mit Berechtigung „Angebote löschen“.
                ...(\App\Auth\TrashPermission::can(\App\Auth\TrashPermission::OFFERS) ? [['/system/offers/trash', 'Papierkorb', 'trash']] : []),
            ],
            'Preisanfragen' => [
                ['/system/offers/price-requests', 'Preisanfragen', 'comments'],
                ['/system/offers/price-requests/create', 'Neue Anfrage', 'plus-circle'],
            ['/system/offers/price-requests/freight-table', 'Frachttabelle erzeugen', 'table'],
            ],
            'Ausschreibungen' => $tenderItems,
        ];
        $offerItems = array_merge(...array_values($offerSections));

        $settingsSections = [];
        foreach (SettingsNavigationCatalog::groups() as $section => $cards) {
            $settingsSections[$section] = array_map(static fn(array $card): array => [$card[0],$card[1],$card[3]], $cards);
        }
        return [
            'main'=>['label'=>'Direkteinstiege','sections'=>[''=>$mainItems]],
            'controlling'=>['label'=>'Controlling','sections'=>[''=>$controllingItems]],
            'customers'=>['label'=>'Kunden','sections'=>[''=>$customerItems]],
            'leads'=>['label'=>'Leads','sections'=>$leadSections],
            'offers'=>['label'=>'Angebote','sections'=>$offerSections],
            'tools'=>['label'=>'Tools','sections'=>[''=>$toolItems]],
            'settings'=>['label'=>'Einstellungen','sections'=>$settingsSections],
        ];
    }
}
