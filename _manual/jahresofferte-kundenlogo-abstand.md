# Jahresofferte: 1,5 cm Abstand vor dem Kundenlogo

Stand 14.10.2026: isoliert umgesetzt und lokal geprüft; im normalen Projektordner zum Nutzerupload bereitgestellt. Kein Agenten-Upload, keine produktive Datenänderung oder Zielsystemabnahme.

## Umfang und Einstellung

Ausdrückliche Nutzerentscheidung: nur Jahresofferte. Unter der vollständigen Kundenanschrift stehen vor dem vorhandenen Kundenlogo 15 mm zusätzlicher Layoutfreiraum. Größe und Ausrichtung des Logos, Titel, Kundendaten, Abschnittslinien, Briefpapier und Folgeseiten bleiben erhalten. Ohne Logo entsteht kein zusätzlicher Abstand. Tagespreisofferte, gespeicherte Angebote und vorhandene PDF-Archive werden nicht geändert.

Bausteinverwaltung → Deckblatt → Jahresofferte: **Abstand Kundenlogo (mm)**, gültig von 0 bis 50 mm, mit zwei Nachkommastellen. Die Einstellung gilt bei „Titel und Empfänger untereinander“ und „Beschriftungen und Linien“. Sie wird als `customer_logo_gap_mm` in `pdf_cover_layout_json` gespeichert; historische Stände ohne diesen Schlüssel behalten 0 mm. Die Jahresvorlage wird durch Migration 443 auf 15 mm initialisiert. Andere Vorlagen werden nicht initialisiert; der Formularspeicherweg lehnt den neuen Schlüssel bei anderen Vorlagen ab.

Bestehende Komponenten gemäß `_docs/grafik-und-designregeln.md`, Abschnitte Formulare und PDF-Regeln: `wc-form-grid`/`wc-field`, Deckblattgliederung und zugehöriger Logoabstand nebeneinander, mobil untereinander; unveränderte gemeinsame PDF-Ansicht und Logo-Proportionen. Keine neuen CSS-/JS-Assets, kein Cache-Versionswechsel erforderlich. Der gemeinsame Kopf-Rücksprung und die bisherigen Formularaktionen bleiben erhalten.

## Bereitstellung und Aktivierung

Exakter Uploadumfang mit SHA-256-Werten: [Uploadmanifest](jahresofferte-kundenlogo-abstand-upload.json).

1. Die vier betroffenen Serverdateien und den aktuellen JSON-Wert der Jahresvorlage sichern. Vor einem späteren Upload erneut zwischenzeitliche Änderungen vergleichen. Lesender SFTP-Vergleich mit Hostschlüsselprüfung vor Entwicklung und vor Bereitstellung durchgeführt; parallele Einleitungsänderungen im gemeinsamen Einstellungsdienst erhalten.
2. Die vier PHP-Dateien zusammengehörig in Manifestreihenfolge übertragen. Keine ältere Paketdatei über den aktuellen gemeinsamen Einstellungsdienst kopieren.
3. Danach ausschließlich die zu diesem Auftrag gehörende Migration `_database/migrations/443_annual_cover_customer_logo_gap.sql` über den bestehenden Migrationsweg anwenden. Voraussetzungen: aktuelle Deckblatteinstellungen und Jahresgliederung aus 419/439. Die Migration setzt den fehlenden Wert bei Wenzel-Jahresvorlagen mit `stacked` und `labeled` auf 15. Eigene Werte einschließlich 0, andere Mandanten/Vorlagen und andere Anordnungen bleiben erhalten. Wiederholbar, keine Schemaänderung, fünf Sekunden Lockwartezeit; bei Lockfehler später wiederholen. Keine Wartungssperre oder Abmeldung.
4. Normal neu laden, gespeicherten Wert und ein regulär neu erzeugtes PDF im Zielsystem prüfen. Keine operativen Angebote allein zum Test verändern, versenden oder freigeben. Bereits gespeicherte PDF-Dateien bleiben unverändert.

Rückweg: in der Jahresvorlage den Abstand auf 0 speichern; aktuelle Rechte, Revision und Audit bleiben wirksam. Bei notwendigem Coderückbau zunächst den neuen JSON-Schlüssel gezielt entfernen, weil ältere Validatoren ihn nicht kennen, danach zusammengehörige gesicherte Dateien unter Erhalt zwischenzeitlicher Änderungen wiederherstellen. Kein pauschales Datenbank-Restore. Zuständig für Upload, Vorlagenwert und Zielsystemabnahme: Anwendungs-/Datenbankbetrieb.

## Prüfnachweise

- Echte mPDF-Ausgaben beider regulären Renderer: 15 mm, 7,5 mm, 0 mm, fehlendes Logo, mehrzeiliger langer Kundenname, zusätzliche Anschrift und mehrere Kontakte. Rastermessung mit 150 dpi: 14,90 bzw. 7,45 mm Verschiebung (Rastertoleranz unter 0,2 mm); Logoabmessungen erhalten. Titel-/Adresspositionen identisch, Folgeseiten pixelgleich, jeweils drei Seiten. Historischer Stand ohne Schlüssel pixelgleich zur vorherigen Ausgabe. Keine Live-Abfragen im erfassten Mandantenrenderer.
- Deckblätter mit/ohne Logo und langem Kundennamen visuell geprüft. Vorhandene native Notausgabe und Deckblattpositionsregression bestanden. Die native Textnotausgabe unterstützt bereits im Bestand kein Kundenlogo und bleibt unverändert; vorbestehende PHP-Nullable-Deprecation in `SimplePdf::text()` dokumentiert, nicht Bestandteil dieses Auftrags.
- Isolierte MariaDB: Migration zweimal, Fremdvorlagen/Geometrie/eigener Nullabstand erhalten; Speichern/Neuladen, Dezimalzahlen, ungültige Werte, alte offene Formulare, konkurrierende Revisionen, Sysadmin ohne Mitgliedschaft, normaler Benutzer, gesperrtes Konto, Rollen-/Rechte-/Mitgliedschaftsentzug und atomarer Audit-Rollback bestanden.
- Browser 1440/390/320 px: vollständige Formularfläche, fluchtende Eingaben mit 44 px Höhe, kein Seitenüberlauf, Kopf-Rücksprung, leerer/ungültiger Wert, Speichern/Neuladen und Konflikterhalt geprüft. Tagesreiter ohne neues Feld. Keine neue Firmensuche, Textarea oder Navigation.
- Endgültige PHP-/JS-Syntax und Design-System-Audit bestanden. Grafikrichtliniencheck meldet bestehende 468 Risikosignale im Gesamtbestand; keine neuen Treffer in den geänderten Ansichten. Keine pauschale Aussage zur Konformität unbeteiligter Seiten.

Synthetische Belege: `_docs/pruefnachweise/jahresofferte-kundenlogo-abstand/`. Tests stehen im Manifest; keine Testdaten oder Fixtures auf den Produktivserver übertragen.

## Sicherheit und offene Abnahme

NIS2 im betroffenen Umfang: vorhandene Mandantengrenzen, aktuelle Sysadmin-/Kontoprüfung, signierter/revisionsgeschützter Speicherweg und transaktionales Audit weiterverwendet; Zahlen strikt validiert, Ausgaben escaped, keine neuen Secrets, Abhängigkeiten, Zugriffe oder externen Runtime-URLs. Datenerhalt, isolierte Tests und gezielter Rückweg nachgewiesen. Organisatorische Zuständigkeiten, Vorfälle und Meldewege weiterhin gemäß [Sicherheit und Notfall](07-sicherheit-und-notfall.md).

Offizielle Grundlagen am 14.10.2026 abgerufen: [NISG 2026 im RIS](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065), insbesondere Einordnung §§ 24–28, Maßnahmen § 32 und Übergänge § 51. [Richtlinie (EU) 2022/2555](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de) bleibt Referenz; erneuter EUR-Lex-Abruf durch technische Vorschaltseite begrenzt. Betreiberbezogene rechtliche Betroffenheit wird durch diese Layoutänderung nicht neu entschieden; keine NIS2-Konformitätsbehauptung.

**Offen:** Nutzerupload, Migration 443 und tatsächliche Zielsystemprüfung. Abschlusskriterium: gespeicherte 15 mm in der Jahresvorlage und sichtbarer Abstand im ausgelieferten, neu erzeugten Jahres-PDF bei unveränderter Tagespreisofferte. Produktive Schreib-/Versandtests wurden nicht vorgenommen.
