# v1311 – PDF-Seitenumbruch: Text vor Umbruch bleibt erhalten

## Behoben

Beim manuellen PDF-Seitenumbruch konnte Text unmittelbar vor dem Umbruch fehlen oder der Zeilen-/Seitenumbruch unsauber wirken.

## Ursache

Der Seitenumbruch wurde in v1310 bereits segmentiert, aber intern weiterhin über `<pagebreak />` bzw. zu aggressive Regex-Normalisierung verarbeitet. In Grenzfällen – insbesondere innerhalb von Editor.js-Absätzen mit `<br>` rund um den Platzhalter – konnte Nachbarinhalt vor dem Umbruch zu stark bereinigt werden.

## Umsetzung

- Seitenumbrüche werden intern jetzt als neutraler Marker `<!--WENZEL_PDF_PAGEBREAK-->` geführt.
- mPDF bekommt keine `<pagebreak />`-Tags mehr in HTML-Blöcken.
- Der Marker wird erst unmittelbar vor dem Rendering in echte `$mpdf->AddPage()`-Aufrufe umgesetzt.
- Text vor `{{pdf_pagebreak}}` bleibt im vorherigen Segment erhalten.
- Text nach `{{pdf_pagebreak}}` beginnt im nächsten Segment.
- Regex-Bereinigung rund um `<br>` wurde entschärft, damit keine Nachbartexte konsumiert werden.

## Betroffene Variable

Empfohlen weiterhin:

```text
{{pdf_pagebreak}}
```

Kompatible Schreibweisen bleiben erhalten.

## Prüfung

- `php -l public/index.php`: OK
- ZIP-Integritätsprüfung: OK
