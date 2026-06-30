# v1428 – Angebotsanlage mit Unternehmens- und Ansprechpartner-Livesuche

## Geändert

- `/admin/offers/create/` und `/admin/offers/edit/` erhalten eine serverseitige Livesuche für Unternehmen.
- Suche nach Firmenname, Kundennummer, Ort, PLZ, UID und E-Mail-Adresse.
- Ansprechpartner werden nach Name, Funktion, Abteilung, E-Mail und Telefonnummer durchsucht.
- Wird zuerst ein Unternehmen gewählt, werden dessen Kontakte priorisiert und gefiltert.
- Ein Ansprechpartner kann auch direkt global gesucht werden; das zugehörige Unternehmen wird automatisch übernommen.
- Treffer werden als strukturierte Karten mit Kundennummer, Ort, Funktion und Kontaktkanälen angezeigt.
- Haupt- und Angebotskontakte werden in den Treffern gekennzeichnet.
- Tastatursteuerung mit Pfeiltasten, Enter und Escape.
- Ausgewählte Datensätze werden als klare Auswahlkarten dargestellt und können direkt geöffnet oder entfernt werden.
- Interne Kundennotizen und Standard-Zuständigkeiten bleiben vollständig integriert.
- Der Button „Neuen Ansprechpartner anlegen“ wird erst nach gültiger Unternehmensauswahl freigegeben.

## Performance

- Die Angebotsanlage lädt nicht mehr pauschal bis zu 500 Unternehmen und 1.000 Ansprechpartner in das HTML.
- Beim Seitenaufruf werden nur bereits ausgewählte Datensätze geladen.
- Jede Livesuche liefert maximal 20 strukturierte Treffer.
- CSS und JavaScript liegen als separate, cachefähige Assets vor.

## Sicherheit und Datenkonsistenz

- Serverseitige Prüfung, ob das ausgewählte Unternehmen existiert.
- Serverseitige Prüfung, ob der Ansprechpartner tatsächlich zum ausgewählten Unternehmen gehört.
- Keine Datenbankmigration erforderlich.
