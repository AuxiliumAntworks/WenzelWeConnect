# Externe Integrationen und Datenimporte

## Übersicht

| Integration | Zweck | Voraussetzung |
| --- | --- | --- |
| Microsoft Entra/Graph | Login, Profil, Kalender, Kontakte, Mail lesen/senden | `curl`, OpenSSL, Entra-App, HTTPS-Redirects |
| OneDrive | Offsite-Backup | `rclone`, geschützte Konfiguration |
| MariaDB/MySQL | operative Datenbank | `pdo_mysql` |
| MSSQL | externe Kontakte/Adressabgleich | `pdo_sqlsrv` oder HTTPS-Connector |
| Shipping.net / Translogica | Firmen- und Umsatzimporte | CSV-Dateien, Importprofile, Dateirechte |
| BMD | UID-/Adressimport | Importdateien, Cron, Dateirechte |
| EU-VIES | UID-Prüfung | ausgehendes HTTPS/cURL |
| HMRC | britische VAT-Prüfung | HMRC-App, Client ID/Secret, cURL/OpenSSL |
| OSRM/Nominatim/OSM/Overpass | Routing, Geocoding und Intermodal-Karten | ausgehendes HTTPS/cURL, Browserzugriff für Tiles |
| EZB/BMWET | Kurse und Treibstoffdaten | ausgehendes HTTPS oder manuelle Pflege |

Die verbindliche Liste externer URLs und Auslöser steht in `_docs/externe-quellen.md`.

## MSSQL

Direkter Modus:

- `MSSQL_CONTACTS_MODE=sqlsrv`
- PHP `pdo_sqlsrv`/`sqlsrv`
- Microsoft ODBC Driver
- Netzwerkzugriff auf den SQL Server
- technischer Read-only-Benutzer

HTTP-Modus:

- `MSSQL_CONTACTS_MODE=http`
- `MSSQL_CONTACTS_HTTP_URL`
- starkes `MSSQL_CONTACTS_HTTP_TOKEN`
- `curl`

Diagnose:

```bash
php tools/check-mssql-drivers.php
```

Adminseiten: `/admin/system/mssql-contacts` und für Sysadmins `/admin/system/mssql-drivers`. Zugangsdaten und Feldmapping stehen in `.env`; Muster siehe `_manual/env.example` und `_readme/ENV_MSSQL_CONTACTS_EXAMPLE.env`.

## Umsatzimport Shipping.net/Translogica

Standardpfad ist `import/import_sn`, überschreibbar mit `REVENUE_IMPORT_DIR`. Automatisch erzeugte Unterordner:

- `processing`
- `archive/YYYY/MM`
- `error`

Dateien werden erst nach einem Mindestalter verarbeitet, gegen parallele Läufe gesperrt und per SHA-256 gegen Doppelimport geschützt. Quelle und externe Umsatz-ID sichern Upserts. Unbekannte Strukturen werden nicht still importiert.

Der Umsatz-Cron läuft alle 15 Minuten. Importprofile und Zuordnungen werden im Adminbereich „Umsätze“ verwaltet. Vor Änderung von Profilen einen Testlauf mit kleiner Datei durchführen.

Shipping.net-OrgUnits werden vor Shipments verarbeitet. Automatische Firmenanlage setzt gültige fachliche Bedingungen voraus; VIES-Ausfälle führen zu Bericht/Fehlerablage statt ungeprüfter Anlage.

Angenommene Angebote können auf ihrer Detailseite mit der externen Shipping.net-Auftragsnummer ergänzt werden. Die Angabe liegt in `offers.shippingnet_order_number`, ist unabhängig von der inhaltlichen Angebotssperre pflegbar und erfordert `offers.edit`. Der zugeordnete Disponent wird aus der bestehenden Rollen-Zuordnung `offer_contact_assignments` angezeigt. Migration `303_offer_shippingnet_order_number.sql` ergänzt das Datenfeld samt Suchindex.

## BMD-/Adressimport

Der BMD-Import verwendet standardmäßig `import/import_adressen` beziehungsweise bestehende kompatible Pfade. Der PHP-/CLI-Benutzer benötigt Lese-, Schreib- und Verschieberechte. Status und Datenqualität sind im Systembereich sichtbar. Der Cron läuft alle fünf Minuten und verarbeitet nur anstehende Arbeit.

## VIES und HMRC

EU-UIDs werden über VIES geprüft. Ergebnisse und Abweichungen werden gespeichert beziehungsweise gecacht. Technische Nichterreichbarkeit ist nicht gleichbedeutend mit ungültiger UID.

Für GB kann HMRC unter `/admin/settings/monthly-vat-check` aktiviert werden. Client Secret und Access Token werden AES-256-GCM-verschlüsselt gespeichert. Sandbox und Produktion nicht verwechseln. Die manuelle Testfunktion vor Aktivierung der Monatsprüfung verwenden.

## Routing und Karten

Standardmäßig werden öffentliche OSRM-/Nominatim-/OpenStreetMap-/Overpass-Dienste verwendet. Für stabilen größeren Produktionsbetrieb sind eigene oder vertraglich abgesicherte Endpunkte vorzuziehen. Konfigurationsschlüssel:

- `ROUTE_OSRM_BASE_URL` beziehungsweise `OSRM_BASE_URL`
- `ROUTE_NOMINATIM_EMAIL`
- zusätzliche fachliche Einstellungen in `offer_settings`

Nominatim-Nutzungsregeln, User-Agent/Contact und Rate Limits beachten. Caches liegen in der Datenbank beziehungsweise unter `storage/generated`.

## Neue Integration aufnehmen

Vor Aktivierung klären:

- Datenverantwortung und Auftragsverarbeitung
- Authentisierung, minimale Rechte und Secret-Rotation
- Netzwerkziele, Timeouts, Retry/Backoff und Rate Limits
- Protokollierung ohne Geheimnisse
- Verhalten bei Nichterreichbarkeit
- Backup-/Restore-Relevanz
- Eintrag in `_docs/externe-quellen.md`, `_manual/` und `CHANGELOG.md`


## Empfänger des externen Formulars

Unter **Einstellungen → Maileinstellungen → Externes Formular → Empfänger-Adresse bearbeiten** lässt sich die interne Benachrichtigungsadresse pflegen. Der Link führt zu **Mailvorlagen → Externes Formular**. Erforderlich ist die Berechtigung `settings.mail`.

In „Empfänger-Adresse des Formulars“ eine einzelne gültige E-Mail-Adresse eintragen und **Vorlagen speichern** wählen. Neue Anfragen und Aufträge aus dem öffentlichen Formular werden an diese Adresse gesendet. Die Kundenbestätigung geht weiterhin an die im Formular angegebene Kundenadresse. Ungültige Adressen verhindern das Speichern; die eingegebenen Formularwerte bleiben zur Korrektur sichtbar.

Die bestehende Einstellung `public_request_internal_to` in `offer_settings` wird weiterverwendet. Ein leeres Feld verwendet wie bisher die fixe Reply-To-Adresse (`offer_mail_reply_to_email`), ersatzweise die technische Absenderadresse (`offer_mail_from_email`). Es ist keine Datenbankmigration erforderlich. Der bestehende Systemmail-Transport bleibt maßgeblich; den Versandstatus im Lead-Mailprotokoll prüfen.
