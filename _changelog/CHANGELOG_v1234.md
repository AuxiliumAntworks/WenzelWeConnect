# v1234 – Dashboard: Dollarkurs EUR/USD

## Neu
- Dashboard zeigt den tagesaktuellen Dollarkurs EUR/USD als eigene Karte an.
- Anzeige enthält:
  - 1 EUR = USD
  - 1 USD = EUR
  - EZB-Stichtag
  - Zeitpunkt der letzten serverseitigen Einlesung
  - Quelle-Link zur EZB

## Technik
- Quelle: EZB-Referenzkursdatei `eurofxref-daily.xml`.
- Serverseitiges Einlesen mit Cache über bestehende Tabelle `dashboard_fuel_price_cache`.
- Eigener Cache-Key: `ecb_usd_eur_rate`.
- Cache-Laufzeit: 6 Stunden.
- Bei API-/Netzwerkfehler wird der zuletzt gespeicherte Kurs als Fallback angezeigt.
- Superadmin kann den Kurs über `fx_refresh=1` manuell aktualisieren.

## Performance
- Keine externe Anfrage bei jedem Dashboard-Aufruf.
- Bestehende Cache-Infrastruktur wird wiederverwendet, keine neue Tabelle notwendig.
