# v412 – Ansprechpartner Fehler 500 behoben

## Fehlerbild
- `/admin/settings/contacts` konnte mit HTTP 500 abbrechen, wenn die neue Ansprechpartner-Struktur nur teilweise in der Datenbank vorhanden war.
- Ursache: Die Ansprechpartnerliste jointe `wenzel_contact_areas` / `wenzel_contact_roles` und `wenzel_contacts.area_id` / `role_id` hart, obwohl Migrationen in bestehenden Installationen teilweise noch nicht vollständig angewendet sein können.

## Änderung
- Ansprechpartnerverwaltung prüft Tabellen und Spalten vor dem SQL-Aufbau.
- Joins auf Abteilungen/Rollen werden nur verwendet, wenn Tabelle und Spalte existieren.
- Fallback-Ausgabe bleibt funktionsfähig, auch wenn die Strukturmigration noch nicht komplett ausgeführt wurde.
- PHP-Syntaxprüfung erfolgreich.
