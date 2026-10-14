# Anfrageformular: Warenrückholung und Fahrerfotos

Stand 14.10.2026. Auftrag: `/anfrage`, Schritt 2 Checkbox Warenrückholung; Schritt 4 Fotoupload für Fahrerinstruktionen. Nutzerentscheidung: Fotos optional, maximal fünf. Gilt für den bestehenden fünfstufigen Assistenten (einschließlich dessen `/request`-Alias). Die separate zweistufige Bestellvorlage wird nicht umgebaut.

## Verhalten und Ablage

Die Checkbox „Es handelt sich um eine Warenrückholung.“ ist zunächst leer. Die Angabe bleibt beim Schrittwechsel und bei erneut angezeigten fehlerhaften Formulardaten erhalten. Sie wird in `public_lead_requests.goods_return`, der Leadbeschreibung, der Formularzusammenfassung und den bestehenden Benachrichtigungszusammenfassungen berücksichtigt. Alte Datensätze werden nicht als Rückholung interpretiert.

Schritt 4 nimmt null bis fünf Fotos an: JPG, PNG oder WebP; jeweils maximal 12 MiB, 24 Megapixel und 10.000 Pixel je Seite. Auswahl und Entfernen sind vor dem Absenden möglich; beim Schrittwechsel bleiben Dateien erhalten. Ein erneuter Dateiauswahldialog ersetzt die vorherige Auswahl. Allgemeine Anhänge in Schritt 5 bleiben unverändert.

Fotos werden serverseitig anhand des Dateiinhalts geprüft, dekodiert und neu kodiert. JPG bleibt JPG; PNG und WebP werden PNG. EXIF-Daten und angehängte Fremdinhalte werden entfernt; die JPEG-Ausrichtung wird bei verfügbarer EXIF-Erweiterung berücksichtigt. Bei zu wenig verfügbarem PHP-Speicher wird das Foto vor dem Dekodieren mit einer Fehlermeldung abgewiesen. Die Prüfung erfolgt auch ohne JavaScript.

Dateien liegen außerhalb des Webroots unter `storage/lead_documents/<lead_id>/` mit zufälligen Speichernamen und Dateirechten 0640. Im bestehenden Dokumentbereich des Leads heißen sie „Fahrerinstruktion - <Dateiname>“. Abruf und weitere Bearbeitung nutzen die vorhandenen Lead-Dokumentwege und deren Mandanten-/Kontoprüfungen. Keine neuen öffentlichen Bildlinks, Rechte oder Versandempfänger. Bestätigungsmails nennen die Fotos; ein neuer automatischer Foto-Anhangversand wird nicht eingeführt.

Anfrage, Lead, Fotodokumente und Eingangsvermerk werden zusammen transaktional gespeichert. Scheitert die Speicherung vor Commit, werden die zu diesem Versuch geschriebenen Fotos entfernt. Bei einer serverseitigen Formular- oder Speicherfehlermeldung müssen Fotos erneut ausgewählt werden; der Hinweis wird angezeigt. Keine temporäre öffentliche Fotoablage.

## Bereitstellung durch den Nutzer

Konkrete Dateiliste und SHA-256: `anfrage-warenrueckholung-fahrerfotos-upload.json`. Acht Laufzeitdateien und eine additive Migration. Tests, Handbuch und Prüfbilder sind lokale Übergabenachweise; keine Testskripte ins öffentliche Webverzeichnis hochladen.

1. Aktuellen Serverdateistand und reguläre Datenbank-/Dokumentensicherung erhalten. Nur die Paketdateien gezielt übertragen, keinen ungeprüften gesamten Projektstand.
2. Migration `_database/migrations/427_public_request_goods_return.sql` vorab über den bestehenden geschützten Migrationsweg ausführen. Sie ergänzt eine Spalte und ist wiederholbar. Die bestehende Schemaaufbereitung kann sie ebenfalls ergänzen; bei fehlender Spalte wird eine ausgewählte Warenrückholung nicht stillschweigend verworfen. Auf der Produktivtabelle Last/DDL-Sperren nach dem bestehenden Verfahren beachten.
3. Neue Service- und JavaScript-Datei zuerst hochladen, anschließend die übrigen Services und zuletzt `app/Views/public-request.php`. Das ist ein zusammengehöriges Paket. Kein neuer Aktivierungsschalter und keine Wartungs-/Abmeldephase. Alte bereits geöffnete Formulare bleiben ohne die optionalen Felder gültig.
4. PHP benötigt Fileinfo und GD mit JPEG/PNG/WebP-Unterstützung; EXIF wird für die Ausrichtung von JPEG-Fotos verwendet. Für fünf maximale Bilder mindestens `upload_max_filesize=12M`, `post_max_size=72M` und `max_file_uploads>=5`; allgemeine zusätzliche Anhänge benötigen weitere Reserve. 256 MiB PHP-Arbeitsspeicher sind für große Bilder empfohlen, die konkrete Verfügbarkeit wird vor dem Dekodieren geprüft. Keine PHP-/Plesk-Einstellungen durch dieses Paket verändert. Tatsächliche Zielservergrenzen noch prüfen.
5. Nach normalem Neuladen auf dem Zielsystem Checkbox und Fotoauswahl, Schrittwechsel, mobile Darstellung und geladenes JavaScript mit Inhalts-Hash prüfen. Kein Hard-Reload als Voraussetzung. Produktive Speicherung/Versand nur mit konkret autorisiertem Testfall und festgelegten Empfängern; bisher ausschließlich synthetische lokale Tests.

Rückweg: vorherige Paketdateien unter Erhalt zwischenzeitlicher fremder Änderungen wiederherstellen. Neue Spalte, Anfragen und Fotodokumente erhalten, keine Datenbank zurückspielen und keine Fotos löschen. Die vorhandenen Lead-Dokumentwege können die gespeicherten Fotos weiterhin öffnen. Datenbank und `storage/lead_documents` gemeinsam sichern/wiederherstellen.

## Prüfstand und offene Abnahme

- Sechs bestehende Laufzeitdateien vor Umsetzung ausschließlich per SFTP gelesen und bytegleich zum lokalen Ausgangsstand bestätigt; unmittelbar vor Übergabe erneut bytegleich bestätigt. Entwicklung ausschließlich in `/private/tmp`, ohne `.env` und ohne produktive Dateisynchronisierung.
- `public_request_driver_photos_browser_test.js`: echte lokale Multipart-Uploads, null/ein/fünf Fotos, sechs Fotos abgewiesen, JPG/PNG/WebP, Entfernen, Schrittwechsel und Zusammenfassung, falscher Bildinhalt, Größenlimit, Entfernung angehängter Fremdinhalte, Speicherung/erneutes Lesen und vollständiger Rollback bei erzwungenem zweitem Dokumentfehler. Eigene temporäre Arbeitskopie, synthetische SQLite-Datenbank, kein Mailtransport. Automatisierter Vergleich bei 1440 und 390 Pixeln und fluchtende Absender-Feldpaare. Bilder unter `_docs/pruefnachweise/anfrage-fahrerfotos/`.
- `public_request_driver_photos_test.php`: optionale/leere, manipulierte, unvollständige und fremde Dateiinputs; Warenrückholung und maskierte Namen in Lead-/Mailzusammenfassungen; Altwerte unverändert.
- `public_request_driver_photos_mariadb_test.php`: echte MariaDB 10.11, additive Migration zweimal, Altformular ohne neues Feld, gespeicherte Rückholung, bestehende Daten unverändert.
- Bestehende `tenant_customer_leads_mariadb_test.php`: komplette Lead-/Dokument-Mandantenregression einschließlich fremdem Lead/Kindobjekt, Kontosperre, Rechteentzug und globalem Sysadmin bestanden. Keine externen Transporte.
- Bestehende öffentliche Formularprüfungen (Zugangssitzung, Kundenadressen, Formularart, Mailzustellung, optionale Felder, Lademittelmaße, Pflichtfeedback, Rendering, Schrittzustand), interne Transportanfrage und Dokumentstruktur/-speicherung bestanden. PHP-Syntax und JavaScript-Syntax geprüft.
- Zwei nachweislich bereits im unveränderten Ausgangsstand fehlschlagende Prüfungen: `public_request_recipient_settings_test.php` (uninitialisierter `RecipientStatement` in `TenantMailTemplateStore`) und `monolith_growth_guard_test.php` (parallel bearbeiteter Angebots-Kommentarbereich). Nicht im Auftrag umgebaut.
- Grafikprüfung ausgeführt: 468 bestehende Risikosignale; keine neuen CSS-Regeln/Designvarianten. Bestands-Checkbox `uk-checkbox`/`w-checkline`, bestehendes Formularraster und UIkit-Dateifeld/-Buttons verwendet. Die Checkbox ist ausdrücklich beauftragt. Der vorhandene „Zurück“-Button ist die schrittweise Formularnavigation, kein Rücksprung zur Übersicht; Ziel/Position unverändert. Keine zusätzliche Rücksprungaktion.
- Bestandsabweichung: dekorativer Hintergrund erzeugt in der Vorlage bereits rechnerische Seitenüberbreite (1440 → 1728, 390 → 468 Pixel). Vorher/Nachher gleich; Formularelemente bleiben innerhalb des Viewports. Kein eigenmächtiger Hintergrundumbau. Weitere globale Bestandsstile sind nicht Gegenstand des Auftrags.

Status: lokal geprüft und im normalen Projektordner für Nutzerupload bereitgestellt; **kein Agenten-Upload, keine produktive Migration und keine produktive Abnahme**. Offen bleiben Zielserverlimits, die tatsächlich ausgelieferte Desktop-/Mobilansicht mit neuem Asset und ein separat autorisierter produktiver Speicher-/Versandfall. Kein PDF-Layout geändert.

## Sicherheitsbezug und Betrieb

Maßnahmen im Sinne sicherer Entwicklung/Wartung: Anzahl-/Größen-/Pixel-/Speichergrenzen, echte Uploadherkunft, serverseitige Inhaltsprüfung und Neukodierung, privater Speicher, zufällige Dateinamen, HTML-Maskierung, transaktionaler Eingangsvermerk, Rollbackbereinigung und Regressionen. Keine neue externe Runtime-Quelle/Abhängigkeit, keine neuen Secrets, keine Änderungen an Anmeldung/MFA oder Sysadmin-Regeln. Bestehende Mandantenzuordnung der öffentlichen Anfrage und geschützte Dokumentabfrage bleiben maßgeblich.

Offizielle Einordnung am 14.10.2026: [NIS2-Richtlinie, Art. 20/21/23](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de), [NISG 2026 § 24](https://www.ris.bka.gv.at/NormDokument.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065&Paragraf=24&FassungVom=2026-10-14) und [§ 51](https://www.ris.bka.gv.at/NormDokument.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065&Paragraf=51&FassungVom=2026-10-14). Die zentralen Bestimmungen gelten seit 01.10.2026; § 51 enthält besondere Übergänge. Einordnung des konkreten Betreibers nach Tätigkeit/Größe und organisatorische Pflichten bleiben beim Betreiber; kein Konformitätsnachweis durch diesen Patch.

Betriebsverantwortliche sichern Datenbank und Dokumentablage, beobachten Uploadfehler/Plattenplatz und prüfen bei verdächtigen Uploads den vorhandenen Vorfallprozess. Sicherheitsverantwortliche bewerten tatsächliche Vorfälle und anwendbare Meldepflichten gemäß `_manual/07-sicherheit-und-notfall.md`; keine automatischen rechtlichen Meldungen durch diese Erweiterung. Produktivlast, Betriebssicherung und organisatorische Zuständigkeiten sind durch lokale Tests nicht abgenommen.
