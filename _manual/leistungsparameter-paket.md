# Leistungsparameter „je Paket“

19.10.2026: isoliert implementiert und geprüft, im normalen Projektordner an den vorgesehenen Pfaden für Nutzerupload bereitgestellt. Kein Agenten-Upload und keine produktive Migration. Zielabnahme nach Upload offen.

## Verhalten

Neuer stabiler Modus `per_package`, Auswahlbezeichnung „je Paket“, Standardtext `€ {betrag} je Paket`. Wartbar in den bestehenden Leistungsparametern, auswählbar im zentralen Leistungskatalog und in Angebotsleistungen. Katalogübernahme, Speichern/Wiederladen, Kopieren, unmittelbare Vorschau, HTML-/Text-/Mandanten-PDF und Kundenpreislisten erhalten die Einheit. Beispiel: `€ 4,25 je Paket`. Fester EUR-Tarif; der bestehende Mindestwert bleibt wie bei anderen festen Tarifen ohne Wirkung. Kein zusätzlicher Mengeneingabeschritt und keine automatische Paketmengenermittlung.

Bestehende individuelle Texte und gespeicherte Angebote bleiben erhalten. Ältere Textstände ergänzen den neuen Standard nur beim Lesen. Alte offene Formulare sind weiterhin speicherbar, sofern keine konkurrierende Textänderung erfolgt ist. Keine Änderungen an Design, Layout, Navigation, Rechten, Mandantentrennung oder fachlichen Versand-/Freigabeabläufen. Die generische Einstellungs-View bleibt unverändert und erzeugt die zusätzliche Section aus dem gemeinsamen Katalog (`wc-section`, `wc-form-grid`, `wc-field`).

## Uploadumfang und Reihenfolge

Verbindliche Liste mit SHA-256: `leistungsparameter-paket-upload.json` — fünf Laufzeitdateien und Migration 459. Tests/Dokumentation nicht als Laufzeitdateien hochladen. Der Nutzer startet den Upload.

1. Reguläre Sicherung der betroffenen Serverdateien und Datenbank vorhalten; Serverstand bei späterem Upload erneut vergleichen. Dateien vollständig unter temporärem Namen übertragen und atomar ersetzen.
2. `app/Services/OfferServiceCatalogService.php` zuerst ersetzen, damit die vorhandene ENUM-Sicherung den neuen Wert erhält.
3. `_database/migrations/459_offer_service_package.sql` über den üblichen Migrationsweg ausführen. Status/Dry-run prüfen, nur fehlende freigegebene Migrationen in aufsteigender Reihenfolge ausführen. Bereits abgeschlossene ältere ENUM-Migrationen, insbesondere 458, nicht nach 459 erneut ausführen. Die neue Migration hängt `per_package` an; vorhandene Werte und ihre ENUM-Indizes bleiben erhalten. `ALGORITHM=INPLACE, LOCK=NONE`, Metadaten-Lock-Wartezeit fünf Sekunden, kein Rückfall auf Tabellenkopie. Wiederholung isoliert geprüft; produktive Last/Sperrzeiten nicht gemessen.
4. `app/Services/CustomerPriceListService.php` und `public/assets/admin/offer-service-options.js` ersetzen, danach `app/Services/OfferServiceParameterTexts.php`.
5. **Zuletzt** `app/Services/OfferServiceOptionsService.php` ersetzen. Damit erscheint „je Paket“. Die neuen Textdienste wurden mit dem bisherigen Optionskatalog ohne Warnungen geprüft. Die Absicherung in `OfferServiceParameterSettings.php` aus dem Warenwert-Paket bleibt Voraussetzung und wird nicht zurückgenommen.
6. Normal neu laden und tatsächliche Asset-URL kontrollieren: `offer-service-options.js?v=128ffea6b6b6cb9b`. Bestehende Einbindungen verwenden einen Inhalts-Hash. Auswahlen, Textpflege, Vorschau und PDF-Ausgabe im Zielsystem prüfen; Schreibprüfung nur mit autorisiertem synthetischem Datensatz, kein Testversand.

Das Paket baut auf „% vom Warenwert“ auf, das am 19.10.2026 auf der produktiven Parameterseite sichtbar war. Die fünf aktuellen Serverdateien wurden über die bestehende verschlüsselte SSH-Verbindung ausschließlich gelesen und waren vollständig identisch zur lokalen Ausgangsbasis. Vier Dateien überschneiden sich mit dem Warenwert-Paket; dessen damalige Prüfsummen beschreiben hierfür den historischen Stand. Für diesen Nachtrag ausschließlich die aktuelle Paketliste verwenden, keine alten Dateien zurückspielen. Keine Aussage über eine vollständige produktive Abnahme des Warenwert-Auftrags oder dessen Migrationsbuchführung.

Vor erster Nutzung ist ein Rückweg auf den gesicherten zusammengehörigen Dateistand möglich, Schemaerweiterung kann bestehen bleiben. Nach Speicherung von Paketpreisen/Textständen keine alten Normalisierer/ENUM-Sicherungen ausrollen, die `per_package` verwerfen: kompatible Vorwärtskorrektur. Keine genutzten ENUM-Werte entfernen oder Datenbank pauschal zurückspielen.

## Prüfnachweise

Arbeitskopie `/private/tmp/weconnect-parcel-20261019`, private Ausgangssicherung `before/`, gelesene Serverdateien `server/`, PDF-Testausgabe `qa/`. Keine Produktivkonfiguration in der Arbeitskopie. Synthetische SQLite-Daten sowie eigene temporäre Datenbanken auf der geprüften lokalen MariaDB-Instanz `/private/tmp/weconnect-mariadb-501-goodsvalue` (Unix-Socket, Netzwerk aus, Event-Scheduler aus).

Bestanden:

- `offer_service_event_parameters_test.php` um Paket erweitert: Katalogübernahme, echter Angebotsdatenbank-Roundtrip, Formularauswahl, Kopiernormalisierung, leere/Nullwerte, HTML-/Text-/Mandanten-PDF sowie Kundenpreisliste mit Betrag und Einheit.
- `offer_service_collection_settings_test.php` um Paket erweitert: tatsächliches Katalogspeichern/-laden, fester Tarif ohne Mindestbetrag; vorhandene Prozent-/Warenwerttarife und gestubbte Berechtigungs-/CSRF-Grenzen erhalten.
- `offer_service_package_mariadb_test.php`: Migration 459 und Wiederholung, alte ENUM-Modi/Preise einschließlich Warenwert unverändert, Paketpreis gespeichert und geladen.
- `offer_service_package_text_settings_mariadb_test.php`: alte offene Formulare, konkurrierende Pakettextänderung, Speicherung/Wiederladen, Sysadmin ohne Einzelgrant, berechtigter/unberechtigter Benutzer, gesperrtes Konto, Rollenentzug, Rollenansicht, veraltete Revision und atomarer Audit-Rollback. Zusätzlich mit `PACKAGE_LEGACY_OPTIONS_FILE` auf bisherigem Optionskatalog: gestufte Bereitstellung ohne Warnungen, veraltete Revision bleibt abgelehnt.
- Bestehende Parametertext-, Warenwert-/Nachnahme- und Paket-/Stückgut-/Mandantengrenzen-Regressionen bestanden. Finale PHP-/JS-Syntax bestanden.
- Desktop 1440 px und Mobil 390 px: neue Parameter-Section, Angebotsformular und Katalogauswahl visuell geprüft. Vollständige Desktop-Parameterfläche und Angebotsflächen geprüft; mobile neue Section und alle Feldpaare geometrisch kontrolliert. Desktop-Textfelder fluchten, Höhe 44 px; mobil untereinander, kein horizontaler Parameter-/Angebotsüberlauf. Gemeinsamer Kopf-Rücksprung erhalten. Lange Texte bis 240 Zeichen und leere Fehlerfelder auf beiden Breiten geprüft. Vorschau mit 4,25, leer und 0 geprüft, versioniertes JavaScript geladen. Bestehende schmale Katalogfelder und Editor-/Staffelbereiche unverändert.
- mPDF-Probe mit `€ 4,25 je Paket` gerendert und visuell geprüft; rechte Tarifspalte samt Überschrift erhalten. HTML-/Text-/Mandanten-PDF funktional geprüft. Keine PDF-Layoutänderung; vollständige Jahres-/Tagespreisofferten und nativer PDF-Fallback nicht erneut visuell geprüft.
- Grafikrichtlinien-Check ausgeführt: 468 bestehende projektweite Risikosignale, keine neue Gestaltung.

Die lokalen Vorschauen enthalten synthetische Daten und nicht die vollständige Produktivnavigation/Editorinitialisierung. Produktive Schreib-, Versand-, Freigabe-, Kundenlink- und Archivtests wurden nicht ausgeführt. Abschlusskriterien: Nutzerupload vollständig, Migration 459 dokumentiert, neue Asset-URL und Auswahl-/Text-/Speicher-/PDF-Verhalten im Zielsystem nach normalem Neuladen bestätigt.

## Performance, Sicherheit und NIS2

Ein zusätzlicher Eintrag in begrenzten Parameterarrays; keine zusätzlichen Datenbank-, Datei- oder externen Zugriffe im betroffenen Laufzeitablauf. Bestehende Mengenbegrenzung und Abfragestruktur erhalten. Schemaprüfungen weiterhin über `DatabaseSchema`, vorhandene ENUM-Sicherung nur um den Wert erweitert. Keine Performanceverbesserung behauptet und keine produktive Last erzeugt.

Risikobezogen berücksichtigt: Tarif-/Textintegrität, aktuelle Zugriffskontrolle, Konfliktschutz, atomare Protokollierung und Verfügbarkeit während Bereitstellung. Login-/Geräte-/MFA-, Mandanten-, CSRF- und Sysadminregeln unverändert. Keine neuen Secrets, Rechte, Abhängigkeiten oder Runtime-URLs. Rechtliche Grundlage und Nachweisgrenzen aus dem unmittelbar vorangehenden Warenwert-Arbeitspaket gelten weiter: [NIS2](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de), [NISG 2026 § 51](https://ris.bka.gv.at/Dokumente/Bundesnormen/NOR40273912/NOR40273912.html), am 19.10.2026 konsultiert; EUR-Lex-Volltextzugriff begrenzt. Keine neue rechtliche Einordnung und keine NIS2-Konformitätsbehauptung. Betreiberbetroffenheit, Backup/Wiederherstellung und Vorfall-/Meldeprozesse bleiben organisatorische Aufgaben gemäß `07-sicherheit-und-notfall.md`.
