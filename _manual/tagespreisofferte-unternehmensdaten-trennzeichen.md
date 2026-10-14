# Tagespreisdeckblatt: Trennzeichen der Unternehmenszeile

Stand 14.10.2026: lokal geprüft und für Nutzerupload bereitgestellt. Kein Upload, keine produktive Migration oder Zielsystemabnahme.

## Umfang und Aktivierung

Nur die exakt bisherige dritte Unternehmenszeile der Wenzel-eigenen Tagespreisvorlage wird durch folgenden Text ersetzt:

```text
Umsatzsteuernummer: ATU 46153102 | Firmenbuch: FN 169060v | Gericht: LG für ZRS Graz
```

Uploadumfang ausschließlich `_database/migrations/426_daily_cover_company_separators.sql`; danach Migration 426 über den bestehenden Migrationsweg ausführen. Voraussetzung: vollständig bereitgestelltes Unternehmensdatenpaket und Migration 425. Migration 425 bleibt unverändert; 426 funktioniert auch nach bereits ausgeführter 425. Keine PHP-, CSS-, JS- oder Layoutänderung. Unternehmensname, Adresszeile und das bestehende gemeinsame PDF-Kleintextmuster bleiben erhalten.

Die Migration beschränkt sich auf Wenzel-eigene Tagesvorlagen und einen bytegenauen Vergleich der bisherigen Zeile. Jahresvorlagen, andere Mandanten, eigene Texte, leere Werte und historische PDFs bleiben erhalten. Wiederholbar, keine DDL. Vor Ausführung betroffene Vorlagenwerte sichern und Zielsystemstand prüfen; Rückweg über das vorhandene Vorlagenfeld unter Erhalt zwischenzeitlicher Änderungen, kein Datenbank-Gesamtrestore. Die beiden zusätzlichen Trennstriche sind eine ausdrücklich beauftragte Textkorrektur ohne Layoutänderung.

## Nachweise und Grenzen

Isolierte MariaDB: richtige Ersetzung, Wiederholung, andere Vorlagen/Mandanten, individuelle/geleerte/bereits korrigierte Werte, abweichende Großschreibung, ungültiges JSON, fehlende Eigentümerzuordnung und Erhalt anderer JSON-Werte bestanden. mPDF, eingefrorener Mandantenrenderer und nativer Fallback mit synthetischen Daten geprüft. 23 PDF-Varianten vor/nach der Korrektur verglichen: ausschließlich die beauftragte Zeile geändert, übrige Wörter/Koordinaten, Seitenzahl und Folgeseiten unverändert. Vollständige Deckblätter aus mPDF und nativem Fallback als PNG visuell geprüft; korrigierte Zeile vollständig und ohne Abschneiden. PHP-Syntax des Migrationstests bestanden. Bestehende PHP-8.5-Deprecation in SimplePdf unverändert.

Keine Weboberfläche geändert; Desktop-/Mobilformular- und Rücksprungänderungen entfallen. Produktives Briefpapier und tatsächliche Zielsystemausgabe bleiben nach Nutzerupload/Migration zu prüfen. Abnahme: neue PDF-Ausgabe zeigt die beiden Trennstriche bei unverändertem restlichem Deckblatt. Historische PDFs werden nicht neu erzeugt.

NIS2 im betroffenen Umfang: keine Änderung von Zugriffsschutz, Mandantengrenzen, Abhängigkeiten oder externen Verbindungen; gezielter Vergleich schützt individuell gespeicherte Daten, isolierter Migrationstest und datenerhaltender Rückweg dokumentiert. Bestehende Einordnung und betriebliche Zuständigkeiten aus `tagespreisofferte-unternehmensdaten.md` und `07-sicherheit-und-notfall.md` gelten weiter; keine neue rechtliche Bewertung oder Konformitätsbehauptung.
