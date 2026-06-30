# v1284 – Preisanfragen bearbeitbar

## Umsetzung
- Neue Seite `/admin/offers/price-requests/edit?id=...` zum Bearbeiten bestehender Schnell-/Spot-Preisanfragen.
- Neue Speicherroute `/admin/offers/price-requests/update`.
- Bearbeitbar sind:
  - Kunde und Kunden-Ansprechpartner
  - Anfrageart LTL/FTL
  - Ladedatum von/bis
  - Laufzeit
  - LTL-Relationen inklusive mehrerer Länderbereiche und Positionen
  - FTL-Relationen inklusive Trailerdaten und Optionen
  - Zusatzinformation für die Disposition
  - zugeordnete Disponenten
- Antwort/Preis der Disposition bleibt beim Bearbeiten der Anfrage erhalten.
- Bestehende Sperrlogik wird auch für die Bearbeitung verwendet: Ist ein Datensatz von einem anderen User gesperrt, wird die Bearbeitung blockiert.
- Übersichtskarten der Preisanfragen haben jetzt zusätzlich einen direkten Button „Bearbeiten“.
- Detailseite der Preisanfrage hat einen direkten Button „Bearbeiten“.

## Technische Hinweise
- Neue Hilfsfunktionen für Titelbildung, Edit-Relations aus bestehendem Payload, Update-Speicherung und Lock-State ergänzt.
- Dispatcher-Zuordnungen werden beim Speichern synchronisiert: entfernte Zuordnungen werden gelöscht, neue Zuordnungen werden ergänzt.
- Bestehende Dispo-Antwortfelder `dispatcher_price`, `dispatcher_note`, `status_code`, `responded_by`, `responded_at` werden durch die Anfragebearbeitung nicht überschrieben.

## Prüfungen
- `php -l public/index.php`
- `php -l app/Admin/Layout.php`
- ZIP-Integritätsprüfung
