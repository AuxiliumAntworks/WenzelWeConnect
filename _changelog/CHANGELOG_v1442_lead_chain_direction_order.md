# v1442 – Richtung und Position der Lead-Kette korrigiert

## Änderung

Die visuelle Reihenfolge der Lead-Verknüpfung wurde korrigiert:

1. **Folgeleads** stehen oberhalb und zeigen mit dem Pfeil nach oben.
2. Der **aktuelle Lead** wird als mittlere Orientierung sichtbar markiert.
3. Der **vorige Lead** steht unterhalb und zeigt mit dem Pfeil nach unten.

## Zuordnungsdialog

Auch der Dialog „Lead-Kette bearbeiten“ folgt nun derselben Logik:

- „Bestehenden Folgelead auswählen“ steht zuerst und verwendet `arrow-up`.
- „Vorigen Lead auswählen“ steht danach und verwendet `arrow-down`.
- Auf mobilen Geräten erscheinen die Bereiche dadurch ebenfalls in der korrekten vertikalen Reihenfolge.

## Technik

- Keine Änderung an der Parent-/Child-Verknüpfungslogik.
- Keine Datenbankmigration erforderlich.
- Neue versionierte CSS-/JavaScript-Assets zur sicheren Cache-Aktualisierung.

Build-ID: `v1442_lead_chain_direction_order`
