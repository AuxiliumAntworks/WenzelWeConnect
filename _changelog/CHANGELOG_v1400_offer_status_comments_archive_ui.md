# v1400 – Angebotsstatus, Kommentare und PDF-Originalstände

## Angebotsdetailseite
- Statussteuerung als modernes Status-Cockpit neu aufgebaut.
- Aktueller Status, Bearbeitungssperre, Freigabe, Zustellung und Termine klar getrennt dargestellt.
- Hinweis ergänzt, dass eine Baustein-Sperre den Kundenversand nicht blockiert.
- Erneuter Kundenversand ist bei fachlicher Freigabe sowie beim Status `sent` möglich.

## Kommentare
- Große Kommentarbox aus der Angebotsübersicht entfernt.
- Kompakter Button rechts im Aktionsbereich.
- Kommentare und Notizen öffnen in einem rechten Offcanvas.
- Nach Speichern oder Fehler wird das Offcanvas automatisch wieder geöffnet.

## PDF-Originalstände
- Vollständige Archivliste aus der Angebotsübersicht entfernt.
- Neuer Button mit Anzahl der Archivstände.
- Neue Seite `/admin/offers/pdf-archives?id=...` mit Ereignis, Zeitpunkt, Status, Dateigröße und Prüfsumme.
- Download prüft weiterhin die vollständige SHA-256-Prüfsumme.

## Datenbank
- Keine neue Migration erforderlich.
- Migration 174 aus v1399 bleibt Voraussetzung für das PDF-Archiv.
