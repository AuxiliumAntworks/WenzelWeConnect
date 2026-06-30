# v1057 – Direkte Strukturzuordnung für Bausteine

- Neues Feld `offer_blocks.structure_area_key` als direkte Verbindung zur Angebotsstruktur.
- Auswahl „Strukturzuordnung“ in der Bausteinbearbeitung.
- Anzeige von Struktur, Parent und Fallback-Status in der Bausteinliste.
- Direkte Zuordnung hat Vorrang vor der bisherigen Code-/Gruppen-Erkennung.
- Beim Speichern werden bestehende Angebotsinstanzen dieses Bausteins aktualisiert und neu hierarchisiert/nummeriert.
- Neue Angebotsinstanzen erhalten den Strukturbereich bereits beim Anlegen.
- Fallback-Erkennung bleibt für Altbestände und nicht zugeordnete individuelle Bausteine bestehen.
- Migration 120 belegt zentrale Systembausteine mit eindeutigen Strukturwerten vor.
