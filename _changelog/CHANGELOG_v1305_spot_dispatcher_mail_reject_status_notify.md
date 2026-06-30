# v1305 – Tagespreis-Preisanfrage: Disponenten-Mail, Ablehnen, Statusbenachrichtigung

## Mail an Disponenten überarbeitet

- HTML-Mail für Tagespreis-Preisanfragen neu strukturiert.
- Ruhiger Kopfbereich mit Anfrageart und Nummer.
- Klare Faktenbox für Kunde, Angebot und Ersteller.
- Transportdaten mit Relationen und Positionen übersichtlich dargestellt.
- Zusatzinformation der Anfrage wird als eigener Hinweisblock ausgegeben.
- Primärer Button „Preisanfrage bearbeiten“.
- Zweiter Button „Anfrage ablehnen“.

## Anfrage ablehnen ohne Bearbeitungsmaske

- Neuer Status `rejected` / „Abgelehnt“.
- Neue Route: `/admin/offers/price-requests/reject?id=...`.
- GET zeigt eine Bestätigungsseite, kein Einstieg in die Bearbeitungsmaske.
- POST setzt die Preisanfrage auf „Abgelehnt“.
- Detailseite enthält zusätzlich einen direkten Button „Anfrage ablehnen“.
- Ablehnung wird im Audit-Log protokolliert.

## Statusänderungen an Absender melden

- Bei Statuswechsel wird der Ersteller/Absender der Preisanfrage automatisch per Mail informiert.
- Benachrichtigung erfolgt bei Änderungen über:
  - Bearbeitungsseite
  - Antwort-/Preisantwort-Panel
  - Ablehnen-Funktion
- Mail enthält alten Status, neuen Status, Kunde, Preisantwort, Hinweis/Antwort und Direktlink zur Preisanfrage.

## Technische Hinweise

- Statusliste um `rejected` ergänzt.
- Neue Hilfsfunktionen für E-Mail-Layout und Statusbenachrichtigungen.
- Statusmails werden defensiv versendet: Fehler beim Mailversand blockieren die Statusänderung nicht.
