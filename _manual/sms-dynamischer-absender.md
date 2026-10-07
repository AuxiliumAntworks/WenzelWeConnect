# SMS: dynamischer Absender – 07.10.2026

Nutzerentscheidung: Absendertyp entweder **Rufnummer** oder **Dynamischer Absender**. Beim dynamischen Absender ist das Absenderfeld optional; bleibt es leer, vergibt der Anbieter den Absender. Die frühere Wahl `WeConnect` und die daraus abgeleitete Pflicht zur Firmenabsender-Freischaltung sind für den jetzt gewünschten dynamischen Betrieb überholt.

## Umsetzung

- Bestehende gespeicherte Typwerte bleiben kompatibel: `international` wird als „Rufnummer“, `alphanumeric` als „Dynamischer Absender“ angezeigt. Keine Schemaänderung oder automatische Umdeutung gespeicherter Nachrichten.
- Rufnummer: weiterhin gültige internationale Nummer erforderlich. Dynamischer Absender: leer oder ausschließlich Leerzeichen ist zulässig und wird als leer gespeichert; bei einem eigenen Namen gelten die bisherigen maximal 11 Buchstaben/Ziffern/Leerzeichen.
- Bei leerem Wert lässt der Client **beide** optionalen API-Parameter `senderAddress` und `senderAddressType` weg. Ein ausdrücklich ausgefüllter Name oder eine Rufnummer wird weiterhin unverändert mit passendem API-Typ übergeben. Dokumentation: https://developer.linkmobility.eu/de/sms-api/rest-api (beide Parameter optional). Kein neuer Runtime-Endpunkt.
- Formularpflicht serverseitig und im Browser passend zum Typ. Typwechsel löscht keinen eingegebenen Wert. Vorhandene `wc-form-grid`-/`wc-field`-Struktur, Header, Navigation und Buttons erhalten; nur beauftragte Typbezeichnungen, Pflichtstatus und erklärende Hilfetexte angepasst. Neues kleines `sms-settings.js` mit Inhalts-Hash in der Asset-URL.
- Token, Versandfreigabe, Testmodus, Rechte, Mandantenbindung, Versionskonflikte und Doppelsendeschutz bleiben wirksam. Kein Test-/Echtversand durch den Agenten.

## Prüfung

Isolierte Arbeitskopie und eigene MariaDB ohne Netzwerk, ausschließlich synthetische Daten. `tests/sms_mariadb_test.php` mit echter `AuditedPDO` und einfachem PDO bestanden: signiertes Speichern/Neuladen beider Typen über Controller, leere Werte und Leerzeichen, Pflichtnummer/ungültige Namen, Token-/Mandantenerhalt, Sysadmin ohne Mitgliedschaft, normaler Benutzer, gesperrter Benutzer, Rollenentzug, veraltete Einstellungen, leere Historie-Absenderwerte und keine Wiederholung. Bestehende SMS-Statusregression bleibt bestanden.

`tests/sms_sender_payload_test.php` prüft die tatsächliche cURL-Nutzlast mit abgefangenen Netzwerkfunktionen: kein Absenderparameter bei leerem dynamischem Wert; explizite Namen/Nummern unverändert; Empfänger/Text/Modus und Transportschutz erhalten. `tests/sms_settings_required_test.js` prüft Startzustand und Typwechsel ohne Wertverlust. `tests/sms_settings_view_test.php` prüft gerendertes HTML beider Typen, Auswahl, Pflichtstatus und Asset-Hash. PHP-/JS-Syntax bestanden.

**Visuelle Nachweisgrenze:** Browserzugriff trotz erneuter Initialisierung nicht verfügbar. Keine visuelle Desktop-/Mobilprüfung oder Prüfung der vollständig initialisierten Formularoberfläche. Automatisierte HTML-/JS-Prüfungen und Serverdateiabgleich ersetzen diese Abnahme nicht. Serververgleich und produktive Einstellung sind inzwischen über den vorhandenen Serverzugang erledigt (siehe nachfolgender Stand).

## Produktiver Stand und noch offene Abnahme

Am 07.10.2026 über den vorhandenen SSH/SFTP-Zugang ausschließlich die fünf Paketdateien gelesen: alle entsprechen dem geprüften Paket, sind also bereits hochgeladen. Der Agent hat keine Serverdatei geschrieben. Das öffentliche `sms-settings.js` mit Inhalts-Hash wurde über HTTPS abgerufen und stimmt ebenfalls überein.

Die Anwendung benötigt PHP 8.5; der erste lesende Versuch mit dem Standard-CLI PHP 8.3 wurde von Composers Plattformprüfung abgewiesen. Anschließend ausschließlich die bereits installierte Plesk-PHP-8.5-Version verwendet, keine Server-/PHP-Konfiguration geändert.

Absender in Mandant 1 über den vorhandenen `SmsAdministration::saveSettings()`-Dienst mit Live-Rechteprüfung, vorher geprüftem Quellstand und erwarteter Revision 6 auf leer gesetzt. Typ bleibt `alphanumeric` (Anzeige „Dynamischer Absender“). Token, Plattform, Echtversandmodus, Freigabe und Segmentlimit unverändert. Normales SMS-Einstellungs-Audit 20, Akteur 15, Revision danach 7. In neuer Serververbindung unabhängig nachgelesen: leerer Absender, dynamischer Typ, Zugang vorhanden. Kein SMS-Versand, keine neue Nachricht, keine Historienreparatur oder Schemaänderung.

Nachweise ohne Zugangsdaten: `sms-dynamischer-absender-servernachweis-20261007.json`. Paketliste: `sms-dynamischer-absender-upload.json`. **Kein weiterer Upload oder Aktivierungsschritt für dieses Paket erforderlich.** Die bereits am 06.10.2026 ausgeführten Statusreparatur-SQLs nicht erneut ausführen.

Offen: visuelle Prüfung Desktop/Mobil (leer/befüllt, beide Typen, Typwechsel und Fehlermeldungen), vollständig initialisiertes Formular bei normalem Neuladen. Browserwerkzeug meldet in dieser Sitzung weiterhin keinen verfügbaren Chrome. Eine Anbieterannahme/Zustellung ist nicht belegt; keine automatische Wiederholung historischer SMS.

Rückweg: gesicherte kompatible Dateien wiederherstellen, keine Datenbankrücknahme. Der alte Client unterstützt den leeren dynamischen Absender nicht korrekt; vor weiterem Versand diesen Fehler wieder korrigieren. Bestehende Nachrichten/Audits bleiben erhalten.

## Nutzerbestätigung vom 07.10.2026

Der Nutzer bestätigt nach der produktiven Korrektur: „Funktioniert“. Der beauftragte dynamische SMS-Absender ist damit aus Nutzersicht funktional bestätigt. Kein weiterer Versand oder Test durch den Agenten. Die Bestätigung ist kein gesonderter Nachweis für sämtliche Desktop-/Mobilzustände oder einen ausgelesenen Zustellbericht.
