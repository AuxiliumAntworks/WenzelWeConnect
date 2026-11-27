-- Migration 541: Abfahrten der Intermodal-Relationen mehrzeilig (Editor.js)
-- Nutzerauftrag 25.11.2026 (_manual/intermodal-moegliche-relationen-pdf.md): „Abfahrten“ in
-- Einstellungen → Intermodal-Umschlagplätze → Relationen mit Zeilenumbruch; Nutzerentscheidung Editor.js mit
-- Angebotstext-Variablen. Editor.js speichert JSON, das über die bisherigen 190 Zeichen hinausgeht.
-- Zweck: Spalte departures von VARCHAR(190) auf TEXT erweitern.
-- Auswirkung auf Bestandsdaten: keine; vorhandene Texte bleiben unverändert erhalten (werden weiterhin als
-- einzeiliger Text angezeigt, bis die Relation bearbeitet wird). Wiederholbar (MODIFY auf denselben Typ).
SET @wc_relation_departures_lock_wait=@@SESSION.lock_wait_timeout;
SET SESSION lock_wait_timeout=5;

ALTER TABLE offer_intermodal_terminal_relations MODIFY COLUMN departures TEXT NOT NULL DEFAULT '';

SET SESSION lock_wait_timeout=@wc_relation_departures_lock_wait;
