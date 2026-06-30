# v1440 – Bestehende Leads nachträglich verknüpfen

## Lead-Kette bearbeiten

Auf der Lead-Detailseite können bestehende Leads nun nachträglich in beide Richtungen verknüpft werden:

- **Vorigen Lead auswählen:** Der aktuelle Lead wird zum Folgelead eines bereits vorhandenen Leads.
- **Bestehenden Folgelead auswählen:** Ein vorhandener Lead wird dem aktuellen Lead nachgelagert.
- Vorhandene Parent-/Child-Verknüpfungen können einzeln gelöst werden.
- Bereits anderweitig zugeordnete Folgeleads können nach Bestätigung in die aktuelle Kette umgehängt werden.

## Livesuche

- serverseitige Suche nach Lead-ID, Betreff, Leadart, Status und verantwortlichem Benutzer
- Suche ausschließlich innerhalb desselben Unternehmens
- Darstellung von Leadart, Status, Datum, Verantwortlichem und Lead-ID
- bereits bestehende Verknüpfungen und notwendige Umhängungen werden sichtbar gekennzeichnet
- Tastaturbedienung mit Pfeiltasten, Enter und Escape

## Datenintegrität

- Selbstverknüpfungen sind ausgeschlossen.
- Kreisverknüpfungen über mehrere Ebenen werden sowohl in der Suche als auch serverseitig verhindert.
- Ausgangslead und Folgelead müssen demselben Unternehmen zugeordnet sein.
- Änderungen werden in beiden betroffenen Leads als Verlaufseintrag dokumentiert.
- Audit-Ereignis `lead.relation.updated` beziehungsweise `lead.relation.update_failed`.
- Keine Datenbankmigration erforderlich; verwendet die vorhandene Spalte `leads.parent_lead_id`.

## Oberfläche

- Menüpunkt **„Lead-Verknüpfung bearbeiten“** unter „Mehr“
- Bearbeiten-Button direkt in der Karte „Lead-Kette“
- Aktionen „Neuen Folgelead erstellen“ und „Bestehenden Lead verknüpfen“ klar getrennt
- direkte Löseaktion neben dem vorigen Lead und jedem Folgelead

Build-ID: `v1440_lead_existing_links`
