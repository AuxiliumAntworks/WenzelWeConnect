# Zusatzleistungen: einzuhebender Betrag

15.10.2026: lokal implementiert und geprüft, als abgegrenztes Paket im Projektordner für den Nutzerupload bereitgestellt. Kein Upload und keine produktive Migration durch den Agenten; Abnahme im Zielsystem offen.

## Verhalten

Die gemeinsame Parameterauswahl enthält zusätzlich:

- `percent_collection`: „% des einzuhebenden Betrags“, Standardausgabe `{betrag} % des einzuhebenden Betrags`, mit bestehendem optionalem Mindestbetrag.
- `absolute_collection`: „€ des einzuhebenden Betrags“, Standardausgabe `€ {betrag} des einzuhebenden Betrags`, fester EUR-Tarif.

Auswahl im Leistungskatalog und Angebotsbaustein, Speichern/Wiederladen, Katalogübernahme, Kopiernormalisierung, Preisvorschau, PDF-/Textausgabe und EUR-Kundenpreislisten unterstützen die Werte. Prozenttarife bleiben wie bestehende Prozentparameter aus EUR-Einzelpreislisten ausgeschlossen. Keine automatische Berechnung eines konkreten Nachnahmebetrags oder zusätzliche Betragseingabe: der Auftrag ergänzt die vorhandenen Tarifparameter.

Bezeichnung und Ausgabetext bleiben unter Einstellungen → Leistungsparameter zentral wartbar. Ältere gespeicherte Textstände werden beim Lesen ausschließlich um die neuen Standardtexte ergänzt; bestehende individuelle Texte, Werte und historische Angebote bleiben erhalten. Alte offene Einstellungsformulare bleiben bei unverändertem Stand speicherbar. Zwischenzeitliche Änderungen neuer Parametertexte werden als Konflikt erkannt. Keine Bestandsdatenmigration.

## Upload, Migration und Rückweg

Verbindlicher Umfang: `zusatzleistungen-einzuhebender-betrag-upload.json` mit neun Laufzeitdateien und Migration 448. Vorhandene andere Projektänderungen gehören nicht automatisch zu diesem Paket. Der Nutzer startet den Upload.

1. Betroffene Serverdateien und Datenbank regulär sichern. `OfferServiceCatalogService.php` zuerst atomar ersetzen, damit die vorhandene Schema-Kompatibilitätsprüfung die beiden ENUM-Werte erhält.
2. `_database/migrations/448_offer_service_collection_amount.sql` über den regulären Migrationsweg ausführen. Vorher Status und Dry-run prüfen; keine ungeprüften älteren offenen Migrationen mit ausführen. Additive Erweiterung am ENUM-Ende, `ALGORITHM=INPLACE, LOCK=NONE`, maximal fünf Sekunden Metadaten-Lock-Wartezeit; bei Fehler kein Rückfall auf sperrenden Tabellenkopiermodus. Wiederholung isoliert geprüft. Produktive Last und Sperrzeiten sind nicht gemessen.
3. `OfferServiceParameterTexts.php` vor `OfferServiceParameterSettings.php`, danach übrige Dienste, Renderer, View und JavaScript übertragen. `OfferServiceOptionsService.php` zuletzt: diese Datei macht die Optionen sichtbar. Das Paket zusammengehörig ausrollen und Dateien atomar ersetzen.
4. Normal neu laden. Die vorhandenen Einbindungen versionieren `offer-service-options.js` bereits mit Inhalts-Hash. Tatsächlich geladene neue Asset-URL, beide Auswahlen, Mindestbetrag und PDF-Ausgabe im Zielsystem prüfen. Keine operativen Angebote für Wegwerftests ändern.

Vor erster Nutzung kann der gesicherte zusammengehörige Dateistand zurückgenommen werden. Nach Speicherung neuer Parameter oder Textstände keine alten Normalisierer/ENUM-Schemadienste zurückspielen, die diese verwerfen: kompatible Vorwärtskorrektur verwenden. Keine ENUM-Werte mit gespeicherten Nutzungen entfernen und keinen pauschalen Datenbank-Restore durchführen.

## Nachweise und Grenzen

Isolierte Arbeitskopie und Sicherung: `/private/tmp/weconnect-collection-parameters-20261015/`, Ausgangsdateien in `before/`, lesende Serverkopien in `server/`, Screenshots und PDF-Probe in `qa/`. Neun betroffene Laufzeitdateien über die bestehende verschlüsselte SSH-Verbindung ausschließlich gelesen und mit der lokalen Ausgangsbasis verglichen; alle bytegleich. Produktive PDF-Ausgabe lesend aufgenommen. Die produktive Einstellungsansicht konnte wegen gleichzeitiger Browserbedienung nicht verlässlich aufgenommen werden; keine produktiven Formulare gespeichert.

- Neue Tests: `offer_service_collection_parameters_test.php`, `offer_service_collection_settings_test.php`, `offer_service_collection_mariadb_test.php`, `offer_service_collection_text_settings_mariadb_test.php`, `offer_service_collection_browser_test.cjs` mit `support/offer_service_collection_page.php`.
- Synthetische SQLite-Prüfung: tatsächliche Katalogspeicherung und Wiederladen, Katalogübernahme, Angebotsdatenbank-Roundtrip, Kopiernormalisierung, alte eigene Texte, leere/Nullbeträge, ausgewählte Optionen, HTML-/Text-/Mandanten-PDF-Ausgabe, EUR-Preislisten-Einheit und Ausschluss von Prozentwerten als EUR-Preis.
- Socketgebundene MariaDB ohne Netzwerk und mit ausgeschaltetem Event-Scheduler: Migration und Wiederholung unter Erhalt vorhandener Modi/Preise, beide neuen ENUM-Werte. Textspeichern/-laden, unverändertes Altformular, konkurrierende Änderung, Sysadmin ohne Einzelgrant, berechtigter/unberechtigter Benutzer, gesperrtes Konto, Rollenentzug, Rollenansicht und atomarer Audit-Rollback bestanden. Ausschließlich eigene synthetische Testdatenbanken.
- Bestehende Parametertext-, Bausteintextstand-, Ereignisparameter-, Paket-/Stückgut-/Zugriffs-, Frachtaufschlags-, Renderer-, Katalogübernahme- und Settings-Strukturtests bestanden. PHP-/JS-Syntax bestanden.
- Desktop 1440 px und Mobil 390 px: gesamte Leistungsparameter-, Angebotszusatzleistungs- und zentrale Leistungsfläche als synthetische Vorschau geprüft. Beide Optionen, unmittelbare Vorschau, leere/Nullwerte, gemeinsame Kopf-Rücksprünge und fluchtende Text-Eingabepaare geprüft; Parametertexte/Angebotsformular ohne horizontalen Überlauf. Vorhandene `uk-select`, `wc-accordion` und `wc-form-grid` erhalten. Lange Optionen bleiben in der geöffneten Auswahlliste vollständig verfügbar; schmale geschlossene Auswahlfelder behalten ihre bestehende Breite. Keine CSS-/Layoutänderung. Vorhandene Editor-/Staffel- und Kataloglayoutabweichungen sind nicht Bestandteil dieses Auftrags.
- mPDF-Probe beider Tarife gerendert und visuell geprüft: bestehende rechtsbündige Preis-/Hinweisspalte erhalten. Kein PDF-Layout geändert. Vollständige Jahres-/Tagespreisofferten und nativer PDF-Fallback nicht erneut visuell geprüft.
- Älterer `offer_additional_services_browser_test.js`: Timeout beim Befüllen eines Feldes im geschlossenen Akkordeon (Zeile 53), identisch im unveränderten Ausgangsstand und im Paket. Nicht durch diese Ergänzung verursacht; nicht nebenläufig geändert. Der neue gezielte Browsertest öffnet die Akkordeons und besteht.
- Grafikrichtlinien-Scan ausgeführt: 468 bestehende Risikosignale im Gesamtprojekt, keine neue Gestaltung durch dieses Paket. Keine pauschale Richtlinienkonformität behauptet.

Offen: Nutzerupload, produktive Migration und Abnahme der tatsächlich ausgelieferten Formulare/Asset-URL/PDF-Ausgabe nach normalem Neuladen. Die synthetischen Vorschauen bilden nicht sämtliche Produktivnavigation und Editorinitialisierung ab. Keine produktiven Freigabe-, Versand-, Kundenlink- oder Archivtests; diese Abläufe wurden nicht geändert.

## Sicherheit und NIS2

Risiken im Umfang: Tarif-/Textintegrität, Verfügbarkeit während Einführung und unveränderte Zugriffskontrolle. Bestehende Login-/Geräte-/MFA-, Mandanten-, CSRF- und Sysadminregeln bleiben bestehen. Keine neuen Rechte, Secrets, Abhängigkeiten, Runtime-URLs oder Versandwege. Validierung, konkurrierende Bearbeitung, atomare Protokollierung und datenverträgliche additive Migration getestet.

Offizielle Grundlagen: [Richtlinie (EU) 2022/2555, Art. 20, 21 und 23](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de), [NISG 2026 § 51: Inkrafttreten und Übergang](https://ris.bka.gv.at/Dokumente/Bundesnormen/NOR40273912/NOR40273912.html), am 15.10.2026 geprüft; der erneute EUR-Lex-Volltextabruf war durch die JavaScript-Prüfung begrenzt. § 51 regelt gestaffeltes Inkrafttreten und spezielle Übergänge, keine pauschale allgemeine Schonfrist. Konkrete Betreiberbetroffenheit und organisatorische Pflichten werden durch diese Parameterergänzung weder entschieden noch erfüllt. Keine NIS2-Konformitätsbehauptung. Betriebs-/Sicherheitsverantwortliche bleiben gemäß `07-sicherheit-und-notfall.md` für Einordnung, Backup/Wiederherstellung, Überwachung sowie Vorfallbewertung und Meldeprozesse zuständig.
