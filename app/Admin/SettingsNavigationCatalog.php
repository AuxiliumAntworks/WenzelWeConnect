<?php
declare(strict_types=1);
namespace App\Admin;

final class SettingsNavigationCatalog
{
    /**
     * Only settings whose destination administers tenant-bound values.
     * Global catalogs used by tenant workflows are deliberately not included.
     * Keep this classification tied to the URL, not editable menu labels.
     */
    public static function tenantCapable(string $href): bool
    {
        $path = rtrim((string) parse_url($href, PHP_URL_PATH), '/');
        if (in_array($path, [
            '/system/settings/design-patterns',
            '/system/settings/design',
            '/system/settings/design-system',
            '/system/settings/project-colors',
            '/system/settings/customer-portal',
        ], true) && \App\Tenancy\TenantDesignParameters::enabled()) {
            return true;
        }
        if ($path === '/system/settings/design-patterns') {
            return \App\Http\Controller\TenantDesignController::enabled();
        }
        if (in_array($path,['/system/settings/contacts','/system/settings/responsibilities','/system/settings/order-mail'],true)) return \App\Tenancy\TenantContactScope::enabled();
        if ($path === '/system/settings/mail-templates') {
            // An unavailable status must not break navigation or claim tenant support.
            try {
                $pdo = \App\Core\Database::optionalPdo();
                return $pdo !== null && \App\Services\TenantMailTemplateStore::active($pdo);
            } catch (\Throwable) {
                return false;
            }
        }
        return in_array($path, [
            '/system/settings/sms',
            '/system/settings/tenant-rights',
            '/system/settings/tenants',
            '/system/settings/tenant-memberships',
            '/system/settings/tenant-releases',
            '/system/settings/customer-defaults',
            '/system/settings/offer-numbering',
            '/system/settings/warehouse-logistics',
            '/system/settings/pdf-templates',
            // Paket C-II-c1 (decision T1, 06.11.2026): text templates are maintained per tenant.
            '/system/settings/text-templates',
            '/system/settings/tenant-design',
            '/system/settings/tenant-menu',
            '/system/settings/newsletter-types',
            // Nutzerauftrag 26.11.2026: Postfachfreigaben gelten je Mandant.
            '/system/settings/mail-senders',
        ], true);
    }

    /** Confirmed global settings (user decisions 2026-10-05/06). */
    public static function scopeCode(string $href): string
    {
        $path = rtrim((string) parse_url($href, PHP_URL_PATH), '/');
        if (in_array($path, [
            '/system/settings/customer-types',
            '/system/settings/departments',
            '/system/settings/contact-roles',
            '/system/settings/tariff-countries',
            '/system/settings/country-regions',
            '/system/settings/offer-statuses',
            '/system/settings/tender-statuses',
            '/system/settings/lead-statuses',
            '/system/settings/offer-rejection-reasons',
            '/system/settings/tender-categories',
            '/system/settings/package-sizes',
            '/system/settings/bulkiness-units',
            '/system/settings/freight-price-units',
            '/system/settings/intermodal-terminals',
            '/system/settings/special-transport',
            '/system/settings/offer-structure',
            '/system/settings/offer-validation',
            '/system/settings/block-templates',
            '/system/settings/global-variables',
            '/system/settings/block-groups',
            '/system/settings/sectors',
            '/system/settings/ai',
            '/system/settings/service-categories',
            '/system/settings/service-parameters',
            '/system/settings/services',
            '/system/settings/blocks',
        ], true)) {
            return 'G';
        }
        // Absence of tenant support is not evidence of global validity.
        return self::tenantCapable($href) ? 'M' : '';
    }

    public static function groups(): array
    {
        $groups = [
            'Grundeinstellungen' => [
                ['/system/settings/customer-types','Kundenarten','Unternehmen, Verein, Privatperson und weitere Kundenarten pflegen.','users'],
                ['/system/settings/customer-defaults','Unternehmen','Standard-Zahlungsziel und Standard-Fakturenlauf für neue Unternehmen pflegen.','credit-card'],
                ['/system/settings/offer-numbering','Nummernkreise','Angebotsnummern und Nummernkreise administrieren.','hashtag'],
                ['/system/settings/offer-structure','Angebotsstruktur','Reihenfolge, Überbausteine und Nummerierung der Angebotsbausteine pflegen.','git-branch'],
                ['/system/settings/offer-validation','Angebotsprüfung','Globale Grundprüfungen und modulare Prüfungslogik administrieren.','check'],
                ['/system/settings/tariff-countries','Länder','Länder als Basis für Zonenmodelle pflegen.','world'],
                ['/system/settings/country-regions','Bundesländer & Regionen','Regionen je europäischem Land verwalten.','location'],
                // Nutzerauftrag 09.11.2026: beim Umbau auf diesen Katalog (Mandant04) entfallen; Position wie im früheren Menü.
                ['/system/settings/global-variables','Zentrale Variablen','Variablen für Textbausteine, PDF und Mailvorlagen verwalten.','code'],
                ['/system/settings/offer-statuses','Angebotsstati','Statuswerte und Reminder-Freigaben pflegen.','tag'],
                ['/system/settings/offer-rejection-reasons','Ablehnungsgründe','Gründe für abgelehnte Angebote anlegen, sortieren und aktivieren.','ban'],
                ['/system/settings/tender-statuses','Ausschreibungsstati','Statuswerte für Ausschreibungen pflegen.','tag'],
                ['/system/settings/tender-categories','Ausschreibungskategorien','Kategorien für Ausschreibungen und Auswertungen verwalten.','tag'],
                ['/system/settings/lead-statuses','Leadstati','Statuswerte für Leads pflegen.','tag'],
            ],
            'Design' => [
                ['/system/settings/design-patterns','Design-Musterseite','Musterkomponenten und SOLL-Referenz für neue Oberflächen.','thumbnails'],
                ['/system/settings/design','Design & PDF','Gestaltung, PDF-Schriften, Ränder und Briefpapier pflegen.','paint-bucket'],
                ['/system/settings/pdf-templates','PDF-Vorlagen','Briefpapier der Jahresofferte verwalten.','file-pdf'],
                ['/system/settings/design-system','Design-System','Design-Tokens, Komponenten und Entwicklungsregeln prüfen.','thumbnails'],
                ['/system/settings/project-colors','Aktionsfarben','Globale Aktionsfarben projektweit steuern.','paint-bucket'],
                ['/system/settings/customer-portal','Kundenportal','Portal-Darstellung und Angebotslink-Funktionen pflegen.','sign-in'],
            ],
            'Kontaktdaten' => [
                ['/system/settings/contacts','Ansprechpartner','Ansprechpartner, Fotos und Signaturen verwalten.','users'],
                ['/system/settings/order-mail','Auftragsmail','Auftragsmail je Abteilung zuordnen.','mail'],
                ['/system/settings/departments','Abteilungen','Abteilungen anlegen und pflegen.','users'],
                ['/system/settings/responsibilities','Verantwortlichkeiten','Bereiche, Abteilungen und Bereichsleitungen zuordnen.','thumbnails'],
                ['/system/settings/contact-roles','Rollen','Fachliche Rollen der Ansprechpartner pflegen.','tag'],
                ['/system/users','Benutzer','Benutzerkonten verwalten.','users'],
                ['/system/roles','Rollen & Berechtigungen','Rollen und Rechte administrieren.','lock'],
            ],
            'Mail' => [
                ['/system/settings/mail','Mail','Technische Maileinstellungen und Versandfunktionen.','mail'],
                ['/system/settings/mail-templates','Mailvorlagen','Mailtexte und Reminder verwalten.','file-text'],
            ],
            'Bausteine & Preise' => [
                ['/system/settings/blocks','Bausteine','Zentrale Bausteinbibliothek verwalten.','list'],
                ['/system/settings/block-groups','Kategorien','Fachliche Bausteinkategorien pflegen.','album'],
                ['/system/settings/sectors','Sparten','Sparten und Leistungszuordnungen pflegen.','thumbnails'],
                ['/system/settings/block-templates','Vorlagen','Angebots- und Bausteinvorlagen pflegen.','copy'],
                ['/system/settings/text-templates','Mustertexte','Wiederverwendbare Textvorlagen pflegen.','file-text'],
                ['/system/settings/services','Leistungen','Zentrale Leistungsdatenbasis pflegen.','settings'],
                ['/system/settings/package-sizes','Lademittel','Lademittel und ihre Verwendung in mehreren Kategorien pflegen.','grid'],
                ['/system/settings/freight-price-units','Preiseinheiten','Bezeichnungen der Preise in Angebotsmatrizen pflegen.','tag'],
                ['/system/settings/bulkiness-units','Sperrigkeitseinheiten','Gemeinsame Einheiten der Sperrigkeit hinzufügen und bearbeiten.','grid'],
                ['/system/settings/service-parameters','Leistungsparameter','Auswahl- und Ausgabetexte der Preisparameter pflegen.','settings'],
                ['/system/settings/service-categories','Leistungskategorien','Kategorien für zentrale Leistungen pflegen.','tag'],
                ['/system/settings/warehouse-logistics','Lagerlogistik','Stammdaten für den Lagerlogistik-Baustein pflegen.','home'],
                ['/system/settings/intermodal','Intermodal-Einstellungen','Firmensperre und enthaltene Leistungen pflegen.','git-fork'],
                ['/system/settings/intermodal-terminals','Intermodal-Umschlagplätze','Intermodal-Terminals zentral pflegen.','location'],
                // Nutzerentscheidung 26.11.2026: globaler Katalog des Bausteins „Projekt- u. Sondertransporte“.
                ['/system/settings/special-transport','Projekt- u. Sondertransporte','Katalog der Leistungen in und außerhalb der Frachtpauschale pflegen.','list'],
                ['/system/settings/fuel-surcharges','Zuschläge','SVS-, Treibstoff- und Zuschlagstabellen pflegen.','tag'],
            ],
            // Nutzerauftrag 17.11.2026: Budgetplanung (Verständigungen, Erinnerungen, Planungsjahre, Budget-Abteilungen).
            'Controlling' => \App\Auth\Auth::can('budget.manage') && \App\Services\BudgetAccess::menuVisible()
                ? [['/system/settings/budget','Budgetplanung','Verständigungen, Erinnerungen, Planungsjahre und Budget-Abteilungen pflegen.','table']] : [],
            'Protokollierung' => [[
                '/system/settings/logging','Änderungsprotokoll','Änderungen nachvollziehen und unterstützte Änderungen rückgängig machen.','history',
            ], [
                '/system/settings/ai-request-log','KI-Protokoll','KI-Anfragen, Laufzeiten, Tokenverbrauch und Fehler nachvollziehen.','bolt',
            ], [
                '/system/settings/mail-log','Mail-Log','Versand, alle Empfänger, Nachrichteninhalte und Anhänge nachvollziehen.','mail',
            ]],
            'System' => [
                ['/system/settings/ai','KI-Einstellungen','OpenAI-Zugang, Erkennungsregeln und Abrechnung verwalten.','bolt'],
                ['/system/settings/address-data-quality','Adressdaten & UID','Adress- und UID-Prüfungen überwachen.','database'],
                ['/system/settings/contact-data-completion','Kontaktdaten-Prüfung','Ansprechpartner auf Pflichtfelder prüfen.','receiver'],
                ['/system/settings/monthly-vat-check','Monatliche UID-/VAT-Prüfung','EU- und britische Steuer-IDs prüfen.','check'],
                ['/system/vat-checks','UID-/VAT-Prüfberichte','Prüfergebnisse und Korrekturen bearbeiten.','file-text'],
                ['/system/settings/dashboard-greetings','Startseiten-Begrüßung','Begrüßungen und Sprüche pflegen.','happy'],
                // Nutzerauftrag 26.11.2026: Livesuche-Verzögerung, ein Wert für alle Mandanten, nur Sysadmin (Filter unten).
                ['/system/settings/live-search','Livesuche','Wartezeit der Livesuchen für alle Mandanten festlegen.','search'],
                ['/system/system/oauth-login','Microsoft Login','Microsoft-365-Anmeldung konfigurieren.','sign-in'],
                ['/system/settings/backups','Backups','OneDrive-Sicherung, Aufbewahrung und Reporting konfigurieren.','cloud-upload'],
                ['/system/settings/shippingnet-companies','Shipping.net-Unternehmensabgleich','Adressdateien simulieren, zuordnen und unabhängig abgleichen.','database'],
                ['/system/settings/translogica-sync','Translogica-Abgleich','Testlauf Translogica ↔ WeConnect je Mandant prüfen.','database'],
                ['/system/networks','Sicherheit','Sicherheits- und Netzwerkfreigaben verwalten.','lock'],
                ['/system/settings/improvement-suggestions','Verbesserungsvorschläge','Vorschläge und Bearbeitungsstatus verwalten.','comments'],
                ['/system/system/offer-freight-snapshot-check','Angebots-Frachtprüfung','Historische Angebots-Frachtstände ausschließlich lesend prüfen.','check'],
                ['/system/system','System','Systemstatus und Wartung.','server'],
                ['/system/logout','Logout','Aktuelle Admin-Sitzung beenden.','sign-out'],
            ],
        ];
        if ($groups['Controlling'] === []) unset($groups['Controlling']);
        // Nutzerauftrag 26.11.2026: Absenderpostfächer in Gruppe Mail nach Mailvorlagen, nur für Benutzer, die die Seite öffnen dürfen.
        // Weitere Mandanten filtert die Bereichsgrenze unten heraus (Seite nur im Wenzel-Arbeitsbereich, Nutzerentscheidung).
        if (self::mailSendersVisible()) {
            $groups['Mail'][] = ['/system/settings/mail-senders','Absenderpostfächer','Microsoft-Postfächer je Mandant als Absender freigeben.','mail'];
        }
        if (\App\Tenancy\TenantAdministrationAvailability::visible()) {
            $groups = ['Mandanten & Rechte' => [
                ['/system/settings/tenant-rights','Mandanten & Rechte','Rollen, persönliche Rechte und Angebotsumfang je Mandant verwalten.','lock'],
                ['/system/settings/tenants','Mandantenpflege','Mandanten, Firmendaten, Firmenkürzel und Einstiegsdomains pflegen.','world'],
                ['/system/settings/tenant-memberships','Benutzerzuordnung','Benutzer den Mandanten und ihren Rollen zuordnen.','users'],
            ]] + $groups;
            if (\App\Auth\Auth::isSysadmin()) $groups['Mandanten & Rechte'][] = ['/system/settings/tenant-releases','Mandantenfreigaben','Arbeitsbereich und Fachbereiche je Mandant freischalten.','unlock'];
        }
        if (!\App\Auth\Auth::isSuperadmin()) {
            $groups['Protokollierung']=array_values(array_filter($groups['Protokollierung'],static fn(array $card): bool=>!in_array($card[0],['/system/settings/ai-request-log','/system/settings/mail-log'],true)));
            $groups['System']=array_values(array_filter($groups['System'],static fn(array $card): bool=>!in_array($card[0],['/system/settings/backups','/system/settings/shippingnet-companies','/system/settings/ai'],true)));
        }
        if (!\App\Auth\Auth::isSysadmin()) {
            $groups['System']=array_values(array_filter($groups['System'],static fn(array $card): bool=>!in_array($card[0],['/system/settings/improvement-suggestions','/system/system/offer-freight-snapshot-check','/system/system','/system/settings/translogica-sync','/system/settings/live-search'],true)));
        }
        if (\App\Http\Controller\TenantDesignController::enabled()) {
            $groups['Mandanten & Rechte'][] = ['/system/settings/tenant-design','Mandantendesign','Design je Mandant bearbeiten und prüfen.','paint-bucket'];
            if (\App\Auth\Auth::isSysadmin()) $groups['Mandanten & Rechte'][] = ['/system/settings/tenant-menu','Menüstruktur je Mandant','Bezeichnungen, Gruppen, Reihenfolge und Sichtbarkeit prüfen.','list'];
        }
        if (\App\Tenancy\TenantNewsletterPolicy::administrationVisible()) {
            $groups['Mandanten & Rechte'][] = ['/system/settings/newsletter-types','Newsletter-Versandarten','Erlaubte Versandarten je Mandant festlegen.','mail'];
        }
        if (\App\Services\SmsAccess::menu(true)) {
            $groups['SMS'] = [['/system/settings/sms','SMS','SMS-Zugang, Absender und Versandfreigabe je Mandant.','comment']];
        }
        if (!\App\Auth\Auth::can('offers.tariffs')) {
            $groups['Bausteine & Preise'] = array_values(array_filter($groups['Bausteine & Preise'], static fn(array $card): bool => $card[0] !== '/system/settings/bulkiness-units'));
        }
        // Paket C-II-c1 (T5): in a further tenant's workspace overview and both menus list only reachable settings
        // (same rule as the route boundary); the legacy owner and contexts without tenant keep the full catalogue.
        $context = \App\Tenancy\TenantRequestContext::current();
        if ($context !== null && !$context['legacy_owner']) {
            foreach ($groups as $section => $cards) {
                $groups[$section] = array_values(array_filter($cards, static fn(array $card): bool => \App\Http\TenantAreaBoundary::opens($card[0])));
                if ($groups[$section] === []) unset($groups[$section]);
            }
        }
        return $groups;
    }

    /** Same access rule as TenantM365SenderController; view-as/impersonation is blocked there. Memoised per request and user. */
    private static function mailSendersVisible(): bool
    {
        static $memo = [];
        $actor = (int) (\App\Auth\Auth::user()['id'] ?? 0);
        if ($actor <= 0 || \App\Auth\Auth::isViewAsActive() || \App\Auth\Auth::isImpersonating()) return false;
        if (array_key_exists($actor, $memo)) return $memo[$actor];
        try {
            $pdo = \App\Core\Database::optionalPdo();
            return $memo[$actor] = $pdo !== null && \App\Tenancy\TenantM365SenderAdministration::menuVisible($pdo, $actor);
        } catch (\Throwable) {
            // An unavailable status must not break navigation or advertise the page.
            return $memo[$actor] = false;
        }
    }
}
