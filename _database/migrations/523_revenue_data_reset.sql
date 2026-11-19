-- 523_revenue_data_reset.sql
-- Nutzerauftrag 19.11.2026: „Alle zugeordneten Umsätze in WeConnect löschen“.
-- Nutzerentscheidungen 19.11.2026: alle Umsatzbuchungen löschen (zugeordnete und nicht zugeordnete),
-- gesamter Bestand ohne Mandanteneinschränkung, die bisherigen Importläufe mitlöschen.
-- Ausdrücklich NICHT gelöscht: customer_external_ids (Shipping.net-/Translogica-/CAS-Nummern), da diese
-- auch Kundenliste, Kundensuche, Shipping.net-Entscheidungen und den Translogica-Abgleich versorgen.
-- Importprofile (revenue_import_profiles) bleiben unverändert.
-- Produktivstand 19.11.2026 (lesend geprüft): revenue_facts 44.286 Zeilen (Shipping.net 10.490,
-- Translogica 33.796; davon 10.874 einem Kunden zugeordnet), revenue_import_files 3 Zeilen,
-- revenue_import_errors 0 Zeilen. Archivierte CSV-Dateien unter import/ bleiben unberührt.
-- Auswirkung auf Bestandsdaten: leert revenue_facts, revenue_import_errors und revenue_import_files.
-- Sicherung vor der Ausführung: WeConnect-Sicherungen/20261119-umsatzdaten-loeschen (außerhalb des Projektordners).
-- Reihenfolge wegen fk_revenue_fact_import (ON DELETE RESTRICT): erst Buchungen, dann Fehler, dann Läufe.
-- Wiederholbar: ein zweiter Lauf findet keine Zeilen mehr und ändert nichts. Kein DDL.
DELETE FROM revenue_facts;
DELETE FROM revenue_import_errors;
DELETE FROM revenue_import_files;
