# Leistungsparameter „% vom Warenwert“

19.10.2026: lokal implementiert und isoliert geprüft; im normalen Projektordner an den vorgesehenen Pfaden für den Nutzerupload bereitgestellt. Nutzerupload, produktive Migration und Zielabnahme sind getrennte, noch offene Schritte.

## Verhalten und Umfang

Neuer stabiler Parameter `percent_goods_value`, Auswahl „% vom Warenwert“, Standardausgabe `{betrag} % vom Warenwert`. Verwendbar in zentralen Leistungen und Angebotsleistungen, einschließlich optionalem EUR-Mindestbetrag, Katalogübernahme, Kopieren, Speichern/Wiederladen, unmittelbarer Vorschau und PDF-/Textausgabe. Beispiel: `8,50 % vom Warenwert, mind. € 15,00`. Wie bestehende Prozenttarife kein EUR-Einzelpreis in der Kundenpreisliste. Der Auftrag ergänzt einen Tarifparameter; keine zusätzliche Warenwerteingabe oder automatische Ermittlung eines konkreten EUR-Gesamtbetrags.

Auswahlbezeichnung und Ausgabetext bleiben unter `/system/settings/service-parameters` wartbar. Alte Textstände werden nur im Speicher um den neuen Standard ergänzt; keine Umschreibung gespeicherter Angebote oder individueller Texte. Alte offene Parameterformulare sind bei unverändertem Textstand weiterhin speicherbar; konkurrierende Änderungen am neuen Parameter führen zu einem Konflikt.

Keine neuen Routen, Rechte, Abhängigkeiten, externen Aufrufe oder CSS-Regeln. Bestehende Datenbankabfragen, Ergebnismengen und I/O-Wege bleiben gleich; ein zusätzlicher Eintrag in den begrenzten Parameterarrays. Keine Performanceverbesserung behauptet, kein Produktionslasttest. Bestehende Schemaabfragen laufen weiterhin über `DatabaseSchema`; die vorhandene ENUM-Sicherung erhält lediglich den zusätzlichen Wert. Der bestehende wiederholte ENUM-Abgleich wird in diesem Auftrag nicht umgebaut.

## Upload und Migration

Exakter Umfang: `leistungsparameter-warenwert-upload.json`, acht Laufzeitdateien und Migration 458. Tests und Dokumentation sind keine Laufzeitdateien. Andere bereits geänderte Projektdateien gehören nicht automatisch zu diesem Auftrag. Der Nutzer startet den Upload.

Alle acht aktuellen Serverdateien am 19.10.2026 ausschließlich über die vorhandene verschlüsselte SSH-Verbindung gelesen: identisch zur lokalen Ausgangsbasis. Private Sicherung und Vergleich unter `/private/tmp/weconnect-goods-value-20261019/server/`; Ausgangsdateien unter `before/`. Bei späterem Upload erneut auf zwischenzeitliche Änderungen prüfen und reguläre Sicherung vorhalten.

Dateien jeweils über temporären Namen vollständig übertragen und atomar ersetzen, kein Ausliefern halb geschriebener Dateien. Reihenfolge:

1. `app/Services/OfferServiceCatalogService.php` ersetzen. Damit erhält die bestehende Schema-Sicherung den neuen ENUM-Wert.
2. `_database/migrations/458_offer_service_goods_value.sql` über den üblichen Migrationsweg ausführen. Status/Dry-run prüfen, keine ungeprüften anderen offenen Migrationen mit ausführen. Additiv am ENUM-Ende, vorhandene Werte/Indizes bleiben erhalten. `ALGORITHM=INPLACE, LOCK=NONE`, Metadaten-Lock-Wartezeit fünf Sekunden; bei Fehler kein automatischer Rückfall auf Tabellenkopie. Wiederholung geprüft. Produktive Dauer/Sperrzeiten nicht gemessen.
3. `app/Services/OfferServiceParameterSettings.php` ersetzen, dann Renderer, Settings-Service, View und JavaScript aus der Liste.
4. `app/Services/OfferServiceParameterTexts.php` ersetzen, anschließend **zuletzt** `app/Services/OfferServiceOptionsService.php`. Der neue Parameter wird erst mit dem Optionskatalog sichtbar. Die Textdienste sind für den dazwischen noch alten Optionskatalog geprüft; keine Wartungssperre erforderlich.
5. Normal neu laden; tatsächlich geladene Asset-URL und vollständige Komponenteninitialisierung prüfen. Die bestehenden Einbindungen versionieren `offer-service-options.js` per Inhalts-Hash; neuer Hash-Präfix `9d2556a8774d7f14`. Parametertexte, Katalog-/Angebotsauswahl und PDF-Ausgabe im Zielsystem prüfen. Operative Angebote nicht als Wegwerftests ändern.

Vor erster Nutzung ist der gesicherte zusammengehörige Dateistand ein möglicher Rückweg; die additive Schemaerweiterung kann bleiben. Nach Speicherung neuer Tarife oder Textstände keine alten Normalisierer oder ENUM-Sicherungen zurückrollen, die den Wert verwerfen: kompatible Vorwärtskorrektur. Keine genutzten ENUM-Werte entfernen und keinen pauschalen Datenbank-Restore durchführen.

## Prüfungen

Isolierte Arbeitskopie: `/private/tmp/weconnect-goods-value-20261019`, ohne Produktivkonfiguration. Synthetische SQLite-Daten und eigene MariaDB-Testdatenbanken auf einer geprüften Unix-Socket-Instanz, Netzwerk aus, Event-Scheduler aus. Alte gemeinsame Testinstanz war wegen fehlender Testtabellen-Dateien nicht startfähig; deshalb neue separate Instanz `/private/tmp/weconnect-mariadb-501-goodsvalue` verwendet.

Bestanden:

- Erweiterte `offer_service_collection_parameters_test.php`: neuer Warenwerttarif plus bestehende Nachnahmetarife; tatsächlicher Angebotsdatenbank-Roundtrip, Katalogübernahme, Auswahl, Kopiernormalisierung, alte individuelle Texte, leere/Nullwerte, Mindestbetrag, HTML-/Text-/Mandanten-PDF und kein Prozentwert als EUR-Einzelpreis.
- Erweiterte `offer_service_collection_settings_test.php`: tatsächliches Katalogspeichern/-laden mit neuem Modus und Mindestbetrag; verweigerte Berechtigung und CSRF an gestubbten Grenzen.
- `offer_service_goods_value_mariadb_test.php`: echte ENUM-Migration und Wiederholung, alle alten Modi/Preise erhalten, neuer Prozentwert gespeichert und geladen.
- `offer_service_goods_value_text_settings_mariadb_test.php`: Textspeichern/-laden, vor Erweiterung geöffnetes Formular, konkurrierender neuer Text, aktiver Sysadmin ohne Einzelgrant, berechtigter/unberechtigter Benutzer, gesperrtes Konto, Rollenentzug, Rollenansicht, veraltete Revision und atomarer Audit-Rollback. Zusätzlich mit `GOODS_VALUE_LEGACY_OPTIONS_FILE` auf den bisherigen Optionskatalog geprüft: alter Katalog und neue Textdienste ohne Warnungen, ungültige Revision weiterhin abgelehnt.
- Bestehende Parametertext-, Bausteintextstand-, Ereignisparameter-, Paket-/Stückgut-/Mandantengrenzen-, Frachtaufschlags-, Renderer- und Katalogübernahmetests bestanden. PHP-/JS-Syntax bestanden.
- Produktive Leistungsparameter vor Änderung lesend auf Desktop und 390 px Mobil aufgenommen. Isolierte vollständige Parameterfläche, Angebotsformular und Katalogformular bei 1440/390 px visuell geprüft. Bestehende `wc-section`, `wc-form-grid`, `wc-field`, `wc-accordion` und Auswahlfelder erhalten. Parameterfeldpaare Desktop gleiche Oberkante und 44 px Höhe; mobil untereinander. Rücksprung jeweils einmal im gemeinsamen Kopf. Lange Texte bis 240 Zeichen, leere Ausgabetexte mit Fehlermeldung sowie Vorschau mit 8,50, leer und 0 geprüft. Parameter- und Angebotsformular ohne horizontalen Überlauf. Bestehende schmale zweispaltige Preisfelder im Katalog und Editor-/Staffelfelder unverändert; deren Neugestaltung ist nicht beauftragt.
- JavaScript mit neuer Inhaltsversion lokal geladen; unmittelbare Vorschau `8,50 % vom Warenwert, mind. € 15,00`. Screenshotprüfung über Browsersteuerung, synthetische Vorschau ohne vollständige Produktivnavigation/Editorinitialisierung.
- mPDF-Testausgabe mit Warenwert- und bestehenden Nachnahmetarifen gerendert und visuell geprüft: rechtsbündige letzte Preis-/Tarifspalte einschließlich Überschrift bleibt erhalten. Keine PDF-Layoutänderung. Vollständige Jahres-/Tagespreisofferten und nativer PDF-Fallback nicht separat visuell geprüft.
- Grafikrichtlinien-Check: 468 bestehende Risikosignale im Gesamtprojekt; keine neue Gestaltung. Keine pauschale Richtlinienkonformität behauptet.

## Sicherheit, NIS2 und offene Abnahme

Im Umfang berücksichtigt: Tarif-/Textintegrität, sichere Einführung, unveränderte aktuelle Zugriffsprüfung, Konfliktschutz und atomare Protokollierung. Login-, Geräte-/MFA-, Mandanten-, CSRF- und Sysadminregeln erhalten. Keine produktiven Schreib-, Freigabe-, Versand-, Kundenlink- oder Archivtests.

Offizielle Grundlagen am 19.10.2026 konsultiert: [Richtlinie (EU) 2022/2555, Art. 20, 21 und 23](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de) (erneuter Volltextzugriff durch JavaScript-Prüfung begrenzt) sowie [NISG 2026 § 51, Inkrafttreten/Übergang](https://ris.bka.gv.at/Dokumente/Bundesnormen/NOR40273912/NOR40273912.html). § 51 enthält gestaffeltes Inkrafttreten und spezifische Übergänge. Rechtliche Betreiberbetroffenheit und organisatorische Pflichten werden durch diese Tarifergänzung nicht entschieden oder erfüllt; keine NIS2-Konformitätsbehauptung. Zuständigkeiten, Backup/Wiederherstellung und Vorfall-/Meldeprozesse gemäß `07-sicherheit-und-notfall.md` bleiben Aufgabe der Betriebs-/Sicherheitsverantwortlichen.

Offene Schritte und Abschlusskriterien:

- Nutzerupload: vollständiger Umfang in der genannten Reihenfolge übertragen.
- Produktive Migration: Migration 458 erfolgreich über regulären Weg dokumentiert.
- Zielabnahme: normaler Reload lädt neue Asset-Version; beide Auswahlen und Parametertexte auf Desktop/Mobil sichtbar, freigegebener synthetischer Speicherfall und PDF-Ausgabe im Zielsystem bestätigt. Bis dahin ausschließlich lokal geprüft und bereitgestellt.
