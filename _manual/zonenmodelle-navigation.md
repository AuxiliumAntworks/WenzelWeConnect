# Zonenmodelle in der Einstellungsnavigation (09.11.2026)

## Auftrag

„Frachtzonen bearbeiten können“. Nutzerentscheidung 09.11.2026: zentrale Zonenmodelle; fehlend ist nur die Auffindbarkeit der Seite; Rechte wie bisher.

## Befund

Die Seite `/system/settings/zone-models` (Zonenmodelle mit Zonen und PLZ-Bereichen anlegen/bearbeiten) war vorhanden und über die Route mit Recht `offers.tariffs` erreichbar, aber in keiner Navigation verlinkt. Beim Umbau auf den gemeinsamen `SettingsNavigationCatalog` (Commit `7965a917`, Mandant04) wurde der frühere Menüeintrag „Zonenmodelle“ (Gruppe „Grundlagen“, nach „Bundesländer & Regionen“) nicht übernommen; eine Entscheidung dazu ist nicht dokumentiert. Der separate Eintrag „Zonenmodell-Import“ wurde dagegen am 30.09.2026 bewusst entfernt und bleibt entfernt (erreichbar über den Button „Import“ auf der Zonenmodelle-Seite).

## Änderung

`app/Admin/SettingsNavigationCatalog.php`:

- Eintrag „Zonenmodelle“ in „Grundeinstellungen“ nach „Bundesländer & Regionen“, Icon `location`, Beschreibung aus dem Seitenkopf („Landbezogene Zonenmodelle mit Standort- und PLZ-Logik verwalten.“). Damit in Einstellungsübersicht, Desktop- und Mobilmenü gleich.
- Kennzeichnung „G“ (global) gemäß Nutzerentscheidung C14 (04.11.2026: Zonenmodelle gelten für alle Mandanten).
- Ohne Recht `offers.tariffs` ausgeblendet (gleiche Regel wie die Route; Sysadmin/Superadmin über `Auth::can()`). In Arbeitsbereichen weiterer Mandanten bleibt der Eintrag über `TenantAreaBoundary::opens()` ausgeblendet, da die Route nicht `tenantReady` ist.

Keine Änderung an Seite, Route, Rechten, Daten oder Design der Zonenmodelle-Seite. Keine Migration, keine Assets.

## Prüfungen

- `tests/settings_tenant_navigation_test.php` (erweitert: Eintrag vorhanden, Kennzeichnung G, ausgeblendet ohne `offers.tariffs`; Vergleich Übersicht/Menüs) – bestanden.
- `tests/settings_navigation_test.php`, `tests/offer_settings_new_structure_test.php` – bestanden.
- `tests/monolith_growth_guard_test.php` – rot, identisch mit Ausgangsstand (`app/Views/offers/pdf/styles.php`), unabhängig von dieser Änderung.
- Browser (Playwright, Chrome, Fixture `tests/support/settings_scope_page.php`) bei 1440/800/390/320 px: drei Einträge (Übersicht, Desktop, Mobil), jeweils zwischen „Bundesländer & Regionen“ und „Zentrale Variablen“, Badge G, kein horizontaler Überlauf, ohne Recht ausgeblendet, keine JS-Fehler. Screenshots inkl. geöffnetem Desktop-Dropdown und Mobilmenü: `_manual/nachweise/zonenmodelle-navigation-20261109/`.
- PHP-Syntax, `git diff --check`.

## Stand

Lokal geprüft. Die Datei war ohne Agentenupload bereits auf dem Server (Hash gleich lokal, Server-mtime 2026-11-09T08:39:39Z). Produktive Sichtprüfung offen. Sicherung des Vorstands: `../WeConnect-Sicherungen/20261109-zonenmodelle-navigation/`.
