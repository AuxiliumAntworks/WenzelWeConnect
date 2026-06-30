# v546 – Speichern und weiter robust abgesichert

## Problem

`Speichern und weiter` blieb im selben Baustein, z. B.:

```text
/admin/offers/block-edit/?offer_id=6&id=197&saved=1
```

## Ursache

Die Verarbeitung war zu stark vom Buttonwert `save_action=save_next` abhängig.
Zusätzlich konnte die Next-Ermittlung über reine SQL-Sortierung an der sichtbaren Struktur vorbeilaufen.

## Lösung

- Hidden-Feld `w_save_action` im Block-Editor ergänzt
- Button `Speichern und weiter` setzt zusätzlich `save_next=1`
- POST-Erkennung akzeptiert:
  - `save_action=save_next`
  - `save_next=1`
  - `w_save_action=save_next`
- Next-Ermittlung nutzt zuerst die sichtbare Struktur-Unit-Reihenfolge
- Fallback auf Sortierreihenfolge bleibt erhalten
- Redirect enthält `previous_id` zur Diagnose

## Erwartung

Nach Klick auf `Speichern und weiter` muss die URL auf eine andere Baustein-ID wechseln:

```text
.../block-edit/?offer_id=6&id=<nächste_id>&saved=1&from_previous=1&previous_id=197
```
