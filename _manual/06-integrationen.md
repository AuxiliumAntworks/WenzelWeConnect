# Externe Integrationen und Datenimporte

## Übersicht

| Integration | Zweck | Voraussetzung |
| --- | --- | --- |
| Microsoft Entra/Graph | Login, Profil, Kalender, Kontakte, Mail lesen/senden | `curl`, OpenSSL, Entra-App, HTTPS-Redirects |
| OneDrive | Offsite-Backup | `rclone`, geschützte Konfiguration |
| MariaDB/MySQL | operative Datenbank | `pdo_mysql` |
| MSSQL | externe Kontakte/Adressabgleich | `pdo_sqlsrv` oder HTTPS-Connector |
| Shipping.net | Unabhängiger Unternehmensabgleich; neuer Umsatzimport wartet auf Format | Adress-CSV, Zuordnungen, Dateirechte |
| BMD | UID-/Adressimport | Importdateien, Cron, Dateirechte |
| EU-VIES | UID-Prüfung | ausgehendes HTTPS/cURL |
| HMRC | britische VAT-Prüfung | HMRC-App, Client ID/Secret, cURL/OpenSSL |
| OSRM/Nominatim/OSM/Overpass | Routing, Geocoding und Intermodal-Karten | ausgehendes HTTPS/cURL, Browserzugriff für Tiles |
| EZB/BMWET | Kurse und Treibstoffdaten | ausgehendes HTTPS oder manuelle Pflege |

Die verbindliche Liste externer URLs und Auslöser steht in `_docs/externe-quellen.md`.

## Angebotsfreigabebenachrichtigungen im Mandantenmodus

Freigabeanforderungen und die endgültige Freigabe erzeugen ihren Benachrichtigungsauftrag atomar mit dem fachlichen Workflow. Der externe Transport beginnt erst nach dem Commit. Anforderungen gehen an die ausdrücklich im Angebot gewählten, aktuell berechtigten Prüfer. „Freigabe erteilt“ geht an den Anforderer und die aktuellen Außendienstzuordnungen des Angebots; identische E-Mail-Adressen werden je Ereignis nur einmal angeschrieben.

Absender, Reply-To, Archiv-BCC und Transport werden ausschließlich über `TenantMailDelivery` aus `tenant_mail_settings` des Angebotsmandanten aufgelöst. Es gibt keinen Rückfall auf globale SMTP-, PHP-Mail- oder Microsoft-Einstellungen. Die Nachricht enthält einen kanonischen Freigabelink aus der gespeicherten Einstiegsdomain des Mandanten. Fehlt Domain oder Mailkonfiguration, wird der Auftrag als Fehler nachgewiesen; die bereits abgeschlossene Freigabe bleibt erhalten.

Diese Mandantenstrecke erzeugt derzeit bewusst schlichte Textnachrichten und verwendet keine globalen HTML-Vorlagen, weil diese noch nicht mandantenbezogen gepflegt werden. Vor dem Versand werden Benutzerstatus, Mitgliedschaft, persönliche Präferenz und aktuelles Angebotsrecht erneut geprüft. `sending` und `uncertain` werden wegen eines möglicherweise bereits angenommenen Transports nicht automatisch wiederholt. Betrieb und Worker sind in Kapitel 04 beschrieben.

## Außendienstinformation nach bestätigtem Angebotsversand

Der Mandantenablauf für den PDF-Kundenversand verwendet weder den globalen `OfferSalesNotificationService` noch den globalen `LeadOfferMailEventService`. Nach bestätigter Transportannahme werden ein mandantengebundener Lead-Eintrag und dauerhafte Informationsaufträge für aktuelle Angebots-Außendienstzuordnungen atomar mit Versandstatus, Archiv und Audit gespeichert. Der Lead-Eintrag löst keine globale Kalender- oder Aktivitätssynchronisierung aus.

Die interne Information wird erst nach dem Commit über `TenantMailDelivery` und damit ausschließlich mit Absender, Reply-To, Archiv-BCC und Transport aus `tenant_mail_settings` versendet. Sie enthält den kanonischen Angebotslink der gespeicherten Mandantendomain. Globale SMTP-/Microsoft-Fallbacks und globale HTML-Vorlagen werden nicht verwendet. Die schlichte Textnachricht bleibt bis zur fachlichen Freigabe mandanteneigener HTML-Mailvorlagen verbindlich. Ungewisse Transporte werden nicht automatisch wiederholt.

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

## Shipping.net-Unternehmen und Umsätze

Der alte gemeinsame OrgUnits-/Umsatzimport samt Translogica-Importzweig und Profilverwaltung wurde entfernt. Der neue Unternehmensabgleich arbeitet ausschließlich im Ordner `import/import_sn/adresses`, mit eigener Vorschau, Zuordnungsoberfläche, Sperre, Archivierung und stündlichem Cron. Einrichtung und Datenregeln: [Kapitel 21](21-shippingnet-unternehmen.md).

Der neue Umsatzimport ist unabhängig davon vorgesehen, aber mangels Umsatz-Musterdatei noch nicht implementiert. Die gelieferte Adressdatei definiert kein Umsatzformat. Offene Datenanforderungen: [Kapitel 22](22-shippingnet-umsaetze.md). Alte Umsatz-Cronaufgaben beim Deployment deaktivieren. Bestehende Auswertungen lesen weiterhin gespeicherte Daten; Importprofile werden nicht mehr ausgeführt.

Angenommene Angebote können auf ihrer Detailseite mit der externen Shipping.net-Auftragsnummer ergänzt werden. Die Angabe liegt in `offers.shippingnet_order_number`, ist unabhängig von der inhaltlichen Angebotssperre pflegbar und erfordert `offers.edit`. Der zugeordnete Disponent wird aus der bestehenden Rollen-Zuordnung `offer_contact_assignments` angezeigt. Migration `303_offer_shippingnet_order_number.sql` ergänzt das Datenfeld samt Suchindex.

## BMD-/Adressimport

Der BMD-Import verwendet standardmäßig `import/import_adressen` beziehungsweise bestehende kompatible Pfade. Der PHP-/CLI-Benutzer benötigt Lese-, Schreib- und Verschieberechte. Status und Datenqualität sind im Systembereich sichtbar. Der Cron läuft alle fünf Minuten und verarbeitet nur anstehende Arbeit.

## VIES und HMRC

EU-UIDs werden über VIES geprüft. Ergebnisse und Abweichungen werden gespeichert beziehungsweise gecacht. Technische Nichterreichbarkeit ist nicht gleichbedeutend mit ungültiger UID.

Für GB kann HMRC unter `/admin/settings/monthly-vat-check` aktiviert werden. Client Secret und Access Token werden AES-256-GCM-verschlüsselt gespeichert. Sandbox und Produktion nicht verwechseln. Die manuelle Testfunktion vor Aktivierung der Monatsprüfung verwenden.

Auf derselben Seite können Superadmins unter **Länder-Blacklist** festlegen, welche Länder von den Monatsprüfungen ausgeschlossen werden. Die Auswahl ist alphabetisch, enthält Unternehmenszahlen je UID-Land und bietet „Nicht-EU-Länder auswählen“ sowie „Auswahl aufheben“. Maßgeblich ist das UID-Präfix (EL/GR und UK/GB werden zusammengeführt), ersatzweise das Unternehmensland; XI bleibt separat. Die Schnellwahl umfasst auch GB und XI, beide können einzeln wieder freigegeben werden. Die Einteilung basiert auf der [EU-Mitgliederliste](https://european-union.europa.eu/principles-countries-history/eu-countries_en), Stand 15.09.2026, und ist unabhängig von der Liste der Registerdienste. Sie wird lokal vorgehalten; kein zusätzlicher Abruf zur Laufzeit.

Die gespeicherte JSON-Einstellung `monthly_vat_check_excluded_countries` gilt für Cron, manuell gestartete Monatsläufe und technische Wiederholungen. Ausgeschlossene Unternehmen erhalten keine neue Prüfung und keinen künstlichen Fehlerstatus. Bestehende Ergebnisse bleiben bestehen. Fortschritt eines laufenden Prüflaufs zählt vorhandene Ergebnisse plus noch erlaubte Kandidaten; vollständig ausgeschlossene neue Läufe enden mit null Prüfungen. Änderungen gelten ab dem nächsten Verarbeitungsschritt. Gezielte Einzelprüfungen am Kunden und der HMRC-Verbindungstest werden durch diese Monatslauf-Blacklist nicht gesperrt. Ohne gespeicherte Auswahl bleibt das bisherige Verhalten erhalten.

Unter **Unternehmensauswahl → Nur aktive Unternehmen prüfen** lässt sich die Sammelprüfung zusätzlich auf den Kundenstatus `active` beschränken. Standardmäßig ist der Schalter aus; eingeschaltet werden inaktive, gesperrte, archivierte und nicht eindeutig aktive Unternehmen übersprungen. Die Einstellung `monthly_vat_check_active_only` gilt für alle Prüfpläne, manuelle Gesamtprüfungen und technische Wiederholungen, zusätzlich zur Länderwahl und Blacklist. Auch die Unternehmenszahlen der Länderliste berücksichtigen die gespeicherte Auswahl. UID-lose Unternehmen bleiben wie bisher ausgeschlossen.

Änderungen gelten nach dem Speichern auch für die nächsten Verarbeitungsschritte laufender Prüfläufe; eine bereits gestartete Registeranfrage kann noch abgeschlossen werden. Bereits gespeicherte Ergebnisse werden nicht gelöscht, abgeschlossene Läufe nicht erneut geöffnet. Die Fortschrittszahl laufender Prüfungen besteht weiterhin aus vorhandenen Ergebnissen plus noch zulässigen Kandidaten. Gezielte Einzelprüfungen am Kunden und der HMRC-Verbindungstest bleiben möglich. Alte offene Einstellungsformulare ohne das neue Feld verändern den Schalter nicht.


## Routing und Karten

**Automatische Abschnittssuche:** `IntermodalRouteProposalService` verwendet zuerst passende aktive funktionale/geprüfte Abschnitte (der aktuelle Bearbeitungsdatensatz ist ausgeschlossen), dann durch `IntermodalCatalogRouteService` verknüpfte Ketten und vollständige lokale Vorlagen. Ketten verwenden dieselben Terminal-IDs und physisch zusammenfallende Gleisenden (höchstens 1 m Rundungsabweichung). Erst bei Bedarf folgen Bahn-Router und Overpass mit einem gemeinsamen Budget von 10 Sekunden einschließlich Netzgraph; der optionale Router erhält bei automatischer Suche höchstens 4 Sekunden. Einzelne Vergleichsabfragen bleiben ebenfalls innerhalb von 10 Sekunden, der Browser beendet jede Variante nach 13 Sekunden und bietet Abbrechen an. Erfolge aller externen Varianten werden 24 Stunden unter `storage/generated/intermodal-maps/proposals` gecacht; Fehler werden 120 Sekunden gespeichert. Ein nicht blockierender Dateilock verhindert parallele identische Anfragen. Der Ordner muss für PHP beschreibbar sein, sonst entfallen Cache und Parallelitätsschutz. Neue Terminalpositionen oder Änderungen an Router/Profil/Overpass-URL verwenden andere Schlüssel. Aktuelle Katalogentscheidungen werden immer vor dem automatischen Cache geprüft. Erfolgscaches können bei Bedarf gelöscht werden; aktive `.lock`-Dateien nicht während einer Ermittlung entfernen.

Overpass erhält ausdrücklich `[maxsize:67108864]` (64 MiB serverseitige Speichergrenze). Ohne diese Angabe beträgt die Ressourcenanforderung standardmäßig 512 MiB, was bei hoher Auslastung eine HTTP-504-Abweisung begünstigen kann. Das ist getrennt von der lokalen maximalen HTTP-Antwortgröße von 8 MiB und dem PHP-Speicherlimit. Antworten mit einem Overpass-`remark` gelten auch bei HTTP 200 als unvollständig und werden verworfen; vorhandene lokale Vorlagen bleiben nutzbar. Die neue Wola–Poznań-Vorlage benötigt keine externe Abfrage. Deklarierte `terminal_positions` in einer Vorlage binden die bekannten Terminalkoordinaten an gemeinsame tatsächliche Gleisenden; höchstens 1 m Rundungstoleranz für die Erkennung, weiterhin höchstens 3 km Abstand zum Gleis.

Der Bahn-Router muss das OSRM-v1-GeoJSON-Format unterstützen. Angefordert werden vollständige LineStrings und maximal 3.000 m Suchradius je Terminal (`radiuses=3000;3000`). Die Netzsuche projiziert Terminalpositionen auf vorhandene Gleiskanten und berücksichtigt nahe parallele, durchgehend verbundene Gleise. Anschlussgleise im Terminalumkreis werden mit der Hauptnetzabfrage geladen. Tatsächliche Gleisenden bleiben erhalten; kein gerader Terminal-Zubringer. Die Antwort enthält Originalposition, verwendete Gleisposition und Abstand je Terminal. Ab 20 m wird die Annäherung sichtbar markiert. Dieselbe 3-km-Grenze gilt beim Speichern und Zusammensetzen funktionaler/geprüfter Abschnitte. Ein geometrisch vollständiger Vorschlag bestätigt nicht den betrieblich gefahrenen Zuglauf.

Standardmäßig werden öffentliche OSRM-/Nominatim-/OpenStreetMap-/Overpass-Dienste verwendet. Für stabilen größeren Produktionsbetrieb sind eigene oder vertraglich abgesicherte Endpunkte vorzuziehen. Konfigurationsschlüssel:

- `ROUTE_OSRM_BASE_URL` beziehungsweise `OSRM_BASE_URL`
- `ROUTE_NOMINATIM_EMAIL`
- `intermodal_osrm_base_url`, `intermodal_tile_url` (Straßenrouting/Kacheln der Intermodal-Karte)
- zusätzliche fachliche Einstellungen in `offer_settings`

**Kartendienste der Streckenverwaltung** – editierbar unter **Einstellungen → Intermodal → Kartendienste** (keine SQL nötig); Feld leer = Vorgabe:

- `intermodal_overpass_url` (Vorgabe `https://overpass-api.de/api/interpreter`) für die Bahnnetz-Suche. Der öffentliche Server begrenzt die Rate stark (HTTP 429/504); für zuverlässigen Betrieb auf einen Mirror (`https://overpass.kumi.systems/api/interpreter`, `https://overpass.private.coffee/api/interpreter`) oder eine eigene Overpass-Instanz zeigen lassen
- `intermodal_railway_overlay_url` (Vorgabe `https://tiles.openrailwaymap.org/standard/{z}/{x}/{y}.png`, Platzhalter `{z}/{x}/{y}` erforderlich) für das OpenRailwayMap-Schienennetz-Overlay; kommerzielle Nutzung erfordert einen eigenen Kachelserver
- `intermodal_rail_router_url` (Vorgabe **leer** = Bahn-Router aus) und `intermodal_rail_router_profile` (Vorgabe `train`): optionaler OSRM-kompatibler Bahn-Router hinter „Verlauf über Bahn-Router laden“. Ohne Wert entfällt die Schaltfläche und die Streckenermittlung läuft über das OpenStreetMap-/OpenRailwayMap-Schienennetz (Overpass). Nur eine eigene OSRM-Rail-/OpenRailRouting-Instanz eintragen (`signal.eu.org` ist zu unzuverlässig)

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

Unter **Einstellungen → Maileinstellungen → Externes Formular → Empfänger-Adressen bearbeiten** lassen sich die internen Benachrichtigungsadressen getrennt pflegen. Der Link führt zu **Mailvorlagen → Externes Formular**. Erforderlich ist die Berechtigung `settings.mail`.

- **Empfänger-Adresse für Anfragen**: erhält neue Anfragen (`request`).
- **Empfänger-Adresse für Bestellungen**: erhält neue Bestellungen (`order`), einschließlich Bestellungen über den Kundenzugang.

Je Feld eine einzelne gültige E-Mail-Adresse eintragen und **Vorlagen speichern** wählen. Die Kundenbestätigung geht weiterhin an die im Formular angegebene Kundenadresse. Ungültige Adressen verhindern sämtliche Schreibzugriffe des Formulars; die eingegebenen Werte bleiben zur Korrektur sichtbar. Die Fehlermeldung nennt Anfragen oder Bestellungen.

Gespeichert werden `public_request_request_internal_to` und `public_request_order_internal_to` in `offer_settings`. Bleibt ein Feld leer, verwendet diese Formularart die bisherige gemeinsame Einstellung `public_request_internal_to`, danach die fixe Reply-To-Adresse (`offer_mail_reply_to_email`), danach die technische Absenderadresse (`offer_mail_from_email`, zuletzt deren bisheriger Standard). Die Adresse der anderen Formularart wird nicht als Rückfall verwendet. Die bisherige gemeinsame Einstellung bleibt für Bestandsinstallationen erhalten; für die getrennte Zustellung beide neuen Felder pflegen.

Es ist keine Datenbankmigration erforderlich. Der bestehende Systemmail-Transport bleibt maßgeblich; den Versandstatus im Lead-Mailprotokoll prüfen.

## Gemeinsamer Mailversand nach Paket 09 (07.09.2026)

`MailDeliveryService` bereitet Text-, PDF- und Anhangsnachrichten auf und verwendet `MailTransportFactory` / `MailTransport`. `MailMessage` enthält Empfänger und Inhalt; `MailMimeBuilder` übernimmt MIME einschließlich UTF-8 und Inline-CIDs. `PhpMailTransport`, `SmtpMailTransport` und `GraphMailTransport` führen den ausgewählten Versand aus. SMTP verwendet eine getrennte `SmtpConnection`; Graph die gemeinsame HTTP-Grenze aus dem [Microsoft-Kapitel](03-microsoft-365.md).

Die bisherigen Transportwerte, Einstellungen und Absender-/Reply-To-Regeln bleiben gültig. Ein ausdrücklich gewählter Microsoft-Absender verwendet weiterhin Graph. Versandfehler werden zum aufrufenden Ablauf zurückgegeben; sie lösen keinen automatischen Wechsel des Versandwegs aus. BCC bleibt im SMTP-Umschlag und entfällt aus der übertragenen MIME-Kopfzeile; PHP mail erhält BCC als Header, Graph als Empfängerliste. Der SMTP-Ablauf dedupliziert To/CC/BCC gemeinsam, behandelt TLS/Antwortcodes und schließt die Verbindung auch bei Fehlern. Der Verbindungstest prüft den Handshake ohne Nachricht.

Vorlagen verwenden getrennte Daten-, Aufbereitungs- und Darstellungsdienste. Angebots-/Signaturvorlagen mit Editor.js ersetzen Platzhalter strukturell; Firmennamen mit Anführungszeichen, Entities, Umlaute und mehrzeilige Signaturen bleiben darstellbar. Die getrennten Empfänger-Einstellungen für Anfragen und Bestellungen samt Rückfallregeln bleiben wirksam.

Sieben neue Kommunikationstests, die vorhandenen Versandregressionen und die vollständige Suite (310 Dateien) bestehen. SMTP, Graph und PHP mail wurden ausschließlich mit kontrollierten Adaptern geprüft; keine echte Mail wurde versendet. Keine neue Migration, Einstellung, Runtime-URL oder produktive Auslieferung. Zum Deployment neue Dienste/Renderer und alle umgestellten Aufrufer einschließlich `public/index.php` zusammen ausliefern; bei Rücknahme den gesamten Codebestand dieses Pakets gemeinsam zurücksetzen. Daten- und Tokenformate benötigen dafür keine Rückmigration.


## Freigabe und Angebotsversand nach Paketen 11–12 (07.09.2026)

Freigabeanforderungen berücksichtigen aktive Ansprechpartner und deduplizieren Mehrfachauswahlen. Im Modus „Alle“ müssen alle gewählten Personen zustimmen; im Modus „1 von X“ reicht eine Zustimmung. Abgeschlossene Entscheidungen werden nicht erneut ausgeführt. Die bestehende Superadmin-Freigabe und der Übergang historischer Einzelzuordnungen bleiben erhalten. Beim Öffnen eines gesperrten Angebots zur Bearbeitung werden Status und bisherige Freigaben gemeinsam in einer Transaktion zurückgesetzt. Entscheidung, Archiv und Benachrichtigung sind technisch getrennt; ein Mail-/Archivfehler hebt die erfolgte Entscheidung nicht auf.

PDF-, Link- und interner Versand verwenden weiter dieselben Zugriffsrechte, Absender-/Postfachauswahl, Reply-To-, CC-/BCC-Regeln und Vorlagen. Kundenversand benötigt eine Freigabe beziehungsweise einen bereits freigegebenen/gesendeten Status; interner Versand setzt keinen Kundenversandstatus und erzeugt keine Außendienstinformation. Der Hauptversand hat genau einen Transportversuch. Nach erfolgreicher Übergabe wird zuerst der Hauptversand protokolliert; Benutzerkopie und Außendienstinformation erhalten eigene Protokolle.

Im Mandantenmodus verwendet **Intern senden** den aktuellen `TenantMailDelivery`-Transport und ausschließlich die Einstellungen des aktiven Mandanten. Zulässig sind aktive Mitglieder dieses Mandanten, die das konkrete PDF öffnen dürfen. Freie Empfänger, globaler Mail-/Microsoft-Fallback und die globale Einstellung für eine zusätzliche Benutzerkopie greifen in diesem Weg nicht; der Benutzer kann sich bei ausreichendem Zugriff selbst als Empfänger wählen. Das angehängte PDF wird aus dem erneut geprüften Angebotsstand erzeugt. Ein ungewisser Transport wird nicht automatisch wiederholt, sondern über den vorhandenen Scope `offers.delivery.reconcile` begründet geklärt.

Fehler beim Archivieren, Erzeugen eines Mail-Leads oder bei der Benutzerkopie senden die Kundenmail nicht nochmals. Eine Kopierfehlermeldung steht in deren eigenem Protokoll. Archivfehler behalten ihren bisherigen Hinweis; zusätzliche Protokoll-/Verarbeitungsfehler werden in der Angebotsansicht angezeigt und im Serverprotokoll erfasst. Bei fehlendem Versandprotokoll vor erneutem Senden den tatsächlichen Versand im gewählten Postfach beziehungsweise Mailserver prüfen. PDF-Mails archivieren die tatsächlich gesendeten Bytes; Linkmails erzeugen weiterhin einen PDF-Archivstand, haben aber keinen Dateianhang in ihrem Versandprotokoll.

`OfferSourceMailStorageService` legt importierte Originalmails weiterhin unter `storage/offer_mail_originals/JJJJ/MM/<Angebots-ID>/` ab. Verzeichnisrechte bleiben 0770 bei Neuanlage; der PHP-Prozess benötigt Schreibrechte. Eindeutige Dateinamen und exklusives Anlegen verhindern Überschreiben. MIME-Inhalt, SHA-256 und Unveränderlichkeitskennzeichen bleiben erhalten. Scheitert der Dokumenteintrag, wird nur die neue Datei entfernt. Dokument-IDs werden aus der gespeicherten Dateizuordnung ermittelt und bleiben unabhängig von Audit-Inserts.

Sieben neue Tests prüfen Signaturen/Writeback, Freigaben/Status, Benachrichtigungen, drei Versandarten, Fehlerfolgen, Originaldateien und HTTP-Zugriff. Die vollständige Suite umfasst 317 erfolgreiche Testdateien. Lokal mit SQLite und kontrollierten Adaptern geprüft; kein Live-MySQL-/Microsoft-Test, echter Mailversand oder Deployment. Keine neue Migration, Konfiguration oder Runtime-URL. Bestehende Portal-, Reminder-, Lead- und allgemeine Einstellungshilfen sind Grenzen der folgenden Pakete. Neue Klassen, Views und sämtliche Aufrufer gemeinsam ausliefern.
