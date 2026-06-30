# v442 – Fix Vorlagenverwaltung

## Behoben
- Ungültige verschachtelte Formulare in `/admin/settings/block-templates` entfernt.
- Bestehende Vorlagenliste löst beim Bearbeiten/Speichern keine falschen POST-Daten mehr aus.
- Löschen erfolgt sauber über die jeweils geöffnete Vorlage; die Liste enthält nur noch die Bearbeiten-Aktion.
- Speichern der Baustein-Auswahl bleibt stabil, auch wenn mehrere Vorlagen vorhanden sind.

## Ursache
In der Vorlagenliste lagen eigene Lösch-Formulare innerhalb des großen Speicherformulars. Das ist ungültiges HTML und führt browserabhängig dazu, dass beim Speichern falsche IDs, Actions oder Checkbox-Zustände übertragen werden.
