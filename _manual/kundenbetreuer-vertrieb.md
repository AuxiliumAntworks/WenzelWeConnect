# Angebots-PDF: Kundenbetreuer unter „Vertrieb“ (12.11.2026)

## Auftrag und Entscheidungen
- Anlass: Angebot 686. Michael Pink stand im PDF als Kundenbetreuer unter „Lagerlogistik“. Grund: Die Bereichsleitung ist in diesem Angebot im PDF ausgeschaltet (`contact_pdf_roles_json` `"area_lead":0`). Damit wurde er nur als Kundenbetreuer gedruckt, unter dem Bereich aus seinen Stammdaten (Lagerlogistik).
- Nutzerauftrag: „Der Außendienst ist immer dem Vertrieb zuzuordnen in der PDF Ausgabe.“
- Entscheidungen 12.11.2026:
  - Verwendet wird der gepflegte Bereich mit dem Namen „Vertrieb“ (`wenzel_contact_areas`, aktiv). Er liefert Überschrift und Sortierung. Fehlt er, ist er inaktiv oder umbenannt, gilt wie bisher der Stammdatenbereich der Person.
  - Die Regel gilt nur für Personen, die als Kundenbetreuer angedruckt werden. Wer als Bereichsleitung erscheint, bleibt unter den aus den Disponenten abgeleiteten Bereichen.
  - Sie gilt für alle Angebote im Wenzel- und Mandantenpfad, sobald ein PDF neu erzeugt wird. Archivierte und versendete PDFs bleiben unverändert.
  - Die zunächst angefragte Bereichsauswahl mit Mehrfachauswahl je Person ist damit erledigt.

## Umsetzung
- Neu ist `App\Services\OfferContactSalesArea`. Sie ermittelt den Bereich „Vertrieb“ einmal je Verbindung und Request und setzt Bereich und Sortierung der Kundenbetreuer-Zeilen.
- `OfferContactAssignmentService::personsForPdf()` wendet die Regel auf die PDF-Kontaktzeilen an. Das gilt für den Wenzel-Renderer und für die Erfassung des Mandanten-PDF-Stands.
- Mandanten-PDF: `TenantOfferPdfParties` erfasst den Bereich im Stand (`parties.sales_area`). `TenantOfferPdfPersons` wendet ihn ohne Live-Abfrage an. Stände ohne diesen Schlüssel werden wie bisher ausgegeben.
- Keine Änderung an Layout, Beschriftungen, Formularen, Rechten oder Daten. Die Kundenbetreuer-Gruppe steht wegen der Sortierung des Bereichs „Vertrieb“ (5) im Kontaktbaustein vorn.

## Prüfung (lokal)
- `tests/offer_contact_sales_area_test.php`: Gruppierung, Vorrang der Bereichsleitung, Rückfall, Mandanten-PDF aus erfasstem Stand ohne Live-Abfragen, ungültige Erfassung.
- `tests/offer_contact_sales_area_mariadb_test.php`: echter Abfrageweg auf der isolierten MariaDB. Gemessen auf AuditedPDO: genau eine zusätzliche Abfrage je Request (14 statt 13 Statements beim ersten Aufbau, danach 13).
- Beide Tests schlagen ohne die Änderung fehl.
- Regression: 130 Kontakt-/Mandanten-PDF-Tests mit identischem Ergebnis wie im Ausgangsstand. 35 davon sind bereits im Ausgangsstand rot, Ursache ist der gemeinsame Test-Bootstrap („Page/font settings differ“).
- Sichtprüfung PDF vorher/nachher mit synthetischen Daten: `_manual/nachweise/kundenbetreuer-vertrieb-20261112/`.

## Offen
- Die Erfassung des Mandanten-PDF-Stands (`TenantOfferPdfParties::capture`) ist durch keinen grünen Bestandstest abgedeckt. Die neue Ermittlung fängt Fehler ab und liefert dann den bisherigen Stand.
- Upload durch den Nutzer und produktive Sichtprüfung am PDF von Angebot 686.
