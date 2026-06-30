# v1433 – PDF-Timeout, `mbw`-Tabellenfehler und Slash-404 behoben

## Anlass

Beim Öffnen eines Angebots-PDFs traten drei zusammenhängende Symptome auf:

```text
GET /admin/offers/pdf/?id=41 → HTTP 404
mod_fcgid: read data timeout in 45 seconds
End of script output before headers: index.php
```

Zuvor wurden außerdem weiterhin mPDF-Warnungen zu `mbw` protokolliert, obwohl mPDF 8.3.1 installiert ist.

## Tatsächliche Ursachen

### 1. Route mit abschließendem Slash

Die Anwendung verglich den Pfad exakt mit `/admin/offers/pdf`. Der Pfad
`/admin/offers/pdf/` wurde deshalb nicht als PDF-Route erkannt und endete in der 404-Ausgabe.

### 2. `packTableData` in Verbindung mit Tabellenrahmen

Die PDF-Engine hatte `packTableData=true` aktiviert. mPDF dokumentiert selbst, dass diese Speicheroptimierung die Verarbeitung deutlich verlangsamt. Für Kombinationen aus gepackten Tabellendaten und Border-/Collapse-Strukturen sind außerdem unvollständige interne Tabelleninformationen bekannt. Der Schlüssel `mbw` gehört zu dieser internen Border-Berechnung.

### 3. Mehrfache Tabellen-Skalierung am Seitenende

Der Relationskopf war als `page-break-inside:avoid`-Block um zwei Tabellen aufgebaut. Zusammen mit automatischem Tabellen-Shrinking konnte mPDF den Block mehrfach vermessen und skalieren. Unter FastCGI erreichte diese Berechnung das harte 45-Sekunden-Limit, bevor PHP Header senden konnte.

## Änderungen

- Alle internen Anwendungsrouten werden ohne abschließenden Slash normalisiert.
- `packTableData` wurde deaktiviert.
- `simpleTables` wurde für die segmentierte Angebotsausgabe deaktiviert, damit mPDF vollständige Border-Daten führt.
- Globales Tabellen-Shrinking wurde mit `shrink_tables_to_fit = 1` deaktiviert.
- Automatisches Keep-with-table (`use_kwt`) wurde deaktiviert.
- Der äußere `page-break-inside:avoid`-Block des Tagespreis-Relationskopfs wurde entfernt.
- SPOT-Tabellen verwenden `border-collapse: separate` und `border-spacing: 0`.
- Nur kleine Kopf-/Metatabellen erhalten `autosize="1"`.
- LTL-/FTL-Positionstabellen dürfen ohne Skalierung regulär auf die nächste Seite umbrechen.
- Die bisherige Unterdrückung der `mbw`-Warnung wurde entfernt. Der Fehler wird nicht mehr maskiert, sondern an der Ursache verhindert.
- Langsame PDF-Läufe ab acht Sekunden werden mit Angebot-ID, HTML-Größe und Bausteinanzahl protokolliert.

## Technik

- Build-ID: `v1433_mpdf_timeout_route_table_fix`
- Keine Datenbankmigration erforderlich
- Keine Änderung an Dateien unter `vendor/`
- Kompatibel mit mPDF 8.3.1
