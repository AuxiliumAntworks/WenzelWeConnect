# v547 – VIES-Prüfung: doppelte Ergebnisse verhindert

## Problem

Im UID-Prüfprotokoll wurden pro Klick teilweise zwei identische Einträge gespeichert.

## Ursache

Der Button `UID prüfen` hatte zwei Auslöser:

1. ein direktes `onclick` am Button
2. zusätzlich `addEventListener("click", ...)` im JavaScript

Ein Klick konnte dadurch zwei Requests an `/admin/customers/check-vat` auslösen.

## Lösung

### Clientseitig

- Direktes `onclick` am Button entfernt
- Nur noch ein Event-Handler
- Laufzeit-Sperre `window.wenzelCustomerVatCheckRunning` ergänzt
- Doppelklick/Parallelklick wird blockiert

### Serverseitig

Zusätzlicher Duplikat-Schutz in `customer_vat_check_store()`:

Identische UID-Prüfungen desselben Kunden und Users innerhalb von 15 Sekunden werden nicht nochmals gespeichert.

## Hinweis

Bereits vorhandene doppelte Protokolleinträge bleiben aus Nachvollziehbarkeitsgründen erhalten. Neue Prüfungen werden nicht mehr doppelt gespeichert.
