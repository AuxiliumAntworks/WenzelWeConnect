# Dokument-Detailseite: Freigabe und Verlauf rechts, Vorschau unter Dokumentdaten (26.11.2026)

## Auftrag und Entscheidungen (Nutzer, 26.11.2026)
- Gilt für alle Mandanten (gemeinsame Ansicht `app/Views/documents/show.php`, Wenzel- und Mandantenweg).
- Linke Spalte: Dokumentdaten und darunter die Vorschau des Dokuments.
- Rechte Spalte in dieser Reihenfolge: Freigabe & Versand, Interne Freigabe, Downloads, Verlauf.
- Vorschau: Anschreiben und hochgeladene PDFs als eingebettete PDF-Ansicht, Bilder als Bild. Bei anderen Dateitypen (Office, ZIP, Text, E-Mail) erscheint „Für diesen Dateityp ist keine Vorschau verfügbar.“ mit dem Button „Herunterladen“.
- Die Vorschau erscheint nur mit Download-Recht, wie „PDF öffnen“ und „Herunterladen“.

## Umsetzung
- Inhalte, Formulare, Aktionen und Rechte der Bereiche sind unverändert, sie wurden nur verschoben.
- Die Vorschau nutzt die bestehenden Routen `/system/documents/pdf` bzw. `/system/documents/download` mit `disposition=inline` und wird mit `loading="lazy"` geladen. Der interne Abruf wird nicht als Download protokolliert, protokolliert wird nur der öffentliche Kundenlink.
- Neue Stildatei `public/assets/admin/document-preview.css` (Höhe min(80vh, 1100 px), mobil 70vh) mit Inhaltsversion.
- Performance: Anschreiben werden für die Vorschau bei jedem Seitenaufruf als PDF erzeugt, wie beim Klick auf „PDF öffnen“.

## Prüfung (lokal)
- HTTP-Test `tests/tenant_customer_document_completion_http_test.py`: 127 Prüfungen grün. Neu geprüft: Vorschau unter den Dokumentdaten, Reihenfolge der rechten Spalte, keine Vorschau ohne Download-Recht.
- Sichtprüfung bei 1440 und 390 px: kein seitlicher Überlauf, Reihenfolge stimmt, mobil Dokumentdaten → Vorschau → rechte Spalte. Der Testbrowser zeigt den PDF-Inhalt nicht an (dunkle Fläche). Die PDF-Darstellung im echten Browser ist noch nicht geprüft. Nachweise: `_manual/nachweise/dokument-detail-layout-20261126/`.
