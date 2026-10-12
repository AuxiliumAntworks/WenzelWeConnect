# Einwegpalettentarif: Excel-Import

Stand: 08.10.2026. Lokal geprüft und im Projektordner für Nutzerupload bereitgestellt. Kein Upload und keine produktive Import-/Speicheraktion durch den Agenten.

## Ursache und Korrektur

Der vorhandene Palettentarif-Parser erkannte ausschließlich „Preise pro Europalette“. Die übermittelte Überschrift „Preise pro Einwegpalette“ führte deshalb reproduzierbar zu „Tabellenkopf nicht erkannt“. Zusätzlich wurden wiederholte Leerzeichen innerhalb einer zusammengefassten Tarifüberschrift als Spaltentrennung interpretiert.

Die Erkennung akzeptiert nun Euro- und Einwegpaletten. Der Titel bleibt bei mehrfachen Leerzeichen eine einzelne Textzelle; echte Tabulator-/Semikolonspalten und deren Prüfung bleiben erhalten. Die Vorschau nennt das korrekte Lademittel und „Preis pro Einwegpalette“. Das bestehende interne Ergebnis-/Speicherformat bleibt kompatibel.

Für die vorgelegte Tabelle werden AT, sechs Staffeln (1–6 Paletten), sechs Zonen und alle 36 Stückpreise übernommen. Keine Division durch die Palettenanzahl: beispielsweise 41,39 EUR für zwei Paletten in Zone 1 und 84,41 EUR für sechs Paletten in Zone 6. Die Werte 120 × 100 × 200 cm und 600 kg sind Quellenangaben je Palette; sie erzeugen keine Sendungsgewichtsstaffel und ändern keine zentralen Lademittelstammdaten.

Die vollständige Tabelle aus Excel mit Zeilen und Spalten übernehmen. Unterstützt sind Tabulator-/Semikolontext, quotierte Zellen und spaltengetreue Markdown-Tabellen. Ein Text, in dem sämtliche Zeilen-/Spaltenbezüge verloren gegangen sind, wird nicht anhand vermuteter Zuordnungen rekonstruiert. Ein XLSX-Upload wurde nicht ergänzt.

Die PLZ-Zuordnung entspricht der bestehenden und zuvor bestätigten AT-Vorlage:

| Zone | PLZ-Bereiche |
| --- | --- |
| 1 | 80–85, 74–75 |
| 2 | 23–28, 70–73, 86–89, 90–94 |
| 3 | 10–15, 20–22, 30–37, 40, 43–46, 50–52, 95–98 |
| 4 | 38–39, 41–42, 47, 53–57 |
| 5 | 60–64, 48–49, 99 |
| 6 | 65–69 |

## Uploadumfang

Die beiden Laufzeitdateien in dieser Reihenfolge gemäß [Dateiliste mit SHA-256](matrix-einwegpaletten-import-upload.json) sichern und hochladen:

1. `app/Services/FreightMatrixEuropalletParser.php`
2. `app/Services/FreightMatrixParser.php`

**Keine Migration, Einstellung, neue Abhängigkeit oder Aktivierung erforderlich.** Der Nutzer startet den Upload. Die vorhandene Europaletten-/1100-kg-Korrektur und die übrigen Importformate bleiben enthalten. Keine Dateien aus `tests/` auf den Produktivserver laden.

Rückweg: ausschließlich die beiden gesicherten Parserdateien gemeinsam wiederherstellen; kein Datenbank-Restore. Bereits importierte Matrizen verwenden weiterhin das bestehende Speicherformat.

## Prüfungen und Grenzen

- Fehler mit der neuen Testvorlage vor Änderung reproduziert.
- Alle 36 Preise gegen unabhängig eingetragene Erwartungswerte geprüft. Die bereits bestätigte PLZ-Struktur aus der gleich aufgebauten AT-Vorlage wurde für die spaltengetreue Testdatei verwendet.
- Alle drei unterstützten Spaltenanordnungen, Tabulatoren, Semikolon, Markdown, quotierte Zellen, UTF-8/Windows-1252, BOM/CRLF, gekürzte Leerzellen, geschützte Leerzeichen und mehrfache Titel-Leerzeichen geprüft. Wiederholter Import erhält Preise und Metadaten.
- Unklare Lademittelbezeichnung, doppelte Zonen, fehlende Preise/PLZ, falsche Mengeneinheit und Zusatzspalten werden abgewiesen.
- Bisherige Euro-/1100-kg-Palettentests sowie Einzelpreis-, Zonenblock-, LDM-, Format-, Speicher-, Schema- und Monolithauslagerungsregressionen bestanden.
- Native MariaDB nur mit temporärer synthetischer Datenbank: echter Importservice, Speichern/Neuladen, Ersetzen/Aktualisieren und Wiederholung aller 36 Einwegpreise; vorhandenes Zonenmodell wiederverwendet, andere Matrix unverändert. Fehlerhafter Import verändert keine gespeicherten Preise.
- Bestehende tatsächliche Vorschau-View in isolierter Seitenhülle bei 1440 und 390 px visuell geprüft. Ergebnis pixelgleich zur Vorschau mit äquivalenten vorhandenen FP-Preisen; letzte Zone mobil erreichbar. PHP-Syntax bestanden.
- Fünf relevante Dateien des ausgelieferten Parsers/Speicherwegs/der Vorschau zunächst lesend gegen den aktuellen lokalen Stand abgeglichen; beide Änderungsdateien vor Bereitstellung erneut abgeglichen.
- Views, Assets, Navigation, Editor, Berechtigungs- und Speicherwege nicht geändert. Der bestehende Vorschau-Zurückbutton liegt weiterhin lokal in der Aktionsleiste; die horizontale Scrolltabelle bleibt erhalten. Diese bekannten Bestandsabweichungen werden nicht als allgemeine Designkonformität ausgegeben.

**Offen:** Nutzerupload und Zielsystemabnahme. Abschlusskriterium: Der tatsächliche Vorschauweg erkennt die Tabelle nach normalem Neuladen mit AT, Einwegpalette, sechs Staffeln/Zonen und 36 unveränderten Stückpreisen; Desktop/Mobil prüfen. Keine operative Matrix wurde als Schreibtest verwendet.

