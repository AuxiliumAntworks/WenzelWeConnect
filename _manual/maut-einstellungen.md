# Mandantenbezogene Maut-Einstellungen

Aktuelle Ergänzung 28.10.2026: [Offizielle Tarife anzeigen/aktualisieren und Fahrzeugangaben](mautgebuehren-und-fahrzeugangaben.md). Dafür gilt das neue [Uploadmanifest](mautgebuehren-upload.json). Die folgende Beschreibung hält das ursprüngliche NL-Korrekturpaket fest.

Stand 27.10.2026. Nutzerentscheidung: NL-Korrektur separat, in den Einstellungen wartbar und **je Mandant getrennt**. Lokal geprüft und zum Nutzerupload bereitgestellt; nicht hochgeladen, aktiviert oder produktiv abgenommen.

## Verhalten und Grenze

Unter Einstellungen → Bausteine & Preise → Mautrechner (`/system/settings/toll`) wird für den gewählten berechtigten Mandanten ein eigener Betrag gespeichert. Ohne gespeicherten Datensatz gilt der Ausgangswert 12,50 €. Es gibt keinen gemeinsam bearbeitbaren Grundwert und keine Übernahme aus einem anderen Mandanten. 0,00 € deaktiviert die Korrektur. Gültig sind nichtnegative Eurobeträge bis 999.999.999,99 mit höchstens zwei Dezimalstellen; Speicherung erfolgt in ganzen Cent.

`InternalCorrection::netherlands()` erhält die bereits in Cent gerundete Summe der amtlichen NL-Maut und den konfigurierten Abzug. Ergebnis: amtlicher Betrag unverändert, separate negative interne Korrektur und interner Endbetrag. Der Abzug ist wie in der Nutzerreferenz auf die tatsächliche NL-Maut begrenzt; ohne NL-Maut kein Abzug. Später einmal auf die gesamte NL-Maut einer Berechnung anwenden, nicht einmal pro Routenabschnitt.

**Noch offen:** Der bestehende RouteDistance-/OSRM-Ablauf ist nicht an diesen Rechenkern angebunden. Es gibt noch keine vollständige Europa-Mautberechnung oder belastbare Mautnetzzuordnung. Fahrzeugangaben sind inzwischen lokal ergänzt; siehe Ergänzung vom 28.10.2026. Es gibt noch keine automatische Tarifzuordnung. Die neue Einstellung allein verändert heute keine Routenberechnung. Importstand und vollständige offene Arbeitsliste: [Mauttarifimport](mauttarif-import.md).

## Zugriff und Speicherung

- Bestehende globale Rechte `settings.view`/`settings.edit` plus aktive Mandantenmitgliedschaft. Aktive globale Sysadmins erhalten gemäß Projektregel Zugriff auf alle Mandanten auch ohne Einzelgrant/Mitgliedschaft; Superadmin erhält dadurch keinen fremden Mandanten.
- Aktuelles Konto, Rollen, Berechtigungen und Mandant werden beim Zugriff und innerhalb der Schreibtransaktion geprüft. Rollenansicht und Impersonation bleiben schreibgeschützt. Anmeldung/Geräteprüfung laufen über den vorhandenen Bootstrap.
- CSRF und signierter Benutzer-/Mandanten-/Arbeitsbereichsbezug; Revision verhindert stilles Überschreiben paralleler Änderungen. Bei Konflikt bleiben Eingaben erhalten. Einstellungsänderung und Audit mit tatsächlichem Akteur, Vorher-/Nachherwerten werden gemeinsam geschrieben oder zurückgerollt.
- Zwei neue Tabellen, keine Änderung historischer Kalkulationen oder Tarife. GET legt keine Einstellungsdatensätze an. Schemaprüfung ausschließlich über `DatabaseSchema`; keine Verbindung zu externen Diensten durch die Einstellungsseite.

## Upload und Migration

Exakt zehn Laufzeit-/Migrationsdateien mit SHA-256 stehen in [maut-einstellungen-upload.json](maut-einstellungen-upload.json):

1. `_database/migrations/472_tenant_toll_settings.sql`
2. `app/Services/Toll/InternalCorrection.php`
3. `app/Services/Toll/TenantTollSettings.php`
4. `app/Http/Controller/TollSettingsController.php`
5. `app/Views/settings/toll.php`
6. `app/Views/settings/toll-error.php`
7. `public/assets/admin/toll-settings.js`
8. `app/Http/routes.php`
9. `app/Admin/SettingsNavigationCatalog.php`
10. `app/Admin/SettingsNavigation.php`

Der Nutzer führt den Upload aus. Vor Upload die gemeinsamen Dateien insbesondere `routes.php` mit zwischenzeitlichen Serveränderungen abgleichen; der lokale Stand enthält auch bereits vorhandene Änderungen anderer Aufträge. Dieses Manifest ersetzt deren gesonderte Uploadfreigabe/Abnahme nicht. Dateien und additive Migration 472 gemeinsam nach dem bestehenden Migrationsverfahren bereitstellen; fehlende Tabellen ergeben eine verständliche 503-Seite. Die Migration ist wiederholbar, erhält bereits gespeicherte Werte und erzeugt keine Mandantendatensätze. Vor dem Eingriff die betroffenen Serverdateien und Daten sichern. Keine `.env`-, Composer-, Cron- oder Routingdienständerung.

Rückweg: vorher gesicherte betroffene Dateien unter Erhalt zwischenzeitlicher Änderungen zurücknehmen; additive Tabellen/Audits erhalten. Kein vollständiges Datenbank-Restore und kein Löschen historischer Protokolle. Nach Nutzerupload bleiben produktive Prüfung von Migration, Zugriff, Speichern/Neuladen sowie Desktop/Mobil und normalem Asset-Neuladen erforderlich. Das JavaScript erhält eine Inhalts-Hash-Version.

Tests, Testhilfen und Nachweise gehören nicht zum Laufzeitupload. `tests/support/toll_settings_http.php` ausschließlich als lokalen CLI-Testserver verwenden; er ist kein Produktions-Authentifizierungsweg.

## Lokale Prüfungen

Isolierte Arbeitskopie `/private/tmp/weconnect-toll-settings-20261027`, separate lokale MariaDB ohne TCP und Event Scheduler, ausschließlich synthetische Konten/Mandanten. Kein Produktivzugriff.

- 43 PHP-/MariaDB-Prüfungen: getrennte Werte, Ausgangswert, Nullwert, Speichern/Neuladen, wiederholte Migration, Rechte/Entzug, gesperrtes Konto, Sysadmin ohne Grant, Superadmin-Grenze, Konflikt, Audit-Rollback und signierter Kontext; separate Cent-Berechnung einschließlich Begrenzung.
- Browserprüfung mit echtem Router, Controller, View und Datenbank; Authentifizierungsbootstrap in der lokalen Testhilfe ersetzt. Speichern/Neuladen, Mandantenwechsel, Parallelkonflikt, CSRF, manipulierte Signatur, fremder Formularbezug, Leser, Rollenansicht, Impersonation, client-/serverseitige Pflichtfeldfehler, Fokus und erhaltene Eingaben geprüft.
- Gemeinsame Muster: `page_back_action`, Seitenkopf, Mandantentabs, `wc-section`, `wc-form-grid`/`wc-field`, vorhandene Speichern-Werkzeugleiste. Ein gemeinsamer Katalogeintrag erscheint in Einstellungsübersicht, Desktop- und Mobilmenü. Keine separate Farb-/Layoutdatei.
- Visuell geprüft: 1440 × 1000 und 390 × 844, leere/befüllte Felder, langer Mandantenname, Konflikt und Pflichtfeldfehler. Roter Rand und Fokus, keine Überlagerung von Fehler/Hilfe, kein horizontaler Seitenüberlauf, genau ein Rücksprung im Kopf. Screenshots unter `nachweise/maut-einstellungen-20261027/`.
- Vorschaugrenze: bestehendes Markenlogo in der synthetischen Testumgebung nicht ausgeliefert. Produktivkonfiguration, echte Anmeldung/Gerätefreigabe und vollständiger produktiver Bootstrap waren nicht Bestandteil dieses isolierten Browserlaufs. Keine produktive Designabnahme behauptet.
- PHP-/JavaScript-Syntax und bestehender Einstellungs-Rücksprungtest bestanden. Globaler Grafik-Prüfer meldet weiterhin Bestandswarnungen außerhalb des Pakets; keine Meldung für die neuen Mautdateien. Keine projektweite Richtlinienkonformität behauptet.

Lokale Einzelmessung (100 Wiederholungen): bereits autorisiertes Laden eine SQL-Anweisung je Abruf, im Mittel 0,147 ms; Speichern als normaler Bearbeiter einschließlich aktueller Rechte, Transaktion und Audit 15 SQL-Anweisungen, im Mittel 0,627 ms. PHP-Spitzenspeicher 2 MiB. Neue Funktion ohne bisherigen Vergleichsablauf; kein Produktiv-/Lasttest und keine behauptete Performanceverbesserung. Abfragen sind an explizite IDs gebunden; Mandantenliste wird als gemeinsame Ergebnismenge gelesen, ohne Einzelabfrage je Mandant. Messbeleg: `performance.json`.

Reproduktion: `bash tools/local-test/toll-mariadb.sh start`, dann `php tests/toll_settings_test.php` und `php tests/settings_navigation_test.php`; danach die eigens dafür gestartete Testinstanz stoppen. Browserhilfe benötigt eine mit `tollTestFixture()` erzeugte Datenbank, lokale `toll-test-fixture.json` mit deren `database`, PHP-Testserver auf 127.0.0.1:8117 und Playwright/Chrome. Keine produktive Konfiguration übernehmen.

## Sicherheit und Betrieb

Im betroffenen Umfang: aktueller Zugriffsschutz, Mandantentrennung, CSRF/Signatur, atomare nachvollziehbare Änderungen, begrenzte Eingaben, keine Secrets im Browser, konservativer Konfliktschutz und additive Wiederherstellung. Technische Nachweise oben; keine neue externe Abhängigkeit im Laufzeitpaket. Audit und Einstellungen in die bestehenden Datenbanksicherungen aufnehmen. Rechteverwaltung, Betriebsverantwortung und Vorfall-/Meldeprozesse verbleiben beim Betriebshandbuch `_manual/07-sicherheit-und-notfall.md`. Rechtsgrundlagen und offene organisatorische NIS2-Einordnung siehe `mauttarif-import.md`; dieses Paket stellt keine NIS2-Konformität fest.
