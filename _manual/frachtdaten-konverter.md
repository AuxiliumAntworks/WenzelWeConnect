# Frachtdaten-Konverter – Auftragspaket vom 27.10.2026

## Aktuelle Ergänzung: Kunde aus WeConnect und Ladehinweis

Alle 23 auswählbaren Vorlagen haben zusätzlich **„Kunde aus WeConnect“ mit gemeinsamer Livesuche**. Auswahl und Entfernen werden in der Datenbank gespeichert und protokolliert. Bestätigte Entscheidung: nur Kundenverknüpfung, keine Übernahme der Geschäftspartnernummer. Bestehende GP-Werte und CSV-Ausgabe bleiben unverändert. Der Hinweis **„Einstellungen aus der Datenbank geladen.“** ist entfernt; relevante Fehler bleiben sichtbar.

**Aktuelles Uploaddelta: zehn Dateien, keine neue Migration:**

- `app/Http/routes.php`
- `app/Http/Controller/FreightConverterTemplateController.php`
- `app/Services/FreightConverterTemplates.php`
- `app/Services/FreightConverterCustomers.php`
- `app/Services/FreightConverterCustomerUnavailable.php`
- `app/Resources/freight-converter/templates.json`
- `app/Resources/freight-converter/converter.js`
- `app/Views/tools/freight-converter-templates.php`
- `public/assets/admin/freight-converter-templates.js`
- `public/assets/admin/freight-converter-templates.css`

Lokal geprüft: Kundenwahl/Speichern/Neu laden/Entfernen, Mandanten-/Rollen-/Statusgrenzen, lange Namen und Desktop/Mobil, Inlinefehler, bisherige Import-/Export-/Speicherabläufe. Zum Nutzerupload bereitgestellt, kein Online-Schreiben; produktive Abnahme offen. [Nachweise und Betriebsgrenzen](nachweise/frachtdaten-konverter-kunden-20261027/pruefung.md), [Prüfsummen](nachweise/frachtdaten-konverter-kunden-20261027/upload-manifest.json). Nachfolgende Abschnitte dokumentieren frühere Pakete und deren damaligen Stand.


## Aktuelle Ergänzung: Frachtzahlernummer in allen 23 Vorlagen

**„Frachtzahler · Geschäftspartnernummer“ ist in allen 23 auswählbaren Vorlagen vorhanden und durch die bisher berechtigten Administratoren bearbeitbar.** 17 vorhandene feste Nummern sind übernommen; unbekannte und dokumentabhängige Nummern bleiben leer. Bei dynamischen Vorlagen bewahrt ein leeres Feld die bisherige Ermittlung. Die Pengg-Excel-Ergänzung wirkt nur auf zugeordnete PDF-Aufträge. Speicherung und Protokollierung erfolgen unverändert in der Datenbank.

Aktuelles Uploaddelta: **vier Dateien, keine zusätzliche Migration**:

- `app/Services/FreightConverterTemplates.php`
- `app/Views/tools/freight-converter-templates.php`
- `app/Resources/freight-converter/templates.json`
- `app/Resources/freight-converter/converter.js`

Lokal geprüft: alle 23 Felder/DB-Speicherpfade, Desktop/Mobil, Rechte und Altstand-Kompatibilität, echte XLSX-Verarbeitung mit 18-/26-Spalten-CSV. Kein Online-Schreiben; Upload und produktive Abnahme offen. [Nachweise und Betriebsgrenzen](nachweise/frachtdaten-konverter-alle-gp-20261027/pruefung.md), [Prüfsummen](nachweise/frachtdaten-konverter-alle-gp-20261027/upload-manifest.json). Die folgenden Abschnitte beschreiben frühere Pakete und deren damaligen Stand.


## Ergänzung: Umicore-Frachtzahler als Vorlagenwert

Die Nummer **400056** steht nun in der Umicore-Vorlage unter **„Frachtzahler · Geschäftspartnernummer“**. Berechtigte Administratoren können sie ändern; Speichern und Protokollierung verwenden die vorhandene Datenbankstruktur. Neue Konverterseiten verwenden den Wert in Vorschau und CSV. Persönliche GP-Korrekturen und direkte Tabellenänderungen bleiben vorrangig. Ein leeres Feld entfernt den festen Vorlagenwert. Die Nummer ist eine übernommene Vorgabe des ursprünglichen Konverters, kein aus dem Dokument ermittelter oder gegen shipping.NET bestätigter Wert.

**Aktuelles Delta zum Nutzerupload: fünf Dateien, keine zusätzliche Migration** (vorhandene Migrationen 469/470 vorausgesetzt):

- `app/Services/FreightConverterTemplates.php`
- `app/Views/tools/freight-converter-templates.php`
- `app/Resources/freight-converter/templates.json`
- `app/Resources/freight-converter/converter.js`
- `public/assets/admin/freight-converter-templates.js`

Lokal mit Datenbank-, Berechtigungs-, Import-/Exporttests und Desktop-/Mobilprüfung abgesichert. Vor Bereitstellung stimmen die fünf Serverdateien lesend mit dem lokalen Ausgangsstand überein. Kein Online-Schreiben; Upload und produktive Abnahme dieser Ergänzung stehen aus. Details und Prüfsummen: [GP-Nachweis](nachweise/frachtdaten-konverter-gp-20261027/pruefung.md), [Uploadmanifest](nachweise/frachtdaten-konverter-gp-20261027/upload-manifest.json). Die nachfolgenden Abschnitte dokumentieren das vorherige 14-Dateien-Paket und dessen damaligen Prüfstand.


## Stand und bestätigter Umfang

Die Vorlagenverwaltung und die angepasste Aktionsfläche sind lokal umgesetzt und isoliert geprüft. Übergabe im normalen Projektordner; kein Online-Schreiben durch den Agenten, keine produktive Abnahme dieses Ergänzungspakets. Beim lesenden SFTP-Abgleich waren die sieben verglichenen bestehenden Laufzeitdateien einschließlich der vorangegangenen Datenbankintegration bytegleich zum lokalen Ausgangsstand. Das belegt die Dateien, nicht den produktiven Datenbank-/Migrationsstand. Ein bereits geöffneter Browser-Tab zeigte noch den älteren Konverter mit geladenen Aufträgen und wurde zum Schutz dieser Eingaben nicht neu geladen.

Bestätigte Nutzerentscheidungen: gemeinsame WeConnect-Gestaltung; Benutzer im Wenzel-Mandanten und globale Sysadmins; Benutzerinitialen statt manueller Eingabe; keine dauerhafte Speicherung von Konverterdaten im Browser; Einstellungen, Zuordnungen und Protokolle in der Datenbank. Originaldateien werden auf ausdrückliche Ergänzung als Dateien am Server gespeichert. Ein automatisches Wiederherstellen offener Handeingaben/Bearbeitungsstände wurde nicht beauftragt; diese bleiben nur im Arbeitsspeicher der geöffneten Seite.

Gemeinsamer Seitenkopf mit `page_back_action('/system')`, vorhandene Abschnitte, Formular-/Buttonstile, 26 Vorschaufelder, Quellenansicht, Erkennung, Handkorrekturen und beide CSV-Formate bleiben erhalten. Die gemeinsame dunkle `w-actionbar` enthält „Originaldateien“, „Exportprotokolle“ und „Vorlagen“. Die ausdrücklich genannten Quellen-/Erkennungs-/Serverablage-Hinweise sowie die Zeile „Vorlagenbasis 22.10.2026 …“ wurden entfernt; Speicherstatus und fachliche Importhinweise bleiben erhalten. Der manuelle Kürzeldialog und die optionale lokale Protokolldatei entfallen zugunsten authentifizierter Initialen und verbindlicher Datenbankprotokollierung.

## Vorlagenverwaltung

Unter `/system/tools/freight-converter/templates` sind alle 23 auswählbaren Vorlagen sichtbar. Die 24. Definition ist das unveränderte interne Testformular und bleibt außerhalb der Verwaltung/Auswahl. Die vollständigen Ausgangsdefinitionen wurden aus dem bisherigen JavaScript nach `app/Resources/freight-converter/templates.json` übernommen und für alle 24 Definitionen auf Inhaltsgleichheit geprüft. Keine öffentliche Auslieferung dieses Verzeichnisses; das Modul bleibt zugriffsgeschützt.

Bestätigte Entscheidung: Wenzel-Administratoren und globale Sysadmins dürfen bearbeiten, andere bisherige Konverter-Benutzer dürfen lesen. „Wenzel-Administrator“ wird anhand der expliziten Mandantenrolle `tenant_roles.code='admin'` und `tenant_user_roles` im Wenzel-Mandanten geprüft, zusätzlich zu aktiver Mitgliedschaft/Konto und gegebenenfalls Arbeitsmandant. Eine Adminrolle eines fremden Mandanten oder eine globale Superadminrolle allein genügt nicht. Globale Sysadmins benötigen keine Mitgliedschaft/Einzelzuordnung. Keine Rollen/Grants werden angelegt. Schreiben prüft und sperrt die aktuellen Rechte erneut in derselben Transaktion.

Bearbeitbar sind Bezeichnung, vorhandene Erkennungsbegriffe und feste Vorgaben, etwa Auftraggeber, Lade-/Entladestellen, Adressen, Gewicht und Palettentausch. Signaturen sind Klartextbegriffe, keine ausführbaren regulären Ausdrücke. Vorhandene kombinierte Erkennung (`signaturAlle`, etwa Pengg) bleibt erhalten und verlangt keine bisher leere einfache Signatur. Spezialparser, Regeltypen, Ausleseregex, Varianten und Struktur bleiben schreibgeschützt und werden vollständig über die gemeinsamen Akkordeons angezeigt. Es gibt keine freie Code-/JSON-Eingabe, keine neuen Textareas und keine Löschung/Neuanlage von Vorlagentypen.

`freight_converter_templates` speichert gemeinsame Werte und Revision je Mandant/Vorlage. Änderungen sowie Wiederherstellen der Ausgangswerte protokollieren Akteur, Initialen, Vorher/Nachher und Revision atomar in `freight_converter_events` (`template.saved`). CSRF und signierter Akteur-/Mandanten-/Vorlagen-/Versions-/Definitionsbezug schützen das Formular. Bei Fehler bleiben Eingaben erhalten; fehlende Pflichtangaben erhalten roten Rand, Feldmeldung und Fokus. Parallele veraltete Formulare werden mit Konflikt abgewiesen und nicht still auf die neuere Version angehoben.

Neue Konverterseiten laden die wirksamen Vorlagen einmal zusammen mit dem Benutzerstand. Offene Konverterseiten behalten ihren bereits geladenen Stand; vorhandene Aufträge, Prüfvermerke und Exportprotokolle werden nicht rückwirkend verändert. Ohne Migration 470 bleibt die Konvertierung mit Ausgangswerten verfügbar und die Verwaltung lesend. Kein Speichern von Vorlagen im Browser. Eine zusätzliche mengenbegrenzte DB-Abfrage pro Laden, maximal 100 Vorlageneinträge; Primärschlüssel `(tenant_id,template_id)` im isolierten MariaDB-EXPLAIN nachgewiesen, keine Abfrage pro Vorlage/Transportzeile.

## Speicherung und Zugriff

- `freight_converter_states`: Einstellungen, GP-Ergänzungen, Exportgedächtnis und Prüfvermerke je Wenzel-Mandant und Benutzer, mit Revisionsnummer. Normaler Benutzer sieht seinen eigenen Stand, unabhängig vom Gerät. Globale Sysadmins können fremde Benutzerstände über den geschützten `owner`-Kontext öffnen; keine zusätzliche Mitgliedschaft erforderlich.
- `freight_converter_events`: atomare Änderungs-/Dateiereignisse und Exportprotokolle mit handelndem Benutzer, serverseitigen Initialen/Zeitpunkt, zeilenweisem Prüfergebnis, ausgelassenen Aufträgen und exakt erzeugtem CSV-Inhalt. Das Exportgedächtnis kann zurückgesetzt werden; die Ereignisse bleiben erhalten. Ein Protokoll belegt die CSV-Bereitstellung, nicht den tatsächlich abgeschlossenen Browserdownload oder den Import in shipping.NET. Die erzeugten IDs werden über die tabellenspezifische `AuditedPDO`-Funktion gelesen, damit dazwischen geschriebene Auditzeilen keine Datei-/Protokoll-ID ersetzen. Zeileninhalte stammen aus der Konverteranfrage; dies ist kein kryptografischer Nachweis der Richtigkeit des Originaldokuments.
- `freight_converter_files`: Datenbankmetadaten einschließlich Mandant, Eigentümer, tatsächlichem Akteur, Originalname, Größe und SHA-256. Originalbytes liegen unter `storage/freight_converter/` außerhalb von `public`, mit zufälligem Dateinamen und restriktiven Dateirechten. E-Mail-Dateien werden einschließlich ihrer eingebetteten Anhänge aufbewahrt; die Anhänge werden für die Verarbeitung im Arbeitsspeicher extrahiert. Identischer Dateiinhalt desselben Benutzers wird nur einmal abgelegt.
- Login mit bestehender MFA-/Geräteprüfung, aktuelle Konto-/Mandantenprüfung sowie gemeinsame `SysadminAccess`-Regel gelten für Seite, Modul, Daten, Upload und Downloads. Superadmin allein genügt nicht. Normale Benutzer brauchen bei aktivierter Arbeitsmandantenwahl den Wenzel-Kontext. Schreibrechte werden innerhalb der Transaktion erneut geprüft und gesperrt. CSRF und signierter Akteur-/Mandanten-/Eigentümerkontext schützen Schreibzugriffe; der Formularbezug ist zwölf Stunden gültig.
- Prüfvermerke erhalten Benutzer-ID, Initialen und Zeit vom Server. Der Browser darf keine andere Identität vorgeben. Die Zuordnung berücksichtigt Originalinhalt, Vorlage, Zeile, relevante Werte und Handeingaben; geänderte Inhalte übernehmen keine frühere Prüfung. Bloßes Fokussieren unveränderter Tabellenzellen erzeugt keine Handeingabe.
- Gleichzeitige Fenster überschreiben sich nicht: abweichende Revision ergibt einen sichtbaren Konflikt, offene Eingaben bleiben in der Seite. Wiederholungen desselben Schreibvorgangs verwenden einen dauerhaften Beleg und erzeugen kein zweites Exportprotokoll. Bei Speicherfehler gibt es keinen neuen CSV-Download; der Wiederholungsbutton und das Archiv ermöglichen die Wiederaufnahme.
- Es gibt keine neuen `localStorage`-/`sessionStorage`-/IndexedDB-Schreibvorgänge für Konverterdaten. Bereits vorhandene eindeutig benutzer-/mandantengebundene Browserdaten der ersten Integration werden eingelesen, geprüft, in die DB übernommen und erst nach bestätigtem Commit aus dem Browser entfernt. Alte manuelle Initialen werden verworfen. Der Konverter funktioniert auch bei vollständig gesperrtem Browser-Speicher. Ungebundene Daten der ursprünglichen eigenständigen HTML-Datei werden nicht einem Benutzer zugeschrieben; dafür bleibt der bewusste JSON-Verlaufsimport verfügbar. Explizite Datei-Downloads bleiben möglich; sie sind kein Browser-Anwendungsspeicher.

## Begrenzung und Performance

Originale werden vor der Verarbeitung auf dem Server abgelegt: maximal 25 MiB pro Datei, begrenztes Streaming statt Base64-/JSON-Dateiblobs. PDF maximal 500 Seiten, Tabellenraster maximal 250.000 Zellen. Einstellungen/Exportprotokoll sind pro Schreibpaket auf 8 MiB und jeweils maximal 50.000 Einträge begrenzt; Überschreitungen werden sichtbar abgewiesen, nicht abgeschnitten. Das Exportgedächtnis behält seine bestehende Bereinigung nach 400 Tagen; gespeicherte Ereignisse/Originale werden dadurch nicht gelöscht.

Einstellungsänderungen werden über 350 ms zusammengefasst und serialisiert; keine DB-Abfrage pro Vorschauzeile. Protokolle und Originale werden in Seiten zu 50 Einträgen geladen, mit zusammengesetzten Indizes. Dateiduplikate verwenden einen eindeutigen Mandant-/Benutzer-/SHA-256-Index. Exportzugehörigkeit verwendet ein Set. Alle Schemaprüfungen der neuen Laufzeitpfade erfolgen über `DatabaseSchema`; keine Runtime-DDL.

Kontrollmessung derselben GP-Abfrage wie im ersten Paket: 200 Zuordnungen, 5.000 Abfragen, fünf Läufe, Median 8,71 ms, keine Browser-Speicherlesevorgänge im Messabschnitt. Historische Originalmessung: 322,08 ms und 5.000 Lesevorgänge. Dies ist nur eine Messung der GP-Auflösung. Keine Aussage zur Gesamtleistung oder produktiven Netz-/Datenträgerlast. Sehr große Benutzerhistorien stoßen an die genannten Paketgrenzen; das zurücksetzbare Exportgedächtnis und das unveränderte Ereignisarchiv sind getrennt.

## Prüfungen und Grenzen

Isolierte MariaDB 10.11 ohne Netzwerkzugang, ausschließlich synthetische Daten; zusätzlich mit echter `AuditedPDO`-Verbindung und aktivem Änderungsprotokoll: Migrationen 469/470 wiederholbar und gezielt begrenzt; Initialen/Prüferstempel; Wenzel-/Fremdmandant, anderer Benutzer, globaler Sysadmin ohne Einzelgrant, Superadmin, Kontosperre, Rollen-/Mitgliedschaftsentzug, abgeschalteter Mandant; Revisionskonflikte und idempotente Wiederholung; Rollback bei Protokollfehler; Originalbytes, Deduplizierung, Pfad-/Dateinamenprüfung und Dateibereinigung nach nachgewiesenem Rollback. Zusätzlich SQLite-Prüfung der bisherigen Seiten-/Modulzugriffe einschließlich Arbeitsmandantenwahl.

Echter lokaler Chrome mit gemeinsamer Layoutimplementierung auf 1440 und 390 px: leere/befüllte Seite, lange Namen, Tabellenkorrektur, Pflichtfeldmarkierung, Quellenansichten, Tastatur, Entfernen, PDF/XLSX/XLS/CSV/EML/MSG, CSV mit 18/26 Spalten, BOM/CRLF, Duplikate, Importfehler. Zusätzlicher Browserlauf: Übernahme/Löschung alter Browserdaten nach Commit, keine neue Browserpersistenz, gesperrter Browser-Speicher, Initialen ohne Dialog, Prüfvermerke, abgefangener Speicherfehler ohne Download, Wiederholung, DB-Protokoll-/CSV-Abruf, Originaldatei bytegleich, zweiter Browser mit gleichem Benutzer, paralleler Revisionskonflikt, CSRF-/Eigentümerabwehr. Ein gemeinsamer Rücksprung, lange Archivinhalte ohne horizontalen Mobilüberlauf und Inhaltsversionen der Assets geprüft. Die lokale Fixture ersetzt Anmeldung und Datenbankverbindung durch synthetische Benutzer/DB; das produktive Markenlogo ist dort nicht vorhanden.

PHP-/JS-Syntax, Klassenimporte, PHP-Laufzeitrichtlinie, Untermenütest sowie Datums-/CSV-/Parserregressionen bestanden. Grafikcheck: unverändert 470 globale Bestandshinweise, kein Konvertertreffer. Der bereits im ersten Paket dokumentierte Router-Gesamttestfehler bei `/system/login/device-request` wurde nicht erneut bearbeitet. Parserverbesserungen und ursprünglicher CSV-Vergleich siehe historische Nachweise `nachweise/frachtdaten-konverter-20261027/`. Nachweise der Speicherintegration: `nachweise/frachtdaten-konverter-datenbank-20261027/`. Aktuelles Ergänzungspaket: `nachweise/frachtdaten-konverter-vorlagen-20261027/`.

Zusätzlich geprüft: alle Ausgangsvorlagen bestehen die Feldvalidierung; Vorlagen speichern/neu laden/zurücksetzen, normaler Leser, Wenzel-Admin, globaler Sysadmin, Kontosperre sowie Rollen-/Mitgliedschaftsentzug, CSRF und signierter Fremdvorlagenbezug, konkurrierende Formulare und atomarer Rollback. Ein echter synthetischer PDF-Import verwendet die geänderte Erkennung und den gespeicherten Auftraggeber. Visuelle Prüfung: 1440 px Desktop, 900 px Tablet, 390 px Mobil, lange Namen, leere Pflichtfelder, schreibgeschützte Ansicht, aufgeklappte Regeln, gemeinsame Rücksprünge und fluchtende Eingabekanten. Gemeinsamer Design-System-Audit erfolgreich.

Offen: Upload dieses Ergänzungspakets und Anwendung von Migration 470 (469 ist Voraussetzung; tatsächlicher DB-Stand nicht geprüft), produktive Verzeichnisrechte/Uploadlimits und Backupaufnahme, tatsächliche Oberfläche/Assetauslieferung nach Upload, reale Kundenlayouts aller Vorlagen, freigegebener shipping.NET-Testimport sowie Firefox/Safari. Keine Behauptung einer produktiven Abnahme.

## Upload und Inbetriebnahme

Das aktuelle Ergänzungspaket umfasst genau 14 Dateien (Prüfsummen: `nachweise/frachtdaten-konverter-vorlagen-20261027/upload-manifest.json`):

- `_database/migrations/470_freight_converter_templates.sql`
- `tools/freight-converter-schema.php`
- `app/Http/routes.php`
- `app/Http/Controller/FreightConverterController.php`
- `app/Http/Controller/FreightConverterTemplateController.php`
- `app/Services/FreightConverterStore.php`
- `app/Services/FreightConverterTemplates.php`
- `app/Resources/freight-converter/converter.js`
- `app/Resources/freight-converter/templates.json`
- `app/Views/tools/freight-converter.php`
- `app/Views/tools/freight-converter-templates.php`
- `public/assets/admin/freight-converter.css`
- `public/assets/admin/freight-converter-templates.css`
- `public/assets/admin/freight-converter-templates.js`

Die Menüintegration und Parserbibliotheken aus dem ersten Paket bleiben unverändert. Keine `.env`-Änderung erforderlich. Tests, Nachweise und lokale Fixture-Konfiguration gehören nicht auf den Produktivserver.

1. Aktuelle betroffene Dateien sowie DB sichern; zwischenzeitliche Änderungen erhalten. Der Nutzer übernimmt den Upload.
2. Migrationsdatei und begrenztes CLI-Werkzeug hochladen. `php tools/freight-converter-schema.php` zeigt ausschließlich die ausgewählten Migrationen 469 und 470 lesend an. Bereits protokollierte Migrationen werden übersprungen; 469 aus dem vorangegangenen Paket muss im Migrationsordner vorhanden sein. Nach betrieblicher Freigabe `php tools/freight-converter-schema.php --apply` ausführen. Das Werkzeug führt keine anderen offenen Migrationen aus und markiert keine Altmigrationen als erledigt.
3. PHP muss `storage/freight_converter/` anlegen/beschreiben dürfen; alternativ Verzeichnis vorab passend zum PHP-Benutzer mit restriktiven Rechten anlegen. Keine öffentliche Freigabe dieses Ordners. Webserver-/Proxy-Limit muss Rohuploads bis 25 MiB und JSON-Schreibpakete bis 8 MiB erlauben. Diese Umgebungswerte wurden nicht geändert.
4. Die zusammengehörigen Laufzeitdateien bereitstellen; neue JSON-Ressource, Services/Controller und Routen vor View/Modul. Die JSON-Ressource und der neue Modulstand müssen zusammen verfügbar sein. Fehlende Migration wird sichtbar als nicht verfügbare Speicherung behandelt; es gibt keinen stillen Rückfall auf Browser-Speicherung. Offene Konverterseiten müssen nach Abschluss des Pakets normal neu geöffnet werden; zuvor nicht exportierte Handeingaben bleiben nur in der alten geöffneten Seite.
5. Synthetischer Abnahmefall im Zielsystem: Initialen, Upload/Serveroriginal, GP-Einstellung, Protokoll vor CSV, erneuter Abruf, zweiter Browser, unberechtigter Direktzugriff sowie Desktop/Mobil und normaler Asset-Reload. Zusätzlich: Vorlagenanzeige als Leser, Bearbeitung als Wenzel-Admin und globaler Sysadmin, Speicherung/erneutes Öffnen und Übernahme im Konverter prüfen. Dies ist eine noch ausstehende betriebliche Abnahme, kein durchgeführter Produktivtest.

Rückweg für Vorlagenwerte: „Ausgangswerte wiederherstellen“ setzt die gewählte Vorlage mit neuem Auditbeleg zurück. Neue Revisionen/Ereignisse erhalten; nicht die gesamte Datenbank zurückspielen. Bei technischen Problemen mit dem Gesamtwerkzeug nur die Konverterrouten/den Menüeintrag vorübergehend zurücknehmen; keine Rückkehr zu neuem Browser-Speichern als regulärer Ersatz. Tabellen, gespeicherte Ereignisse und Originaldateien erhalten; kein pauschaler DB-Restore. Nach fehlerfreiem Paket kann der Zugriff wieder freigegeben werden. Ein unbekannter COMMIT-Ausgang darf nicht zum Löschen einer möglicherweise bereits registrierten Datei führen: Datei bleibt geschützt erhalten; Administration gleicht DB-Metadaten, SHA-256 und Ereignis ab. Nachweislich vor COMMIT gescheiterte Uploads entfernen ihre temporäre Originaldatei.

## Sicherheit und Betrieb / NIS2

Datenbank und `storage/freight_converter/` gemeinsam sichern und Wiederherstellung anhand Dateimetadaten/Prüfsummen prüfen. Betreiber legt Aufbewahrung, Löschverfahren, Speicherüberwachung und Zuständigkeiten fest; es gibt keine automatische Löschung der Originale oder Exportprotokolle. Zugriffsvorfälle nach dem bestehenden Vorfallverfahren bewerten. Parserabhängigkeiten bei Sicherheitsmeldungen aktualisieren. Rohdateien werden nicht ausgeführt und nur nach Berechtigungsprüfung als Download mit `nosniff` ausgeliefert; die Parserlimits ersetzen keine beliebig starke Entpackungs-/Schadcodeprüfung. CSV-Inhalte für shipping.NET bleiben unverändert; in Tabellenprogrammen als Text importieren.

Technische Maßnahmen betreffen Zugriffsschutz, Mandantentrennung, Lieferkette, atomare Ereignisse, Wiederherstellung und Verfügbarkeit. Rechtliche Grundlagen und betriebliche Betroffenheit wurden im ersten Paket am selben Tag eingeordnet: [NIS2 Art. 20/21/23](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de), [BACS Gesetzgebung](https://www.bundesamt-cybersicherheit.gv.at/faq/gesetzgebung.html), [NISG 2026 § 51](https://ris.bka.gv.at/Dokumente/Bundesnormen/NOR40273912/NOR40273912.html). Organisatorische Zuständigkeiten und konkrete Betreiberbetroffenheit bleiben gemäß `07-sicherheit-und-notfall.md` zu klären. Keine NIS2-Konformitätsbehauptung.

## Lokale Reproduktion

Nur in einer isolierten Kopie ohne Produktiv-`.env`:

- `php tests/freight_converter_access_test.php`
- `php tests/freight_converter_storage_test.php` (prüft Marker, Eigentümer, Datadir, abgeschaltetes Netzwerk und Event-Scheduler der lokalen synthetischen MariaDB)
- `php tests/freight_converter_storage_test.php --audited`
- `node tests/freight_converter_test.cjs` sowie `TZ=America/New_York node tests/freight_converter_test.cjs`
- `php tests/freight_converter_storage_test.php --fixture --audited`
- `php -S 127.0.0.1:8099 -t public tests/support/freight_converter_database_http.php`
- `node tests/freight_converter_templates_browser.cjs` auf frischer Fixture; danach `node tests/freight_converter_database_browser.cjs`, anschließend `node tests/freight_converter_browser.cjs`; Playwright/Chrome erforderlich, alternativ `PLAYWRIGHT_MODULE` setzen. `CONVERTER_TEST_OUTPUT` legt das Nachweisverzeichnis fest. Für erneute Läufe vorher die synthetische Fixture zurücksetzen.
- `php tests/freight_converter_storage_test.php --drop` entfernt ausschließlich die benannte synthetische Fixture-DB.
- `node tests/freight_converter_performance.cjs`, `php tests/submenu_navigation_test.php`, `php tests/php_runtime_policy_test.php`, `php tools/check-class-imports.php`.


## Ergänzung 27.10.2026: Dokumentvorlagen und vollständige Feldübersicht

Neue Vorlagen können aus PDF mit Textschicht oder Excel-/CSV-Dateien automatisch vorgeschlagen, geprüft und gespeichert werden. Regeln/Zuordnungen und Audit liegen in der Datenbank, Originale in der bestehenden Serverablage. Migration 471 ergänzt den bisherigen Stand additiv. Alle 23 Bestandsvorlagen zeigen sämtliche Konverterfelder; ungenutzte Felder bleiben leer/deaktiviert, Importfelder werden gekennzeichnet. Lade-/Entladestellen und ihre Adressen sind jeweils gepaart. Die Übersicht zeigt den gespeicherten WeConnect-Unternehmensbezug als Icon.

Uploadumfang, Aktivierung, Erkennungsgrenzen, Prüfungen und Rückweg: [Dokumentvorlagen – Übergabe](nachweise/frachtdaten-konverter-dokumentvorlagen-20261027/pruefung.md). Die dortige Auswahl 469/470/471 ersetzt für dieses Paket die vorherige CLI-Auswahl 469/470. Lokal bereitgestellt; keine produktive Änderung oder Abnahme durch den Agenten.
