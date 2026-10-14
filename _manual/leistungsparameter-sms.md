# Leistungsparameter „Je SMS“ – 13.10.2026

Implementiert, isoliert geprüft und im normalen Projektordner an den vorgesehenen Pfaden zum Nutzerupload bereitgestellt. Nach ausdrücklicher Nutzerfreigabe am 13.10.2026 alle fünf betroffenen PHP-Dateien verschlüsselt vom Produktivserver gelesen: vollständig identisch zum geprüften lokalen Ausgangsstand, keine Konflikte. Ausgangsdateien isoliert unter `/private/tmp/weconnect-sms-20261013/server/` gesichert; Prüfsummen in der Uploadliste. Der Nutzer übernimmt den Upload. Kein Serverupload, keine produktive Migration und keine Produktivschreibtests erfolgt. Produktive Abnahme nach Upload offen.

## Umfang

Neuer stabiler Preisparameter `per_sms`, Auswahlbezeichnung „Je SMS“, Standardausgabe `€ {betrag} je SMS`. Verwendbar in der zentralen Leistungsdatenbank und in Angebotsleistungen; Angebotsausgabe, Mandanten-PDF und Kundenpreisliste erhalten die Einheit. Kein SMS-Versanddienst und keine neuen externen Verbindungen.

Bestehende Textstände ohne SMS werden beim Lesen um den SMS-Standard ergänzt; sämtliche vorhandenen Texte bleiben unverändert. Keine Umschreibung historischer Angebote oder Einstellungen. Bereits offene Parameterformulare bleiben bei unverändertem Stand speicherbar; zwischenzeitliche Textänderungen einschließlich SMS lösen weiterhin einen Konflikt aus.

Die vorhandene View `settings/service-parameters.php` bleibt unverändert. Sie erzeugt den neuen Abschnitt aus dem gemeinsamen Parameterkatalog: `wc-section`, `wc-form-grid`, `wc-field`, Rücksprung unverändert über `page_back_action()` im Seitenkopf. Keine CSS-/JS-Änderungen und damit keine neue Assetversion.

## Upload und Aktivierung

Nur die fünf PHP-Dateien und die SQL-Migration aus `leistungsparameter-sms-upload.json` übertragen. Tests und Dokumentation sind keine Laufzeitdateien. Parallel vorhandene Stückgut-/Paketergänzungen in Options-/Katalogservice wurden erhalten; bestehende Abhängigkeiten nicht entfernen. Vor Upload Serverdateien vergleichen und privat sichern; bei zwischenzeitlichen Abweichungen zusammenführen.

1. `app/Services/OfferServiceCatalogService.php` vollständig atomar ersetzen, damit dessen bestehende Schema-Sicherung den neuen ENUM-Wert erhält.
2. Migration `_database/migrations/412_offer_service_sms.sql` über den üblichen Migrationsweg ausführen. Der Wert wird am ENUM-Ende ergänzt; vorhandene Werte und Preise bleiben erhalten. `ALGORITHM=INPLACE, LOCK=NONE`, Metadaten-Lock-Wartezeit auf fünf Sekunden begrenzt. Bei Fehler nicht auf sperrenden Tabellenkopiermodus ausweichen. Migration ist wiederholbar.
3. `OfferServiceParameterTexts.php`, `OfferServiceParameterSettings.php` und `CustomerPriceListService.php` atomar ersetzen.
4. `OfferServiceOptionsService.php` zuletzt ersetzen: damit erscheint „Je SMS“ in den vorhandenen Formularen. Keine zusätzliche Betriebsfreigabe oder geänderte Berechtigung erforderlich.
5. Seite normal neu laden; „Je SMS“, Ausgabetext und bestehende Parameter auf Desktop/Mobil prüfen. Produktive Schreibtests nur mit gesondert autorisiertem synthetischem Testfall. Kein Testversand.

Vor erster SMS-Nutzung ist ein Dateirückweg auf den gesicherten zusammengehörigen Ausgangsstand möglich; das erweiterte Schema kann bestehen bleiben. Nach Speicherung von SMS-Preisen oder SMS-Textständen keinen alten Stand ausrollen, der `per_sms` verwirft oder den Textstand ablehnt. Dann eine vorwärtskompatible Korrektur verwenden. Keine Datenbank pauschal zurückspielen und keine ENUM-Werte mit gespeicherten Nutzungen entfernen.

## Prüfnachweise

Isolierte Arbeitskopie `/private/tmp/weconnect-sms-20261013`; nur synthetische SQLite-/MariaDB-Daten, lokale MariaDB per geprüftem Unix-Socket, Netzwerk aus, Event-Scheduler aus. PHP-Syntax aller fünf Laufzeitdateien bestanden.

- `offer_service_event_parameters_test.php`: SMS/Buchung/Aviso/Zeitfenster, zentrale Auswahl, Katalogübernahme, Formularauswahl, Angebotsspeichern/-laden, HTML-/Text-/Mandanten-PDF-Ausgabe, Nullpreis, bestehender Lieferpreis und Kundenpreisliste.
- `offer_service_parameter_texts_test.php`: vor SMS gespeicherte individuelle Texte, alte Snapshots, Ablehnung unvollständiger/ungültiger Texte, kopierte/gespeicherte Angebote und bestehende Ausgabe.
- `offer_service_parameter_block_test.php`: Textstand bei Bausteinanlage.
- `offer_service_piece_goods_scope_test.php`: vorhandene Paket-/Stückgut- und Mandantengrenzen erhalten.
- `offer_service_sms_mariadb_test.php`: echte ENUM-Migration, SMS-Betrag speichern/laden, Wiederholung und Erhalt bestehender Modi/Preise.
- `offer_service_parameter_settings_mariadb_test.php`: Altdaten und offenes Altformular, parallele SMS-Änderung, aktiver Sysadmin ohne Einzelgrant, normaler berechtigter Benutzer, gesperrtes Konto, Rollenentzug, Rollenansicht, veraltete Revision und atomarer Audit-Rollback.

Der ältere Test `offer_service_per_booking_test.php` erwartet zusammenhängendes HTML für Preis und Einheit und scheitert bereits am unveränderten Ausgangsstand: Die bestehende PDF-Ausgabe verteilt beides auf zwei `div`-Elemente. Die erweiterte Ereignisparameter-Regressionsprüfung prüft den sichtbaren Text einschließlich Buchung und besteht.

Produktiver Formularbestand vor Änderung lesend erfasst. Isolierte vollständige Formularfläche bei Desktopbreite 1800 px und Mobilbreite 390 px visuell geprüft; zusätzlich lange SMS-Texte bei 1440/390 px und leere Ausgabetexte im Fehlerzustand. Feldpaare Desktop gleiche Oberkante und 44 px Höhe; Mobil eine Spalte, kein horizontaler Formularüberlauf. Rücksprung einmal im gemeinsamen Kopf. Lokale Vorschau ohne vollständige Produktivnavigation/Schreibtisch; Zielsystem nach Upload noch nicht geprüft. Keine neue PDF-Gestaltung; SMS-Ausgabetext in beiden PDF-Pfaden funktional geprüft, keine separate gerenderte PDF-Sichtabnahme.

## Sicherheit und NIS2

Risikobezogen berücksichtigt: Preis-/Textintegrität, Verfügbarkeit während Einführung, Zugriffsschutz und Protokollierung. Bestehende Login-, Geräte-/MFA-, Mandanten-, CSRF- und Sysadminprüfungen bleiben bestehen. Keine neuen Rechte, Secrets, Abhängigkeiten, externen URLs oder Versandwege. Strikte Textvalidierung, Konflikterkennung und atomare Auditierung getestet; Schema additiv, Wiederholung geprüft, Rückweg datenverträglich beschrieben.

Offizielle Grundlagen am 13.10.2026 geprüft: [NIS2, insbesondere Art. 21](https://eur-lex.europa.eu/eli/dir/2022/2555/oj/eng?uri=CELEX%3A32022L2555) und [NISG 2026 § 51, Inkrafttreten/Übergang](https://ris.bka.gv.at/Dokumente/Bundesnormen/NOR40273912/NOR40273912.html). Konkrete rechtliche Betroffenheit des Betreibers und organisatorische Pflichten werden durch diesen Preisparameter weder entschieden noch erfüllt. Keine Konformitätsbehauptung. Betrieb/Sicherheitsverantwortliche bleiben für Einordnung, Backup, Wiederherstellung, Überwachung sowie Vorfallbewertung und gegebenenfalls Meldung gemäß `07-sicherheit-und-notfall.md` verantwortlich. Diese offene organisatorische Einordnung verändert die hier unverändert erhaltenen Schutzmaßnahmen nicht.
