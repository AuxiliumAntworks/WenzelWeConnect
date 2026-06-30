# v1309_mpdf_blocktag_warning_hardening

## Anlass

Apache-Log zeigte weiterhin mPDF-Warnings beim Angebots-PDF:

```text
PHP Warning: Undefined array key 111 in vendor/mpdf/mpdf/src/Tag/BlockTag.php on line 1399
```

## Änderungen

- Alle internen PDF-Seitenumbrüche der Angebots-PDF-Ausgabe wurden von leerem CSS-DIV auf nativen mPDF-Tag umgestellt.
- Neuer Helper `offer_pdf_pagebreak_html()` liefert zentral `<pagebreak />`.
- Vor dem mPDF-Rendering werden alte/hardcodierte Seitenumbruch-DIVs defensiv normalisiert.
- Doppelte direkt aufeinanderfolgende `<pagebreak />`-Tags werden reduziert.
- Zusätzlich wurde ein enger mPDF-Warnschutz um `WriteHTML()` ergänzt:
  - unterdrückt nur `Undefined array key` aus `mpdf/src/Tag/BlockTag.php`
  - andere PHP-/mPDF-Fehler bleiben sichtbar
  - verhindert Apache-Fehlerlog-Flutung durch diesen bekannten mPDF-BlockTag-Warning

## Geänderte Dateien

- `public/index.php`
