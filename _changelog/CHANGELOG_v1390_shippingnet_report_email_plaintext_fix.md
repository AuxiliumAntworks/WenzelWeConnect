# v1390 – Shipping.net-Berichtsempfänger als Klartextfeld

## Fehlerbild

Beim Speichern der Einstellungen für den automatischen Shipping.net-Firmenimport wurde ein leeres Editor.js-JSON als E-Mail-Adresse validiert:

`{"time":...,"blocks":[],"version":"2.31.6"}`

## Ursache

Der globale Editor.js-Initializer aktiviert sich standardmäßig für alle Textareas mit der CSS-Klasse `uk-textarea`. Das Feld `report_extra_emails` ist jedoch eine technische Liste von E-Mail-Adressen und darf nicht als Rich-Text-Feld behandelt werden.

## Korrektur

- `report_extra_emails` ist mit `data-editorjs="off"` ausdrücklich vom Editor.js-Initializer ausgenommen.
- Bereits übermittelte oder gespeicherte Editor.js-JSON-Werte werden serverseitig defensiv in Klartext zurückgewandelt.
- Leeres Editor.js-JSON wird als leeres Empfängerfeld behandelt.
- E-Mail-Adressen bleiben weiterhin zeilenweise, mit Komma oder Semikolon erfassbar.
- Ungültige echte E-Mail-Adressen verhindern weiterhin das Speichern.
