# v1439 – Lead-Details und allgemeine Folgeleads

## Menü „Mehr“

- Der Menüpunkt **„Stammdaten bearbeiten“** wurde eindeutig in **„Details bearbeiten“** umbenannt.
- Neuer Menüpunkt **„Folgelead erstellen“**.

## Folgeleads

- Jeder Lead kann als Ausgangslead für einen neuen Folgelead verwendet werden.
- Aufruf: Lead-Detail → **Mehr → Folgelead erstellen**.
- Die Lead-Erfassung wird mit folgenden Werten vorbelegt:
  - Unternehmen
  - Ansprechpartner
  - Angebotsbezug
  - verantwortlicher Benutzer
  - Ausgangslead
- Als sinnvolle Voreinstellung wird „Termin“ verwendet; die Leadart kann vor dem Speichern geändert werden.
- Bei Terminen werden Beginn und Ende für den nächsten Tag 09:00–10:00 Uhr vorbelegt.
- Das Unternehmen bleibt verbindlich jenes des Ausgangsleads; der Ansprechpartner kann innerhalb dieses Unternehmens geändert werden.

## Lead-Kette

- Die Detailansicht zeigt im neuen Bereich **„Lead-Kette“**:
  - den Ausgangslead („Entstanden aus“)
  - alle unmittelbar erzeugten Folgeleads
  - Leadart, Status und Lead-ID
- Ausgangslead und Folgelead erhalten automatisch einen nachvollziehbaren Verlaufseintrag.
- Die Verknüpfung ist über `leads.parent_lead_id` abgebildet und unterstützt beliebig viele aufeinanderfolgende Stufen.

## Technik

- bestehende Parent-/Child-Struktur aus v1420 wird auf allgemeine Folgeleads erweitert
- idempotente Migration `180_lead_general_followup_links.sql`
- keine Änderung vorhandener Lead-Datensätze
- Build-ID: `v1439_lead_followup_links`
