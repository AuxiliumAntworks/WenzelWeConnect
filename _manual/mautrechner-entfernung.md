# Mautrechner entfernt (05.11.2026)

Nutzerauftrag 05.11.2026: „Mautrechner aus dem System entfernen“. Entscheidungen:

| Frage | Entscheidung |
| --- | --- |
| Umfang Werkzeug | Nur Mautteile entfernen; das Werkzeug bleibt als „Entfernungsberechnung“ (Strecke, Fahrzeit, Kundenrouten). |
| Einstellung, Import, Tarifdaten | Mit entfernen (`/system/settings/toll`, `tools/import-toll-rates.php`, `data/toll-tariffs/`). |
| Datenbank | Tabellen und Spalte stehen lassen, keine Migration. |
| Paletten-Maut der Frachtmatrix | Unverändert. |

## Was entfällt

- Werkzeugmenü: Bezeichnung „Mautrechner“ → wieder „Entfernungsberechnung“ (Seitentitel war unverändert „Entfernungsberechnung“).
- Im Werkzeug: Block „Fahrzeugangaben für die Maut“, „Entfernung nach Land und belgischem Mautgebiet“, „Straßenabschnitte nach Mautstatus“, „Mautkosten (Richtwert)“.
- Einstellung „Mautrechner“ (`/system/settings/toll`) in Übersicht und beiden Einstellungsmenüs; die Route ist entfernt (Aufruf liefert 404).
- Klassen `App\Services\Toll\*`, `App\Services\TollNetwork\*`, `App\Services\RouteAreas\*`, `TollSettingsController`, Views `settings/toll*.php`, `tools/toll-vehicle.php`.
- Werkzeuge `tools/import-toll-rates.php`, `tools/route-areas/`, `tools/toll-network/`; Daten `data/route-areas/`, `data/toll-network/`, `data/toll-tariffs/` (zusammen rund 107 MB, 3.093 Dateien lokal).
- OSRM-Abfrage lädt wieder keine Routengeometrie (`overview=false`, Cache-Schlüssel `driving-v1`); der Cache wird beim Lesen nicht mehr nachträglich beschrieben.

## Was bleibt

- Entfernungsberechnung, Adresslivesuche, mehrere Relationen, Tauschen, Speichern beim Kunden, Abschnitt „Routen“ in der Kundenansicht, Rechte (`customers.view` / `customers.edit`).
- Live-Berechtigungsprüfung beim Speichern innerhalb der Transaktion, Schutz gegen veraltete Berechnungsergebnisse im Browser, Inhalts-Hash-Versionierung von JS/CSS, Rücksprung über `page_back_action()`.
- Datenbank: `tenant_toll_settings` (online 1 Zeile + 1 Audit), `official_toll_tariff_*` (online leer), `customer_routes.toll_vehicle_json` (online 0 Routen) – ungenutzt, nicht gelöscht. Migrationen 472–474 bleiben im Verlauf.
- Paletten-Maut in Frachtmatrix/Angebots-PDF (`FreightMatrixPalletToll*`, `PalletTollSimplePdfRenderer`) – nicht betroffen.

Die bisherigen Maut-Dokumente (`maut-*.md`, `mautgebuehren-*.md`, `mauttarif-import.md`, `mautrechner-*.md`) und ihre Uploadlisten sind historisch und beschreiben nicht mehr den aktuellen Stand.

## Upload (durch den Nutzer)

Verbindliche Liste: [mautrechner-entfernung-upload.json](mautrechner-entfernung-upload.json).

1. Die 10 `upload_files` hochladen.
2. **Erst danach** auf dem Server löschen: Ordner `app/Services/Toll/`, `app/Services/TollNetwork/`, `app/Services/RouteAreas/`, `tools/route-areas/`, `tools/toll-network/`, `data/route-areas/`, `data/toll-network/`, `data/toll-tariffs/` sowie die Dateien `app/Http/Controller/TollSettingsController.php`, `app/Views/settings/toll.php`, `app/Views/settings/toll-tariffs.php`, `app/Views/tools/toll-vehicle.php`, `tools/import-toll-rates.php`. Umgekehrte Reihenfolge würde kurzzeitig Fehler im Werkzeug verursachen.
3. Keine Migration, keine `.env`-, Cron- oder Rechteänderung. Kein Cronjob für den Tarifimport war eingerichtet.

## Prüfung (lokal)

- `tests/mautrechner_removed_test.php` (neu), `routing_existing_provider_test.php`, `settings_navigation_test.php`, `submenu_navigation_test.php` grün; `php -l` aller geänderten PHP-Dateien, `node --check` für das JS.
- `dashboard_tools_services_test`, `customer_show_new_structure_test`, `monolith_growth_guard_test`, `router_declarative_permissions_test`, `tenant_route_policy_test` sind im unveränderten Ausgangsstand identisch rot (Basiskopie aus der Sicherung geprüft) – kein Zusammenhang.
- Browser (isolierte lokale Webkopie, synthetische Daten, Berechnung per Stub): Vorher/Nachher 1440 px und 390 px, Menü Desktop/Mobil, Einstellungsübersicht, 404 der Mauteinstellung, keine JS-Fehler, kein Querscroll mobil. Nachweise: `nachweise/mautrechner-entfernung-20261105/`.
- Kundenrouten-Abschnitt per PHP gegen die lokale synthetische MariaDB (ohne Spalte `toll_vehicle_json`) gerendert; synthetische Route danach entfernt. Die lokale Kundenansicht im Browser war ohne Arbeitsmandanten-Sitzung nicht aufrufbar.
- Nicht geprüft: echte OSRM-/Nominatim-Abfrage (lokal gesperrt), produktive Darstellung nach Upload.

## Sicherung / Rückweg

`../WeConnect-Sicherungen/20261105-mautrechner-entfernung/` (außerhalb des Projektordners): alle geänderten und gelöschten Dateien im Ausgangsstand mit `SHA256SUMS`, Herkunft per Serverhash (52/52 Code-Dateien, 3.080/3.093 Datendateien hashgleich; 13 Tarifbelegdateien nur lokal). Rücksicherung: siehe `LIESMICH.md` dort.
