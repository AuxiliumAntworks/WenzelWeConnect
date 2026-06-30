# v550 – PDF-Formatierung wiederhergestellt

## Problem

Nach v549 konnte das PDF zwar wieder geladen werden, aber die ursprünglichen Formatierungen fehlten.

## Ursache

v549 hatte einen automatischen Fallback auf die native PDF-Ausgabe eingebaut.
Diese Native-Ausgabe ist nur ein Notmodus und bildet die mPDF-Formatierungen nicht vollständig ab.

Dadurch gingen u. a. verloren:

- ursprüngliches Layout
- mPDF-HTML/CSS-Formatierung
- moderne Bausteindarstellung
- Briefpapier-/Template-nahe Ausgabe
- Tabellen-/Kontakt-/Blockformatierungen

## Lösung

Die PDF-Route `/admin/offers/pdf` wurde korrigiert:

- mPDF ist wieder die verbindliche Standardausgabe
- Native PDF wird nur noch verwendet, wenn `pdf_engine = native` explizit eingestellt ist
- kein automatischer Fallback auf Native mehr
- Output Buffering bleibt erhalten
- `%PDF`-Prüfung bleibt erhalten
- bei mPDF-Fehler wird eine echte Fehlerseite angezeigt statt ein unformatiertes PDF auszuliefern

## Ergebnis

Die ursprünglichen Formatierungen bleiben erhalten.
Wenn mPDF scheitert, wird der Fehler sichtbar und nicht durch eine unformatierte PDF-Ersatzversion verdeckt.
