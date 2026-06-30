# v1432 – mPDF-`mbw`-Warnung bei Tagespreisrelationen behoben

## Anlass

Bei der PDF-Erzeugung wurden unter PHP 8.4 Warnungen aus mPDF protokolliert:

```text
Undefined array key "mbw" in vendor/mpdf/mpdf/src/Mpdf.php
Trying to access array offset on null in vendor/mpdf/mpdf/src/Mpdf.php
```

Die PDF konnte teilweise trotzdem erzeugt werden, das Apache-/Plesk-Fehlerprotokoll wurde jedoch unnötig belastet.

## Ursache

Die Relationsausgabe kombinierte mehrere für mPDF kritische Tabellenmerkmale:

- `border-collapse: collapse`
- zusätzliche Tabellenzeilen mit dynamischem `colspan`
- `page-break-inside: avoid` auf dem gesamten Relationsblock und auf mehreren Tabellen
- internes Skalieren einer Tabelle am Seitenende

Beim Skalieren konnte mPDF bei einzelnen, durch `colspan` erzeugten Zellen unvollständige interne Border-Daten lesen. Der Schlüssel `border_details['mbw']` war dann nicht vorhanden.

## Änderungen

### Mpdf-sichere Relationsstruktur

- Beschreibungen werden nicht mehr in einer zusätzlichen `colspan`-Zeile ausgegeben.
- Beschreibung und Leistungsmerkmale stehen nun gemeinsam in der vorhandenen Spalte **„Leistungsmerkmale“**.
- Der vollständige Relationsblock wird nicht mehr mit `page-break-inside: avoid` fixiert.
- Nur der kompakte Bereich aus Relationskopf und **„Abgang → Ziel“** wird zusammengehalten.
- Die Datenzeilen dürfen regulär auf die Folgeseite umbrechen.
- Der grüne Balken bleibt weiterhin Bestandteil des Relationskopfs und kann nicht allein auf der vorherigen Seite stehen.
- Der Bereich **„Abgang → Ziel“** bleibt durchgehend weiß.

### Eng begrenzter mPDF-Warnschutz

Der vorhandene Warnschutz wurde um genau diese mPDF-Kernwarnung ergänzt:

- `Undefined array key "mbw"` aus `mpdf/mpdf/src/Mpdf.php`
- der unmittelbar folgende Fehler `Trying to access array offset on null`

Andere PHP- oder mPDF-Warnungen werden weiterhin nicht unterdrückt.

Der Schutz umfasst nun sowohl:

- `WriteHTML()`
- `Output()`

Damit werden auch Tabellenberechnungen erfasst, die mPDF erst beim finalen PDF-Output abschließt.

### mPDF-Version

Die Composer-Mindestversion wurde von `^8.2` auf `^8.2.5` angehoben. Diese Version ist die Mindestbasis für den eingesetzten PHP-8.4-Betrieb.

## Technik

- Build-ID: `v1432_mpdf_mbw_table_warning_fix`
- Keine Datenbankmigration erforderlich
- Vendor-Dateien wurden nicht direkt verändert
