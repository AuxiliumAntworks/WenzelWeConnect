# Transportpreisliste im Kundenprofil

## Aktueller Stand 23.10.2026: Lead-Datum und Ausrichtung

Die letzte Nutzerentscheidung ersetzt die bisherige CMR-Datumsanzeige: Unter der Kunden-Auftragsnummer steht das Datum des Leads. Gemeinsame Logik `LeadDateService::activity()` wie in der Leadübersicht: `start_at`, sonst `created_at`, einschließlich bestehender Zeitzonenbehandlung über `source`/`metadata_json`. Kein Rückgriff auf CMR, Lieferdatum oder aktuelles Datum. Fehlt ein gültiges Lead-Datum, bleibt „—“. Die frühere CMR-Nachpflege ist für die Transportpreisliste nicht mehr erforderlich; die nachfolgenden Abschnitte sind historische Nachweise, keine Aufforderung, diesen Lauf auszuführen. Vorhandene Extraktionsmetadaten/PDFs bleiben erhalten.

Ausrichtung ausschließlich mit vorhandenen UIkit-/Designklassen: Spaltenüberschriften bündig zu den Inhalten, Aktionen rechts; Abstand nur zwischen mehreren Orts-/Referenzblöcken, kein nachlaufender Leerabstand. Statusmeldung ohne leere Absatzränder. In der geprüften einteiligen Desktopzeile haben beide Eingaben sowie Speichern und Lupe denselben oberen Rand (452,5 px) und dieselbe Höhe (44 px). PLZ und Ort bleiben zweizeilig, Dokumentpaare und Rücksprung im gemeinsamen Kopf erhalten. Kein neues CSS/JS.

Isoliert bestanden: Preis-MariaDB- und HTTP-Regression inklusive Lead-Datum 21.10.2026, Erstellungsdatum-Fallback 23.10.2026 und ausdrücklich abweichendem CMR-Datum 22.10.2026; bisherige Speicher-/Berechtigungs-/Konfliktprüfungen. PHP-Syntax für fünf betroffene Dateien. Desktop 1440 px und Mobil 390 px visuell geprüft, lange Inhalte und mehrere Entladestellen, Speichern/Neuladen und Rücksprung. Designchecker weiterhin 461 Bestandssignale, kein neues Signal im Preisbestandteil. Listenabfrage weiterhin 12 Statements bei 25/52 synthetischen Aufträgen, 48,13/15,75 ms und 2 MiB; keine Aussage zu Produktionslast oder Leistungsverbesserung. Keine zusätzlichen Abfragen je Datensatz, CMR-JSON-Auswertung aus der Liste entfernt.

Uploadumfang dieser Korrektur: drei PHP-Dateien unter `lead_date_update_files` im Manifest. Keine Migration oder Daten-Nachpflege. Lokal geprüft/bereitgestellt; nicht durch den Agenten hochgeladen, aktueller Zielstand nach Nutzerupload noch zu prüfen. Vorher und unmittelbar vor Übergabe nur lesender Serververgleich. Sicherheits-/Mandantenschutz sowie frühere Nachweisgrenzen gelten weiterhin.


## Ergänzung 23.10.2026: PLZ/Ort, CMR und Auftragsdatum

Lade- und Entladeadressen zeigen PLZ und Ort untereinander. Unter jeder Kunden-Auftragsnummer steht das Datum des zugehörigen CMR. Nutzerentscheidung: ausdrücklich kein Eingangs- oder Lieferdatum. Alle Aktionen sind rechtsbündige gemeinsame Icon-Buttons (44 × 44 px); je Teilauftrag ein zusammenbleibendes Paar CMR/Lieferschein mit eindeutigen Tooltips. Gesamtauftragszeilen und Preisbearbeitung bleiben erhalten. Vorhandener Seitenkopf/Rücksprung unverändert.

Dokumente werden über ihre vorhandenen IDs und den bestehenden geschützten `/system/leads/document-download` geöffnet. Die Sammelabfrage gibt nur Dokumente mit passendem Leadbezug zurück. Keine zusätzliche Dateiablage, PDF-Erzeugung, E-Mail oder neue HTTP-Schreibroute. Dokumentpaare werden in derselben begrenzten Teilauftragsabfrage geladen; kein N+1.

Datumserkennung: lokale, ausdrücklich beschriftete `Belegnummer/Datum: … / TT.MM.JJJJ` bzw. `Auftragsdatum: TT.MM.JJJJ`. Ungültige oder widersprüchliche Datumswerte, unbekannte Layouts, gescannte PDFs ohne auslesbaren Text und ältere Aufträge ohne CMR bleiben „—“. Kein OCR und keine Ableitung aus Lieferterminen. Neue Uploads speichern das erkannte Datum additiv als `extracted_json.extracted.order_date` im bestehenden Extraktionsnachweis. Bestehende Kundeneingaben, PDFs und bisherige JSON-Schlüssel werden nicht überschrieben. Vor dem Upload begonnene Formulare können weiterhin ohne dieses Zusatzdatum abgesendet werden; spätere Nachpflege erfasst auch diese.

### Bestehende CMR einmalig auslesen

Keine zusätzliche SQL-Migration. Für ältere Dokumente liegt `tools/backfill-transport-order-dates.php` bei. Der Agent hat es ausschließlich mit synthetischen lokalen Daten ausgeführt. Produktiv ist die Nachpflege noch offen; ohne sie bleiben die bisherigen Datumswerte leer. Der Betreiber führt nach Datei-Upload zunächst eine Vorschau aus (ID des tatsächlich handelnden aktiven globalen Sysadmins einsetzen):

```sh
php tools/backfill-transport-order-dates.php --actor=SYSADMIN_ID --after=0 --limit=25
```

Nach Prüfung derselbe Aufruf mit `--apply`. Folgepakete über den ausgegebenen Wert `next_after`; bei `count=0` sind keine weiteren Kandidaten vorhanden. Fehlerhafte Teilaufträge werden nicht geändert; nach Behebung gezielt mit `--after=TEILAUFTRAGS_ID_MINUS_1 --limit=1` erneut prüfen. Ohne Datum erkannte Dokumente erhalten JSON-null und werden nicht wiederholt ausgelesen. Ein fehlender Hashnachweis oder verändertes PDF wird abgewiesen.

Das Werkzeug ist ausschließlich per CLI erreichbar, standardmäßig lesend, maximal 100 Teilaufträge je Aufruf. Es verwendet den bereits eingerichteten lokalen PDF-Extractor mit Zeit-/Größenlimit und ohne Netzwerk. Dateigröße, gespeicherter SHA-256-Hash, Speicherpfad und Dokument-/Leadbezug werden geprüft. Auslesen außerhalb der Transaktion; optimistischer Vergleich des unveränderten JSON-Snapshots, erneute gesperrte Sysadmin-Prüfung und atomarer Audit-Eintrag beim Schreiben. Fehler rollen die einzelne Ergänzung zurück. Ein Wiederholungslauf überspringt bereits ergänzte Datumsfelder. Betriebsbackup gemäß bestehendem Handbuch; kein Zurückspielen der Datenbank als Rollback. Zurücknehmen der UI-Dateien lässt die additiven Datumsmetadaten erhalten.

### Nachweise dieser Ergänzung

- `transport_order_dates_test.php`: echte synthetische PDFs, explizites Datum versus Liefertermin, mehrdeutig/ungültig/fehlend, Vorschau ohne Schreiben, Übernahme/Neuladen/Wiederholung, unveränderte JSON-Schlüssel, Dateimanipulation, passender/fremder Dokumentbezug, Audit-Rollback, Sysadmin ohne Mitgliedschaft, Leser, gesperrtes Konto und Rollenentzug.
- `transport_order_mariadb_test.php`: 3 Teilaufträge/6 Original-PDFs, Datum im tatsächlichen Einreichungsweg gespeichert, Rollback/Wiederholung/Zugangsprüfung erhalten. Bestehende Validierungs- und beide Adressparser-Tests bestanden.
- Preis-MariaDB-Test: Dokumentpaare und CMR-Datum sowie fremder Dokumentbezug ergänzt; bisherige Rechte-, Dezimal-, Konflikt- und Auditprüfungen bestanden. 25/52 angezeigte Aufträge weiterhin je 12 Statements einschließlich Schema/Rechte, 34,83/6,37 ms, 2 MiB. Frühere Vergleichswerte 21,83/5,97 ms; cacheabhängige Kleinstmessung, keine Leistungsverbesserung oder Produktivlastabnahme behauptet.
- HTTP: Datum, zweizeilige Orte, Dokument-URLs, Formularspeichern/Neuladen/Fehler/CSRF/Signatur/Leserechte bestanden. PHP-/JS-Syntax bestanden; Designchecker weiterhin 461 Bestandssignale, keines im neuen Preisbestandteil.
- Browser lokal mit tatsächlichem Layout: Desktop 1440 px und Mobil 390/320 px, beide Entladestellen, lange Referenzen/Orte, Datum unter Referenz, rechtsbündige zusammenbleibende Dokumentpaare, 44-px-Icons, Fehlerfokus, Speichern/Neuladen, Rücksprung und aktualisierte JS-Inhaltsversion geprüft. Der unveränderte vollständige Downloadcontroller wurde nicht im Browser nachgestellt; Quellenzuordnung und Dateiauflösung separat getestet. Produktive Oberfläche/Download sowie historische Nachpflege bleiben nach Nutzerupload zu prüfen. Isolierte Vorschau ohne produktives Logo und globale Nebenendpunkte.

Upload: sieben Dateien im Feld `cmr_update_files` des Manifests gemeinsam übertragen. Keine `.env`-Änderung. Sicherheit/NIS2-Maßnahmen und Betriebszuständigkeiten aus dem bisherigen Abschnitt gelten weiter; keine rechtliche Konformitätsaussage. Keine Online-Schreibzugriffe.


## Ergänzung 23.10.2026: eigene Seite und Icon-Aktionen

Aktueller Aufbau: Im Kundenprofil unter Leads steht der Link „Transportpreisliste“. Die Tabelle wird auf `/system/customers/transport-prices?id=…` geladen. Kundennamen und Rücksprung unter Leads zeigt der gemeinsame Seitenkopf (`Layout::pageStart`, `page_back_action`). Seitenwechsel und Seitengröße bleiben auf der eigenen Seite; Kunde und gegebenenfalls Mandant bleiben im URL-Kontext. Unbekannte Kunden ergeben HTTP 404. Das Kundenprofil lädt keine Transportauftragsliste mehr. Bestehender Rücksprung des Kundenprofils bleibt unverändert.

Speichern zeigt ausschließlich das vorhandene Lucide-Save-Symbol, Details ausschließlich die UIkit-Lupe. Gemeinsames `wc-button--icon`, 44 × 44 px, Tooltip und auftragsbezogene zugängliche Beschriftung. Tabellenfelder, alle Entladestellen je Gesamtauftrag und der transaktionale Speicherweg bleiben erhalten. Keine neuen Assets, Abhängigkeiten oder Berechtigungen.

Prüfungen dieser Ergänzung: MariaDB-Regression erneut bestanden; HTTP-Prüfung des tatsächlichen Controllers einschließlich Profil-Link, eigener Seite, Pagination-Ziel, unbekanntem Kunden, Speichern/Neuladen, CSRF, Signatur, veraltetem Formular, Fehlern und Leserrechten bestanden. Bestehender Mandanten-Lead-View-Test und Syntaxprüfung von acht betroffenen PHP-Dateien bestanden. Designchecker weiterhin 461 Bestandssignale, kein neues Signal im Preisbestandteil. Datenabfragen der Listenfunktion bei 25/52 synthetischen Aufträgen weiterhin je 12 Statements einschließlich Schema/Rechte (21,83/5,97 ms, 2 MiB); zusätzlich eine begrenzte Kundennamensabfrage auf der eigenen Seite. Keine Aussage zu Produktivlast.

Visuell lokal mit echtem Layout/Seitenkopf und synthetischen Daten: Desktop 1440 px, Mobil 390/320 px, lange Namen und zweite Entladestelle, Speichern per Icon mit Neuladen, Feldfehler/Fokus und Korrektur, Leerzustand, reine Leseranzeige, Profil-Link und Rückkehr in den ausgewählten Leads-Reiter geprüft. Bei 320 px nutzt die gemeinsame Paginierung ihre horizontale Scrollfläche. Das Profilumfeld im Testrouter ist synthetisch; sein Leadbereich und Tabskript stammen unverändert aus der View. Logo und globale Nebenendpunkte fehlen in der isolierten Vorschau. Vollständiger Kundenakt und tatsächliches Zielsystem bleiben nach Nutzerupload zu prüfen.

Upload für diese Ergänzung: die sechs PHP-Dateien unter `page_update_files` im Uploadmanifest gemeinsam übertragen. Keine zusätzliche Migration; Migration 467 bleibt Voraussetzung der bestehenden Preisfunktion. SQL- und JS-Datei sind unverändert. Kein Online-Schreibzugriff erfolgt. Der lesende Serververgleich vor Änderung ergab für alle acht Dateien den ursprünglichen lokal bereitgestellten Stand; vor Bereitstellung erneut verglichen. Eine ausgeführte produktive Datenbankmigration wurde dabei nicht geprüft. Die nachfolgenden Abschnitte dokumentieren zusätzlich die ursprüngliche Einführung und deren damalige Prüfungen.


Stand 23.10.2026: lokal in isolierter Arbeitskopie umgesetzt und geprüft. Nach abschließendem Hashabgleich im normalen Projektordner für den Nutzerupload bereitgestellt. Kein Online-Schreibzugriff, kein Upload, keine produktive Migration und keine produktive Abnahme erfolgt.

## Vereinbarter Umfang

Kundenprofil → Leads → unterhalb der bestehenden Lead-Liste: **Transportpreisliste**. Je Gesamtauftrag genau eine Zeile mit Auftragsnummer des Kunden, PLZ/Ort Ladestelle, PLZ/Ort Entladestelle, interner Auftragsnummer und Preis in EUR. Mehrere Teilaufträge erscheinen nummeriert innerhalb derselben Zeile; auch weitere Entladestellen werden aus den vorhandenen Teilaufträgen übernommen. Keine zusätzlichen Adressfelder oder neue Erfassung von Entladestellen.

Interne Auftragsnummer und Gesamtpreis sind direkt pro Tabellenzeile wartbar, mit „Speichern“ und geschütztem Detailsprung zum bestehenden Lead. Beides kann leer bleiben; 0,00 ist ein tatsächlicher Preis und nicht „unbekannt“. Preise unterstützen Dezimalkomma/-punkt, bis zu zwei Nachkommastellen und deutsche Tausendergruppen mit Dezimalkomma. Ungültige Werte werden feldbezogen markiert und fokussiert; Eingaben bleiben erhalten. Bei konkurrierender Änderung wird die alte Formularversion abgewiesen. Pro Seite 25/50/100 Aufträge; alle sichtbaren älteren Aufträge bleiben über die Seitennavigation erreichbar.

Quelle sind gespeicherte öffentliche Bestellungen (`public_lead_requests.request_kind='order'`) mit zugehörigem, nicht gelöschtem Kundenlead. Dokumentaufträge erhalten Referenzen und sämtliche Stationen aus `public_transport_order_parts`; ältere einfache Bestellungen verwenden ihre gespeicherte Lade-/Entladeadresse. Fehlt dort eine Kundenreferenz, erscheint „—“; die interne Systemtoken-Nummer wird nicht als Kundennummer ausgegeben. Freitext, E-Mails und PDFs werden hierfür nicht neu interpretiert. Kundenwunschpreise (`target_price`) werden nicht als bestätigter Gesamtpreis übernommen.

## Übergabe und Aktivierung

Exakter Uploadumfang mit Prüfsummen: `kunden-transportpreisliste-upload.json`. Acht Laufzeit-/Migrationsdateien gemeinsam berücksichtigen. Die Tests und diese Dokumentation müssen nicht auf den Webserver.

1. Betroffene vorhandene Serverdateien und Datenbank nach bestehendem Betriebsverfahren sichern; parallele Änderungen vor Upload vergleichen.
2. Migration `_database/migrations/467_customer_transport_prices.sql` einmal über den bestehenden Migrationsweg ausführen. Sie erzeugt ausschließlich die neue Tabelle `customer_transport_prices`; keine Umschreibung bestehender Aufträge, kein Backfill, kein Featureflag und keine `.env`-Änderung. Wiederholung lokal geprüft. Bestehende Tabelle `public_lead_requests` muss vorhanden sein.
3. Die sieben Laufzeitdateien laut Manifest hochladen. Bei noch fehlender Migration erscheint im neuen Abschnitt ein Installationshinweis; die bestehenden Leads bleiben erhalten.
4. Kundenprofil normal neu laden. Im Reiter Leads die neue Liste unter dem unveränderten Leadbereich prüfen. Der neue JavaScript-Link enthält einen Inhalts-Hash, kein Hard-Reload erforderlich.
5. Nach Upload lesende Abnahme von Reihenfolge, Stationen, Berechtigungen, Desktop/Mobil und geladenem Asset durchführen. Ein produktiver Speichertest benötigt einen konkret genehmigten Testauftrag. In diesem Auftrag wurde kein operativer Datensatz zu Testzwecken geändert.

Rückweg: nur die drei ergänzten Einhängezeilen in Controller, Routes und Kundenansicht aus dem gesicherten, zwischenzeitlich abgeglichenen Stand zurücknehmen; nicht pauschal ältere vollständige Dateien über parallele Änderungen kopieren. Neue Preisdatentabelle und Auditdaten behalten. Kein Datenbank-Restore erforderlich. Neue Dateien können unreferenziert liegen bleiben.

## Technik und Schutzprüfungen

Benannter Controller `CustomerTransportPriceController`, Service `CustomerTransportPrices`, abgegrenzte View und JS. Deklarative POST-Route mit `customers.edit`; keine Erweiterung des Frontcontrollers oder der Übergangs-Handler. Drei vorhandene Dateien erhalten jeweils eine Einhängezeile. Kunden-/Leadnavigation und bestehender `page_back_action('/system/customers', 'Zur Übersicht')` bleiben unverändert; der neue Abschnitt hat keinen zusätzlichen Rücksprung.

Anzeige verwendet denselben Lead-Mandantenkontext wie die Kundenansicht, einschließlich des bisherigen eingeschränkten Lead-Lesemodells im Angebotspilot. Formularsignatur bindet Benutzer, Kunde, Auftrag, Mandant, Betriebsmodus und Versionsstand. CSRF, aktuelle Konto-/Rollenprüfung und aktuelle Lead-Schreibberechtigung gelten beim Speichern erneut innerhalb der Transaktion. Aktive globale Sysadmins bleiben ohne Einzelgrant/Mitgliedschaft zugriffsberechtigt; Rollenansicht, technische Mandantenfreigaben und Geräteprüfung bleiben wirksam. Eine Änderung des Betriebsmodus macht offene Preisformulare ungültig; ein anderer ausgewählter Mandant überschreibt nicht ihren signierten Kontext.

Preisänderung und Audit-Eintrag werden zusammen committed; ein Auditfehler rollt die Änderung zurück. Kundeneingaben, Original-PDFs, bestehende Auftragsdaten und Versandabläufe werden nicht geändert. Es gibt keinen neuen Nachrichtenversand und keine externen Dienste. Schemaabfragen verwenden ausschließlich `DatabaseSchema`; keine Laufzeit-DDL.

## Nachweise und Grenzen

Isolierte Kopie: `/private/tmp/weconnect-customer-transport-prices-20261023/work`. Eigene lokale MariaDB-Instanz: `/private/tmp/weconnect-mariadb-501-transportprices20261023`, nur Unix-Socket, Netzwerk und Events aus. Synthetische Kunden und Aufträge, keine Produktionsdatenbank oder produktiven Versanddienste. Test-HTTP-Server nur auf `127.0.0.1:8798`; Testrouter verweigert außerhalb der explizit benannten `/private/tmp`-Kopie den Start.

- `tests/customer_transport_prices_mariadb_test.php`: Migration zweimal; Gesamtauftrag mit zwei Entladestellen; Pagination; exakte Preisnormalisierung; Speichern/Neuladen/Leeren/0; ungültige Werte; veraltete Formulare; fremder Kunde/Mandant; Sysadmin ohne Mitgliedschaft/Einzelgrant; Editor und Leser; Kontosperre, Rollenentzug und Rollenansicht; vollständiger Rollback bei Auditfehler; unveränderte Originalaufträge.
- `tests/customer_transport_prices_http_test.py`: tatsächlicher Controller über den isolierten Testserver; Speichern/Neuladen, Signaturmanipulation, CSRF, Konflikt, Feldfehler, Leerzustand, Leseranzeige und verbotener Leser-POST.
- Bestandsregressionen: `customer_tenant_leads_view_test.php`, `transport_order_validation_test.php`, `transport_order_mail_test.php`, `transport_order_mariadb_test.php` bestanden. Letzterer prüft drei Teilaufträge/sechs PDFs, atomaren Rollback, Wiederholung und Codeentzug ohne realen Versand.
- PHP-Syntax für neun neue/betroffene PHP-Dateien und JS-Syntax bestanden. `graphics-guidelines-check.php`: 461 Bestandssignale, keine Treffer im neuen Bestandteil. Keine pauschale Konformitätsaussage zum unveränderten Gesamtbestand.
- Browserprüfung mit tatsächlichem Preiscontroller, globalen Assets sowie aus der aktuellen Kundenansicht entnommenem unverändertem Leadbereich und Tabskript. 1440/1024 px Desktop, 390/320 px Mobil: nummerierte Stationen, lange Referenzen/Ortsnamen, normale/gespeicherte/leere Werte, Fehlerfarbe und Fokus, Eingaben erhalten, Fehlerentfernung, 44-px-Eingaben, fluchtende Desktopfelder, Seitenwechsel/Seitengröße und Tabwechsel geprüft. Responsive Tabelle, globale Eingaben/Buttons, Fehlerfarbe, Zeilenlink und Paginierung verwendet; kein neues CSS. Die zunächst überlangen Spaltenüberschriften und mobile Paginierungsbeschriftung wurden innerhalb des neuen Bestandteils korrigiert und erneut geprüft.
- Lesender aktueller Produktivvergleich vor Umsetzung: betroffene Bestandsdateien und Transportdaten-Renderergrundlagen bytegleich. Aktuelles Kundenprofil und Transportlead im Browser lesend geprüft. Kurz vor Übergabe erneuter Dateihashvergleich; kein Produktionsschreibzugriff.
- Lokal 25 bzw. 52 angezeigte synthetische Aufträge: jeweils **12 SQL-Statements inklusive Schema-/Berechtigungsabfragen** auf ungecachter Test-PDO; keine Abfrage je Datensatz. Datenabfragen: Count, begrenzte Auftragsliste, eine gemeinsame Teilauftragsabfrage. Gemessen 14,22 bzw. 4,16 ms, Spitzenspeicher 2 MiB. Kein Vorher-/Nachher-Leistungsgewinn behauptet: die Funktion ist neu und die Läufe sind cacheabhängig. EXPLAIN dokumentiert beim kleinen 55-Auftragsbestand Fullscan/Filesort über `public_lead_requests`; Lead-Primärschlüssel und Anfrage-Leadindex stehen zur Verfügung. Kein Nachweis für Produktionsmengen, Online-DDL-Sperrzeiten oder Last unter Parallelbetrieb.
- Vollständiger produktiver Kundenakt einschließlich aller anderen Reiter, Linux-Serverlaufzeit, kompletter Mandanten-Workspace im Browser und Aktivierung sind nicht abgenommen. Die synthetische Vorschau ersetzt die Zielsystemabnahme nicht. Nach Nutzerupload offen: tatsächlich ausgeliefertes Asset und Gesamtansicht prüfen; produktiver Schreibtest ausschließlich nach konkreter Freigabe.

## Sicherheit und NIS2

Maßnahmen im Auftrag: aktuelle Rechte-/Mandantengrenzen, signierte Bindung, CSRF, begrenztes Lesen, Eingabeprüfung/HTML-Escaping, Konkurrenzschutz, atomarer Auditnachweis, additive Migration und datenbewahrender Rückweg. Keine neuen Abhängigkeiten, Berechtigungsgrants oder Secrets. Bestehende Melde-/Wiederherstellungszuständigkeiten aus `_manual/07-sicherheit-und-notfall.md` bleiben bestehen.

EU-Grundlage der bestehenden Projektvorgabe: [NIS2, Artikel 20/21/23](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de). Österreichische Grundlagen am 23.10.2026 geprüft: [NISG 2026, RIS](https://ris.bka.gv.at/Dokumente/Bundesnormen/NOR40273861/NOR40273861.pdf) und [Bundesamt für Cybersicherheit, Inkrafttreten/Übergangsfragen](https://www.bundesamt-cybersicherheit.gv.at/faq/gesetzgebung.html). Laut Behörde vollständig seit 01.10.2026 in Kraft. Unternehmensspezifische rechtliche Betroffenheit und organisatorische Pflichten werden mit diesem abgegrenzten Softwareauftrag nicht neu festgestellt; keine NIS2-Konformität behauptet.
