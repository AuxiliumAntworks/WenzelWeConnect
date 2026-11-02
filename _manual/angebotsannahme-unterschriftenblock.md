# Unterschriftenblock für schriftliche Angebotsannahme

Stand: 02.11.2026. Isoliert lokal geprüft und im Projektordner zum Nutzerupload bereitgestellt. Die Kontaktkorrektur wurde nicht hochgeladen oder produktiv aktiviert. Das Grundpaket einschließlich der Datei 475 wurde inzwischen lesend auf dem Server vorgefunden; der Datenbank-Migrationsstatus wurde nicht online geprüft.

## Funktion und Nutzung

Nutzerentscheidung: identisches Layout in Jahresofferte und Tagespreisofferte. Zwei nebeneinanderstehende Bereiche „Kunde“ und „Mandant“, jeweils mit freien Schreiblinien für Unterschrift, Ort und Datum. Keine vorbefüllten Unterschriften oder Datumswerte. Die PDF-Erzeugung ändert keinen Annahme-, Freigabe- oder Versandstatus.

Migration `475_offer_acceptance_signature.sql` ergänzt den optionalen Bibliotheksbaustein **Schriftliche Angebotsannahme** (`custom.acceptance_signature.annahme`). Er wird über die vorhandene Bausteinauswahl einem Angebot hinzugefügt. Es erfolgt keine automatische Zuordnung zu bestehenden Angeboten oder Vorlagensets. Migration `476_offer_acceptance_contact.sql` ordnet den Baustein der Kategorie Kontakt und dem neuen Unterbereich „Schriftliche Angebotsannahme“ am Ende des Kontakts zu. Die Sparte bleibt Allgemein; individuelle Titel bleiben erhalten.

Unter Angebotsbausteine steht zusätzlich der Typ **Unterschriftenblock** zur Verfügung. Individuelle Bausteine lassen sich damit über das bestehende Anlegen-Formular erstellen. Bestehende Einleit-/Ausleitungstexte und ihre Editor-Komponenten bleiben unverändert. Der neue Typ ergänzt keine Pflichtangaben im Webformular.

## Korrektur: letzter Unterbaustein im Kontakt

Ausdrücklicher Folgeauftrag: „Schriftliche Angebotsannahme“ gehört in den Kontakt als letzter Baustein. Der gemeinsame Kontaktaufbau lautet Unternehmen, Ansprechpartner, Auftragskontakt, Schriftliche Angebotsannahme. Die bisherige Reihenfolge individuell sortierter Kontaktinformationen bleibt erhalten; die Annahme schließt die Gruppe ab und wird nicht davor verschoben. Sie bleibt optional und erscheint nur bei ausgewählter aktiver Instanz. Mehrere Kontaktgruppen erhalten ausschließlich ihre eigenen Annahmeinstanzen. Ohne Kontakt-Überbaustein bleibt eine bereits ausgewählte Annahme als eigenständiger Block druckbar.

Verwendetes Muster: vorhandene Kontakt-Unterüberschrift mit zentraler Trennlinie 02, darunter die unveränderte gemeinsame Unterschriften-View. Nummern und Inhaltsverzeichnis berücksichtigen tatsächlich sichtbare Kontaktabschnitte einschließlich der vorhandenen Fallbacks. Einleit-/Ausleitungstext, Textprüfung und gespeicherte Seitenumbrüche bleiben erhalten. Die Vorlagenoption zum Ausblenden des Kontaktbereichs umfasst die dort eingeordnete Annahme. Früher eingefrorene explizite Standalone-Zuordnungen bleiben erhalten.

Migration 476 ergänzt eine Strukturregel nach der tatsächlich letzten Kontaktregel und die passende Bibliotheksgruppe. Sie ändert ausschließlich die Struktur-/Kategoriezuordnung von Bibliotheksbausteinen mit Editor `acceptance_signature`. Namen, Aktivität, Sparten und Texte bleiben erhalten. Keine Änderung gespeicherter Angebotsinstanzen, explizit eingefrorener Einfügezuordnungen, Vorlagenauswahlen, versendeter PDFs oder Archive. Migration 475 wird nicht verändert.

### Nachweise der Kontaktkorrektur

- Die neue Strukturprüfung scheiterte am unveränderten Ausgangsstand („Acceptance is not the last contact child“) und besteht mit der Korrektur.
- 15 PHP-Testreihen bestanden: neue Kontaktplatzierung, beide mPDF-Vorlagen, beide nativen Vorlagen, mandantenbezogene Ausgabe, Bibliotheksanlage/-speicherung, Typ/Schreibfelder sowie neun Struktur-, Reihungs-, Kontakt-, Snapshot- und PDF-Regressionen. Deaktivierung, Ausblendung, mehrere Kontaktgruppen, manuelle Reihenfolge, Inhaltsverzeichnis, Zusatztexte und Seitenumbrüche geprüft. Captured PDF rendert ohne Live-Datenbankabfrage.
- Migration 475 → 476 auf eigener socket-only MariaDB getestet, einschließlich abweichender Kontaktsortierung, Wiederholung und Erhalt individueller Bibliothekswerte sowie historischer Angebotsinhalte. Synthetische Datenbank entfernt, Testserver beendet.
- Bibliotheksansicht mit migriertem synthetischen Katalog bei 1440/390 px im Browser geprüft: Kontaktzuordnung, letzte Position, vorhandene Strukturnummer, unveränderte Formulargeometrie. Vorhandene Kopf-Rücksprungdeklaration geprüft; vollständiger produktiver Seitenkopf nicht abgenommen.
- Erzeugte Jahres-/Tagespreis- und Mandanten-PDFs gerastert und visuell kontrolliert, einschließlich Seitenwechsel. Zwei Seiten eines Kontaktangebots ohne Annahmeblock vor/nach pixelidentisch. Bestehende Farben, Tabellen, Kontaktreihenfolge und Schreibfeldgestaltung erhalten.
- Syntax aller 13 geänderten PHP-Dateien und Klassenimporte bestanden; Grafikcheck weiterhin 470 unveränderte Bestandssignale. `offer_pdf_contact_visibility_pdf_test.php` scheitert bereits im unveränderten Projektstand an der bekannten Einstellungsparität „Page/font settings differ from existing path“; nicht als bestanden gewertet.
- Vor Bereitstellung 23 Serverdateien ausschließlich lesend per SFTP erneut mit dem lokalen Ausgangsstand verglichen: alle bytegleich. Migration 476 war dort nicht vorhanden. Keine Online-Schreibzugriffe.

Nachweise: `nachweise/angebotsannahme-kontakt-20261102/`. Keine neuen externen Dienste, Abhängigkeiten oder Rechte. Kontaktgruppen werden pro Dokument einmal gerendert und für Ausgabe/Inhaltsverzeichnis wiederverwendet; keine zusätzliche Datenquelle. Eine allgemeine Laufzeitverbesserung wird nicht behauptet.

## Umsetzung und Bestandsschutz des Grundpakets

Gemeinsame abgegrenzte PDF-View und Renderer für beide Vorlagen, den bisherigen mPDF-Weg und den mandantenbezogenen Snapshot-Weg; eigener Zeichenadapter für den vorhandenen SimplePdf-Ersatzweg. Die Schreibfelder bleiben bei Seitenumbruch zusammen. Standardtext 10 pt, Feldbeschriftung 8 pt gemäß `pdf.text.standard`/`pdf.text.small`; Linien als kleine `hr`-Elemente nach dem vorhandenen PDF-Trennlinienmuster. Zellrahmen allein verschwinden im produktiven `simpleTables`-Modus; der Test verwendet diesen Modus ausdrücklich.

Der Typ gilt als gefüllter Ausgabebaustein, obwohl die Schreibfelder leer sind. Er erfüllt keine Pflichtprüfung für Tagespreisbedingungen und erhält keine automatisch ergänzten Zahlungsbedingungen. Normale Freitext-, Tabellen-, Zahlungsbedingungs- und Frachtbausteine behalten ihre Klassifizierung. Keine Änderung an Routen, Anmeldung, CSRF, Sysadmin-Regeln, Mandanten-/Datensatzberechtigungen, Freigaben, Versand oder Archivierung. Keine zusätzlichen Runtime-Datenbankabfragen, externen Dienste oder Abhängigkeiten. Der Renderer liest keine Unternehmens-/Kontakt- oder Unterschriftsdaten; sein Test prüft null Datenbankabfragen.

Die Bibliotheksansicht erhält nur eine zusätzliche Option im vorhandenen Select. Kopf-Rücksprung bleibt über `page_back_action('/system/settings/offers', ...)` deklariert. Bestehende Hero-/Radiusabweichungen der Bibliotheksseite wurden nicht umgestaltet. Der globale Grafikcheck meldet vor/nach exakt dieselben 470 Bestandssignale.

## Prüfnachweise

- Sechs neue PHP-Testreihen: Typ/Instanz/Ausgabe, tatsächliches Bibliotheks-Anlegen und Speichern mit erneutem Lesen, vollständige Jahres-/Tagespreisofferte mit mPDF, tatsächlicher nativer Ersatzweg, erfasster Mandanten-PDF-Stand und additive Migration auf eigener socket-only MariaDB 10.11. Migration wiederholt, individuelle Namen/Aktivität/Sparten erhalten, bestehende Angebotsinstanzen und Vorlagenzuordnungen unverändert. Testdatenbank wieder entfernt und Testserver beendet.
- Acht weitere Regressionen bestanden: Bibliothekskategorien, Instanzspeicherung, Bausteindaten, Bearbeitungsstatus, Zahlungsbedingungen, Validierungs-Callback, PDF-Erzeugungsdienst und native Vorlagentypografie. PHP-Syntax und Klassenimporte geprüft.
- Zehn gerasterte Seiten bestehender synthetischer Jahres-/Tagespreisofferten ohne neuen Baustein, mPDF und SimplePdf, vor/nach pixelgleich.
- Vollständige PDFs mit neuem Baustein, Mandanten-PDF sowie Seitenendfälle gerastert und die betroffenen Seiten visuell kontrolliert. Beide Parteien und alle sechs Schreibfelder vorhanden. Desktop-/Mobilvergleich der tatsächlichen Bibliotheks-View mit vorhandenen CSS-/UIkit-Komponenten bei 1440/390 px: unveränderte Formular-/Feldgeometrie und auswählbarer neuer Typ. Der Browser-Test verwendet eine synthetische Seitenhülle; der vollständige produktive Kopfbereich wurde nicht im Browser abgenommen.
- 17 produktive Quelldateien ausschließlich lesend per SFTP mit strikter Hostschlüsselprüfung verglichen; vor der Bereitstellung erneut unverändert und bytegleich zur lokalen Ausgangsbasis. Keine Produktivdatensätze, `.env`, Kundendokumente oder Betriebsfreigaben geändert.

Drei vorhandene Tests scheitern auch im unveränderten Ausgangsstand: `offer_block_editor_registry_test.php` erwartet zwölf statt der bereits vorhandenen dreizehn Typen; `offer_block_renderer_test.php` erwartet eine ältere Treibstoff-Trennlinienstruktur; `tenant_offer_pdf_payment_terms_test.php` scheitert bereits in der eingebundenen Einstellungsparität („Page/font settings differ from existing path“). Unabhängige Vorfehler, nicht als bestanden ausgewiesen. Bestehende PHP-Deprecation an `SimplePdf::text()` bleibt unverändert.

Nachweise: `_manual/nachweise/angebotsannahme-20261102/`. Die lokale Vorschau unter `output/pdf/unterschriftenblock-angebotsannahme.pdf` enthält ausschließlich den neuen Block.

## Upload, Migration und Rückweg

1. Die **13 PHP-Dateien und Migration 476** aus `angebotsannahme-unterschriftenblock-upload.json` (`upload_files`) im normalen Projektordner sind das aktuelle Folgepaket. Keine pauschale Übernahme sämtlicher lokaler Änderungen. Die kumulierte Dateiliste für das Grundpaket und die Korrektur steht separat unter `cumulative_upload_files`.
2. Das Grundpaket und Migration **475** müssen vorhanden bzw. angewendet sein. Die Datei 475 war beim lesenden Vergleich vorhanden; ihre Datenbankausführung ist damit nicht nachgewiesen. Danach die 13 PHP-Dateien zusammengehörig hochladen und ausschließlich **476_offer_acceptance_contact.sql** über den vorhandenen Migrationsweg anwenden. Keine neue Tabelle/Spalte, `.env`-Änderung, Jobs oder Betriebsfreigaben.
3. Anschließend Bibliothekszuordnung und Jahres-/Tagespreis-PDF im Zielsystem mit einem autorisierten synthetischen Fall abnehmen. Keine operativen Angebote verändern oder versenden. Keine Web-CSS-/JavaScript-Änderung und kein manueller Hard-Reload nötig.

Rückweg: zusammengehörige PHP-Dateien auf die gesicherte Ausgangsversion zurücknehmen; bei Bedarf nur die mit 476 geänderten Bibliothekszuordnungen nach Prüfung zwischenzeitlicher Änderungen zurücksetzen. Die ursprüngliche Unterschriftenunterstützung erhalten. Keine Angebots-/Archiv-/Datenbankrücksicherung und kein Löschen historischer Instanzen.

Offen: Nutzerupload der Kontaktkorrektur, produktive Migration 476 und Abnahme im Zielsystem. Die lesenden Dateiübertragungen sind keine produktive Funktionsabnahme. Operative Großangebote, individuelle Briefpapiere und sämtliche Browser-/Berechtigungskombinationen wurden nicht vollständig neu geprüft.

## Sicherheit und NIS2 im betroffenen Umfang

Additive, eng begrenzte Änderung ohne neue Rechte oder Datenquelle; synthetische Tests, nachgewiesener Erhalt der vorhandenen PDF-Ausgabe und nachvollziehbares Uploadpaket unterstützen sichere Wartung und Verfügbarkeit. Betrieb, Sicherung, Vorfälle und Zuständigkeiten bleiben gemäß `07-sicherheit-und-notfall.md` erforderlich. Keine Konformitäts- oder Betroffenheitsaussage. Die aktuellen offiziellen Volltexte der [Richtlinie (EU) 2022/2555](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de) und des [NISG 2026](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065) konnten beim Abruf nicht vollständig geprüft werden (Bot-Schutz bzw. HTTP 503); die rechtliche Einordnung bleibt daher ungeprüft. Diese PDF-Erweiterung ändert keine rechtlichen oder organisatorischen Betriebsentscheidungen.
