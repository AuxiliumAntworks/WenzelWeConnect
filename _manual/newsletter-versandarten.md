# Newsletter-Versandarten und eigene Firmenvorstellungen

> **Hinweis 26.11.2026:** Vorbereitung und Aktivierung erfolgen jetzt über Migration 561 (`newsletter-mandantenmodus.md`). Die Befehle `--prepare`/`--activate` unten sind abgelöst; das Werkzeug zeigt nur noch den Stand an.

Stand 06.10.2026: lokal geprüft; Paket für Nutzerupload. Noch nicht hochgeladen, aktiviert oder im Zielsystem abgenommen.

## Verhalten

Nur aktive globale Sysadmins verwalten unter `/system/settings/newsletter-types` die Versandarten eines Mandanten. Auswahl: Firmenvorstellung, Newsletter klassisch, Newsletter kompakt, Info-Mail. Änderungen werden mit Akteur, vorherigem/nachherigem Wert und Revisionsprüfung protokolliert. Superadmin ist dafür nicht ausreichend. Rollenansicht und Impersonation sind in dieser Verwaltung gesperrt.

Die Vorbereitung setzt ausschließlich fehlende Richtlinien: Wenzel erhält alle vier Versandarten, Global Mind nur Firmenvorstellungen. Bereits konfigurierte Mandantenwerte bleiben erhalten. Andere unkonfigurierte Mandanten erhalten keine Versandarten. Aktive globale Sysadmins behalten gemäß Projektvorgabe Vollzugriff; technische Betriebsfreigaben gelten auch für sie.

Für normale Global-Mind-Benutzer heißt der Bereich „Firmenvorstellungen“. Allgemeine Kampagnen, Info-Mails, Newsletter-Designs und Empfängerlisten werden nicht angeboten. Direkte Aufrufe, manipulierte Formulare und Queue-Verarbeitung prüfen dieselben erlaubten Versandarten. Ein Entzug hält noch nicht übergebene Sendungen zurück; bereits übergebene E-Mails lassen sich nicht zurückrufen.

Vorlagen, Kampagnen, Bilder, zentrale Anhänge, Kategorien, Einstellungen, Abmeldungen und Versanddaten sind mandantenbezogen. Historische Datensätze ohne Newsletter-Mandanten-ID bleiben unveränderlich Wenzel zugeordnet. Historische Inhalte werden nicht kopiert oder neu aufgebaut. Vorlagennamen dürfen in verschiedenen Mandanten gleich sein.

Global Mind verwendet ausschließlich sein eigenes Mailprofil, seine Signatur, seine Domain und gegebenenfalls freigegebene eigene Microsoft-Verbindungen. Wenzel-Kontakte und globale Wenzel-Vorlagen dienen dabei nicht als Ersatz. Die bestätigte Sysadmin-Ausnahme für eigene Microsoft-Verbindungen bleibt erhalten. Fehlende eigene Inhalte/Absender müssen im jeweiligen Mandanten eingerichtet werden. Dieses Paket erfindet keine Global-Mind-Firmenbeschreibung und importiert keine Wenzel-Inhalte.

Der bisherige Wenzel-Versand und seine Oberfläche bleiben erhalten. Das Stundenlimit bleibt für die gemeinsame Versandinfrastruktur global. Der Worker bindet jede Kampagne an Mandant, tatsächlichen Versandakteur und gegebenenfalls dessen Rollenansicht. Rechte und technische Mailfreigaben werden erneut geprüft. Die bestehende verzögerte Lead-Benachrichtigung verwendet für eigene Firmenvorstellungen die Kundenverantwortung und den Mailweg des jeweiligen Mandanten.

## Upload und Vorbereitung

Der Upload erfolgt mit Control–Option–U für die gesamte Git-Änderungsliste, bei jedem Lauf erneut bis zum Commit. `newsletter-versandarten-upload.json` ist ein ergänzender Paket-/Integritätsnachweis und begrenzt diesen Upload nicht. Zusammengehörige Dateien vollständig bereitstellen; neue Abhängigkeiten müssen vor der Aktivierung vorhanden sein. Das normale Projektverzeichnis enthält die Übergabe, der Nutzer startet den Upload.

1. Aktuellen Serverstand und Datenbank sichern. Lokale/parallele Änderungen erhalten. Dateien vollständig als zusammengehöriges Paket bereitstellen. Laufende PHP-Anfragen des vorherigen Dateistands vor Aktivierung auslaufen lassen; bei OPcache den normalen Deployment-Prozess verwenden. Kein Abmelden offener Sitzungen und keine allgemeine Schreibsperre erforderlich.
2. Voraussetzungen: bestehendes Newsletter-Schema einschließlich Kategorien/Terminierung, Mandantenbasis, explizite Lead-Mandantenzuordnung, gemeinsames Kundenmodell und aktueller Sysadmin-Zugriff. Eigene Mailprofile/Freigaben siehe [Mandanten-Maileinstellungen](42-mandanten-maileinstellungen.md). Das Paket schaltet die technisch gesperrte Global-Mind-Domain nicht frei.
3. Im Projektverzeichnis des Servers zunächst `php tools/tenant-newsletter-rollout.php` zur lesenden Bestandsanzeige ausführen.
4. `php tools/tenant-newsletter-rollout.php --prepare --actor=SYSADMIN_ID --confirm=PREPARE_TENANT_NEWSLETTER_V1` ausführen; `SYSADMIN_ID` durch die tatsächliche aktive globale Sysadmin-ID ersetzen. Das Werkzeug prüft die Dateihashes vor jeder Änderung. Es legt fünf zusätzliche Tabellen sowie nullable Eigentümerspalten, Queue-Akteursfelder und mandantenbezogene Namensindizes an. Die neue Verarbeitung bleibt zunächst ausgeschaltet.
5. Die Vorbereitung ist wiederholbar und fortsetzbar. MariaDB-Metadatensperren warten höchstens fünf Sekunden; ein abgebrochener DDL-Schritt kann nach Ende konkurrierender Transaktionen erneut ausgeführt werden. Neue Indizes können auf großen Tabellen Zeit und I/O beanspruchen. Synthetische Tests belegen Wiederholbarkeit, keine produktive Laufzeitgarantie. Keine historischen Newsletter, Empfänger oder Leads werden umgeschrieben.

Das vollständige Schema einschließlich der bisherigen Spalten-/Indexänderungen liegt jetzt in `_database/migrations/384_tenant_newsletter_policy.sql` und wird regulär über `tools/migrate.php` ausgeführt und protokolliert. `--prepare` bleibt für die anschließende Bestandsbindung erforderlich und führt dasselbe wiederholbare SQL kompatibel erneut aus. Die Migration allein bindet oder aktiviert keinen Bestand. Keine Mandanten-, Postfach-, Domain- oder Mailfreigaben werden automatisch aktiviert.

## Aktivierung und Abnahme

Nach vollständigem Upload, Vorbereitung und Prüfung der Voraussetzungen:

`php tools/tenant-newsletter-rollout.php --activate --actor=SYSADMIN_ID --confirm=ACTIVATE_TENANT_NEWSLETTER_V1`

Die Aktivierung prüft den aktiven Sysadmin, Schema und unveränderliche Wenzel-Bindung, wartet keinen laufenden Queue-Lauf ab und bricht bei belegter Queue-Sperre sicher ab. Dann nach dessen Abschluss wiederholen. Aktivierungsakteur und Zeitpunkt werden gespeichert. Anschließend `TENANT_NEWSLETTER_POLICY_UI=1` in der Serverkonfiguration setzen. Dieser Schalter zeigt nur die Sysadmin-Verwaltung; er ersetzt nicht die Datenbankaktivierung.

Im Zielsystem bei normalem Neuladen prüfen: Wenzel-Bestand und seine offenen Formulare; Global Mind als normaler Benutzer; globale Sysadmins ohne Mitgliedschaft; Menü und Direktzugriff; Firmenvorstellung aus Kundenkontakt/Lead; eigene Vorlagen, Empfänger und Absender; Desktop/Mobil. `newsletters.js` erhält eine Inhalts-Hash-Version. Die neue Asset-URL und vollständig initialisierten Editoren müssen tatsächlich geladen sein. Reale Versandtests erst mit konkret autorisiertem Empfänger durchführen.

Neue Formulare tragen einen signierten Benutzer-/Mandantenbezug. Ein Wechsel zum anderen Mandanten wird abgewiesen; Rückwechsel zum ursprünglichen Mandanten ermöglicht erneutes Speichern. Die Bindung gilt für die authentifizierte Sitzung und läuft beim Bearbeiten nicht zusätzlich nach einer Stunde ab. CSRF und Live-Rechte bleiben erforderlich. Bereits vor dem Upload geöffnete, noch unsignierte Formulare werden ausschließlich im Wenzel-Kontext akzeptiert und durchlaufen dieselben Datensatz-/Versandartenprüfungen. Fehler beim AJAX-Speichern behalten Eingaben und ausgewählte Dateien; bei unklarem Netzwerkergebnis zuerst den gespeicherten Stand in einem zweiten Tab prüfen, kein automatischer Wiederholungsversand.

## Rückweg

Nach Aktivierung die Bindung nicht abschalten und keine ungetrennte alte Newsletter-Version zurückspielen: Eigene Mandantendaten könnten sonst im alten globalen Modul erscheinen. Datenbank und Dateibestand erhalten; Fehler mit der mandantenfähigen Version korrigieren. Bei Bedarf erlaubte Versandarten entziehen und betroffene Queues mit vorhandenen Aktionen abbrechen. Die technische Mailfreigabe des betroffenen Mandanten kann zusätzlich über die vorhandene Mailverwaltung deaktiviert werden. Keine Datenbank-Gesamtrücksicherung über zwischenzeitlich entstandene Geschäftsdaten.

## Lokale Nachweise

- Native isolierte MariaDB: wiederholbare Schemaanlage/Aktivierung, Speicherung/Neuladen, Audit, konkurrierende Revisionen, Sysadmin ohne Mitgliedschaft, normale Benutzer, Kontosperre, Rollen-/Mitgliedschaftsentzug, Transaktionsrollback und signierte Mandantenbindung.
- Getrennte Vorlagen gleichen Namens, Kampagnen, Einstellungen, Abmeldungen und Queue-Leads; unerlaubte Designs und fremde IDs abgewiesen. Wartende Sendungen stoppen bei Richtlinienentzug. Delayed Lead-Benachrichtigung adressiert nur berechtigte Benutzer des eigenen Mandanten.
- Aufzeichnende Testtransporte: eigene System-/Microsoft-Absender, Signatur, Anlagen, BCC, Mailboxidentität, Rechteentzug während Tokenvorbereitung und technische Versandfreigabe. Kein SMTP-/Graph-Echtversand.
- Bestehende Wenzel-Tests für Firmenvorstellung, Empfängersnapshot, Queue, Personalisierung, Vorlagen-/Anhangskategorien und Lead-Benachrichtigungen bestanden. Einstellungsnavigation, Klassenimporte, PHP-/JavaScript-Syntax und technischer Designcheck bestanden.
- Gemeinsame Muster: `Ui`, `wc-section`, `wc-form-grid`, Mandantenreiter und gemeinsamer Einstellungsseitenkopf. Vorhandene Editoren und Gestaltung bleiben bestehen. Lokale synthetische Browserprüfung bei 1440 und 390 Pixeln: betroffene Formulare vollständig, lange Namen und Fehlerzustand geprüft. Wenzel-Feldgeometrie und Überschriften in Kampagneneditor, Vorlageneditor, Einstellungen und Übersicht gegen den aufgenommenen Bestand identisch. Global Mind zeigt nur Firmenvorstellung. Die synthetische Vorschau enthält kein produktives Branding-Logo; unbeteiligte Bestandsabweichungen wurden nicht umgestaltet.

## Offene Arbeitsliste

- **Nutzerupload offen:** Dateien laut Manifest übertragen; danach tatsächlichen Serverstand prüfen.
- **Migration/Aktivierung offen:** obige Schritte im Zielsystem, keine produktiven Änderungen durch die lokale Implementierung.
- **Global-Mind-Betriebsfreigabe offen:** Host ist im vorhandenen `TenantDomain` weiterhin technisch gesperrt. Freigabe erst im dafür vorgesehenen Mandanten-Rollout; keine Umgehung durch dieses Paket.
- **Eigene Konfiguration offen:** Global-Mind-Inhalte, Signatur, Statusmail-Empfänger und freigegebenes Mailprofil im Mandanten einrichten. Keine Verwendung von Wenzel-Ersatzwerten.
- **Produktive Abnahme offen:** tatsächlich ausgelieferte Oberfläche und Rechte prüfen; optional ausdrücklich autorisierter Versandtest. Lokale Tests sind keine produktive Abnahme.
