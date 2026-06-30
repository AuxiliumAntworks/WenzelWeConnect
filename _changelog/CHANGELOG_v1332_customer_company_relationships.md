# v1332 – Unternehmensbeziehungen und Konzernstruktur

## Kundenstammdaten

- Neue optionale Zuordnung **„Übergeordnete Gesellschaft / Muttergesellschaft“** in der Kundenanlage und Kundenbearbeitung.
- Die Auswahl erfolgt über eine Livesuche nach Unternehmen, Hauptkundennummer und Ort.
- Gespeichert wird ausschließlich die direkte Muttergesellschaft über `customers.parent_customer_id`.
- Eine bestehende Zuordnung kann direkt im Formular entfernt werden.

## Validierung

- Ein Unternehmen kann nicht sich selbst als Muttergesellschaft erhalten.
- Zyklische Strukturen wie `A → B → A` werden serverseitig verhindert.
- Nicht vorhandene Gesellschaften und bereits fehlerhafte Zyklen werden abgefangen.
- Bei Texteingabe ohne Auswahl aus der Livesuche wird das Speichern im Browser verhindert.

## Kundendetailseite

Auf `/admin/customers/show?id=…` wird ein eigener Bereich **„Unternehmensbeziehungen“** angezeigt:

- Muttergesellschaft und weitere Obergesellschaften
- Schwestergesellschaften
- Tochtergesellschaften
- Enkelgesellschaften und weitere Untergesellschaften
- weitere Gesellschaften aus anderen Konzernzweigen
- vollständige Konzernbaumansicht mit Hervorhebung des aktuellen Unternehmens
- direkte Verlinkung zu allen verbundenen Kundendatensätzen

## Datenbank

- Neue Migration: `_database/migrations/155_customer_company_relationships.sql`
- Neue Spalte: `customers.parent_customer_id`
- Neuer Index: `idx_customers_parent_customer`
- Zusätzlich ist eine idempotente Laufzeitprüfung enthalten, damit die Struktur bei ausreichenden Datenbankrechten automatisch ergänzt wird.
