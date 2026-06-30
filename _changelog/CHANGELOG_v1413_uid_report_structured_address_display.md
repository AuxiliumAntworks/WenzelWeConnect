# v1413 – UID-Prüfbericht: strukturierte Adressdarstellung

- Hauptadresse und VIES-Adresse werden im Prüfbericht strukturiert in Straße, PLZ/Ort und Land dargestellt.
- Einzeilige Alt-Snapshots werden für die Anzeige sicher anhand des Länder- und PLZ-Formats aufgeteilt.
- Häufige kompakte Schreibweisen wie `Str.16` und `Objekt63` werden lesbar als `Str. 16` und `Objekt 63` ausgegeben.
- Abweichungsstatus und Übereinstimmungswert stehen getrennt von der Adressüberschrift.
- Neue UID-Prüfungen speichern den Hauptadress-Snapshot bereits mehrzeilig.
- Keine Datenbankmigration erforderlich.
