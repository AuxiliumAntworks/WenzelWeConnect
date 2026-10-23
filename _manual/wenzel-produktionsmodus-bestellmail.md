# Wenzel-Produktionsmodus und Bestellbenachrichtigung – 22.10.2026

## Produktiv belegter Befund

Bestellung `ORD-261022-75AB1A`: `public_lead_requests.id=43`, Lead 982, Kunde 22, Mandant 1; ein Transportauftrag, ein Teilauftrag und zwei Dokumentzuordnungen. Der Lead ist nicht gelöscht. Beide PDFs sind im Reiter „Dokumente“ aufgeführt. Der Status `order_received` („Auftrag erhalten“) hat im vorhandenen Statuskatalog `is_closed=1`. Der Filter „Nicht abgeschlossen“ blendete den Lead daher aus. Mit „Abschluss: Alle Leads“ erscheint er produktiv. Kein Status und keine Statusdefinition geändert.

Der interne Versandversuch steht in `lead_mail_log.id=230` mit `failed`: „Externer Mailversand bleibt in der lokalen Testinstallation gesperrt.“ Der Auftrag enthält keine Kunden-E-Mail-Adresse; daher existiert kein Kundenbestätigungsversuch. Die gespeicherte Bestellung und der fehlgeschlagene Mailversand sind getrennte Zustände.

## Wiederherstellung

Die Serverdatei `httpdocs/.env` enthielt `APP_ENV=local`. Das widersprach dem bereits am 30.09.2026 dokumentierten und abgenommenen Wenzel-Produktionsbetrieb; siehe `04-betrieb-und-backup.md`, Abschnitt zum Wenzel-Mailimport, sowie `05-deployment-und-updates.md`, Fortschreibung 30.09.2026.

Auf Grundlage der Nutzeranweisung, dass Wenzel durchgehend funktionieren muss, am 22.10.2026 um 13:14:34 Europe/Vienna ausschließlich diese eine Zeile atomar auf `APP_ENV=production` zurückgesetzt. Dateiinhalt vor Austausch erneut verglichen; Eigentümer, Gruppe und Modus erhalten. Sicherung außerhalb des Webverzeichnisses mit Dateirecht 0600 im Verzeichnis mit 0700:

`../private/wenzel-runtime-restore-20261022T111434Z/env.before`

Keine Mandantenfreigabe, Workflow-Freigabe, Berechtigung oder operative Bestellung geändert. Wenzel war bereits freigegeben; GlobalMind hatte bereits eine getrennte Mailfreigabe bei deaktiviertem WeConnect-Zugang. Diese bestehenden Einstellungen bleiben bestehen. Produktionsmodus ersetzt keine fachlichen oder mandantenbezogenen Freigabeprüfungen. Keine neue Ausnahme von der lokalen Testsperre im Anwendungscode eingebaut.

Die erste Ausführung war an einer technisch nicht abgeschlossenen automatischen Freigabeprüfung (Nutzungslimit) gescheitert und hatte nichts geändert. Nach Nutzeranweisung „weiter“ war derselbe Freigabeweg erfolgreich.

## Prüfung und Grenzen

- Neuer PHP-Prozess lädt `APP_ENV=production`.
- `TenantMailDelivery::prepare()` für Wenzel erfolgreich, Transport `microsoft_graph_system`, vorhandener Wenzel-Absender bestätigt. Keine Nachricht gesendet; die Vorbereitung kann das bestehende Microsoft-Zugriffstoken regulär erneuern.
- Lead 982 nach normalem Neuladen erreichbar; keine Neuanlage, kein Statuswechsel.
- Technische Web-Systemstatusseite verweigert der aktuellen Rollenansicht den Zugriff. Keine Berechtigungsänderung vorgenommen; der Konfigurationsnachweis erfolgte serverseitig.
- Kein neuer Versandtest und keine erneute Zustellung der fehlgeschlagenen Bestellmail. Die Prüfung belegt die korrigierte Laufzeitkonfiguration und erfolgreiche Versandvorbereitung, nicht den Eingang einer Nachricht.

## Schutz vor erneutem Überschreiben

Die lokale Projektdatei `.env` enthält weiterhin `APP_ENV=local`; sie gehört zur lokalen Umgebung. Die SFTP-Konfiguration hatte keinen eigenen Ausschluss dieser Datei. Dies ist ein belegter Übertragungsweg für den fehlerhaften Wert, aber kein Nachweis, wann oder durch wen die Serverdatei überschrieben wurde.

In `.vscode/sftp.json` die bisherigen Standardausschlüsse `.vscode`, `.git`, `.DS_Store` erhalten und `.env`, `.env.*` ergänzt. Alle übrigen Verbindungswerte sowie `uploadOnSave=false` unverändert. Die Änderung wurde zunächst außerhalb des Uploadkontexts vorbereitet, auf unveränderte übrige JSON-Werte geprüft und dann übernommen. Mit dem tatsächlich installierten SFTP-Ignore-Modul geprüft: ENV-Dateien ausgeschlossen, Transportauftrags-PHP und JavaScript weiterhin übertragbar. Ein echter SFTP-Upload war kein Teil dieser Prüfung. Andere Uploadprogramme müssen den gleichen Ausschluss separat erhalten.

Kein Anwendungspaket und keine Migration für diese Korrektur erforderlich. Die SFTP-Konfiguration ist eine lokale Einstellung und nicht auf den Server hochzuladen. Server-ENV künftig nur gezielt administrieren; beim Rückweg keine komplette alte ENV über inzwischen geänderte Einstellungen kopieren. Insbesondere den fehlerhaften Wert `local` nicht als regulären Betriebsrückweg wiederherstellen.

Sicherheits- und Betriebsumfang: Verfügbarkeit des freigegebenen Wenzel-Wegs wiederhergestellt, Geheimnisse nicht ausgegeben, Sicherung außerhalb des Webroots, keine Authentifizierungs- oder Mandantengrenzen umgangen. Dies ist ein technischer Betriebsnachweis, keine pauschale NIS2-Konformitätsaussage.
