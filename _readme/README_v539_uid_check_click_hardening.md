# v539 – UID-Prüfen Button: robuste Klick-Initialisierung

## Problem

Im Browser-Quellcode war weiterhin die alte Script-Version sichtbar. Beim Klick auf **UID prüfen** passierte nichts.

## Lösung

Die UID-Prüfung wurde clientseitig nochmals robuster eingebunden:

- globaler Fallback `window.wenzelCustomerVatCheck`
- zusätzlicher `onclick` direkt am Button
- zusätzlicher `addEventListener` nach DOM-Initialisierung
- sichtbarer Marker `(v539 aktiv)` im Ergebnisbereich
- bessere Fehlerausgabe, falls der Endpoint keine JSON-Antwort liefert

## Kontrolle

Nach Installation muss im UID-Ergebnisbereich stehen:

```text
(v539 aktiv)
```

Wenn dieser Marker nicht sichtbar ist, ist noch ein alter Paketstand/Cache aktiv.
