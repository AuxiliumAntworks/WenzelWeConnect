# v574 – PDF-Ausgabe Logistikstruktur korrigiert

## Korrektur
- PDF-Renderer für Logistik-Überbausteine auf die kanonische Structure-Unit umgestellt.
- Jeder Logistik-Child wird nun als eigener PDF-Unterpunkt ausgegeben.
- Reihenfolge und Nummerierung entsprechen exakt der Angebotsstruktur.
- `Frachtkosten Spot` wird nicht mehr als eigener Hauptpunkt außerhalb des Logistik-Überbausteins ausgegeben, sondern als regulärer Unterpunkt innerhalb der jeweiligen Logistikgruppe.
- Abschnittstitel verwenden nun den tatsächlichen Bausteintitel des Child-Bausteins statt künstlicher Sammelüberschriften wie nur `Frachtkosten`.

## Betroffene Datei
- `public/index.php`
