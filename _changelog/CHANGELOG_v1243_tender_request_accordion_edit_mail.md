# v1243 – Ausschreibungen: Preisanfragen übersichtlich, bearbeitbar, Mail & Dokumentfreigabe

## Ziel
Preisanfragen im Ausschreibungsmodul sollen übersichtlich als aufklappbare Einträge dargestellt werden. User müssen nachträglich vergessene Details ergänzen können. Der angefragte Ansprechpartner muss eine Mail mit Anfrage-Link und freigegebenen Dokumenten erhalten.

## Änderungen
- Preisanfragen & Chat auf Accordion-/Aufklappdarstellung umgestellt.
- Hauptbalken zeigt die wichtigsten Informationen: Referenz, Art, Status, Ansprechpartner, Frist, Dokumentanzahl, Chatanzahl.
- Details, freigegebene Dokumente, Bearbeitung und Chat werden erst beim Aufklappen angezeigt.
- Neue Bearbeitung direkt je Preisanfrage:
  - Art
  - Status
  - Referenz
  - Ansprechpartner
  - interne Antwortfrist
  - Beschreibung
  - freigegebene Dokumente
  - Mailbenachrichtigung an Ansprechpartner
- Neue Route `/admin/tenders/request-update`.
- Dokumentfreigabe wird beim Erstellen und Bearbeiten der Preisanfrage zuverlässig gespeichert.
- Mail an angefragten Ansprechpartner enthält jetzt:
  - Ausschreibung
  - Kunde
  - Referenz
  - Art
  - Status
  - interne Antwortfrist
  - Beschreibung
  - Liste der freigegebenen Dokumente
  - Bearbeitungslink
- Mailstatus wird nach Erstellung/Aktualisierung im Adminbereich rückgemeldet.

## Build
v1243_tender_request_accordion_edit_mail
