# v491 – Frachtmatrix Empfängerland je Logistikbaustein

## Problem
Bei Angeboten mit mehreren Logistik-Gesamtbausteinen wurde das Empfängerland für Frachtkosten global aus dem ersten Destinationen-Baustein gelesen.

Beispiel:
- Logistikbaustein 1: Empfänger Österreich
- Logistikbaustein 2: Empfänger Deutschland
- Frachtkostenbaustein 2 erkannte fälschlich Österreich.

## Lösung
Das Empfängerland wird jetzt blockbezogen ermittelt:

1. Frachtkostenbaustein sucht seinen zugeordneten Logistik-Gesamtbaustein.
2. Innerhalb dieses Logistik-Gesamtbausteins wird der zugehörige Destinationen-Baustein gelesen.
3. Nur dieses Empfängerland filtert die verfügbaren Frachtmatrizen.

## Betroffene Stellen
- Frachtmatrix-Auswahl im Baustein-Editor
- `/admin/offers/freight/`
- Matrix einfügen/validieren

## Fallback
Falls alte Angebote keine explizite Zuordnung gespeichert haben, fällt das System auf die bisherige globale Logik zurück.
