# v526 – Angebotsstruktur: Core-Funktionen behoben

Behebt `Call to undefined function offer_structure_rule()` auf Angebotsseiten. Die Strukturregel-Funktionen werden jetzt garantiert vor der Nutzung geladen. Falls die Tabelle `offer_structure_rules` fehlt, werden Default-Regeln verwendet.
