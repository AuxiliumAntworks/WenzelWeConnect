# CAS-CRM-MSSQL-Anbindung entfernt, Translogica-Zugang `TRANSLOGICA_*`

Stand 18.11.2026. Status (geprüft 18.11.2026):
- Die 37 Dateien sind hochgeladen; ihre Prüfsummen stimmen mit dem lokalen Stand überein.
- Die 8 Altdateien und den Cron-Ordner hat der Agent am 18.11.2026 nach ausdrücklicher Freigabe auf dem Server gelöscht. Vorher hat er geprüft, dass ihre Prüfsummen dem gesicherten Stand entsprechen; lokal waren sie bereits gelöscht.
- Migration 517 ist ausgeführt; die Tabellen gibt es nicht mehr.
- Die Server-`.env` ist umgestellt: `TRANSLOGICA_*` mit `TL_WEU`, `MSSQL_CONTACTS_*` gibt es nicht mehr. Die Anmeldung als `tl_reader` über die neuen Schlüssel funktioniert.
- In den geplanten Aufgaben von Plesk gibt es keine Aufgabe „MSSQL-Adressjobs“ mehr (Bildschirmfoto des Nutzers, 18.11.2026).
- **Offen:**
  - Die visuelle Abnahme fehlt.

## Auftrag und Entscheidungen (Nutzer, 18.11.2026)

- Die frühere Verbindung zum CAS-CRM über `MSSQL_CONTACTS_*` ist hinfällig. Die `.env`-Schlüssel werden in `TRANSLOGICA_*` umbenannt, die Datenbank von `master` auf `TL_WEU` umgestellt.
- Die Altfunktionen werden **jetzt entfernt**.
- Die Treiberprüfung bleibt und liest künftig `TRANSLOGICA_*`.
- Die drei Tabellen der Altfunktion werden per Migration gelöscht.
- Mandantenumfang: globale Systemfunktion für Sysadmins/Superadmins, keine mandantenbezogenen Daten. Die Entfernung wirkt für alle Mandanten gleich.

## Entfernt

| Bereich | Was |
| --- | --- |
| Seite | „MSSQL-Datenbank“ `/system/system/mssql-contacts` (GET/POST), Eintrag in Einstellungsübersicht und beiden Einstellungsmenüs (`SettingsNavigationCatalog`) |
| Worker | `POST /system/system/mssql-contacts/queue-worker` |
| Vergleich | `/system/tools/customer-data-compare` (war nirgends verlinkt) samt Views |
| Cron | `/cron/mssql-address-jobs` (3 Routen), Wrapper `public/cron/mssql-address-jobs/index.php`, Zeile in der Cron-Übersicht `/system/system/cron-jobs` |
| Klassen | `App\External\MssqlContacts`, `App\Services\MssqlAddressJobService`, `App\Services\MssqlContactsPageService` |
| Tabellen | `mssql_address_jobs` (26 Zeilen), `mssql_address_completions` (860), `mssql_address_number_errors` (17), letzte Änderung 14.07.2026, Migration 517 |
| Tests | `tests/mssql_address_jobs_cron_test.php`; Erwartungen in `system_cron_key_test.php` und `monolith_completion_test.php` angepasst |

17 System-Views enthielten nur ungenutzte `use`-Zeilen auf die entfernten Klassen; diese Zeilen sind gelöscht, sonst unverändert.

## Geändert

- `app/External/TranslogicaConfig.php` (neu): liest `TRANSLOGICA_ENABLED/HOST/PORT/DATABASE/USERNAME/PASSWORD/ENCRYPT/TRUST_SERVER_CERTIFICATE`, gibt das Kennwort nie zurück.
- `/system/system/mssql-drivers` (nur Sysadmin): Der Kopf-Button „MSSQL-Kontakte“ entfällt, weil sein Ziel entfernt ist. Die Karte heißt „Aktuelle Translogica-Konfiguration“. „Modus“ und „Tabelle/View“ entfallen, weil es sie nicht mehr gibt. Sonst ist die Seite unverändert.
- Bestehende Daten bleiben unverändert, insbesondere die Translogica-Einträge in `customer_external_ids`. Sie ersetzt später der Translogica-Abgleich.

## Nicht geändert (bewusst)

- `tools/check-mssql-drivers.php`, historische `_readme/*mssql*`, `_docs/changelogs.md` und die Mandanten-Inventare unter `_docs/mandantenfaehigkeit/`. Das sind historische Stände.
- `tests/customer_address_concurrency_mariadb_test.php` (Ziel `mssql`) und `tools/local-test/tenant-mssql-address-links.sql`: Beide legen ihre Tabellen in eigenen Testdatenbanken an und hängen nicht vom entfernten Code ab.

## `.env`

Lokal umgestellt, ohne Werte auszugeben: Die Zeilen 72–79 heißen jetzt `TRANSLOGICA_*`, `TRANSLOGICA_DATABASE=TL_WEU`. Sonst ist die Datei unverändert.

**Server-`.env` (macht der Nutzer):** Im Block der Translogica-Zugangsdaten jeden Schlüssel `MSSQL_CONTACTS_` in `TRANSLOGICA_` umbenennen und `TRANSLOGICA_DATABASE=TL_WEU` setzen. Werte (Host, Port, Benutzer, Kennwort) unverändert lassen. Weitere `MSSQL_CONTACTS_*`-Zeilen, die es dann noch gibt, löschen. Danach prüft der Agent lesend, ob die Verbindung funktioniert.

## Reihenfolge der Bereitstellung

1. In Plesk die geplante Aufgabe „MSSQL-Adressjobs“ löschen (`public/cron/mssql-address-jobs/index.php`, jede Minute), falls sie eingerichtet ist. Sonst meldet Plesk nach dem Löschen des Wrappers jede Minute einen Fehler.
2. Die geänderten und neuen Dateien hochladen (Manifest `cas-crm-mssql-entfernung-upload.json`).
3. Die entfernten Dateien auf dem Server löschen (Liste `delete_files` im Manifest).
4. Die Server-`.env` umstellen (siehe oben).
5. Migration 517 einzeln ausführen, **nicht** `tools/migrate.php migrate`. Kontrolle: `SHOW TABLES LIKE 'mssql_address%'` liefert nichts.
6. Abnahme:
   - Die Einstellungsübersicht und beide Menüs zeigen „MSSQL-Datenbank“ nicht mehr.
   - `/system/system/mssql-drivers` zeigt die Translogica-Konfiguration mit Datenbank `TL_WEU`.
   - `/system/system/mssql-contacts` liefert 404.
   - Die Cron-Übersicht hat keine Zeile „MSSQL-Adressjobs“.

Zuerst den Code hochladen, dann die Migration ausführen. Umgekehrt könnten die alten Laufzeit-Installer die Tabellen wieder anlegen.

## Prüfungen (lokal, isolierte Arbeitskopie)

- `php -l` aller geänderten Dateien; `composer check`: alle Klassenimporte auflösbar.
- Arbeitskopie und Ausgangsstand liefern bei diesen Tests dasselbe Ergebnis:
  - **Grün:** `settings_navigation_test`, `settings_tenant_navigation_test`, `submenu_navigation_test`, `tenant_route_policy_test`, `recent_navigation_test`, die Cron-Tests (`contact_data_completion`, `european_holiday`) sowie weitere Navigationstests.
  - **Rot mit identischer Meldung:** `monolith_growth_guard_test`, `monolith_completion_test` (settings/blocks), `router_declarative_permissions_test` (device-request), `system_cron_key_test` (cron-jobs-Invariante), `offer_freight_navigation_test`. Das sind die bekannten Fehler des Ausgangsstands.
  - Die Tests mit Datenbank liefen gegen eine eigene Schema-Datenbank `wc_mssqlrm_test` der isolierten MariaDB.
- Migration 517: gegen die isolierte MariaDB mit den produktiven Tabellendefinitionen zweimal ausgeführt; der zweite Lauf ist fehlerfrei. Der Migrationsrunner erkennt sie als offen.
- Produktiv lesend geprüft: keine Fremdschlüssel von oder auf die drei Tabellen. Alle 36 betroffenen Dateien sind auf dem Server hashgleich mit dem lokalen Stand.
- **Nicht durchgeführt:** visuelle Prüfung von `/system/system/mssql-drivers` und der Einstellungsmenüs auf Desktop und Mobil. Dafür fehlte eine eigene lokale Webinstanz; die gemeinsame Instanz 8088 nutzen andere Sitzungen. Nach dem Upload prüfen.

## Sicherung

`../WeConnect-Sicherungen/20261118-cas-crm-mssql-entfernung/` liegt außerhalb des Projektordners und enthält:
- alle 36 überschriebenen oder gelöschten Dateien im Serverstand (hashgleich geprüft),
- Tabellendefinitionen und alle Zeilen der drei Tabellen als JSON,
- `SHA256SUMS` und `LIESMICH.md` mit der Rücksicherungsanleitung.

Die Sicherung enthält keine Secrets und keine `.env`.
