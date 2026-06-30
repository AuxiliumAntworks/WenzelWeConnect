# v1396 – Kundenliste: Umsatzspalten, alphabetischer Filter und Adresse

## Geändert

Die Kundenübersicht unter `/admin/customers/` wurde kompakter und eindeutiger aufgebaut.

### Umsatzspalten

- `Umsatz 26` und `Umsatz` sind wieder zwei eigene Spaltenüberschriften.
- In den Tabellenzeilen werden ausschließlich die jeweiligen Beträge angezeigt.
- Die zweistellige Jahreszahl wird weiterhin automatisch aus dem aktuellen Jahr in der Zeitzone `Europe/Vienna` gebildet.
- Jahresumsatz und Gesamtumsatz bleiben zur jeweiligen Umsatzansicht des Kunden verlinkt.

### Alphabetischer Filter

- Das vorangestellte Wort `Index` wurde entfernt.
- `Alle`, A–Z, Ä, Ö, Ü und `#` werden auf Desktop gleichmäßig über die gesamte verfügbare Seitenbreite verteilt.
- Auf kleineren Bildschirmen bleibt der Filter horizontal scrollbar.

### Ortsangabe

- Unter PLZ und Ort wird jetzt die Straße angezeigt.
- Die Straße verwendet dieselbe kleine, dezente Darstellung wie die Kundennummer.

## Technik

- Tabellen-Colspan für zwei Umsatzspalten angepasst.
- Berechtigungsprüfung, Umsatz-Sammelabfrage und Sitzungscache unverändert.
- keine Datenbankmigration erforderlich
