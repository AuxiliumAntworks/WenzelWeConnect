# v1190 – Aktuelle Bausteinvorlage im Angebot laden

## Neu

Im Baustein-Editor gibt es jetzt den Button:

- Aktuelle Bausteinvorlage laden

Damit kann ein einzelner Angebotsbaustein aus einem älteren Angebot auf den aktuellen Stand der zentralen Bausteinvorlage gebracht werden.

## Funktion

- lädt Titel, Inhalt und aktuelle `default_data_json` aus der verknüpften Bausteinvorlage
- aktualisiert Editor-Typ und Baustein-Grunddaten
- übernimmt Standard-Seitenumbruch, Textausrichtung und Zusammenhalten-Logik
- aktualisiert Struktur-/Nummerierungsmetadaten, sofern vorhanden
- protokolliert die Aktion im Audit-Log
- führt danach die automatische Angebotsstruktur-/Nummerierungslogik aus

## Schutz

- Button erscheint nur, wenn der Angebotsbaustein mit einer zentralen Bausteinvorlage verknüpft ist
- Aktion hat eine Sicherheitsabfrage, da bestehende Inhalte dieses Bausteins ersetzt werden
- andere Bausteine im Angebot bleiben unverändert

## Geändert

- `public/index.php`
