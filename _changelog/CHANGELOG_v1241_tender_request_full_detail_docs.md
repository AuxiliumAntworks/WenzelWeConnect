# v1241 – Ausschreibungen: Preisanfragen vollständig anzeigen

## Problem
Im Bereich „Preisanfragen & Chat“ wurde nur die Kurzbeschreibung der Anfrage angezeigt. Für den Innendienst war nicht sichtbar, welche Dokumente für die jeweilige Preisanfrage freigegeben wurden.

## Umsetzung
- Preisanfragekarten in der Ausschreibungsdetailseite erweitert.
- Anzeige je Preisanfrage ergänzt um:
  - Art
  - Status
  - Ansprechpartner inkl. E-Mail
  - interne Antwortfrist
  - Erstelldatum
  - Ersteller
  - Anzahl Chatnachrichten
  - Anzahl freigegebener Dokumente
- Neuer Abschnitt „Freigegebene Dokumente für diese Anfrage“.
- Freigegebene Dokumente werden mit Bereich, Dateigröße, Datum, Notiz und Download-Button angezeigt.
- Leerer Zustand: Hinweis, wenn keine Dokumente für die Anfrage freigegeben wurden.
- Dokumente werden performant einmal gesammelt je Ausschreibung geladen und je Anfrage gruppiert.

## Betroffene Dateien
- `public/index.php`

## Build-ID
- `v1241_tender_request_full_detail_docs`
