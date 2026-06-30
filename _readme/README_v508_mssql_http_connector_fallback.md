# v508 – MSSQL-Kontakte ohne pdo_sqlsrv über HTTP-Connector

## Ausgangslage

Auf Plesk-Hosting kann `pdo_sqlsrv` oft nicht direkt installiert werden.
Composer kann diese native PHP-Erweiterung nicht installieren.

## Lösung

Das Modul unterstützt jetzt zwei Modi:

1. `sqlsrv`
   - direkte MSSQL-Verbindung über `pdo_sqlsrv`
   - benötigt Server-/Plesk-Erweiterung

2. `http`
   - Kontaktabruf über externen HTTP-/API-Connector
   - benötigt kein `pdo_sqlsrv` auf dem Wenzel-Webserver
   - benötigt nur `curl`

## .env für HTTP-Modus

```env
MSSQL_CONTACTS_ENABLED=1
MSSQL_CONTACTS_MODE=http
MSSQL_CONTACTS_HTTP_URL=https://connector.example.com/contacts.php
MSSQL_CONTACTS_HTTP_TOKEN=secret-token
MSSQL_CONTACTS_LIMIT=100
```

## Erwartetes JSON

Der HTTP-Connector kann entweder direkt ein Array liefern oder:

```json
{
  "contacts": [
    {
      "id": "123",
      "company": "Muster GmbH",
      "salutation": "Herr",
      "first_name": "Max",
      "last_name": "Mustermann",
      "email": "max@example.com",
      "phone": "+43 ...",
      "mobile": "",
      "department": "Einkauf",
      "position": "Leitung"
    }
  ]
}
```

## Hinweis

Die direkte MSSQL-Variante bleibt erhalten.
Wenn `pdo_sqlsrv` fehlt, wird eine klare Meldung angezeigt und auf `MSSQL_CONTACTS_MODE=http` verwiesen.
