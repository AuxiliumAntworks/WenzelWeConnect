# v1328 – Fehler 500 bei Kunden-Ansprechpartnern behoben

## Bereich
- `/admin/customer-contacts/`

## Änderungen
- Unternehmensauswahl im Anlageformular von bis zu 2.000 vorab geladenen HTML-Optionen auf serverseitige Livesuche umgestellt.
- Neuer JSON-Endpunkt `/admin/customers/search` mit maximal 20 Treffern je Anfrage.
- Antwortgröße der Ansprechpartner-Seite deutlich reduziert, um ModSecurity-Fehler durch zu große Response-Bodies zu vermeiden.
- `customer_contacts`-Schema wird auf fehlende optionale Spalten geprüft und – soweit Datenbankrechte vorhanden sind – ergänzt.
- Listenabfrage ist gegen ältere Datenbankstände abgesichert.
- SQL-Sortierung verwendet keine doppelt gequoteten Stringliterale mehr.
- Verwaiste Ansprechpartner werden über `LEFT JOIN` weiterhin geladen.
- Speicherung nutzt nur tatsächlich vorhandene Spalten und eindeutige PDO-Platzhalter.
- Technische Fehler erhalten eine eindeutige Fehlerreferenz im UI und im PHP-Error-Log.

Build-ID: `v1328_customer_contacts_500_fix`
