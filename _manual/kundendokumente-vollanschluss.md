> **Aktuell 19.10.2026 – Kundendokument-Teilpaket produktiv abgenommen:** Dokumentbetrieb und Originalablage aktiv; genehmigte Layoutkorrekturen im Zielsystem auf Desktop/Mobil abgenommen. Nutzer bestätigt alle drei Testmails sowie Speichern und Öffnen des öffentlichen PDFs vor Widerruf; Originaldownload bereits separat bestätigt. Testlink bleibt widerrufen, keine weitere Testmail und kein weiterer Laufzeitupload erforderlich. Letzte DB-Bestandskontrolle unverändert 13:14 Uhr. Die WeMail-Postfachabweichung bleibt als separater, ungeklärter Befund offen; übrige Mandanten-Arbeitspakete bleiben eigenständig.



# Kundendokumente: vollständiger Mandantenanschluss

Stand: 19.10.2026. **Vollanschluss, Angebots-Lesezugriff und Audit-ID-Korrektur ausgeliefert, aktiviert und im abgegrenzten Kundendokumentumfang produktiv abgenommen.** Frühere Vorbereitungs-/Suspendierungsangaben unten sind chronologische Zwischenstände.

## Auftrag und bestätigte Fachregeln

Bearbeiten, Neuanlage, Wiederherstellen, Upload, interne/externe Zustellung und „Freigeben und senden“ an die vorhandenen Ansichten anschließen. Bestehende ID-Links, interne Downloads sowie öffentliche Token-/PDF-/Dateiabrufe absichern. Ungeklärten Versand administrativ mit Nachweis schließen. Produktionsrouten und offene Formulare kompatibel weiterführen.

Ungebundene Dokumente benötigen mandantenbezogenen Kundenzugriff und eigene Dokumentrechte; gebundene Dokumente zusätzlich den Angebotszugriff. Kein pauschaler Ersatz durch `customers.edit`. Globale aktive Sysadmins verwenden dieselben Live-Prüfungen und benötigen keine Mitgliedschaft oder Einzelgrants. Gesperrte Konten/Rollenentzug bleiben wirksam. Dokumentfreigabe durch Sysadmins darf die bereits bestätigte direkte Entscheidung unabhängig von Prüferzuordnung/„1 von X“/„X von X“ nutzen. Keine fremden Zustimmungen werden fingiert.

Genehmigte sichtbare Erweiterung: „Versandklärung“ unter dem Versandhinweis, eigenes elftes Recht `documents.delivery.reconcile`, Beleg, Ergebnis „Versand bestätigt“/„Nicht versendet bestätigt“ und Pflichtbegründung im vorhandenen Angebots-Mail-Editor mit Variablenauswahl. Die Klärung versendet nichts erneut. Die bisherigen 39 Angebotsrechte und alte signierte Zehn-Dokumentrechte-Formulare bleiben kompatibel; das elfte Recht wird bei alten Formularen erhalten, nicht implizit vergeben.

## Technischer Stand

- Gemeinsame Zugriffsklasse und SQL-Lesefilter; Detail, Bearbeitung, Listen und eingebettete Kunden-/Angebotsbereiche verwenden dieselbe Datensatzgrenze. Der tatsächlich handelnde Benutzer wird beim Schreiben erneut innerhalb der Transaktion geprüft.
- Optimistische Dokumentversion, ursprünglicher und neuer Kunden-/Angebotsbezug, unveränderte historische Versionen, atomare Speicherung/Audit und Wiederholungsschutz. Bestehende Nummerierung, Statuswechsel und Freigabe-/Versandreihenfolge erhalten.
- Pro hochgeladener Datei eigene Transaktion, bestehender Teilerfolg bei Mehrfachupload. Fehler vor Commit entfernen die verschobene Datei; bei unklarem Commit wird keine möglicherweise bereits gespeicherte Datei gelöscht. Speicherpfade, Symlinks, Größe und Inhalt werden geprüft.
- Dauerhafter Zustellungsplan und Versandclaim vor Transport. Fehlender/ungeklärter Beleg führt nicht zu automatischem Neuversand. Bestätigte Zustellung erzeugt die bisherigen fachlichen Verlaufseinträge. Die administrative Klärung ist getrennt vom Transport und atomar protokolliert.
- Bestehende ID-Links leiten Mandant/Angebot aus dem Dokument ab. Explizite widersprechende Angaben und fremder Arbeitsmandant werden abgewiesen. Keine stille Workspace-Umschaltung. Öffentliche Tokens benötigen freigegebenen aktuellen Datensatz, aktiven Mandanten und passende Domain; Widerruf wirkt unmittelbar. Signierte Formulare ersetzen weder CSRF noch MFA/Geräteprüfung.
- Interne/öffentliche PDF-Ausgabe verwendet denselben bisherigen Renderer und private Kopien freigegebener Anlagen. Kein PDF-Layout geändert. Öffentliche Downloadnachweise werden mit dem Abruf atomar geschrieben; Referrer-Abfrageparameter werden nicht protokolliert.
- Migration 455 ist additiv und wiederholbar: Operationen, Zustellungen, Versandklärungen, Legacybindung/Baselines und Request-Leases. Keine automatische Zuordnung unbekannter Datensätze, keine Aktivierung und keine Änderung historischer Tokens/PDFs.
- Dokumentbetrieb hat eine eigene DB-Freigabe. Vor erster Aktivierung bleibt der alte Weg ausgewählt. Bereits aktivierte Routen fallen beim Abschalten nicht wieder auf globale Legacyzugriffe zurück. Die spätere Abschaltung blockiert nur den neuen Dokumentbereich, sie ist kein Datenbank-Restore.
- Ein kurzer Entscheidungslock und verbindungsgebundene Request-Leases verhindern, dass eine Aktivierung eine bereits laufende alte Dokumentanfrage überholt. Bei laufenden Altanfragen bleibt die Aktivierung aus; der Betrieb läuft weiter. Keine Wartungsphase, globale Schreibsperre oder Abmeldung.
- Übergangsformulare können vor Aktivierung unsichtbar signiert werden. Ein Signaturstand wird nur übernommen, wenn er den tatsächlich dargestellten Daten entspricht. Alte unsignierte und authentisch abgelaufene Formulare werden gemäß Nutzerfreigabe vom 17.10.2026 zunächst ausschließlich wiederangezeigt; eine Deployment-Baseline wird niemals als ursprüngliche Browserversion verwendet.
- Ein weiterer Erzeuger wurde gefunden: WeMail-Kundenanhänge (`storeExternalBytes`). Der neue Schreibdienst bindet Kundenrecht, Uploadrecht, Workspace und Mailquelle; wiederholter Auftrag erzeugt keine zweite Datei. Das bestehende Formular trägt die unsichtbare Quellenbindung. Der genehmigte Rücksprung „Zurück zu WeMail“ steht mit unverändertem Ziel im gemeinsamen Kopf; Kunden- und Lead-Zuordnung behalten ihre Felder.

## Nachweise in der isolierten Arbeitskopie

Nachweise liegen unter `evidence/`, Tests unter `tests/`. Es wurden markierte synthetische MariaDB-Datenbanken verwendet und anschließend gelöscht. HTTP-Sitzungen simulieren nur die Anmeldung; Zugriffe verwenden tatsächliche Auth-/CSRF-/Workspace-Prüfungen und Produktionsrouten. Transport ist abgefangen oder im lokalen HTTP gesperrt. Keine Microsoft- oder echten E-Mail-Testaktionen.

- 173 native Fälle einschließlich 16 PDF- und drei Migrations-/Lastfällen: Rechte, Sysadmin/Rollenentzug, Versionierung, Replay, Migration, Upload/Import, Zustellung, Klärung, private/öffentliche Ausgaben, zwei parallele DB-Verbindungen bei Umschaltung.
- 103 Dokument-HTTP-Fälle: tatsächliche Speicher-/Restore-/Upload-/Versand-/Klärungsrouten, Multipart-Teilerfolg, Audit-Rollback mit Dateibereinigung, Beibehaltung fehlerhafter Eingaben, Token/Host/Widerruf, alte ID-Links, CSRF, Kontextmanipulation und Workspace-Rundwechsel. Einschließlich reiner Kontextprüfung des Mailimports ohne Microsoft-Zugriff und Übergangssignaturen.
- 68 Rechte-HTTP-Fälle, 65 native Rechteverwaltungsfälle, 38 Rechteformularfälle; alte zehn Rechte erhalten das elfte Recht und bleiben versionsgebunden.
- 128 bisherige Benachrichtigungsfälle nach gemeinsamer Zugriffsänderung erneut bestanden; 151 Seitensnapshot- und 31 Aktions-/Personenregressionen bestanden.
- 34 Dokument- und zwölf Rechte-Browserfälle bei 1440/390: unveränderte Feldgeometrie von Bearbeitung, Neuanlage, Übersicht, Kunden-/Angebots-Uploadflächen; Rücksprünge im gemeinsamen Kopf; Versandklärung mit langen Belegen, Zweispaltigkeit/Mobilumbruch, Editor/Variablen und echtem Submit. Der zunächst gefundene Browserblocker durch ein verborgenes Pflicht-Textarea wurde im neuen genehmigten Bereich behoben. Pflichtprüfung bleibt serverseitig.
- PDF: gebunden/ungebunden, mit/ohne PDF- und Textanlage, intern/öffentlich. Vollständiger Text gleich, gerenderte Seiten pixelgleich, eingebettete Anlagebytes gleich, bisheriger PDF-Schutz erhalten. Synthetisches Briefpapier; keine produktive Vorlagenabnahme.

Bekannte Bestandsgrenzen: Die mobile Versionstabelle erzeugt ebenso wie die unveränderte Referenz horizontalen Überlauf; auf der Angebotsdokumentseite liegen historische Tabellenspalten weiterhin außerhalb des ersten mobilen Ausschnitts. Das wurde nicht nebenbei umgestaltet. Browserprüfungen verwenden einen synthetischen äußeren Seitenrahmen; tatsächliche Zielsystemabnahme nach Nutzerupload ist weiterhin erforderlich.

## Bestätigter Altformularübergang und Abschlussstand

Alle drei Rückfragen sind am 17.10.2026 ausdrücklich bestätigt und umgesetzt. Alte Bearbeitungsformulare zeigen dieselbe vollständige Ansicht mit erhaltenem Titel, Betreff, HTML, Datum, Auswahlen und Anlagen; ein geleertes Datum, entfernter Angebotsbezug und abgewählte Anlagen bleiben leer. Nicht mehr zulässige Auswahlen werden ausschließlich mit der übermittelten ID angezeigt, ohne fremde Stammdaten nachzuladen; die Schreibprüfung bleibt bindend.

Alte Restore-, Freigabe- und Versandaktionen führen zunächst nichts aus. Die vorhandene Aktion bekommt einen aktuellen Signaturstand und muss erneut betätigt werden. Beim Wiederherstellen bleibt die ursprünglich gewählte Versions-ID erhalten; das eigene Restore-Recht ist unabhängig vom Bearbeitungsrecht. Entzogene Aktionen bleiben sichtbar, aber gesperrt und ohne Schreibsignatur. Eine alte kombinierte Freigabe-/Versandaktion wird bei geändertem Status nicht stillschweigend in eine andere Aktion umgewandelt. Authentisch abgelaufene Signaturen erhalten denselben reinen Wiederanzeigeweg; manipulierte Signaturen und abweichender Workspace werden nicht als Altformular akzeptiert.

Der vorhandene Angebots-Mail-Editor mit Variablenauswahl bleibt eingebunden. Historische Klartexte erhalten ein eigenes Textformat: wörtliche Variablen, JSON und HTML-Zeichen bleiben Text. 22 Textadapterfälle bestanden. Native Pflichtprüfung bleibt für externe Nachrichten erhalten; die verborgene Editor-Textarea blockiert den Browser-Submit nicht mehr. Der dauerhafte Vergleichshinweis verwendet `Ui::alert`.

Ein zusätzlicher Regressionstest deckt das Entfernen/Wiederherstellen des Angebotsbezugs nach einer Prüfanforderung ab. Historische Versandnachweise behalten den ursprünglichen Angebotsbezug und blockieren die aktuelle Detailseite nicht. Es werden keine historischen Nachweise umgeschrieben.

Die Laufzeitdateien und SQL-Dateien stehen nach abgeschlossener Übernahme an ihren vorgesehenen relativen Pfaden im normalen Projektordner. Maßgeblicher Umfang und Hashwerte: [Uploadmanifest](kundendokumente-vollanschluss-upload.json). Es gibt keine ausstehende fachliche oder Layoutentscheidung zu diesem Paket. Offen bleiben Nutzerupload, produktive Daten-/Betriebsvoraussetzungen, getrennte Aktivierung und Zielsystemabnahme; dadurch ist noch keine produktive Mandantenfähigkeit bestätigt.

## Betrieb und Sicherheit

Vor Aktivierung vollständige dokumentierte Mandantenzuordnung, Tabellen und Indizes prüfen; keine unbekannten oder fremden Bezüge automatisch reparieren. Vollständiges zusammengehöriges Dateipaket nachweisen und noch vor dem Deployment gestartete, ungeschützte PHP-Anfragen vollständig auslaufen lassen. Vorbereitung, Dateiübernahme, Nutzerupload, Freigabe und produktive Abnahme sind getrennte Schritte. Es gibt kein pauschales Datenbank-Zurückspielen als Rückweg.

Neue Journale enthalten Empfänger, Nachrichtentext, Belege und Begründungen. Zugriff nur im eigenen Dokumentkontext; Aufbewahrung, Sicherung/Wiederherstellung, personelle Zuständigkeit für Versandklärung und Monitoring sind betrieblich festzulegen. Ungeklärte Versuche anhand belastbarer Transport-/Providerbelege klären; kein automatischer Retry und kein vermeintlicher Erfolg ohne Beleg. Eine Sperre nach Aktivierung darf keine ungefilterten Altpfade freigeben.

NIS2-Bezug im betroffenen Umfang: sichere Entwicklung, dokumentierte Zugriffstrennung, aktuelle Konto-/Rollenprüfung, MFA/Geräteprüfung der HTTP-Pfade, atomare Sicherheitsnachweise, keine Secret-/SQL-Offenlegung in Fehlern, sichere Dateispeicherung und kontrollierte Wiederherstellung. Projektgrundlage und betriebliche Zuständigkeiten bleiben `_manual/07-sicherheit-und-notfall.md` und die dort geprüften offiziellen Quellen. Rechtliche Betroffenheit, Meldepflichten und organisatorische Maßnahmen werden durch diese Implementierung nicht entschieden oder erfüllt; keine NIS2-Konformitätsaussage.


## Upload und getrennte Betriebsfreigabe

`/opt/plesk/php/8.5/bin/php tools/tenant-customer-documents.php --json` liest Zählwerte ohne Dokumentinhalt, Empfänger oder Tokens. Die Prüfung meldet fehlende Mandanten/Kunden, widersprüchliche Angebots-/Ansprechpartnerbezüge, fremde/fehlende Anlagen und nicht freigegebene Brieffirmen. Die Statusausgabe ist eine konsistente Lesemomentaufnahme; keine Datenreparatur. Ungültige Bezüge verhindern die Aktivierung.

Vor Aktivierung Migrationen 453/454/455 sowie die ergänzte Schemamigration 456 und die gesondert bestätigte Mandantenzuordnung prüfen. 453/454 sind unverändert mitgelieferte Voraussetzungen; 455 ergänzt die Betriebsjournale, 456 die im Produktivbestand noch fehlende nullable Mandantenspalte und ihren Index. Keine pauschale Ausführung sämtlicher offener Projektmigrationen. Vorher ausschließlich den benötigten Umfang mit dem tatsächlichen Schema und der Migrationshistorie abgleichen. Vollständige Dateien zuerst bereitstellen und vom Nutzer hochladen lassen; anschließend bestehende PHP-Anfragen, die noch den alten Code ohne Lease ausführen, auslaufen lassen und betrieblich nachweisen. Kein Wartungsmodus und keine Abmeldung. Die neue Lease schützt erst Anfragen, die das vollständige Paket bereits geladen haben.

- Vorbereitung: `/opt/plesk/php/8.5/bin/php tools/tenant-customer-documents.php --prepare --actor=<Sysadmin-ID> --legacy-tenant=<bestätigte-Wenzel-ID> --confirm=PREPARE_DOCUMENT_COMPATIBILITY_V1 --json`. Pro Dokument kurze Transaktion; fortsetzbar, Baselines werden nicht überschrieben. Parallel neu entstandene Dokumente erfordern erneute Vorbereitung. Eine Baseline ist **keine** Signatur eines schon vorher geöffneten Browserformulars.
- Aktivierung erst nach vollständigem Kompatibilitätsnachweis: `--activate --actor=<Sysadmin-ID> --legacy-tenant=<bestätigte-Wenzel-ID> --confirm=DOCUMENT_PACKAGE_COMPATIBILITY_ACCEPTED_V1 --json`. Laufende geschützte Altanfragen verhindern den Schalter, ohne ihren Betrieb zu unterbrechen. Live-Sysadmin, Bezugskontrolle, DB-Schalter und Audit sind transaktional. Die ausdrückliche CLI-Bestätigung ist eine betriebliche Bestätigung, kein automatisch erbrachter Paket-/Zielsystemnachweis.
- Gezielte Abschaltung nach erster Aktivierung: `--suspend --actor=<Sysadmin-ID> --confirm=SUSPEND_TENANT_DOCUMENTS_V1 --json`. Neue Dokumentzugriffe werden gesperrt; die mandantengeprüften Routen bleiben gewählt. Bereits begonnene neue Transaktionen können noch abschließen. Unklare Transporte nicht wiederholen, sondern anhand von Providerbelegen klären.
- Rückweg: Dateien/DB/Journale vor Nutzerupload sichern. Nach erster Aktivierung keine alten globalen Controller und keinen pauschalen DB-Restore einspielen. Zwischenzeitlich geschriebene Dokumente, Versionshistorie und Versandclaims erhalten; gezielt abschalten und vorwärts reparieren. Nach Nutzerupload zunächst lesende Zielabnahme einschließlich Hosts/Assets/Kopf/Mobil, anschließend getrennte Betriebsfreigabe. Produktive Schreib-/Mailtests nur mit konkret autorisiertem Fall und Empfängern.

Migration 455 verwendet ausschließlich additive `CREATE TABLE IF NOT EXISTS`, keine Änderung bestehender Dokumentzeilen oder Historien. Synthetischer Wiederholungslauf: 0,69 ms ohne Datenänderung; Vorbereitung von 1.000 zusätzlichen Dokumenten rund 390 ms, Wiederholung ohne ersetzte Baselines rund 446 ms. Diese Werte stammen von der lokalen Testinstanz und sagen nichts Belastbares über Produktionsdatenmenge, I/O, gleichzeitige Last oder Metadata-Lock-Wartezeit aus. Vor Ausführung im Betrieb Sicherungszustand, Tabellenbestand und laufende Sperren prüfen; bei Konflikt abbrechen/erneut ausführen, keine Sperrgrenzen stillschweigend lockern.

Formulare mit gültiger Übergangssignatur wurden über tatsächliche Alt-GET- und Neu-POST-Routen geprüft. Alte Aktionen mit inzwischen geändertem Inhalt schreiben/versenden nichts. Signaturen enthalten weiterhin ein Ablaufdatum; authentisch abgelaufene Formulare werden ohne Schreibwirkung mit ihren Eingaben wiederangezeigt. Erst ein neuer ausdrücklicher Submit kann schreiben.


## Letzte lokale Qualitätsprüfung

86 PHP-/JavaScript-/Python-Syntaxprüfungen einschließlich der unveränderten Referenzansichten bestanden. Die strenge Designprüfung der sechs geänderten Dokument-/Angebots-/Rechte-Views ist grün. Beim vollständigen Kunden-View meldet derselbe Scanner 20 Bestandsstellen: 19 Quellzeilen sind exakt gleich, auf der verbleibenden Zeile wurde nur die Rechtebedingung geändert; beide vorhandenen `gap`-Inline-Stile sind identisch. Die WeMail-Referenz enthält unverändert einen Inline-gap-Stil; der Anschluss führt keinen neuen Designwert ein. Keine Behauptung einer global fehlerfreien Bestandsseite. Geometrievergleich der betroffenen Felder und visueller Vergleich auf Desktop/Mobil bestanden; bestehende mobile Tabellenbeschränkungen bleiben oben dokumentiert.

Der frische lesende SFTP-Abgleich vom 17.10.2026 zeigt bei den betroffenen Bestandsdateien keine Änderung seit der aufgenommenen Serverreferenz. Zwei bereits zuvor bereitgestellte HTTP-Klassen fehlen weiterhin auf dem Server; die Detail-View liegt dort noch im älteren aufgenommenen Stand. Das Gesamtpaket enthält deren aktuelle Fassungen. Vorhandene parallele Projektänderungen wurden nicht überschrieben.

Die vollständigen Prüfberichte stehen im Projekt unter `_docs/mandantenfaehigkeit/kundendokumente-vollanschluss-2026-10-17/`. Tests und ausschließlich synthetische Referenzansichten sind im Manifest separat aufgeführt und nicht Teil des Serveruploads. Tests nur in einer isolierten `/private/tmp`-Kopie mit eigenem Storage und markierter lokaler Testdatenbank ausführen; niemals mit produktiver `.env` oder produktivem Storage.

### Reihenfolge und verbleibende Betriebsvoraussetzungen

1. Dateien/DB/Journale sichern. Die aktuelle Projektfassung verwenden, keine älteren Teilpakete darüberkopieren. Unterstützende Dienste und Assets zuerst, danach Views/Controller; `app/Http/routes.php` zuletzt. Das Manifest nennt die genaue Reihenfolge. Während des Uploads bleibt die Dokumentfreigabe ausgeschaltet.
2. SQL 453/454/455 mit vorhandenem Schema und Migrationshistorie abgleichen; ihre Tabellen wurden am 17.10.2026 bereits vorgefunden. Die fehlende Mandantenspalte mit der separat bereitgestellten Migration 456 ergänzen und Ergebnis prüfen. Keine Rechte automatisch vergeben. Fachlich benötigte eigene Dokumentrechte und Kundenzugriffe vor Betriebsfreigabe prüfen.
3. `/opt/plesk/php/8.5/bin/php tools/tenant-customer-documents.php --json` lesend ausführen. Unzugeordnete historische Dokumente und während des bisherigen Betriebs neu entstandene NULL-Zuordnungen sind eine **gesonderte Datenvoraussetzung**: konkrete Dokumente und Eigentümer prüfen, ausschließlich bestätigte Zuordnungen additiv nachführen. Das Paket rät keine Eigentümerschaft und schreibt keine unbekannten Datensätze pauschal Wenzel zu. `--prepare` allein erledigt diesen Schritt nicht. Widersprüchliche Bezüge müssen vor Aktivierung geklärt sein.
4. Bestehende Anfragen ohne neues Lease vollständig auslaufen lassen, anschließend Vorbereitung wiederholbar ausführen. Bei neu hinzugekommenen Datensätzen Zuordnung/Vorbereitung nachziehen; eine laufende Altanfrage verhindert die Aktivierung und bleibt selbst ungestört.
5. Nach Nutzerupload zuerst tatsächliche Desktop-/Mobilansichten, normale Asset-Neuladung, alte ID-Links und konfigurierte Zielhosts lesend abnehmen. Erst nach erfüllten Voraussetzungen separat aktivieren. Kein allgemeiner Angebots-Rollout und kein produktiver Testversand durch dieses Paket.

Offene Zielabnahme: echter äußerer Seitenrahmen, aktuelle produktive Datenmenge/Sperrzeiten, alle tatsächlich verwendeten Mandantendomains, autorisierte Rollenvergabe, ausgelieferte Komponenten/Assets und ein gesondert autorisierter produktiver Fachtest. Die bestehenden mobilen Tabellenbeschränkungen sind unverändert und oben dokumentiert.

## Kumulativer Routenstand: KV-Bearbeitung, 17.10.2026

Die gemeinsame `app/Http/routes.php` enthält zusätzlich die zwei deklarativen Routen zur KV-Einleitungsbearbeitung. Sämtliche Dokumentrouten dieses Pakets bleiben erhalten. Der Manifest-Hash wurde aktualisiert und der vorherige Hash bewahrt. Beim gemeinsamen Upload auch die drei neuen Klassen/View und den Angebotseinstieg aus [Kooperationsbearbeitung](kooperationsvereinbarung-bearbeiten-upload.json) berücksichtigen; neue Klassen vor der gemeinsamen Routendatei. Die KV-Erweiterung verändert keine Dokument-Betriebsfreigaben oder Migrationen. Die zusätzlichen KV-Regressionsprüfungen sind dort dokumentiert; die vollständigen Dokumenttests wurden durch diese additive Routenänderung nicht erneut ausgeführt.


## Produktive Vorprüfung und Schemaergänzung, 17.10.2026

Dieser spätere Abgleich ersetzt die oben dokumentierte frühere Feststellung noch fehlender Serverdateien: Alle 65 Dateien des gemeinsamen Dokument-/KV-Pakets wurden lesend vom Server abgerufen und bytegleich mit dem aktuellen Projekt geprüft. Kein Upload durch den Agenten. Die kumulative Routendatei mit der parallelen KV-Erweiterung bleibt unverändert erhalten. Die neue Migration 456 gehört noch nicht zu diesen 65 bestätigten Serverdateien.

Die produktive MariaDB 10.11.14 enthält die inspizierten Tabellen aus 453/454/455, aber noch keine Spalte `customer_documents.tenant_id`. Die Bindungstabelle ist leer; die neue Dokumentfreigabe ist nicht aktiviert. 24 Dokumente vorhanden: acht mit Wenzel-Angebotsbezug, drei weitere mit Wenzel-Brieffirma, 13 Uploads ohne beide Bezüge. Die geprüften Kunden-/Angebots-/Kontakt-/Anlagenreferenzen zeigen keine Fehler; daraus folgt keine belastbare Eigentümerzuordnung der 13 Uploads. Die konkrete Nutzerentscheidung zu den 24 Bestandsdokumenten ist noch offen. Neu hinzukommende Dokumente sind nicht von dieser Rückfrage erfasst.

**Zusätzlicher Upload:** ausschließlich `_database/migrations/456_customer_document_tenant_ownership.sql`; [Ergänzungsmanifest](kundendokumente-schema-ergaenzung-upload.json). Tests und Nachweise bleiben lokal. Vor gezielter Ausführung Sicherung und tatsächliches Schema prüfen. Die Migration ergänzt ausschließlich eine nullable unsigned Mandantenspalte ohne impliziten Mandanten und den Index `(tenant_id, customer_id, id)`. Sie weist keine Dokumente zu, vergibt keine Rechte und aktiviert nichts. Alte Schreibwege dürfen weiterhin NULL schreiben; vor Aktivierung ist deshalb eine erneute Bestandsprüfung erforderlich.

`ALGORITHM=INSTANT` für die Spalte sowie `ALGORITHM=INPLACE, LOCK=NONE` für den Index verhindern einen stillen Wechsel auf einen blockierenden Tabellenkopierweg. Metadata-Lock-Wartezeit ist auf fünf Sekunden begrenzt. Bei Sperre abbrechen lassen, bestehende Anfragen nicht beenden; nach deren Abschluss gezielt wiederholen. DDL kann teilweise abgeschlossen sein und ist nicht durch Transaktions-Rollback rücknehmbar. Bei Fehler neue Datenbanksitzung verwenden, da die Wiederherstellung der vorherigen Sitzungswartezeit dann eventuell nicht mehr ausgeführt wird. Wiederholung und Teilfortsetzung wurden geprüft; keinen pauschalen Datenbank-Restore durchführen.

Zwölf neue synthetische MariaDB-Prüfungen bestanden: unveränderte historische Werte, NULL-Kompatibilität alter Inserts, Wiederholung/Teilfortsetzung und echter konkurrierender Metadata-Lock mit Abbruch nach rund fünf Sekunden ohne Beenden der Alttransaktion. Zusätzlich 154 native Dokumentregressionen mit dieser echten Migration statt künstlich vorgegebener Mandantenspalte bestanden; zwei PHP-Syntaxprüfungen grün. Die früheren HTTP-/PDF-/Browsernachweise wurden für diese reine Schemaergänzung nicht erneut ausgeführt. Keine Änderung an Oberfläche, Assets oder Fachabläufen; keine produktive Migration, Zuordnung, Aktivierung oder Testnachricht.

[Nachweise](../_docs/mandantenfaehigkeit/kundendokumente-produktiv-vorpruefung-2026-10-17/) enthalten Serverdatei-Hashes, aggregierte Datenbankbefunde und lokale Tests ohne Dokumentinhalte, Empfänger, Zugangsdaten oder öffentliche Tokens. Lesende DB-Prüfung erfolgte in einer ausdrücklich schreibgeschützten Transaktion mit anschließendem Rollback. Keine Aussage zu rechtlicher NIS2-Konformität; betriebliche Sicherung, Zuständigkeit, Freigabe und Zielsystemabnahme bleiben erforderlich.

Die tatsächliche Browserabnahme ist weiterhin offen: Die Dokumentseite führt ohne Sitzung zur Anmeldung. Die automatische Freigabeprüfung hat den Aufruf der Microsoft-Anmeldung mangels ausdrücklicher Erlaubnis abgelehnt. Nutzeranmeldung oder ausdrückliche Freigabe dieses Anmeldewegs ist angefragt; keine Umgehung der Sperre. Anschließend die ausgelieferten Desktop-/Mobilansichten und normalen Asset-Aufrufe lesend prüfen. Produktionsaktivierung und schreibende/versendende Fachtests bleiben getrennte, konkret freizugebende Schritte.


## Bestätigte Eigentümer und begrenztes Zuordnungswerkzeug, 17.10.2026

Der Nutzer hat **„Ja, alle 24 gehören Wenzel“** bestätigt. Diese Entscheidung ersetzt die vorher offene Eigentümerfrage ausschließlich für die im Plan `_database/operations/20261017_wenzel_customer_document_ownership.json` aufgeführten IDs. Ein erneuter lesender Serverabgleich bestätigt unveränderte vollständige Zeilenprüfsummen. Später neu entstehende Dokumente sind nicht eingeschlossen. Die Mandantenspalte fehlt beim erneuten Abgleich weiterhin; Migration 456 ist noch auszuführen. Es wurde noch keine produktive Zuordnung vorgenommen.

Das ergänzte CLI-Werkzeug verwendet den benannten Dienst `TenantCustomerDocumentOwnership`. Es akzeptiert einen begrenzten Plan mit maximal 100 eindeutigen IDs und SHA-256-Prüfsummen. Gemeinsame Live-Sysadmin-Prüfung erfolgt innerhalb der Transaktion; Mitgliedschaft oder Einzelgrant sind für einen aktiven globalen Sysadmin nicht nötig. Superadmin, gesperrte Konten und entzogene Rollen werden abgewiesen. Vor Änderungen werden sämtliche geplanten Zeilen gesperrt und mit dem bestätigten Stand verglichen; fremde bestehende Mandanten und widersprüchliche Kunden-/Angebots-/Kontakt-/Brieffirmen-/Anlagenbezüge führen zum vollständigen Abbruch. Neue, unbeteiligte Datensätze werden weder ausgewählt noch zugeordnet.

Es ändert sich ausschließlich `tenant_id`. `updated_at` bleibt ausdrücklich erhalten, auch bei einem automatischen Datenbank-Zeitstempel. Jede neue Zuordnung erhält einen atomaren `audit_logs`-Eintrag mit tatsächlichem Akteur, vorherigem/nachherigem Mandanten, geprüftem Zeilenhash und Planhash; keine Dokumentinhalte oder Tokens im Audit. Bei Fehler wird die gesamte kleine Zuordnungstransaktion zurückgerollt. Wiederholung bereits identisch zugeordneter Zeilen erzeugt keine doppelten Einträge. Nach erster Dokumentaktivierung ist dieser Bestandsweg gesperrt, auch bei späterer Aussetzung. Das Werkzeug setzt weder Baselines noch Betriebsfreigaben und versendet nichts.

**Uploadumfang:** [Zuordnungsmanifest](kundendokumente-bestandszuordnung-upload.json). Dienst zuerst, danach CLI und freigegebener Plan; zusätzlich die bereits bereitgestellte SQL-Datei 456, falls noch nicht hochgeladen. Keine bestehenden Laufzeitdateien oder Routen überschrieben. Tests und Nachweise sind lokal und gehören nicht zum Serverupload. Vor SQL-Ausführung und Zuordnung den aktuellen Sicherungszustand prüfen; kein pauschaler Datenbank-Restore als Rückweg.

Nach gezielter Schemaergänzung führt der handelnde Administrator zunächst den rein lesenden Aufruf aus (Platzhalter durch seine eigene aktive globale Sysadmin-ID ersetzen):

```sh
/opt/plesk/php/8.5/bin/php tools/assign-customer-document-ownership.php --plan=_database/operations/20261017_wenzel_customer_document_ownership.json --actor=<eigene-Sysadmin-ID>
```

Die Nutzerfreigabe für diese konkrete Zuordnung liegt vor; es ist keine erneute pauschale Eigentümerbestätigung erforderlich. Für die tatsächliche Anwendung denselben Aufruf mit `--apply --confirm=ASSIGN_REVIEWED_DOCUMENT_OWNERSHIP_V1` ergänzen. Nicht als automatische Migration ausführen. Fünf Sekunden InnoDB-Lock-Wartezeit im CLI; konkurrierende Anfragen nicht beenden. Bei verändertem Dokumentstand zuerst die konkrete Abweichung prüfen und den Plan nicht automatisch neu hashen. Bei Datenbankfehler bleibt die Zuordnung atomar ohne Teilstand. Nach Erfolg `/opt/plesk/php/8.5/bin/php tools/tenant-customer-documents.php --json` erneut lesen; unbekannte spätere Dokumente bleiben eine gesonderte Voraussetzung. Vorbereitung und Aktivierung sind weiterhin getrennt.

38 neue isolierte MariaDB-Prüfungen bestanden, einschließlich Datenerhalt, laufender Alttransaktion, Wiederholung, Audit-Rollback, gesperrtem/entzogenem Sysadmin, Superadmin/Normalbenutzer, geänderter Angebotszuordnung, neuen unbestätigten Dokumenten und ein-/ausgehenden fremden Anlagen. Drei PHP-Syntaxprüfungen und CLI-Hilfe/fehlende Schreibbestätigung geprüft. Keine echten Nachrichten oder produktiven Änderungen. Die zuvor geprüften 154 Dokumentregressionen betreffen die Schemaergänzung; sie wurden für den separaten, noch nicht aufgerufenen CLI-Dienst nicht nochmals ausgeführt.

**Angemeldete lesende Zielprüfung:** Der Nutzer hat sich selbst angemeldet; der vorherige Anmeldeblocker ist damit erledigt. Übersicht, bisheriger ID-Detailaufruf und Bearbeitungsformular geladen. Gemeinsamer Kopf-Rücksprung, entfernte doppelte Aktion, Editor.js mit Variablenauswahl und vorhandener Jodit-Editor initialisiert; Desktop und schmale Ansichten bis zu unteren Aktionen/Versionen angesehen. Tatsächlich gemessene Breiten: Desktop 1600 CSS-Pixel, Detail mobil 433, Bearbeitung mobil 390 (Browserzoom berücksichtigt). Keine Eingaben gespeichert, keine Wiederherstellung/Uploads/Nachrichten ausgelöst; temporäre Viewport-Einstellung zurückgesetzt.

Keine vollständige Designabnahme: Im Bestand liegen die oberen Eingabekanten von Kunde/Ansprechpartner auf Desktop rund 11,46 CSS-Pixel auseinander, bei gleicher Höhe von rund 44 Pixeln. Die bekannte mobile Versionstabelle schneidet weitere Spalten ab. Diese Stellen wurden nicht umgebaut. Keine Prüfung aller Rollen/Hosts, öffentlichen Ausgaben, produktiven Schreibfälle oder WeMail-Importansicht. Insbesondere waren die neuen mandantenbezogenen Routen und Versandklärungszustände nicht aktiviert; ihre produktive Abnahme bleibt offen. Diese Grenzen ändern nichts an den isolierten Fachprüfungen und berechtigen nicht zur automatischen Betriebsaktivierung.


## Fortsetzung nach Nutzerupload: Schema und Sicherung bestätigt, 17.10.2026

Die vier Zusatzdateien (Zuordnungsdienst, CLI, freigegebener Plan und Migration 456) sind jetzt auf dem Server bytegleich zum geprüften Projektstand. Die nullable Mandantenspalte und der Index `(tenant_id, customer_id, id)` sind produktiv vorhanden; die frühere Aussage „Migration 456 fehlt“ ist damit überholt. Der konkrete Ausführungsweg bzw. ein Eintrag im Migrationsregister wurde nicht festgestellt. Dokumente, Audit und Bindungstabelle verwenden InnoDB. Kein Upload oder Schemaeingriff durch den Agenten in diesem Schritt.

Alle 24 Dokumente haben weiterhin `tenant_id=NULL`; ihre vollständigen Zeilenprüfsummen ohne Mandantenspalte stimmen exakt mit dem bestätigten Plan überein. Die Bindungstabelle ist weiterhin leer. Eine frische Einzelfallsicherung dieser 24 Zeilen einschließlich Plan, Pakethashes und Tabellen-DDL liegt außerhalb des Webroots unter `../private/customer-document-ownership-20261017-145656-9f21d607/before.json`, SHA-256 `3f0a2b31b43db9c932285377af0373bccf06b75be3c5e077484029c0ccf75ea0`. Verzeichnis 0700, Datei 0600; vollständig geschrieben und zurückgeprüft. Keine Dokumentinhalte oder Tokens in das Projekt oder Chat-Ausgaben kopiert. Das ist eine begrenzte Einzelfallsicherung, kein Nachweis einer vollständigen Betriebswiederherstellung. Ein Rückweg darf nur die eigene Zuordnung nach aktueller Konfliktprüfung korrigieren; historische Daten und Audit erhalten, keine pauschale DB-Rücksicherung.

Vor der Zuordnung ist ausschließlich die konkrete Bestätigung des tatsächlich handelnden Sysadmin-Kontos offen. Die letzte angemeldete Browseransicht zeigte „WeConnect Admin“; beim Profilaufruf wurde erneut die Anmeldung erforderlich. Der Nutzer wird nicht nochmals um Eigentümerfreigabe gebeten. Live-Rechteprüfung: „WeConnect Admin“ aktiv und globaler Sysadmin, persönliches Konto „Werner Moritz“ aktiv, aber ohne globale Sysadmin-Rolle. Keine Rollenerweiterung oder stillschweigende Wahl eines anderen Audit-Akteurs. Nach Kontobestätigung zuerst das vorhandene CLI im Prüfmodus ausführen, dann die bereits autorisierte Zuordnung mit unverändertem Plan; danach neue unabhängige Prüfung von 24 Besitzern, unveränderten Inhalts-/Zeitstempel-Hashes und 24 passenden atomaren Auditnachweisen. Noch keine produktive Zuordnung, Vorbereitung oder Aktivierung.


## Produktive Bestandszuordnung abgeschlossen, 17.10.2026

Nach ausdrücklicher Bestätigung des Audit-Kontos **WeConnect Admin** wurden die genehmigten 24 Dokumente produktiv Wenzel zugeordnet. Das aktive globale Sysadmin-Konto wurde frisch über den eindeutigen Namen aufgelöst (ID 15); keine Rolle, Mitgliedschaft oder Hilfsberechtigung angelegt. Der bestehende Dienst hat beim Schreiben nochmals die gemeinsame Live-Sysadmin-Prüfung innerhalb seiner Transaktion ausgeführt. Der freigegebene Plan und sämtliche hochgeladenen Zusatzdateien sowie die private Sicherung wurden unmittelbar vor dem Aufruf erneut gegen ihre SHA-256-Werte geprüft.

Der erste CLI-Prüflauf scheiterte vor jeder Änderung am Composer-Plattformschutz: der Standardbefehl `php` startet auf diesem Server PHP 8.3.6, das Projekt verlangt PHP 8.5. Der vorhandene Interpreter **`/opt/plesk/php/8.5/bin/php` (8.5.11)** wurde anschließend ausdrücklich verwendet. Kein Versionsschutz abgeschaltet, keine Softwareinstallation und keine Änderung des globalen Standardinterpreters. Die produktiven Befehlsbeispiele dieses Handbuchabschnitts verwenden nun diesen konkreten Interpreter. Dies ist kein Nachweis oder Änderungsauftrag für sämtliche anderen CLI-/Cron-Aufrufe des Servers.

Prüflauf: 24 geprüft, 24 noch offen, keine Änderung. Danach Anwendung desselben Plans: 24 zugeordnet. Planhash `4837e5cd7352ee7a76bff9981e8aa8b3ebf5e5106e9c66b911df4e7a92edaa70`. Unabhängige schreibgeschützte Datenbank-Nachprüfung um 15:11:07 UTC bestätigt:

- 24 von 24 Dokumenten mit Wenzel-Mandant 1.
- 24 von 24 vollständigen historischen Zeilenprüfsummen ohne `tenant_id` unverändert, einschließlich Zeitstempeln und öffentlichen Tokenwerten; diese Werte wurden nicht ausgegeben.
- Genau 24 passende `customer_document.ownership_assigned`-Audits, IDs 3070931–3070954, alle mit Akteur 15, vorher NULL, nachher Wenzel sowie exakt passendem Dokument-/Planhash.
- Keine unbekannten Mandanten oder ungültigen Kunden-, Angebots-, Ansprechpartner-, Anlagen- oder Brieffirmenbezüge.
- Weiterhin leere Bindungstabelle: keine Altformular-Vorbereitung und keine Aktivierung in diesem Schritt. Die Angabe `missing_baselines=0` bei leerer Bindung bedeutet nicht, dass Baselines vorbereitet wären.

Die vorherige offene Akteursfrage sowie die Eigentümerzuordnung sind damit erledigt. Es wurde ausschließlich diese Datenzuordnung mit Audit ausgeführt; keine Inhaltsänderung, Rechtevergabe, Wiederherstellung, E-Mail oder Dokument-Betriebsaktivierung. Der frühere Dateistand bleibt unverändert. Nachweise: `ownership-check-result.json`, `ownership-apply-result.json` und `ownership-verify-result.json` im oben genannten Vorprüfungsverzeichnis. Die private Einzelfallsicherung bleibt erhalten.

Weiter offen: aktuelle Rollen-/Hostprüfung, auslaufende Altanfragen und wiederholbare Altformular-Vorbereitung, angemeldete Zielprüfung der verbleibenden Ansichten/Zustände, gesonderte Betriebsaktivierung und erforderliche produktive Fachabnahme. Später neu entstehende NULL-Dokumente sind nicht durch die abgeschlossene Bestandsentscheidung abgedeckt. Keine erneute pauschale Zuordnung und kein automatisches Aktivieren aufgrund dieser erfolgreichen Datenprüfung.


## Altformular-Vorbereitung produktiv geprüft, 17.10.2026, 18:54 Uhr

Nach erneutem Hashabgleich aller 68 zusammengehörenden Dokument-/KV-/Zuordnungsdateien und aktueller Prüfung von Akteur, Wenzel-Zuordnung und Bezügen wurden unter „WeConnect Admin“ 24 Versionsbaselines mit dem vorhandenen `TenantCustomerDocumentRollout::prepare` gespeichert. Vorherige Baseline-/Bindungsmetadaten, Tabellenstruktur und Dokumentzustandshashes sind außerhalb des Webroots gesichert: `../private/customer-document-prepare-20261017-165405-12c11050/before.json`, SHA-256 `53ae585935b112069780445b0f3f38d34ac58a4cc132ccff4aec1fa195836426`, Verzeichnis 0700/Datei 0600. Die Sicherung enthält keine Dokumentinhalte; die frühere private Bestandssicherung bleibt bestehen. Kein vollständiger Wiederherstellungsnachweis aus dieser begrenzten Sicherung ableiten.

Unabhängige Nur-Lese-Nachprüfung um 16:54:34 UTC: 24 gespeicherte Baselines entsprechen dem aktuellen Zustand; alle 24 genehmigten Dokumentzeilen einschließlich Zeitstempeln unverändert. Keine fehlende Baseline, keine ungültigen Bezüge. Audit 3070955 nennt Akteur 15, Mandant 1 und `new_baselines=24`. Bindung: `tenant_id=1`, `prepared_by=15`, `is_active=1`, **`is_enabled=0`, `activated_at=NULL`**. Dokumentmodus ausgewählt/aktiv sowie Angebots-Lesemodus jeweils false. Die aktive Kompatibilitätsbindung ist keine Betriebsaktivierung. Keine Inhalte, Rollen, Einstellungen, Dateien oder Nachrichten produktiv geändert.

Nachweise im Vorprüfungsverzeichnis: `compatibility-prepare-result.json`, `compatibility-verify-result.json`, `activation-readiness-result.json`, `activation-rights-result.json`. Bei späteren neuen Dokumenten Vorbereitung erneut prüfen; bestehende Baselines nicht überschreiben. Zwischenzeitliche Änderungen können bewusst einen Vergleichsschritt auslösen. Unbekannte NULL-Eigentümer weiterhin einzeln klären.

### Konkrete offene Aktivierungsvoraussetzungen

- Wenzel-Bereich `offers` und seine Aktionsrichtlinie sind technisch ausgeschaltet. Bereiche `customers` und `documents` fehlen. Deshalb würden derzeit auch globale Sysadmins im neuen Dokumentweg an den technischen Freigaben scheitern. Diese wurden nicht umgangen oder eingeschaltet. Vor Änderung Auswirkung auf weitere Mandantenpfade prüfen.
- Für die elf neuen Dokumentaktionen existieren keine Rollen-Grants. Bisher besitzen Administrator, Innendienst, Kundenbetreuer und Disponent `customers.edit`; Lesender Zugriff besitzt es nicht. Ein konkreter Vorschlag ist beim Nutzer zur Entscheidung: zehn bestehende Aktionen für diese vier Rollen, Versandklärung nur Administrator; globale Sysadmin-Ausnahme unverändert. Keine automatische Ableitung oder manuelle Direktgrants vorgenommen.
- Ein aktives Bestandskonto mit Innendienst-/Kundenbearbeitungsrecht hat noch keine Wenzel-Rolle und ist kein globaler Sysadmin. Die konkrete Zuordnung wurde beim Nutzer angefragt. Rollen-Zählwerte sind wegen Mehrfachrollen nicht additiv.
- Bestehende separate Dokumentrechte sind ebenfalls zu vergleichen: Disponent hat im vorbereiteten Angebotsrechtebestand kein `documents.view`; Lesender Zugriff kein `documents.download`. Die neue Aktionsbelegung allein beweist deshalb keine Bestandsgleichheit. Kunden-/Dokument-Datenstufen und individuelle Ausnahmen ebenfalls vor Aktivierung abgleichen.
- Wenzel und das derzeit inaktive Wecombi teilen den bestehenden Einstiegshost. Öffentliche Dokumenttokens prüfen die Zugehörigkeit zum aufgelösten Host-Mandantenbestand; der gemeinsame Host ist allein kein Fehler. Vollständige Host-/Link-/PDF-Abnahme steht aus.
- Zum Vorprüfungssnapshot keine gespeicherten/aktiven Request-Leases. Das beweist nicht das Ende bereits vor dem Deployment gestarteter PHP-Anfragen; diesen Nachweis vor Aktivierung separat führen.
- Neue Mandantenansichten, öffentliche Ausgaben und verbleibende Formular-/Versandklärungszustände noch nicht produktiv abgenommen. Bekannte Desktop-/Mobilabweichungen aus der vorherigen Prüfung bleiben offen; keine ungenehmigte Layoutkorrektur. Angemeldete Sitzung für weitere Zielprüfung erneut erforderlich.

**Nächster Schritt:** beantwortete Rollenentscheidungen im bestehenden auditierten Verwaltungsweg vorbereiten; fehlende Datenrechte und technische Freigaben mit ihren tatsächlichen Auswirkungen vollständig abgleichen. Erst nach Kompatibilitätsnachweis gesondert aktivieren. Produktive Schreib-/Mailtests weiterhin nur anhand eines konkret autorisierten Falls und festgelegter Empfänger. Keine NIS2-Konformität durch diese technischen Einzelnachweise behaupten.


## Bestätigte Dokumentrechte und Innendienst-Zuordnung produktiv gespeichert, 18.10.2026

Der Nutzer bestätigt die erste Wenzel-Belegung ausdrücklich. Um 08:54 Uhr Europe/Vienna (06:54 UTC) über den bestehenden `TenantOfferCustomerDocumentAdministration` gespeichert:

| Wenzel-Rolle | Zehn bestehende Dokumentaktionen | Dokumentversand klären |
| --- | --- | --- |
| Administrator | Erlaubt | Erlaubt |
| Innendienst | Erlaubt | Nicht erlaubt |
| Kundenbetreuer | Erlaubt | Nicht erlaubt |
| Disponent | Erlaubt | Nicht erlaubt |
| Lesender Zugriff | Nicht erlaubt | Nicht erlaubt |

Die zehn Aktionen sind Upload, Bearbeiten, Wiederherstellen, Prüfung anfordern, intern Freigeben/Ablehnen, öffentlich Freigeben/Widerrufen und externer/interner Versand. Fünf Rollenspeicherungen ergeben 55 explizite Entscheidungen, davon 41 erlaubt und 14 nicht erlaubt. Bei Mehrfachrollen gilt die vorhandene Zusammenführung erlaubender Rollen; persönliche Ausnahmen bleiben vorrangig. Globale aktive Sysadmins bleiben von Einzelrechten unabhängig. Keine neue Rechteauflösung implementiert.

Die ebenfalls bestätigte Personenzuordnung betrifft Benutzer-ID 25: Die Wenzel-Mitgliedschaft war bei der frischen Vorprüfung bereits aktiv (Revision 1), nur die Mandantenrolle fehlte. `TenantMembershipAdministration` ergänzt Innendienst (Rollen-ID 7), Mitgliedschaft jetzt Revision 2. Keine doppelte Mitgliedschaft, keine globale Rollenänderung. Zielkonto und tatsächlicher Akteur WeConnect Admin (ID 15) wurden über eindeutige aktive Konten aufgelöst. Beide Dienste verwenden ihre vorhandene aktuelle Autorisierung, Versionsprüfung und atomare Auditprotokollierung. Die sechs Speicherungen sind jeweils eigene Transaktionen; keine Behauptung einer gemeinsamen Gesamttransaktion.

**Sicherung und Nachweis:** Vor der Änderung relevante Rechte-/Zuordnungstabellen, Versionsbindungen, Dokumentzustandshashes und geprüften Plan privat gesichert: `../private/customer-document-rights-20261018-065407-ed8dda2d/before.json`, SHA-256 `29b7e303bf97da086551af6c9bf7d33b081f7ce43c8ece11dfa6509c273814c2`, Verzeichnis 0700/Datei 0600. Keine Dokumentinhalte oder Zugangsdaten im Nachweis. Rückweg nur gezielt über den auditierten Verwaltungsdienst mit aktueller Versions-/Konfliktprüfung; keine ganze Rechtetabelle zurückspielen.

Unabhängige Nur-Lese-Nachprüfung um 06:54:50 UTC bestätigt alle 55 Entscheidungen und genau fünf Rollen-Audits (IDs 1–5) sowie eine korrekte Mitgliedschaftsänderung mit Audit 22, jeweils Akteur 15. Alle übrigen Aktionsrechte, Datenrechte, persönlichen Ausnahmen und fremden Zuordnungen unverändert; sämtliche Bereichs-/Aktionsfreigaben, Bindung und 24 Baselines unverändert. Alle 24 Dokumentzustände unverändert. 76 relevante Dateien einschließlich der Verwaltungsdienste servergleich. Die vorherige SSH-Vorprüfung scheiterte lediglich an einem abgeräumten lokalen temporären Askpass-Hilfsskript; nach dessen Wiederherstellung mit denselben gespeicherten Zugangsdaten erfolgreich. Kein Serverzugang oder Interpreter umkonfiguriert.

Nachweise: `_docs/mandantenfaehigkeit/kundendokumente-rechtebelegung-2026-10-18/{preflight,apply,verify}-result.json`. Keine Laufzeitdatei geändert oder hochgeladen; keine Oberfläche bearbeitet und keine Nachricht versendet. Frühere synthetische Diensttests nicht ohne Codeänderung wiederholt; tatsächliche Speicherungen und Seiteneffekte durch unabhängige Datenbankprüfung gegen die Sicherung nachgewiesen.

**Noch keine Betriebsaktivierung:** Die gespeicherten Aktionsrechte sind wegen der fehlenden technischen Freigaben noch nicht im neuen Dokumentweg nutzbar. Der konkrete nächste Belegungsvorschlag ist beim Nutzer angefragt: Kunden lesen für fünf Rollen, Dokumente schreiben für vier schreibende Rollen bzw. lesen für Lesender Zugriff; Disponent erhält vorhandene Dokumentanzeige/-downloads, Lesender Zugriff vorhandene Downloads. Das bewahrt den zuvor über `customers.view` zugänglichen Umfang, ohne Angebotszuordnungen zu ändern. Neue Rechtebelegung nicht mit diesen noch offenen Daten-/Leserechten oder der späteren Betriebsfreigabe gleichsetzen. Weitere Host-/Link-/PDF-/Oberflächenabnahme und Altprozessnachweis bleiben offen. Keine NIS2-Konformitätsaussage; vorhandene Zugriffs-, Audit-, Datenerhalt- und Wiederherstellungsschutzmaßnahmen im konkret betroffenen Umfang geprüft.


## Bestätigte Daten- und Leserechte vorbereitet, 18.10.2026, 10:48 Uhr

Der Nutzer bestätigt den konkreten Vorschlag für Wenzel. Nach erneuter lesender Versions-/Bestandsprüfung und Abgleich von 79 relevanten Serverdateien unter dem bestätigten aktiven globalen Akteur WeConnect Admin (ID 15) gespeichert:

| Wenzel-Rolle | Kunden-Datenzugriff | Dokument-Datenzugriff |
| --- | --- | --- |
| Administrator | Lesen (2) | Schreiben (3) |
| Innendienst | Lesen (2) | Schreiben (3) |
| Kundenbetreuer | Lesen (2) | Schreiben (3) |
| Disponent | Lesen (2) | Schreiben (3) |
| Lesender Zugriff | Lesen (2) | Lesen (2) |

Zusätzlich die drei bestätigten bestehenden Aktionsrechte gesetzt: Disponent `documents.view` und `documents.download`, Lesender Zugriff `documents.download`. Die anderen 39-Katalogentscheidungen sowie die zuvor gespeicherten elf eigenen Dokumentrechte bleiben unverändert. Angebotszuordnungen und persönliche Ausnahmen wurden nicht verändert.

Die erforderlichen Bereichseinträge `customers` und `documents` fehlten. Sie wurden ausschließlich für Wenzel mit **`is_enabled=0`** additiv angelegt, zusammen mit einem Audit in einer eigenen serialisierbaren Transaktion. Unmittelbar dabei aktive globale Sysadmin-Berechtigung, aktiven Zielmandanten und weiterhin fehlende Einträge unter Sperre geprüft. Keine vorhandenen Bereichswerte überschrieben. Der bestehende allgemeine Verwaltungsdienst verlangt solche Bereichseinträge; danach wurden alle zehn Datenrechte über `TenantPermissionAdministration::setRoleDefault` und die drei Aktionsentscheidungen in zwei Rollen-Speicherungen über `OfferActionAdministration::save` gesetzt. Beide Dienste verwenden aktuelle Autorisierung, erwarteten Vorzustand und atomaren Audit. Die 13 Teilvorgänge sind eigenständige Transaktionen, keine gemeinsame Gesamttransaktion. Keine neuen Laufzeitdateien oder geänderte Verwaltungslogik nötig.

**Sicherung:** Relevante Rechte-/Zuordnungstabellen, Bindung/Baselines, Zustandsprüfsummen und konkreter Plan vor Änderung außerhalb des Webroots gespeichert: `../private/customer-document-data-rights-20261018-084831-1c110493/before.json`, SHA-256 `b5344ff70840d5fe538a1e1baa6c95370d605a008883085436cc8df882140aef`, Verzeichnis 0700/Datei 0600. Kein vollständiger Wiederherstellungsnachweis. Bei Rücknahme nur eigene Rechte mit aktueller Versionsprüfung über den auditierten Dienst korrigieren; vorhandene Betriebsdaten und inzwischen geänderte Rechte erhalten. Die zwei ausgeschalteten Bereichseinträge können bestehen bleiben, keine pauschale Tabellenrücksicherung.

**Unabhängige Nur-Lese-Nachprüfung um 08:49:15 UTC:** exakt zehn neue Datenrechte und genau drei geänderte Aktionsentscheidungen. Passende Datenrechte-Audits 63–72, zwei Aktions-Audits 6–7 und Bereichs-Audit 3070964, jeweils Akteur 15 und passender Vorher-/Nachherstand. Sämtliche anderen Rechte, persönlichen Ausnahmen, Rollen-/Mitgliedschaftszuordnungen, vorhandenen technischen Bereiche und Aktionsrichtlinien unverändert. Alle 24 Dokumentzustände, Bindung und Baselines unverändert. Dokumentmodus weiterhin nicht ausgewählt, Angebots-Lesemodus ausgeschaltet. Nachweise unter `_docs/mandantenfaehigkeit/kundendokumente-datenrechte-2026-10-18/{preflight,apply,verify}-result.json`.

**Status:** Die konkret bestätigten Aktions-, Daten- und Leserechte sowie die Benutzerzuordnung sind vorbereitet und produktiv verifiziert. Die früher offenen Belegungsfragen sind erledigt und nicht erneut zu stellen. Keine technische Betriebsfreigabe, keine Dokumentaktion, kein Versand oder Agenten-Upload. Keine Darstellung bearbeitet; vorhandene offene visuelle Abweichungen bleiben offen. Syntax der isolierten Operationsskripte geprüft; unveränderte Verwaltungsdienste nicht ohne Anlass nochmals synthetisch getestet. Unabhängiger Vorher-/Nachhervergleich belegt den konkreten administrativen Eingriff, nicht die noch ausstehende Fach-/Oberflächenabnahme der deaktivierten Dokumentrouten.

**Weiter offen:** Auswirkungen der technischen Freigaben von `offers`, dessen Aktionsrichtlinie sowie `customers`/`documents` vollständig gegen die übrigen Zugriffswege prüfen; Altanfragen vor Deployment nachweislich abschließen lassen; verbleibende Host-/Link-/PDF-/Oberflächenzustände im Ziel abnehmen; Betriebsaktivierung separat nach vollständigem Kompatibilitätsnachweis. Ein späterer Rechtestatus darf vorbereitete Grants nicht mit effektiv nutzbarem Zugriff gleichsetzen. Keine weitere pauschale Rechtefreigabe aus dieser Bestätigung ableiten.


## Aktivierungsvorprüfung und Originalablage-Entscheidung, 19.10.2026

**Aktueller Stand: vorbereitet, noch nicht aktiviert oder vollständig produktiv abgenommen.** Die erneute lesende Serverprüfung bestätigt 79 geprüfte Dateien und alle 17 Kontrollbedingungen der Rechtevorbereitung. Alle 24 Dokumentzustände sowie Baselines, Rollen, Mitgliedschaften und übrigen Rechte sind unverändert. Die Bereiche `customers`, `documents`, `offers` und die Angebots-Aktionsrichtlinie bleiben ausgeschaltet; der Dokumentmodus ist nicht ausgewählt. Keine produktive Änderung oder Nachricht in diesem Arbeitsschritt.

**Originalablage ausdrücklich mit freigegeben:** Der Nutzer bestätigt am 19.10.2026 „Originalablage ebenfalls freigeben“. Bei der späteren Dokumentaktivierung darf damit auch die bereits ausgelieferte Originaldokumente-Ablage im Kunden-Dokumenttab samt Nutzungsjahren und Jahresauswahl zur Übernahme in Ausschreibungen nutzbar werden. Es gelten die bestätigten Dokument-Datenrechte sowie die vorhandenen Kunden-/Ausschreibungsrechte; keine zusätzlichen Rollenrechte ableiten. Die drei Originalablage-Tabellen existieren und sind leer. Sieben für die Auswirkungsprüfung betrachtete Dateien stimmen mit dem Server überein. `TenantTenderMode` ist bereits aktiv. Die Entscheidung klärt diesen zusätzlichen Funktionsumfang; sie ersetzt keine technische oder fachliche Abnahme.

Die allgemeine Angebots-Routenumschaltung bleibt separat: `OfferReadMode` verlangt `APP_ENV=local` und `TENANT_OFFER_READS=1`; ihr aktueller Wert ist false. Eine Datenbankfreigabe allein aktiviert diese allgemeinen Angebotsrouten nicht. Umgebungswerte wurden nicht geändert. Wenzel ist der einzige aktive Mandant; Wecombi teilt den Wenzel-Host, ist aber inaktiv. Die Hostprüfung ist damit noch keine vollständige öffentliche Linkabnahme.

**Angemeldete Zielprüfung:** Der Nutzer hat sich selbst angemeldet. Übersicht und Dokument 26 lesend geöffnet; Detail auf Desktop (2000 CSS-Pixel), Detail und Bearbeitung in schmaler Ansicht vollständig visuell angesehen (390 angefordert, durch Browserzoom 433 CSS-Pixel gemessen). Ein gemeinsamer Kopf-Rücksprung, initialisierte Editoren mit Variablenauswahl sowie CSRF-/Kontext-/Signaturfelder der Bearbeitungs-, Wiederherstellungs- und Detailaktionen vorhanden; keine Tokenwerte protokolliert. Nach zwischenzeitlichem Verbindungsabbruch wurde das Wenzel-Profil auf Nutzerbestätigung wieder verbunden. Temporäre Größenänderung abschließend zurückgesetzt und 2000 CSS-Pixel bestätigt. Keine Formulare abgesendet, Inhalte gespeichert, PDFs erzeugt oder Nachrichten versendet. Screenshots im Werkzeug visuell geprüft, nicht als Dateien archiviert.

Die bekannte mobile Versionstabelle im Bearbeitungsformular bleibt überbreit: ca. 613 CSS-Pixel Tabelle bei ca. 380 Pixel Elternbreite, `overflow-x: visible`; Dokumentbreite 640 bei 433 Pixel Ansichtsbreite. Keine Layoutkorrektur vorgenommen. Die frühere Desktop-Abweichung Kunde/Ansprechpartner ist ebenfalls noch offen. Der lesende Bestandsaufruf belegt keine Abnahme der weiterhin abgeschalteten Mandantenpfade, Rollenfälle, Versandklärung oder öffentlichen Ausgaben.

**Altanfragen weiterhin nicht abschließend nachgewiesen:** Null registrierte Request-Leases beweisen nicht, dass vor dem Deployment gestartete, noch nicht instrumentierte Anfragen beendet sind. Die lesende Prozesssicht findet keine FPM-Worker unter dem SSH-/Webroot-Eigentümer, kann aber den tatsächlich verwendeten Webhandler und sämtliche zuständigen Pools nicht belegen. Die geprüften Hosting-Konfigurationen sind für dieses Konto nicht lesbar; der Serverstart liegt vor dem Paketstand. `all_target_sapis_covered=false`. Keine Prozesse beendet, keine Dienste neu gestartet und keine Schutzprüfungen umgangen.

**Abschlusskriterien:** Tatsächlichen Webhandler und Ende alter Anfragen belastbar nachweisen; verbleibende Rollen-/Host-/Link-/PDF-/Import- und Oberflächenzustände abnehmen; vor Aktivierung den dann aktuellen Datenstand samt neuen Dokumenten und Baselines prüfen. Technische Freigaben und Dokumentaktivierung erst nach erfüllten Voraussetzungen durchführen, danach den tatsächlich aktiven Stand abnehmen. Bestandsabweichungen separat offen führen. Sämtliche bisherigen Rechte-, Akteurs-, Eigentümer- und Originalablage-Entscheidungen gelten weiter.

Nachweise: [`kundendokumente-aktivierungspruefung-2026-10-19`](../_docs/mandantenfaehigkeit/kundendokumente-aktivierungspruefung-2026-10-19/). Nur lokale Dokumentation/Nachweise ergänzt; kein Laufzeitpaket, Schema, Upload oder produktiver Schreibvorgang in diesem Schritt. Die Einzelnachweise sind keine NIS2-Konformitätsaussage.


## Vertiefte Aktivierungsvorprüfung: CGI-Betrieb und konkrete Rechteabweichung, 19.10.2026

**Keine Aktivierung. Neue Entscheidung erforderlich:** Die rein lesende Projektion der vorbereiteten Rechte auf den heutigen Bestand findet eine zusätzliche Kopplung an Angebots-Schreibzugriff. Zwei aktive Kundenbetreuer (Benutzer-IDs 14 und 21) besitzen bisher `customers.edit` sowie die bestätigten Dokument-Schreibrechte. Sie erhalten in der Projektion weiterhin Lesen/Download für alle 24 Dokumente, aber Schreibzugriff nur auf die 16 Dokumente ohne Angebot. Bei allen acht angebotsgebundenen Dokumenten verhindert ihre Angebots-Objektreichweite `all_read` ohne eigene Zuordnung die Schreibaktionen; Datenstufen `offers=3` und `documents=3` sind bereits vorhanden. Es fehlt somit keine erneut anzufragende Daten- oder Rollenbelegung. Die zusätzliche Bedingung entsteht durch `TenantCustomerDocumentAccess::context()` → `TenantOfferAccess::offer(..., Dokumentaktion)` und dessen schreibende Objektprüfung.

Dem Nutzer wurde gezielt die Entscheidung vorgelegt: Eigene Dokument-Schreibrechte plus Lesezugriff auf das konkrete Angebot genügen lassen (bewahrt die bestätigten Dokumentrechte ohne Änderung von Angebotsrechten/-zuordnungen), oder zusätzlich Angebots-Schreibzugriff verlangen und die acht Einschränkungen je betroffenem Benutzer bewusst übernehmen. Bis zur Antwort diesen Teil nicht implementieren oder aktivieren. Alle bisherigen Entscheidungen bleiben gültig.

**Rechteprojektion, 07:49 Uhr:** 21 Konten und 24 Dokumente mit bestehenden SQL-Prädikaten in einer `REPEATABLE READ, READ ONLY`-Transaktion ausgewertet; 826 SELECT-Auswertungen. Nur die drei vorhandenen Bereichsschalter und die Angebots-Aktionsrichtlinie wurden in den Auswertungsabfragen als eingeschaltet angenommen. Keine DB-Werte, Resolver, Umgebungswerte oder Laufzeitdateien geändert. Alle 20 aktiven Konten können in dieser Projektion 24 Dokumente lesen/herunterladen, das deaktivierte Konto keines. Lesender Zugriff schreibt nicht; Versandklärung bleibt Administratoren/globalem Sysadmin vorbehalten. Für jedes Dokument sind 20 zulässige interne Empfänger projiziert. Das ist eine Vorhersage des vorbereiteten Bestands, kein Nachweis aktivierter HTTP-Rechte oder fachlich zulässiger Statusaktionen. Dokumentmodus vor/nach der Auswertung false.

**Tatsächlichen Webhandler eingegrenzt:** Der angemeldete vorhandene Build-Check meldet `cgi-fcgi`; deshalb war die bisherige ausschließliche FPM-Betrachtung unzureichend. Während eines normalen Dokumentübersichtsaufrufs wurde der neu gestartete Prozess `/opt/plesk/php/8.5/bin/php-cgi` unter dem SSH-/Webroot-Eigentümer UID 10000 beobachtet (Start 07:46:48 Uhr). Zwölf Sekunden Beobachtung, 117 Stichproben, keine Lesefehler bei passenden Prozessmetadaten; keine vor dem geprüften Paketstand gestarteten CGI-Prozesse sichtbar. Die abschließende Prozessaufnahme um 07:47:16 Uhr bestätigt denselben neuen CGI-Prozess; `/proc` hat keine `hidepid`-Mountoption, alle damals bestehenden Statusdateien waren lesbar. Keine Prozesse beendet, kein Neustart. CGI-SAPI und FPM-SAPI sind getrennte PHP-Schnittstellen ([PHP-Handbuch](https://www.php.net/manual/de/function.php-sapi-name.php)).

Dieser Nachweis gilt für den beobachteten Server-/CGI-Bestand. Das Arbeitsverzeichnis des CGI-Prozesses liegt außerhalb des Projektpfads; daraus keine direkte Projektpfadzuordnung ableiten. Hosting-Konfigurationen bleiben für das Konto unlesbar. Die Korrelation von normalem Seitenaufruf, passender PHP-Version, Hosting-UID und neuem Prozess verbessert den bisherigen Nachweis; eine vollständige Konfigurationsabnahme aller möglichen Backendwege ist damit nicht behauptet. Vor Aktivierung aktuellen Prozessbestand und Leases nochmals prüfen; nach dem Paketstand gestartete Dokumentanfragen werden über die ausgelieferten Leases berücksichtigt. Kein FPM-Neustart als Ersatzprüfung.

**Dateien und weitere Zielansichten:** Alle 20 Uploads (29.172.479 Bytes) durch den ausgelieferten `TenantCustomerDocumentFileSnapshot` geprüft: gültige tenantgebundene Pfade, passende Größen, lesbare unveränderte Quelldateien und private temporäre Kopien (0600), die der Dienst wieder schließt/entfernt. Nur Prüfsummen/Metadaten übernommen, keine Datei-Inhalte exportiert. Keine Originaldatei, Dokumentzeile oder öffentliche Downloadhistorie geändert.

Intern freigegebenes Dokument 24 mit Freigabe-/externem und internem Versandformular auf Desktop und Mobil visuell geprüft; drei signierte Aktionsformulare und ein Kopf-Rücksprung. Die bestehende Prüfertabelle ist mobil ebenfalls breiter als ihr Elternbereich (ca. 410 gegenüber 380 CSS-Pixel); keine Layoutkorrektur. Upload-Dokument 23 lesend geöffnet und der interne Dateiabruf tatsächlich als vollständiges JPEG (1920 × 1286) geladen. Extern freigegebenes Dokument 2 und dessen bereits bestehende öffentliche Landingpage auf Desktop/Mobil angesehen; Token nicht protokolliert und keinen öffentlichen Download ausgelöst. Downloadzähler vorher/nachher unverändert 2. Temporären Viewport zurückgesetzt. Keine Formularübermittlung, neue Freigabe, Nachricht oder PDF-Erzeugung. Screenshots nur im Werkzeug visuell geprüft. Diese Bestandsprüfungen ersetzen weiterhin keine Abnahme der abgeschalteten Mandantenpfade.

**Weiterarbeit:** Antwort zur neu belegten Angebots-/Dokumentrechtekopplung umsetzen bzw. dokumentieren; Rollen-/Objektprüfung anschließend passend wiederholen. Fehlende Zielzustände einschließlich WeMail, aktiver Mandantenwege und PDF-/öffentlicher Dateiausgabe bleiben offen. Prozessnachweis unmittelbar vor Aktivierung aktualisieren und seine beschriebenen Grenzen berücksichtigen. Kein neues Laufzeitpaket oder Upload in diesem Schritt. Nachweise und drei ausschließlich lokal zu verwendende Prüfskripte im bestehenden Verzeichnis `kundendokumente-aktivierungspruefung-2026-10-19`.


## Bestätigte Dokumentrechte mit Angebots-Lesezugriff, 19.10.2026

Nutzerentscheidung: „Dokumentrechte plus Angebots-Lesezugriff“. Angebotsgebundene Schreibaktionen benötigen das eigene Dokumentaktionsrecht, Dokument-Datenstufe Schreiben, Kundenzugriff und Lesezugriff auf das konkrete Angebot einschließlich der vorhandenen Dokumentanzeige. Angebots-Schreibrechte und schreibende Objektzuordnung sind dafür nicht erforderlich. Angebote, ihre Rollenrechte und Zuordnungen werden nicht verändert. Ohne Angebotsbezug bleibt die bereits bestätigte Kunden-/Dokumentprüfung bestehen.

`TenantCustomerDocumentAccess` prüft die gemeinsame Grenze für Bearbeiten, Wiederherstellen, Upload, Prüfanforderung, Freigeben/Ablehnen, öffentliche Freigabe/Widerruf, internen/externen Versand und Versandklärung. `OfferActionPermissionResolver::resolveDocument()` wertet Dokument-Datenrechte mit dem bestehenden Aktionskatalog aus; der bisherige Methodenname für ungebundene Dokumente bleibt kompatibel. Neuanlage-/Uploadanzeige verwendet dieselben Dokumentrechte wie das Speichern. Der bestehende Angebots-Lese-/Downloadweg, Empfängerkreis, Fachstatus, Versionsschutz, CSRF, Signaturen, Geräteprüfung und transaktionale Live-Sysadmin-Prüfung bleiben erhalten.

### Prüfungen und Nachweisgrenzen

Isolierte Arbeitskopie `/private/tmp/weconnect-document-offer-read-20261019`, synthetische MariaDB 10.11.18 nur über Unix-Socket, kein Produktiv-Bootstrap/Produktivdatenimport. Gezielte Regression: 114 Prüfpunkte; derselbe Test scheitert mit der unveränderten Zugriffsklasse erwartungsgemäß am zusätzlichen Angebots-Schreibrecht. Tatsächliches Speichern/Wiederherstellen, Freigabeablauf, aufgezeichneter interner/externer Transport und Klärung mit Angebots-Datenstufe 2, Objektumfang `all_read`, ohne eigene Angebotszuordnung geprüft. Angebotsbearbeitung bleibt verweigert; Angebotsdatensätze bleiben unverändert. Eigene Rechte, Datenstufen, Konto-/Rollenentzug, Mandantengrenze, verborgene Angebote, technische Sperren und globale Sysadmins einschließlich Entzug geprüft.

Bestehender Vollanschluss: 154 native und 111 HTTP-Prüfpunkte bestanden, einschließlich echter synthetischer Multipart-Dateien, ID-Links, Altformularen, CSRF/Signaturen und zusätzlichem angebotsgebundenem Speichern/Upload mit Angebots-Lesezugriff. Benachrichtigung 128 und Seiten-/Aktionsdaten 151 Prüfpunkte bestanden. Im HTTP-Testadapter wurde nur die bereits abgesicherte Auswahl des alternativen lokalen Test-Sockets ergänzt. Kein echter Mailtransport. Die gesonderte Rechteverwaltungsprüfung verwendet eine private Kopie mit ausschließlich angepasstem synthetischen Socketpfad; Ergebnis liegt im Nachweisverzeichnis.

Lesende Produktionsprojektion über 21 Konten/24 Dokumente mit angenommenen technischen Freigaben: die beiden betroffenen Kundenbetreuer können danach alle 24 Dokumente bearbeiten (zuvor 16), weiterhin ohne Versandklärungsrecht. Lesender Zugriff hat 24 Lese-/Downloadrechte und keine Schreibaktionen; deaktiviertes Konto weiterhin null. Dokumentbetrieb vor/nach Projektion ausgeschaltet. Dies ist eine Rechteberechnung, keine Aktivierung oder produktive Funktionsabnahme.

Keine View, kein CSS/JavaScript, keine Beschriftung, Rücksprungposition oder PDF-Darstellung geändert. Vorhandene Komponenten bleiben erhalten; die zuletzt dokumentierten Desktop-/Mobilbefunde sind weiterhin offen. Aktionsanzeige/Formularbindung lokal über HTTP geprüft. Visuelle Abnahme des tatsächlich geladenen Nachtrags und aktive Zielpfade bleiben nach Nutzerupload ausstehend.

### Upload, Abgleich und Rückweg

Nur diese drei Laufzeitdateien in der angegebenen Reihenfolge hochladen:

1. `app/Tenancy/OfferActionPermissionResolver.php`
2. `app/Tenancy/TenantCustomerDocumentAccess.php`
3. `app/Tenancy/TenantCustomerDocumentPages.php`

Präzise Dateihashes, vorherige Serverhashes und lokale Nachweise: `kundendokumente-angebotslesezugriff-upload.json`. Alle drei Serverdateien vor/nach Prüfung lesend mit dem unveränderten Projekt-Ausgangsstand verglichen. Fremde Änderungen erhalten; im normalen Projektordner liegt nur das geprüfte abgegrenzte Paket. Keine Migration und keine Änderung der bereits bestätigten Rechtebelegung nötig. Kein Agenten-Upload und keine Betriebsaktivierung erfolgt. Erst alle drei Dateien bereitstellen, dann geladenen Serverstand und Zugriffsvoraussetzungen erneut prüfen; der neue Resolver muss vor seinen Aufrufern verfügbar sein.

Solange Dokumentbetrieb ausgeschaltet ist, kann der Nachtrag bei Bedarf anhand der gesicherten Ausgangsdateien zurückgenommen werden, nach erneutem Abgleich zwischenzeitlicher Änderungen. Kein Datenbank-Restore. Nach Aktivierung würde Rücknahme die geklärte Schreibsperre wieder einführen; deshalb dann nicht ungeprüft zurückrollen. Offen bleiben Uploadnachweis, aktuelle Altanfragen-/Betriebskontrolle, separate technische Aktivierung sowie die vollständige Zielabnahme einschließlich PDF-/Importpfaden.

### Sicherheitsbezug

Risiko dieses Nachtrags: ungewollte Erweiterung von Angebotsrechten oder Umgehung eigener Dokumentrechte. Gegenmaßnahmen und Prüfungen sind oben belegt; aktuelle Autorisierung beim Schreiben, atomare Audits, Integrität und Wiederholungsschutz bleiben bestehen. Keine neue Abhängigkeit, externe Laufzeitquelle, Kryptografie- oder Authentifizierungsänderung. Sicherung/Rückweg dateibezogen, ohne Verlust zwischenzeitlicher Daten.

Offizielle österreichische Grundlage am 19.10.2026 geprüft: [NISG 2026, §§ 24–25, 32–34 und 51](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065), kundgemacht am 23.12.2025; aus § 51 ergibt sich für die maßgeblichen Hauptbestimmungen 01.10.2026 als Inkrafttreten. Betreiberbezogene Einstufung und besondere Übergangsregeln bleiben gesondert zu beurteilen. Bezug zur [NIS2-Richtlinie](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de): Zugriffsschutz, sichere Wartung und Wirksamkeitsnachweise; der erneute EUR-Lex-Volltextabruf war technisch blockiert, keine neue Rechtsauslegung vorgenommen. Organisatorische Zuständigkeiten und Meldungen bleiben nach `_manual/07-sicherheit-und-notfall.md` betreiberseitig zu klären; keine Konformitätsbehauptung.

Nachweisverzeichnis: `_docs/mandantenfaehigkeit/kundendokumente-angebotslesezugriff-2026-10-19/`.


## 19.10.2026 – Aktivierung, abgebrochene Produktivabnahme und Audit-ID-Korrektur

**Aktueller Betriebsstand, 12:02 Uhr:** Dokument-Mandantengrenze ist ausgewählt (`activated_at` bleibt 19.10.2026 11:51:55.862294), Dokumentbetrieb und Wenzel-Datenbereich `documents` sind nach einem nachgewiesenen Fehler vorübergehend ausgeschaltet. Damit sind Kundendokumentseiten/-aktionen und die Originalablage derzeit nicht nutzbar. `customers` und `offers` bleiben technisch freigegeben; die globale Angebotsumstellung bleibt ausgeschaltet. Keine Rollen, persönlichen Rechte oder Angebotszuordnungen geändert. Keine Fertigmeldung oder produktive Abnahme.

Der vorherige Drei-Dateien-Nachtrag für Angebots-Lesezugriff wurde serverseitig bestätigt. Alle 79 Paket-/Kontrolldateien und sieben zusätzliche Originalablage-/Modusdateien stimmten vor Aktivierung überein. Die heutige echte Änderung an Dokument 25 um 11:23 Uhr wurde berücksichtigt; ihre historische Vorbereitungsbaseline wurde nicht überschrieben. Aktuelle Bezüge gültig, 24 Baselines vorhanden. Prozessprüfung 09:51:33–09:51:45 UTC: keine alten PHP-Prozesse unter der Hosting-UID; am Umschaltpunkt keine anderen PHP-Prozesse dieser UID und keine aktiven Dokumentleases. Frühere CGI-Korrelation und deren Grenzen bleiben dokumentiert; kein Prozess beendet oder Dienst neu gestartet.

### Aktivierung und Schutzreaktion

Um 11:51:55 wurden die drei Wenzel-Bereiche `customers`, `documents`, `offers` und die bestehende `offers`-Aktionsrichtlinie auditiert eingeschaltet; anschließend aktivierte der vorhandene Rollout-Dienst unter dem kurzen Request-Mutex den Dokumentweg. Akteur: bestätigter aktiver globaler Sysadmin **WeConnect Admin (15)**. Audits **3071004 / 3071005**. Der Bereichsschalter wurde zuvor mit 16 isolierten Prüfungen gegen Rechteentzug, Konflikte, Auditfehler und begrenzte Rücknahme geprüft.

Frische Sicherung außerhalb des Webroots: `../private/customer-document-activation-20261019-095155-29f5f74e/before.json`, SHA-256 `bbbccfb5b778d28744c8a58766ba881be0d016c4f1b7ff5acc78715b3cf2f0b4`, Verzeichnis 0700/Datei 0600. Enthält Freigabe-/Rechtetabellen, ursprüngliche Baselines, aktuelle Dokumentzustandsprüfsummen und Pakethashes, keine neue Vollsicherung sämtlicher Dokumentdateien. Frühere Sicherungen bleiben bestehen. Keine pauschale Datenbank-Rücksicherung als Rückweg.

Der Nutzer hat den exakt begrenzten Testfall ausdrücklich freigegeben: neue synthetisch markierte Dokumente bei Kunde 1424, Angebotsbezug 732; bestehende Angebote/Dokumente nicht bearbeiten; höchstens drei Mails ausschließlich an `weconnect@wenzel-logistics.com`; Testdatensätze/Audits erhalten und Testlink am Ende widerrufen. Diese Freigabe gilt weiter und muss nicht nochmals eingeholt werden.

Nach normalem Neuladen zeigte die Übersicht die neuen Mandantenformulare. Beim ersten Anlegen des synthetischen Anschreibens wurde der POST mit „Dokument nicht verfügbar“ abgewiesen. Keine Wiederholung auf Verdacht. Lesende Nachprüfung: **kein Testdokument, kein Operationsdatensatz, keine Versandzeile, keine Prüferbenachrichtigung, keine Originaldatei angelegt; alle 24 Bestandsdokumentzustände unverändert gegenüber der frischen Sicherung**. Die fehlgeschlagene Transaktion kann Auto-Increment-Lücken hinterlassen; diese werden nicht zurückgesetzt.

Um **11:58:16** wurde der neue Dokumentbetrieb über den vorhandenen Suspend-Dienst ausgesetzt (Audit 3071006); zusätzlich wurde ausschließlich `documents` für die ebenfalls betroffene Originalablage auf 0 gesetzt (Audit **3071007**). Die Mandantengrenze und `activated_at` bleiben erhalten; kein Rückfall auf ungebundene Altrouten. Diese konkrete Fehlerreaktion ist keine reguläre Wartungs-/Schreibsperre als Einführungsweg. Nachkontrolle um 12:02 Uhr bestätigt 24 unveränderte Bestandsdokumente und weiterhin leere Test-/Versand-/Originaltabellen.

### Ursache, gezielte Korrektur und Nachweise

Die bisherige Testdatenbank nutzte normales PDO. Produktion nutzt `AuditedPDO`: Nach einem fachlichen INSERT schreibt es automatisch `change_logs`, wodurch `lastInsertId()` die Protokoll-ID liefert. Der neue Dokumentweg übernahm diese ID als Dokument-/Auftrags-/Ereignisbezug. Derselbe Fehler wurde isoliert mit dem echten Adapter und absichtlich abweichendem Audit-Nummernkreis reproduziert: Dokumentzugriff auf Protokoll-ID 900001 statt auf den neu angelegten Datensatz, danach vollständiger Rollback.

Der neue kleine Dienst `CustomerDocumentInsertId` verwendet bei `AuditedPDO` dessen bereits vorhandene tabellenspezifische `lastInsertIdForTable()`-Funktion; normales PDO bleibt unterstützt. Sichere positive IDs sind Pflicht. Zehn Aufrufstellen in sieben Diensten wurden angeschlossen: Anlage/Bearbeitung/Wiederherstellung, Upload, WeMail-Anhangsimport, Freigaben, interner/externer Versand, Versandklärung und Originalablage. Keine Änderung an zentralem Audit-Adapter, Rechteprüfung, Statusregeln, Empfängern, Layout, Views oder Assets. Keine Schemaänderung.

**485 bestandene fachliche Prüfungen am endgültigen Paket:** 162 native Prüfungen mit echtem Audit-Adapter, 111 HTTP-Prüfungen mit demselben Adapter (einschließlich Multipart-Upload, Neuanlage, offener Altformulare, Rollen-/Mandantengrenzen und Wiederholungsschutz), 58 Prüfungen der Originalablage mit echtem Adapter, 154 bestehende Prüfungen mit normalem PDO. Alle 14 geänderten/neuen PHP-Dateien syntaktisch geprüft. Zusätzliche Querverweisprüfungen bestätigen echte Dokument-, Ereignis-, Auftrags- und Klärungs-IDs sowie die richtigen Akteure. Versand ausschließlich an aufzeichnenden lokalen Ersatztransport; kein echter Testversand. Nachweise: `_docs/mandantenfaehigkeit/kundendokumente-audit-id-2026-10-19/`.

Keine Oberfläche geändert; vorhandene gemeinsame Formulare, Seitenköpfe und Editoren bleiben erhalten. Frühere Desktop-/Mobilbefunde (unter anderem breite Versionstabellen) bleiben separat offen. Die aktive Produktionsabnahme wurde nach dem ersten Fehler abgebrochen; PDF, Versand, Originalupload und vollständige aktive Mobilabnahme sind nicht als bestanden zu führen.

### Konkreter Upload und Wiederaufnahme

Alle **acht Laufzeitdateien** liegen geprüft im normalen Projektordner. Verbindliche Reihenfolge und SHA-256: [Audit-ID-Uploadmanifest](kundendokumente-audit-id-upload.json). Zuerst den neuen Dienst, danach die sieben Verwender hochladen. Nur dieses abgegrenzte Paket übertragen; Tests, private Skripte und Nachweise sind kein Server-Laufzeitpaket. Kein Agenten-Upload erfolgt.

1. Nach Nutzerupload acht Dateien und zusammengehörenden Serverstand erneut lesend vergleichen; bei Abweichungen keine Freigabe. Aktuelle Bezüge, Betriebszustand und Akteur neu prüfen.
2. Frische begrenzte Sicherung vor Wiederaufnahme. Ausschließlich Wenzel-Bereich `documents` von 0 auf 1 setzen, unter aktueller Live-Sysadmin-Prüfung, Konfliktprüfung und atomarem Audit. Übrige Rechte/Schalter erhalten. Anschließend vorhandenen Rollout-Dienst `activate(15,1)` verwenden; dieser erhält das ursprüngliche `activated_at`. Keine neue Baseline und keine globale Angebotsumschaltung.
3. Falls Wiederaufnahme vor Aktivierung fehlschlägt, nur die eigene technische Bereichsänderung nach Konfliktprüfung zurücknehmen. Bei späterem Fehler Dokumentbetrieb gezielt suspendieren und Mandantengrenze erhalten. Nie ganze Tabellen oder Datenbank zurückspielen.
4. Genehmigten synthetischen Testfall erneut beginnen; der erste Versuch hat nichts angelegt und keine Mail verbraucht. Drei-Mails-Grenze weiterhin vollständig verfügbar. Aktuelle Formulare verwenden, unklaren Transport niemals automatisch wiederholen, Testlink am Ende widerrufen, Testdaten/Audits erhalten.

NIS2-Arbeitspaket: konkretes Risiko waren falsche Datensatz-/Audit-/Versandbezüge; Wirksamkeit durch echte Adaptertests, Transaktionsrücknahmen und Querverweisprüfungen nachgewiesen. Zugriffsschutz, Live-Sysadmin, Mandantentrennung, Signaturen, CSRF und Audit bleiben erhalten. Keine neue Abhängigkeit, externe Runtime-Quelle oder Änderung an MFA/Kryptografie/Secrets. Technische Schutzreaktion und Wiederaufnahme dokumentiert; keine Aussage zur organisatorischen oder rechtlichen NIS2-Konformität.


### Wiederaufnahme nach eingetroffenem Korrekturpaket, 19.10.2026 12:09 Uhr

Während der Bereitstellung kamen die acht Korrekturdateien auf dem Server an; kein Agenten-Upload. Lesender Abgleich um 12:08 Uhr bestätigt alle 81 Paket-/Kontrolldateien einschließlich neuer Hilfsklasse und Originaldienst sowie die ergänzenden Modusdateien. 24 Bestandsdokumente unverändert, keine Operations-/Versand-/Prüfer-/Originaldatensätze. Auditfolge 3071004–3071007 unabhängig bestätigt.

Frische Sicherung: `../private/customer-document-resume-20261019-100927-ba090d5f/before.json`, SHA-256 `46ccef45b7553c0b45f94cc4f2883bf1be6243a04eccc5dac38ac39ed239b05e`, 0700/0600. Um 12:09:27 ausschließlich Wenzel-Bereich `documents` auditiert wieder eingeschaltet (3071012) und vorhandenen Rollout-Dienst erneut aktiviert. Ursprüngliches `activated_at` erhalten; globale Angebotslesepfade bleiben ausgeschaltet. Genehmigte synthetische Zielabnahme wird jetzt fortgesetzt. Vorherige Suspend-Angaben sind historischer Verlauf, kein aktueller Ausfallstatus.

## Produktive Teilabnahme und geänderter Angebotsbezug – 19.10.2026, 12:38 Uhr

Der Upload der acht Audit-ID-Dateien ist bestätigt; nach frischer privater Sicherung wurde der Dokumentbetrieb um 12:09:27 wieder freigegeben (Scope-Audit 3071012). Kein Agenten-Upload, kein Zurücksetzen der ursprünglichen Aktivierungszeit und keine allgemeine Angebotsumschaltung.

Genehmigtes synthetisches Anschreiben `BR26-00005-K01412`, Dokument 28, Mandant 1, Kunde 1424: Neuanlage um 12:11:01, Bearbeitung um 12:11:15 und Wiederherstellung um 12:15:54 produktiv bestätigt. Version 3 enthält den Inhalt von Version 1; Versionen 1 und 2 bleiben erhalten. Tatsächlicher Akteur jeweils WeConnect Admin (15). Die Browser-API konnte den nativen Bestätigungsdialog nicht bedienen; Bestätigung über den sichtbaren Chrome-Dialog führte erfolgreich zur dokumentierten Wiederherstellung.

Der folgende PDF-Abruf zeigt „Dokument nicht verfügbar“. Lesende Diagnose um 12:37:57: Dokument 28 verweist unverändert auf Kunde 1424/Angebot 732, Angebot 732 hat inzwischen Kunde 15770 und Änderungszeit 12:34:27. Die gemeinsame Relationsprüfung verweigert den widersprüchlichen Kundenbezug. Dies ist keine belegte PDF-Rendererstörung; es wurde kein PDF erzeugt oder fachlich abgenommen. Der Agent hat das bestehende Angebot nicht bearbeitet und setzt dessen Kundenzuordnung nicht zurück. Weitere neue synthetische Tests ohne Angebotsbezug beim eigenen Wenzel-Kunden wurden gezielt zur Entscheidung vorgelegt; Dokument 28 soll als Nachweis erhalten bleiben.

Lesende Abschlusskontrolle 12:36:53: alle 24 ursprünglichen Dokumentzustände unverändert, ein synthetisches Dokument mit drei Versionen, null Zustellungen/Prüferbenachrichtigungen, null öffentliche Freigaben des Testdokuments, Originalablage noch leer. Dokumentbetrieb aktiv, allgemeiner Angebots-Lesemodus weiter aus. Offen bleiben PDF, Upload, interne Freigabe, die höchstens drei genehmigten Testmails ausschließlich an `weconnect@wenzel-logistics.com`, öffentlicher Abruf/Widerruf und Originalablage sowie die bereits erfassten visuellen Abnahmepunkte. Die neue Testbezugsentscheidung ändert weder Rechte noch Nachrichtengrenze. Kein Vollabschluss und keine NIS2-Konformitätsbehauptung.

Nachweise: `kundendokumente-audit-id-2026-10-19/acceptance_status-result.json` und `pdf_diagnostic-result.json` unter `_docs/mandantenfaehigkeit/`.

## Produktive Abnahme ohne Angebotsbezug – 19.10.2026, 13:14 Uhr

Die Fortsetzung ohne Angebotsbezug beim eigenen Wenzel-Kunden wurde ausdrücklich genehmigt. Dokument 28 bleibt unverändert als Nachweis von Anlage, Bearbeitung und Wiederherstellung erhalten; Angebot 732 wurde nicht durch diesen Test verändert. Die Relationssperre bei dessen unabhängig geändertem Kunden bleibt wirksam.

| Test | Produktiver Nachweis |
| --- | --- |
| Neues Anschreiben ohne Angebot | Dokument 29, BR26-00006-K01412, Mandant 1, Kunde 1424, Akteur WeConnect Admin (15), erstellt 12:53:44 |
| PDF | Eine vollständige A4-Seite im Browser und als lokal heruntergeladene Datei visuell geprüft; Nummer, Kunde, synthetischer Inhalt und Briefpapier erkennbar, kein erkennbarer Beschnitt |
| Interne Prüfung | Prüfanforderung 12:55:55 ausschließlich an WeConnect Admin; anschließend genehmigt 12:56:11, tatsächlicher Akteur 15 |
| Interner Versand | Zustellung 1, 12:56:20, Status sent, ausschließlich weconnect@wenzel-logistics.com |
| Freigeben und senden | Freigabe 12:56:35, Zustellung 2 um 12:56:36, Status sent, ausschließlich derselbe Testempfänger |
| Öffentlicher Link | Portal mit richtigem Dokument/Kunden angezeigt; Abruf serverseitig als downloaded_public mit 1.085.016 Bytes protokolliert. Chrome blockiert die Dateientgegennahme mit ERR_BLOCKED_BY_CLIENT; vollständiger Browserdownload damit nicht nachgewiesen |
| Widerruf | 13:01:54, Ereignis 100, Status revoked und public_enabled=0. Portal anschließend „Dokument nicht verfügbar.“ Ein vorheriger Versuch mit inzwischen veraltetem Formular führte zu keiner Änderung; nach frischem Laden erfolgreich |
| Datei-Upload | Dokument 30, Mandant 1/Kunde 1424, ohne Angebot, Akteur 15. PDF über vorhandenen Öffnen-Link vollständig angezeigt |
| Originalablage | Original 1, Mandant 1/Kunde 1424, Akteur 15, 13:10:05, Verwendungsjahr 2026 nach erneutem Laden vorhanden. Kein bestehendes Ausschreibungsobjekt bearbeitet |

Prüferbenachrichtigung 1 und Zustellungen 1/2 sind sämtlich sent. Das genehmigte Limit von drei Nachrichten ist vollständig ausgeschöpft; keine Wiederholung und kein weiterer Versand. Status sent belegt den System-/Transportabschluss, nicht den tatsächlichen Eingang im Empfängerpostfach. Es wurden keine unklaren Transporte erzeugt oder administrativ als erfolgreich ausgegeben.

Dateiintegrität: Upload 30 und Original 1 enthalten jeweils 1.085.023 Bytes und SHA-256 `a15f6838dfc6aecfe4c274c140a8e53a6a8f1838e162ab9147101afaa23d6248`, identisch zur lokal verwendeten synthetischen PDF. Der Originaldienst hat Größe und Hash beim Lesen ebenfalls geprüft. Der Original-Download im Browser endet wie der öffentliche Download mit ERR_BLOCKED_BY_CLIENT; keine Schutzfunktion umgangen. Speicherung, Jahr, Akteur und Dateiintegrität sind nachgewiesen, dieser Browserempfang bleibt offen.

Lesende Abschlusskontrolle 13:14:06: alle 24 ursprünglichen Dokumentzustände unverändert; drei synthetische Kundendokumente (28/29/30), ein Original, zwei Zustellungen und eine Prüferbenachrichtigung. Dokumentmodus und Wenzel-Kunden-/Dokument-/Angebotsscopes aktiv, allgemeiner Angebots-Lesemodus weiterhin aus, keine offenen Request-Leases. Testdatensätze, Versionen und Audits bleiben erhalten. Keine neue Migration, Rechteänderung oder Laufzeitdatei in diesem Abnahmeschritt.

Parallel ausgelieferter Schema-Request-Cache: AuditedPDO, AuditedPDOStatement und DatabaseSchema weichen gegenüber der früheren Referenz ab. Lokale Änderung und Serverhashes abgeglichen; die Dokument-ID-Ermittlung bleibt erhalten. Die aktuelle rein lesende Abschlusskontrolle berücksichtigt diese drei geprüften Abhängigkeiten; historische Manifeste werden nicht nachträglich als anderer Auslieferungsstand dargestellt.

Darstellung: vorhandener gemeinsamer Seitenkopf/Rücksprung und Aktionsbereich unverändert; Originalablage auf Desktop sowie in schmaler Darstellung vollständig betrachtet. Upload/Jahresfeld auf Desktop nebeneinander, mobil untereinander; Originalname und Jahr lesbar. In der bestehenden Kundendokumenttabelle brechen lange Namen mobil stark um, weitere Spalten liegen außerhalb des ersten Ausschnitts. Bereits bekannte Versions-/Freigabetabellen und Feldhöhenbefunde bleiben offen. Ein erneuter fester 390-px-Nachweis der Dokumentdetailseite ließ sich zuletzt nicht reproduzieren: trotz Viewport-Anforderung meldete der Browser 4.122 px Innenbreite; diese Aufnahme wird ausdrücklich nur als Desktopnachweis geführt. Alle temporären Viewport-Overrides zurückgesetzt. Keine Layoutänderung durchgeführt.

### Noch offene Abschlusskriterien

- Öffentlichen Dateiempfang und Original-Download im Zielbrowser ohne Umgehung von Browser-Schutzfunktionen nachweisen. Der widerrufene Testlink bleibt gesperrt; keine erneute Freigabe oder Testmail aus diesem Nachweis ableiten.
- Offene visuelle Befunde bewerten und erforderliche Änderungen gemäß Bestandsschutz konkret freigeben lassen; festen mobilen Detailseiten-Nachweis nachholen.
- Administrative Versandklärung, Altformularkompatibilität und Mandantengrenzen sind durch isolierte Tests abgedeckt. Im Produktivtest wurden bewusst weder Transportfehler erzwungen noch normale Benutzer impersoniert. Keine vollständige Produktivabnahme dieser Sonderfälle behaupten.
- Jahresübernahme in eine Ausschreibung wurde nicht an einem operativen Datensatz getestet; Originalablage/Jahresspeicherung sind nachgewiesen.

Belege: `_docs/mandantenfaehigkeit/kundendokumente-audit-id-2026-10-19/acceptance_status_current-result.json`, `acceptance_delivery_status-result.json`, `summary.json` und die dortigen Screenshots. Kein erneuter Laufzeitupload erforderlich; Dokumentation und Belege stehen im normalen Projektordner. Keine Aussage vollständiger Mandantenfähigkeit oder NIS2-Konformität.

## Lesender Abnahmenachlauf – 19.10.2026, 13:25 Uhr

Die aktive Dokumentdetailseite und das Bearbeitungsformular von Dokument 29 wurden vollständig bei tatsächlichen 390 × 844 CSS-Pixeln betrachtet und fotografiert. Die vorangegangene technische Grenze des mobilen Detailnachweises ist damit erledigt. Die vorhandene 90-Prozent-Browserzoomstufe blieb erhalten; die Viewport-Anforderung wurde so angepasst, dass die gelesene CSS-Breite genau 390 betrug. Temporäre Overrides anschließend zurückgesetzt.

Bestätigte Layoutbefunde: Freigabetabelle ca. 441,58 px bei 323,16 px Elternbreite; Versionsliste ca. 519,64 px bei 323,16 px Elternbreite, jeweils sichtbarer Überlauf und abgeschnittene rechte Inhalte. Desktop 1440 CSS-Pixel: Kunde/Ansprechpartner haben dieselbe Eingabehöhe (43,99 px), aber um 11,46 px versetzte Oberkanten. Beim internen Ansprechpartner überlagert das Suchsymbol den Platzhalter; gemessener linker Textabstand 12 px. Der bereits festgehaltene schlechte mobile Umbruch der Kundendokumentliste bleibt Teil desselben abgegrenzten Vorschlags. Rücksprung jeweils einmal im gemeinsamen Kopf, keine Formularübermittlung.

Gemäß AGENTS.md Bestandsschutz zur ausdrücklichen Zustimmung vorgelegt: ausschließlich drei Tabellen (Freigaben, Versionen, Kundendokumentliste) mit bestehendem `wc-table--responsive`-Muster und beschrifteten Zellen mobil lesbar machen; Kunde/Ansprechpartner über gemeinsames Formularraster ausrichten; Überlagerung im betroffenen internen Suchfeld beseitigen. Vorhandenes Referenzmuster: Originalablage `app/Views/customers/tender-originals.php`; Richtlinie `_docs/grafik-und-designregeln.md`, Abschnitte „Tabellen und Listen“ und „Formulare“. Keine Umsetzung vor Antwort, keine pauschale Änderung anderer Seiten, keine Änderung von Inhalten, Aktionen, Rechten oder PDF.

Original 1 erneut über den vorhandenen UI-Link lesend aufgerufen: Chrome zeigt wieder `ERR_BLOCKED_BY_CLIENT`. Die Browserwerkzeug-Sicherheitsprüfung hat zusätzlich den rein lesenden Aufruf von `chrome://downloads/` abgelehnt (internes Protokoll nicht erlaubt). Kein indirekter Ersatzaufruf und keine Umgehung. Nutzer zur manuellen Prüfung genau dieser synthetischen Originaldatei gebeten; Kunden-Dokumenttab dafür bereitgehalten. Der öffentliche Testlink bleibt widerrufen; kein erneuter Versand und keine neue Freigabe.

Nachweise unter `_docs/mandantenfaehigkeit/kundendokumente-abnahme-nachlauf-2026-10-19/`: `followup.json`, Desktop-/Mobilbilder und kompakter Versionsausschnitt. Lokale Referenzkopien für die mögliche Korrektur liegen isoliert außerhalb des Uploadkontexts. In diesem Schritt wurden weder Laufzeitdateien noch Produktivdaten geändert. Die bisherige Datei-/Bestandskontrolle von 13:14 Uhr bleibt zeitlich unverändert ausgewiesen.

Aktuelle Abschlussgrenze: Antwort zum konkreten Layoutpaket und zur manuellen Dateiannahme. Öffentlicher Browserdateiempfang bleibt unbelegt; die bestehende serverseitige Ausgabe und der Widerruf sind dokumentiert. Die isolierten Sonderfallprüfungen werden weiterhin nicht als produktive Sonderfallabnahme ausgegeben.


## Genehmigte Layoutkorrektur und manueller Download – 19.10.2026

**Aktuell 19.10.2026:** Dokumentbetrieb und Originalablage aktiv; drei genehmigte Testmails abgeschlossen, Testlink widerrufen. Original 1 laut Nutzer erfolgreich als PDF gespeichert und geöffnet. Genehmigte Korrektur der drei mobilen Tabellen, Feldkanten und Suchsymbolabstände isoliert auf Desktop/Mobil geprüft und als Vier-Dateien-Paket für Nutzerupload bereitgestellt; Upload und Zielabnahme offen. Letzte DB-Bestandskontrolle weiterhin 13:14 Uhr. Details: `_manual/kundendokumente-layoutkorrektur.md`.

Die historischen Angaben „Zustimmung ausstehend“ und „manueller Download angefragt“ sind durch die ausdrücklichen Nutzerantworten erledigt. Der neue lokale Stand ist noch keine produktive Layoutabnahme.


## Produktive Layoutabnahme – 19.10.2026, 13:48 Uhr

**Aktuell 19.10.2026, 13:48 Uhr:** Dokumentbetrieb und Originalablage aktiv. Die genehmigte Vier-Dateien-Layoutkorrektur ist hochgeladen und im Zielsystem auf Desktop/Mobil abgenommen; neue CSS-Hash-URL, Tabellen, Feldkanten, Suchsymbolabstand, Auswahl/Entfernen und Kopf-Rücksprung geprüft. Original 1 vom Nutzer erfolgreich gespeichert und geöffnet. Drei Testmails bleiben die Obergrenze; Testlink weiterhin widerrufen. Offen als Gesamtabnahme-Nachweise: Empfang der Testmails im Postfach und öffentlicher PDF-Empfang im Browser. Letzte DB-Bestandskontrolle unverändert 13:14 Uhr.

Details und Messnachweise: `kundendokumente-layoutkorrektur.md`. Die Layoutfreigabe und der manuelle Originaldownload sind erledigt; die zwei übrigen Endempfangsnachweise sind keine als behoben behaupteten Browser-/Mailfehler. Keine neue Freigabe, kein Versand, keine Speicherung während dieser Sichtprüfung.


## Empfangsnachlauf – 19.10.2026

Lesender Empfangsnachweis über WeMail versucht. Auswahl des persönlichen Testempfänger-Postfachs ergibt die URL `/mail/?connection_id=8&mailbox_id=85&folder_id=inbox`, angezeigt bleiben jedoch Shared Mailbox 4342 und deren leerer Eingang. Der leere falsche Eingang belegt keinen Versandfehler. Ursache nicht abschließend geklärt; keine nebenläufige WeMail-Reparatur oder Änderung von Postfachrechten. Die lokale Auswahlroutine berücksichtigt explizite Kennungen; daraus lässt sich der tatsächliche produktive Rückfall noch nicht erklären. Nutzer nach den drei tatsächlich empfangenen Testmails und einem gegebenenfalls vor Widerruf erfolgten öffentlichen PDF-Download gefragt. Kein erneuter Versand, keine Freigabe, keine Dokumentänderung. Nachweis: `_docs/mandantenfaehigkeit/kundendokumente-empfang-2026-10-19/`.


## Abschluss der Kundendokument-Abnahme – 19.10.2026

Die beiden letzten Empfangsnachweise sind durch ausdrückliche manuelle Nutzerprüfung bestätigt:

- Alle drei genehmigten Testmails vom 19.10.2026 gegen 12:55–12:56 Uhr an `weconnect@wenzel-logistics.com` (Prüfanforderung, interne Nachricht, „Freigeben und senden“): „Ja, alle drei angekommen“.
- Öffentliches PDF zu Dokument 29 / `BR26-00006-K01412` vor dem Widerruf gespeichert und geöffnet: „Ja, öffentliches PDF gespeichert und geöffnet“. Dies ist ein eigener Nachweis zusätzlich zum bereits bestätigten Download von Original 1.

Damit ist das abgegrenzte Kundendokumentpaket produktiv abgenommen: Bearbeiten/Wiederherstellen/Upload/Freigabe/Versand, mandantengebundene Links und Ausgaben, administrative Versandklärung sowie Produktionsrouten und kompatibler Altformularübergang. Versandklärung bei ungeklärtem Transport, Rollenentzug und weitere Schutz-/Fehlerfälle bleiben durch die dokumentierten isolierten Tests belegt; sie wurden nicht durch künstliche Fehler oder Rechteänderungen im Echtbetrieb erzwungen. Die genehmigten Layoutkorrekturen verwenden die gemeinsamen responsiven Tabellen-, Formular- und Picker-Muster und sind auf Desktop/Mobil im Zielsystem abgenommen.

Nachweis: `../_docs/mandantenfaehigkeit/kundendokumente-empfang-2026-10-19/summary.json`. Die manuellen Bestätigungen ersetzen keine automatisierte Browserprüfung: deren Download-/Postfachgrenzen bleiben dokumentiert. Letzte Datenbank-Bestandskontrolle bleibt 13:14:06 Uhr; keine neue Datenbankprüfung durch diese Dokumentation. Testdatensätze 28/29/30, Original 1 und Audits bleiben erhalten. Der öffentliche Testlink bleibt widerrufen; drei von drei Testmails verbraucht. Kein neuer Upload, keine Migration, Aktivierung oder weitere Produktivaktion erforderlich.

Separat offen: WeMail zeigte trotz Auswahl des persönlichen Wenzel-Postfachs ein anderes eigenes Shared-Postfach. Ursache ungeklärt, keine Reparatur in diesem Paket. Abschlusskriterium dieses Befunds: Ursache nachvollziehen und im Zielsystem nachweisen, dass das ausdrücklich gewählte Postfach dargestellt wird. Das leere angezeigte Postfach ist kein Zustellungsfehlernachweis. Der Abschluss betrifft ausschließlich Kundendokumente; die übrigen Mandantenarbeitspakete und organisatorischen NIS2-Pflichten bleiben eigenständig.
