# v549 – PDF-Route abgesichert

## Problem

Aufruf:

```text
/admin/offers/pdf/?id=7
```

Browsermeldung:

```text
Fehler beim Laden des PDF-Dokuments.
```

## Wahrscheinliche Ursache

Der Browser erhält bei einer PDF-Route kein sauberes PDF-Binary, sondern z. B.:

- PHP-Warning/Notice vor dem PDF
- HTML-Fehlerseite mit PDF-Header
- mPDF-Fehler durch HTML/Inhalt/Template
- beschädigter PDF-Stream ohne `%PDF`-Signatur

## Lösung

Die Route `/admin/offers/pdf` wurde robust abgesichert:

- PDF wird zuerst in Output Buffer gerendert
- Vor-Ausgaben/Warnungen werden abgefangen und geloggt
- PDF wird nur ausgeliefert, wenn es mit `%PDF` beginnt
- Header werden vor Ausgabe bereinigt
- mPDF bleibt bevorzugt
- wenn mPDF scheitert, erfolgt automatischer Fallback auf native PDF-Ausgabe
- wenn auch Native scheitert, wird eine echte HTML-Fehlerseite angezeigt statt ein beschädigtes PDF auszuliefern

## Neue Funktion

```php
wenzel_pdf_stream_clean()
```

Diese Funktion stellt sicher, dass nur saubere PDF-Binaries mit korrekten Headern ausgeliefert werden.
