# v1434 – mPDF-Renderloop im Tagespreis-/Logistikbaustein behoben

## Anlass

Die Angebots-PDF-Ausgabe wurde trotz mPDF 8.3.1 und der Änderungen aus v1433 weiterhin nach exakt 45 Sekunden durch FastCGI beendet:

```text
mod_fcgid: read data timeout in 45 seconds
End of script output before headers: index.php
```

## Tatsächliche Ursache

Der Tagespreisbaustein selbst war zwar bereits für Seitenumbrüche vorbereitet. Innerhalb des Logistik-Überbausteins wurde jedoch weiterhin der **gesamte Child-Baustein** mit folgendem CSS umschlossen:

```css
page-break-inside: avoid;
```

Damit behandelte mPDF sämtliche LTL-/FTL-Relationen, Positionszeilen und Gesamtsummen als einen unteilbaren Block. Sobald der Inhalt nicht auf eine Seite passte, startete mPDF wiederholt die Tabellen-Shrink- und Border-Berechnung. Die früheren `mbw`-Warnungen und der anschließende 45-Sekunden-Abbruch waren Folgen derselben Render-Schleife.

## Änderungen

- `freight_spot` wird innerhalb des Logistik-Überbausteins nicht mehr als unteilbarer Gesamtblock gerendert.
- Auch Frachtmatrizen und Lagerlogistik dürfen innerhalb des Logistikcontainers regulär über mehrere Seiten umbrechen.
- Die Standardeinstellung „Baustein zusammenhalten“ ist für mehrseitige Tabellen-/Modulbausteine deaktiviert.
- Nur der kompakte Relationskopf aus
  - Relationsnummer und Transportart,
  - Abgang,
  - Pfeil,
  - Ziel
  wird zusammengehalten.
- Die grüne Relationslinie bleibt dadurch beim Relationskopf und kann nicht allein auf der vorherigen Seite stehen.
- Die eigentliche LTL-/FTL-Positionstabelle bleibt frei umbrechbar.
- `autosize="1"` wurde aus den Tagespreis-Tabellen entfernt.
- `page-break-after: avoid` wurde aus den Tagespreis-Tabellen entfernt.
- `simpleTables=true` aktiviert den schnellen mPDF-Tabellenmodus.
- `packTableData=false` verhindert den zeitintensiven Binär-Pack-/Entpackvorgang.
- `shrink_tables_to_fit=1` verhindert unnötige Tabellenverkleinerungen.
- Keine Änderungen unter `vendor/`.

## Neue Renderdiagnose

Jeder PDF-Lauf protokolliert die Renderphasen eindeutig:

```text
PDF render start offer 41; blocks=...; freight=...
PDF mPDF initialized offer 41: ...s
PDF letterhead ready offer 41: ...s
PDF HTML ready offer 41: ...s; html=... bytes; blocks=...; freight=...
PDF WriteHTML segment start: index=...; bytes=...
PDF WriteHTML segment done: index=...; ...s; pages=...
PDF Output start: pages=...
PDF Output done: ...s; bytes=...
```

Falls der Server dennoch abbrechen sollte, zeigt die letzte vorhandene Zeile exakt, ob die Verzögerung beim Briefpapier, beim HTML-Aufbau, in einem bestimmten `WriteHTML`-Segment oder beim finalen PDF-Output entsteht.

## Technik

- Build-ID: `v1434_mpdf_spot_render_loop_fix`
- Keine Datenbankmigration erforderlich
- Kompatibel mit mPDF 8.3.1
- 99 PHP-Dateien syntaktisch geprüft
