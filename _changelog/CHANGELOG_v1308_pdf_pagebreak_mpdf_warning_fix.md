# v1308 – PDF-Seitenumbruch mPDF-Warning Fix

## Behoben

- mPDF-Warning `Undefined array key ... vendor/mpdf/mpdf/src/Tag/BlockTag.php` bei PDF-Generierung nach Verwendung der Seitenumbruch-Variable defensiv korrigiert.
- Die Seitenumbruch-Variable wird nicht mehr als leerer `<div class="pagebreak"></div>` gerendert, sondern als nativer mPDF-Tag `<pagebreak />`.
- Seitenumbruch-Platzhalter innerhalb von Editor.js-Absätzen werden sauber in gültige Absätze getrennt.
- Es werden keine rohen `</p>`/`<p>`-Fragmente mehr per Regex in bestehende HTML-Strukturen injiziert.
- Leere Absätze/Blöcke rund um Seitenumbrüche werden vor der mPDF-Ausgabe bereinigt.

## Betroffene Variable

Empfohlen weiterhin:

```text
{{pdf_pagebreak}}
```

Kompatible Aliase bleiben erhalten.

## Technische Prüfung

- `php -l public/index.php`: OK
