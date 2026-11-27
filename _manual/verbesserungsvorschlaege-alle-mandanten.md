# Verbesserungsvorschläge in allen Mandanten (25.11.2026)

## Auftrag und Entscheidungen

- Nutzerauftrag 25.11.2026: „Verbesserungsvorschläge in allen Mandanten freischalten“. Mandantenumfang: alle Mandanten (gemeinsamer Code, generisch).
- Detaillink der Sysadmin-Mail: immer Einstiegsdomain des Bestandsmandanten (`tenant_operation_primary` → `app_tenants.entry_domain`). Ohne gepflegte Domain bzw. bei `APP_ENV=local` gilt weiterhin die Request-Domain.
- Absender der Sysadmin-Benachrichtigung und der Eingangsbestätigung: unverändert (Angebots-Mail-Einstellungen).
- Kein Mandantenfeld am Vorschlag, keine Migration. Der Mandant ist über die Domain der Formularseite erkennbar.

## Ursache und Umsetzung

- In weiteren Mandanten öffnete `TenantAreaBoundary` nur Fachbereiche und Grundfunktionen. `/system/improvement-suggestions/create` gehörte zu keinem davon. Deshalb blendete `TenantNavigationFilter` den Button aus, und ein POST endete mit 403.
- `app/Http/TenantAreaBoundary.php`: Pfad in `NEUTRAL` aufgenommen (POST, `Router::LOGIN`, CSRF unverändert).
- `app/Services/ImprovementSuggestionUrlService.php`: neue Methode `adminDetail()`. `app/Services/ImprovementSuggestionNotificationService.php` verwendet sie für den Detaillink.
- Die Verwaltungsseiten (`/system/settings/improvement-suggestions*`) bleiben in weiteren Mandanten gesperrt, Sysadmin-Prüfungen unverändert.
- Design: keine Änderung. Der bestehende Button und der Dialog werden lediglich in weiteren Mandanten nicht mehr ausgeblendet.
- Performance: Die Sysadmin-Mail braucht eine zusätzliche Abfrage (Domain des Bestandsmandanten) und eine gecachte Schemaprüfung, sonst nichts.
- NIS2/Zugriff: Nur angemeldete Benutzer mit CSRF können Vorschläge anlegen (wie bisher). Die neue Grundfunktion ist durch einen Test auf eine reine Login-Route beschränkt. Keine Erweiterung von Lese- oder Verwaltungsrechten.

## Prüfungen (lokal)

- `php tests/improvement_suggestion_tenant_access_test.php` (neu): grün. Er prüft: Anlage in weiterem Mandanten offen, Verwaltung gesperrt, Bestandsmandant und kein Kontext unverändert, Detaillink auf Bestandsdomain, Rückfall auf die Request-Domain, lokal kein Livelink, Mail mit Formularseite auf Mandantendomain.
- `php tests/tenant_backend_design_test.php`: grün, Erwartung auf die neue Entscheidung umgestellt.
- `tenant_area_boundary_test`, `tenant_route_policy_test`: grün (mit leerer In-Memory-SQLite statt `.env`-DB, da `routes.php` beim Laden eine DB-Verbindung aufbaut).
- `improvement_suggestion_creation_test`, `improvement_notification_preferences_test`, `improvement_suggestion_reply_test`, `composer check`: grün.
- Im Ausgangsstand bereits rot und unverändert: `router_declarative_permissions_test` (`/system/login/device-request`), `monolith_growth_guard_test`.

## Nicht geprüft

- Visuelle Prüfung im Browser (Fußzeile in einem weiteren Mandanten, Desktop/Mobil). Die lokale MariaDB-Instanz ist beschädigt (`mysql.*` fehlt), daher war keine lokale Webkopie möglich.
- Zielsystem nach Upload.
