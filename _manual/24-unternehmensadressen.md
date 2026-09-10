# Unternehmensadressen verwalten

## Zusatzadresse löschen

Die Aktion **Adresse löschen** steht mit der Berechtigung `customers.edit` an drei Stellen zur Verfügung:

- Unternehmen → Adressen → jeweilige Zusatzadresse
- Zentrale Adressverwaltung unter `/admin/customer-addresses`
- Bearbeitung einer bestehenden Adresse

Nach Bestätigung wird eine nicht verwendete Zusatzadresse dauerhaft entfernt. Die Hauptadresse aus dem Unternehmensstamm wird darüber nicht gelöscht. Ein abgebrochener Bestätigungsdialog führt keine Aktion aus. Die Löschung erfolgt ausschließlich per POST mit CSRF-Prüfung und kontrolliert die Zugehörigkeit der Adresse zum angegebenen Unternehmen serverseitig.

## Verknüpfte Adressen

Verweise aus Angeboten, Ansprechpartnern, Leads, Routen, Kundenzugängen, externen Systemzuordnungen oder Import-/Buchungshistorie verhindern die Löschung. Die Rückmeldung nennt den betroffenen Bereich. Auch inaktive Zuordnungen werden geschützt. Fremdschlüssel mit `ON DELETE SET NULL` oder `CASCADE` dürfen keine historischen Bezüge unbemerkt entfernen. Zusätzlich werden ältere Adressverweise ohne Fremdschlüssel erkannt, insbesondere die Abhol-/Lieferadressen in `customer_request_access_tokens` und Adressen in `customer_routes`.

Vor einer erneuten Löschung die genannten Verknüpfungen fachlich prüfen und gegebenenfalls über ihre jeweilige Verwaltung korrigieren. Historische Adressen mit weiterhin benötigten Verweisen bleiben erhalten. Die Löschfunktion verschiebt keine Zuordnung auf die Unternehmenshauptadresse und verändert keine Umsatzdaten.

## Betrieb und Nachvollziehbarkeit

Die Funktion verwendet die bestehende Datenbankstruktur; es ist keine Migration erforderlich. Die Referenzprüfung liest Metadaten aus `information_schema.COLUMNS` und `information_schema.KEY_COLUMN_USAGE`. Fehler während der Prüfung führen zum Abbruch, nicht zu einer ungeprüften Löschung. Änderungen laufen in einer Transaktion; technische Fehler gehen an den bestehenden globalen Fehlermonitor.

Erfolgreiche Löschungen werden als `customer.address_deleted` mit dem vorherigen Adressstand im bestehenden Änderungsprotokoll erfasst. Es gibt für diese Funktion keinen Papierkorb. Auf Produktionsdaten wurden bei der Entwicklung keine Löschungen ausgeführt.
