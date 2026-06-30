# Changelog v1334 – Adresstyp Niederlassung

## Kundenadressen

- Neuer eigenständiger Adresstyp **Niederlassung** (`branch`).
- Der bestehende Adresstyp **Lager** bleibt getrennt erhalten.
- Die Auswahl steht beim Anlegen und Bearbeiten von Kundenadressen zur Verfügung.
- Auf der Kundendetailseite wird der lesbare Adresstyp angezeigt; bei einer Niederlassung erscheint nicht der technische Wert `branch`.
- Niederlassungen stehen auch in Kundenadress-Livesuchen und in der europaweiten Entfernungsberechnung zur Verfügung.
- Eingehende Adresstypen werden serverseitig gegen die zugelassenen Typen geprüft.

## Datenbank

- Migration: `_database/migrations/156_customer_address_branch_type.sql`.
- Zusätzlich ist eine defensive Laufzeitprüfung enthalten, damit der Typ beim ersten Aufruf der Kundenadressverwaltung automatisch ergänzt werden kann.
