# v507 – Neues Modul: MSSQL-Kontakte auslesen

## Ziel

Kontakte können aus einer externen MSSQL-Datenbank gelesen werden.
Die Zugangsdaten und das Spaltenmapping werden vollständig über `.env` gesteuert.

## Neue Admin-Seite

`/admin/system/mssql-contacts`

Menü:
**Einstellungen → System → MSSQL-Kontakte**

## Funktionen

- MSSQL-Verbindung testen
- Konfiguration anzeigen, ohne Passwort offenzulegen
- Kontakte aus externer Tabelle/View auslesen
- Suche nach Firma, Vorname, Nachname oder E-Mail
- Spaltenmapping über `.env`
- Limit konfigurierbar
- keine Änderung an internen Kunden-/Kontaktstammdaten

## Technische Voraussetzung

Auf dem Server muss die PHP-Erweiterung aktiv sein:

- `pdo_sqlsrv`

## .env Beispiel

```env
MSSQL_CONTACTS_ENABLED=1
MSSQL_CONTACTS_HOST=sql.example.local
MSSQL_CONTACTS_PORT=1433
MSSQL_CONTACTS_DATABASE=ExternalCRM
MSSQL_CONTACTS_USERNAME=wenzel_reader
MSSQL_CONTACTS_PASSWORD=secret
MSSQL_CONTACTS_ENCRYPT=yes
MSSQL_CONTACTS_TRUST_SERVER_CERTIFICATE=yes
MSSQL_CONTACTS_TABLE=dbo.ContactsView

MSSQL_CONTACTS_COL_ID=ContactID
MSSQL_CONTACTS_COL_COMPANY=CompanyName
MSSQL_CONTACTS_COL_SALUTATION=Salutation
MSSQL_CONTACTS_COL_FIRST_NAME=FirstName
MSSQL_CONTACTS_COL_LAST_NAME=LastName
MSSQL_CONTACTS_COL_EMAIL=Email
MSSQL_CONTACTS_COL_PHONE=Phone
MSSQL_CONTACTS_COL_MOBILE=Mobile
MSSQL_CONTACTS_COL_DEPARTMENT=Department
MSSQL_CONTACTS_COL_POSITION=Position
MSSQL_CONTACTS_LIMIT=100
```

## Sicherheitsprinzip

Das Modul liest nur.
Es schreibt keine Kontakte in die interne Datenbank.
