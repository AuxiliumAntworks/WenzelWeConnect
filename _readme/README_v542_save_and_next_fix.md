# v542 – Block-Editor: Speichern und weiter repariert

## Problem

Auf der Seite:

```text
/admin/offers/block-edit/
```

funktionierte der Button **Speichern und weiter** nicht.

## Ursache

Der Button sendete korrekt:

```text
save_action=save_next
```

Im Code wurde danach aber die Funktion

```php
offer_structure_next_block_id()
```

aufgerufen, die im Paket nicht definiert war.

## Lösung

Die Funktion `offer_structure_next_block_id()` wurde ergänzt.

Sie arbeitet strukturkonform:

1. Angebotsstruktur aktualisieren
2. sichtbare Struktur-Units laden
3. aktuelle Baustein-ID finden
4. nächste Baustein-ID ermitteln
5. auf den nächsten Baustein weiterleiten

## Verhalten

- Wenn ein nächster Baustein existiert: Weiterleitung zu dessen Bearbeitungsseite
- Wenn kein nächster Baustein existiert: Zur Angebotsübersicht mit `last_block=1`
