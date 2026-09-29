# Mandantenfähigkeit – Auswirkungsregister

Stand: 17.09.2026 · Quellcodebasis `21a351f` · zugehörige [Bestandsmatrix](mandantenfaehigkeit-bestandsmatrix.md).

**Status aller Einträge: offen, vor Umsetzung des jeweiligen Schnitts zu bearbeiten.** Es wurden keine Daten bereinigt, Zugriffe geändert oder Abnahmen durchgeführt. Dieses Register benennt erforderliche Änderungen und Risiken einer Mehrmandantennutzung; es ist kein Nachweis aktuell ausnutzbarer Schwachstellen. P0 bedeutet Voraussetzung für die Aktivierung weiterer Mandanten; P1 bedeutet Voraussetzung für das jeweilige Modul. Ein P1-Modul bleibt bis zur Abnahme für weitere Firmen gesperrt.

„Rückweg“ bedeutet eine geprüfte, zum erweiterten Datenbestand kompatible Anwendungsversion oder das Sperren des betroffenen neuen Moduls/Mandanten. Ein altes Datenbankbackup ist bei laufender Arbeit kein regulärer Rückweg. Sobald weitere Firmen Daten besitzen, ist die alte Anwendung ohne Zugriffstrennung kein zulässiges Rückfallziel.

### Fortschreibung 28.09.2026 – Angebots-Spezialbausteine im Mandanten-PDF

Gespeicherte Tagespreis-, Stückgut-/LTL-, FTL-, Tour-, Seefracht-, Lagerlogistik- und Intermodalbausteine sind an die Mandanten-PDF-Komposition angeschlossen. Relationen, Preise, Leistungsmerkmale, Tourstopps, Seefrachtkataloge und separate Kosten stammen ausschließlich aus dem erfassten Angebotsstand. Benötigte Ländernamen werden in derselben Snapshot-Transaktion erfasst und mit dem PDF-Fingerabdruck gebunden; die Ausgabe liest keinen aktuellen Länderkatalog. Die Seefracht übernimmt ihre Schriftgröße aus dem erfassten Mandantendesign. Lagerlogistik verwendet den mit Migration `354_tenant_warehouse_catalogs.sql` mandantenbezogen getrennten und im PDF-Stand erfassten Katalog; vorhandene globale Werte werden ausschließlich Wenzel zugeordnet, für andere Mandanten gibt es keinen Wenzel-Fallback. Intermodal bindet Farben und lokale Standardsymbole an den Stand und rendert FTL-Terminaldiagramm sowie gespeicherte Bahnroute ohne Live-Karten- oder Routingzugriff. Getrennte Angebotsabschnitte, Positionen und Standorte werden ebenfalls aus dem erfassten Stand ausgegeben; Standortländer sind an denselben Fingerabdruck gebunden. Tarifzeilen und Preisänderungen werden als Matrixherkunft geprüft, nicht doppelt gedruckt. Ungültige Strukturen, Mengenüberschreitungen und historische Tarifzeilen ohne eindeutige Verbindung zur ausgewählten gespeicherten Matrix brechen die Ausgabe vollständig ab. Keine Produktivmigration oder Produktivfreigabe.

## 1. Fundament und Bestandsschutz

| ID / Priorität | Betroffen / heutiges Verhalten | Ziel / Auswirkung | Vorbereitung / Bereinigung | Abnahme und Rückweg |
| --- | --- | --- | --- | --- |
| A01 · P0 | D13/Z01: `Auth::can()` liest globale Benutzerrollen; Superadmin erbt Vollzugriff. Routerrechte prüfen keine Firma. | Firmenmitgliedschaft, Rolle, individuelle Abweichung und Aktion gemeinsam auswerten; globale Systemadministration getrennt von Firmenadmin. | Bestehende Rollen/Permission-Kombinationen und Administratoren erfassen; operative Berechtigungen nachvollziehbar Wenzel zuordnen; keine automatische Rechteausweitung. | Benutzer in zwei Firmen mit unterschiedlichen Rechten, explizitem „kein Zugriff“, Rollenwechsel, Widerruf, Impersonation und direktem URL-Aufruf testen. Rückweg nur mit wirksamer Trennung. |
| A02 · P0 | D16: `offer_companies`/`offer_company_id` steuern Anbieter, Präfix und Briefpapier; Defaults können WeCombi aus Abteilung ableiten. | Neues Mandanteneigentum unabhängig vom Anbieter. Alle Bestandsvorgänge Wenzel, vorhandene Anbieter-/Dokumentdarstellung erhalten. | Anbieterwerte, Nullwerte und Referenzen erfassen; bestehende Konfiguration prüfen. Keine Zuordnung historischer Angebote allein nach Firmennamen, Präfix oder Anbieter-ID. | Vorher/Nachher: Vorgangszahl, IDs, Nummern, Anbieter, Status, PDF-Dateien und Beziehungen identisch; neue Firmen ohne historische Vorgänge. Rückweg erhält alte Anbieterfelder und neue Eigentumszuordnung. |
| A03 · P0 | D02: Kundenzeile enthält gemeinsame Stammdaten und firmenabhängige Werte. | Status, Potential, Konditionen, Betreuung in Kunden-Mandanten-Beziehung; Kunde bleibt einmalig. | Aktuelle Spalten/JSON-Felder und alle Leser/Schreiber erheben; belegte Wenzel-Werte vollständig übernehmen. NULL/fehlendes Potential nicht in null Euro umdeuten. | Derselbe Kunde mit drei getrennten Beziehungen; Änderung bei einer Firma verändert keine andere. Suche, Filter, PDF, Export und UID-Auswahl prüfen. Übergangslesen/-schreiben nur explizit versioniert; keine Rückkopie fremder Werte in globale Felder. |
| A04 · P0 | D04–D09: Operative Tabellen/Kindtabellen sind vorwiegend über Objekt-IDs verbunden. | Durchgängige Eigentumszuordnung von Wurzelvorgang bis Kinddaten; keine quer verbundenen Firmen. | Schreibpfade zuerst absichern, dann fortsetzbarer Wenzel-Backfill; NULLs, verwaiste und widersprüchliche Elternbeziehungen in Klärung halten. Indizes/Constraints auf realem Schema planen. | Fremde Eltern-/Kind-ID in Lesen, Update, Upload, Kopie, Löschung und Sammelaktion ablehnen. Mengen-/Referenzabgleich, paralleles Schreiben und Wiederholung prüfen. Backfill pausierbar; additive Spalten bleiben beim Rückweg erhalten. |
| A05 · P0 | S01–S12: Einstellungen nach Schlüssel; `SettingsReader`-Cache nach PDO/Tabelle/Schlüssel. | Explizit globale oder firmenbezogene Schlüssel, Cache und Fallback. | Reale Schlüssel-/JSON-Inventur, Eindeutigkeiten und dynamische Familien ergänzen. Fachliche Bestandswerte Wenzel; Secrets nicht vervielfältigen. | Zwei Firmen nacheinander über dieselbe PDO-Verbindung, Cachetreffer/-invalidierung und fehlende Werte prüfen. Keine fremden Logos/Absender. Rückweg kompatibler Leser; fremde Einstellungen niemals als globale Defaults exponieren. |
| A06 · P0 | Z01/Z02: Session, Filtermerker, alte Formulare und Rücksprungziele besitzen noch keinen durchgängigen Firmenkontext. | Formular-/Requestkontext bleibt auch bei Firmenwechsel im zweiten Tab stabil und serverseitig geprüft. | Bestehende Wenzel-Sessions/Formularversionen und CSRF-Verhalten definieren; Übergang begrenzt und erkennbar, fehlende Firma nicht generell akzeptieren. | Offenes Formular vor Release, zweiter Tab mit Firmenwechsel, Upload/AJAX/Download und widerrufene Mitgliedschaft prüfen. Keine verlorenen Eingaben oder falsche Firma. Rückweg versteht alte und neue Formate, ohne Trennung auszuschalten. |
| A07 · P0 | Laufzeit-DDL/Backfills in `ensureSchema()` sowie SQL-Migrationen; bisherige Sicherung ist kein Online-Migrationsnachweis. | Kompatible, schrittweise Erweiterung unter laufender Wenzel-Bearbeitung. | O01/O08; Größen/Indizes/Sperrzeiten, Versionen aller Worker, Batchgrenzen, Fortschrittsmarker und Abbruchkriterien festlegen. Implizite Commits durch DDL ausschließen. | Probelauf mit konkurrierenden Inserts/Updates, Wiederholung und Abbruch; keine verlorenen Änderungen oder unvertretbaren Sperren. Pausieren/kompatibles Release statt Datenbankrestore. |

**Präzisierung zu A03:** Das belegte Leadpotential (`expected_revenue`, Zeitraum, Angebotsarten in `LeadSalesPotentialService`) ist vom geforderten Kundenpotential zu unterscheiden. Für Kundenpotential ist vor Übernahme eine eigene belegte Quelle/Berechnungsregel festzulegen; keine Summierung oder Kopie von Leadwerten ohne fachliche Entscheidung. Interne Kundennotizen und Finanzangaben bleiben bis zur feldweisen Entscheidung im Wenzel-Umfang. Siehe Bestandsmatrix Abschnitt 3.1.

## 2. Zugänge, Ausgaben und Integrationen

| ID / Priorität | Betroffen / heutiges Verhalten | Ziel / Auswirkung | Vorbereitung / Bereinigung | Abnahme und Rückweg |
| --- | --- | --- | --- | --- |
| A08 · P0 | Z03: Such-/Listen-/Dashboard-/Exportpfade lesen Stammdaten und Fachwerte gemeinsam; Kundenexport enthält Status/Außendienst. | Gemeinsame Kunden sichtbar gemäß Stammdatenrecht, operative Spalten/Filter/Zähler nur im erlaubten Firmenumfang. | Query- und Projektionsinventar für Suche, Autocomplete, Filteroptionen, Statistiken, Excel/CSV/PDF und Pagination mit D02 abstimmen. | Datensätze anderer Firma dürfen weder Detailinhalt noch Namenslisten, Summen oder Existenz über Filter verraten. Export mit UI-Sicht abgleichen. Modul ggf. für neue Firma sperren; kein Rückfall auf ungefilterte Abfrage. |
| A09 · P0 | Z04/F01–F08: Datei-ID, Speicherpfad und Vorgangsreferenz bestimmen Downloads/Vorschauen/Archive. | Objektberechtigung vor jedem Dateiabruf, je Element auch in ZIP-/Sammel-PDF. | Metadaten-Dateiabgleich, verwaiste Dateien, alte öffentliche Pfade und Symlinks prüfen; Eigentumszuordnung zunächst ohne Zwangsverschiebung ermöglichen. | Fremde Dokument-ID, manipulierte Pfade/Kindreferenzen, Sammeldownload und direkte statische URL testen. Historische Dateien unverändert. Rückweg erhält geschützte Auflösung und alte gültige Links. |
| A10 · P0 | Z05: Angebotstoken löst Angebot auf; Kunden-/Dokument-/Tenderlinks besitzen eigene Freigabelogik. | Token bindet Vorgang, Firma, Zweck und erlaubte Teilressourcen. Gemeinsamer Kunde erweitert keinen Tokenumfang. | Bestehende aktive Links und Ablauffelder anhand Metadaten erfassen, Wenzel-Zuordnung erhalten; keine Tokens in Inventar/Logs übernehmen. | Bestehender Link vor/nach Release, fremde Zusatz-ID, widerrufener/abgelaufener Token, POST-Aktion und Nebenassets prüfen. Rückweg nutzt kompatible Tokenauflösung; notfalls nur betroffene neue Freigaben sperren. |
| A11 · P0 | D07: Öffentliche Anfrage/Bestellung kann ohne internen Login entstehen; Preise, Zuständigkeit und Mail stammen aus Einstellungen. | Vertrauenswürdiger Eingang bestimmt Firma vor Anlage; Kundentoken begrenzt bestellbare Leistungen/Preislisten. | Host-/Pfad-/Tokenzuordnung, Wenzel-Alteingänge und Firmenfreischaltung definieren; gepostete Firmen-ID allein nicht vertrauen. | Altes Formular bleibt Wenzel, manipulierte Firma/Preisliste wird abgelehnt; Upload, UID-Prüfung, Neuanlage und Bestätigung verwenden denselben Kontext. Neue Eingänge deaktivierbar, alte weiter funktionsfähig. |
| A12 · P1 | D08: Ausschreibung, Dokumente, Notizen, Anfragen und Portaldaten hängen am bisherigen Datensatz. | Gemeinsamer Kern/Originale und getrennte Teilnahme; gerichtete Dokumentfreigaben ohne Zugriff auf Interna. | Historische Originale nicht automatisch G; gemeinsame/neue Dokumenttypen, Teilnahmezuordnung und Verantwortliche für Freigabe festlegen. | Eine Firma sieht Teilnahme anderer, aber keine fremde Kalkulation/Notiz/Credentials. Gerichtete Freigabe nur in gewährter Richtung, ebenso öffentliche Links/Sammeldownloads. Neues Modul sperrbar; Historie bleibt Wenzel. |
| A13 · P0 | D14/D15: Benutzer und Geschäftskontakte, zentrale Firmenanschrift, M365-Auswahl nach Benutzer; Fallback auf verfügbare Verbindung/Postfach. | Ein Login, Firmenprofile einschließlich Dienstanschrift; erlaubter Absender/Postfachkontext pro Vorgang. | Profil-/Benutzer-/Kontaktverknüpfungen prüfen; bestehende Angaben Wenzel. Mitgliedschaft und echte Microsoft-Senderechte unabhängig einrichten. | Zwei Firmen mit verschiedenen Mailadressen/Signaturen/Adressen; fehlendes Profil darf nicht fremden Fallback verwenden. Mail lesen/senden, Entwurf, Anhang und WeMail-Zuordnung testen. Kein Rückweg, der fremde Auswahl global speichert. |
| A14 · P1 | D15/Z07: Kalenderwebhook prüft Subscription-ID/`clientState`; Verarbeitung startet anhand des Benutzers. Syncstände und Adressbuchqueue beziehen sich auf Zielverbindungen. | Firmenverwendung aus persistiertem Job/Subscription, nicht aus Session. Gemeinsames Konto ohne doppelte Verarbeitung. | Subscription-/Kalender-/Event-/Cursor-Zuordnung erfassen; bestehende Jobs Wenzel; keine blinde Duplizierung von Abos/Deltaständen je Firma. | Webhook im falschen Kontext, verlorene/erneuerte Subscription, Retry, paralleler Cron, Kontowiderruf und doppelte Events prüfen. Verarbeitung pausieren oder kompatiblen Worker einsetzen; Cursor nicht pauschal zurücksetzen. |
| A15 · P0 | D04/D05/D08/D12: Benachrichtigungen, Reminder und Mailqueues bestimmen Empfänger aus bestehenden Kontakten/Einstellungen. | Firma und Ereignis am Auftrag; Empfängeradresse aus Profil der informierten Firmenrolle, Rechte unmittelbar vor Ausgabe beachten. | Ereignis-/Empfängermatrix, bestehende Warteschlangen, Claims, Versandbelege und Wiederholungsregeln erfassen. Migration löst keine fachlichen Ereignisse aus. | Wenzel-Außendienst erhält zulässige Global-Mind-Info an Wenzel-Profil; ohne Info-/Leserecht kein Inhalt. Kein Doppelversand bei Retry/Versionswechsel. Neue Zustellung pausierbar, fertige Claims und Versandhistorie erhalten. |
| A16 · P1 | D03/D09/D10: Quellen-/Kundennummern und Importjobs; neues Umsatzformat noch offen, bisheriger Umsatzimport deaktiviert. | Quelle/Anbindung/externer Mandant/Schlüssel eindeutig; mehrfache Quellenzuordnung konfigurierbar. | O06; reale Felder und Quellsummen bestätigen. TL-/BMD- und Shipping.net-Nummer getrennt; UID-lose/widersprüchliche Adressen in Klärung. Keine automatische Umsatzzuordnung aus Kundennummer. | Wiederholter Import ohne Dubletten, gleiche Nummer in getrennten Quellen, Storno/Teilauszug und unzulässige Quelle/Firma prüfen. Unklare Umsätze nicht summieren. Betroffene Quelle pausieren; bestehende Wenzel-Auswertung erhalten. |
| A17 · P1 | D12: Newsletter haben globale Bibliothek, globale Suppressions, globales Stundenlimit und Kampagnenqueue. | Kampagnen/Dateien/Listen M; technische Limits und Abmeldepolitik ausdrücklich definieren. | O05; Bestandskampagnen Wenzel, vorhandene Sperren erhalten; laufende Sendungen, Termin, Claims und Abschlussmail inventarisieren. | Fremde Liste/Datei nicht verwendbar, gesperrter Empfänger nicht erneut aktiviert, kein Doppelversand; globale Limits gelten weiter. Neue Firmenkampagne stoppen, übergebene Mail nicht als rückholbar behandeln. |
| A18 · P1 | D01: Kundenkontakt ist gemeinsam; nicht alle historischen Ersteller/Zeitpunkte sind belegt. | Unveränderliche Herkunft Benutzer/Anlagefirma/Zeit, ohne Eigentumsrecht an gemeinsamem Kontakt. | Alle Anlagewege (Formular, Angebot, Mail/OCR, Import, Queue) erfassen; Wenzel-Bestandszuordnung separat kennzeichnen. Unbekannte Originaldaten nicht erfinden. | Mehrere Tabs, Systemimport und spätere Bearbeitung ändern Herkunft nicht; gemeinsame Nutzung bleibt. Zusätzliche Herkunftsspalten bei Rückweg erhalten. |
| A19 · P1 | D11: UID-/Kontaktdatenprüfung nutzt gemeinsame Kunden und u. a. globalen Aktivstatus. | Ergebnisse G, Auswahl/Prüfplan und Reportumfang nach bestätigter Geltung. | O04; Regel für Kunde aktiv bei einer, inaktiv bei anderer Firma; Empfänger/Länder-/Planparameter und laufende Batchstände definieren. | Laufender Plan nach Status-/Mitgliedschaftswechsel, gemeinsame UID und firmenbezogener Report ohne fremde Daten. Neue Pläne pausierbar, bestehende Ergebnisse erhalten. |
| A20 · P1 | D16–D18: Vorlagen, Variablen, Länder, Tarife, Intermodal-/Fahrzeugkataloge und Firmenbriefpapier werden breit wiederverwendet. | Globale Referenzen von Firmenverfügbarkeit und kommerziellen Inhalten trennen; historische Instanzen bleiben stabil. | Feldweise G/M/F-Abgrenzung und Freigaberegeln; Nummernkreise, Defaultwerte und gespeicherte Snapshots erheben. Fehlende historische Layoutstände als Grenze dokumentieren. | Vorlage/Variable anderer Firma nicht ungeprüft laden; Länderwahl blendet keine Kunden aus; alte PDF-Hashes unverändert. Bei Neugenerierung historische Grenzen sichtbar; keine Behauptung vollständiger Rekonstruktion. |
| A21 · P1 | F06/Z06: Kontakttool sucht aktive Kontakte per E-Mail und ergänzt zentrale Firmenangaben; Logo-/Fotoendpunkte teilweise öffentlich. | Eindeutiges öffentliches Firmenprofil mit bewusst freigegebenen Feldern, korrekten Firmenassets und Cache. | E-Mail-Mehrdeutigkeiten, Profil-URLs/Hosts, statische Fallbacks und bereits verteilte QR-/Signaturlinks erfassen. | Derselbe Benutzer in zwei Firmen, gleiche/abweichende Mailadressen, ungültiges Profil, Foto/vCard/Logo und alte Wenzel-Links prüfen. Neue Profilveröffentlichung deaktivierbar, keine fremde Fallbackausgabe. |
| A22 · P0 | D19/F10/F13/Z08: Audit, Snapshots, Screenshots, Fehlerberichte und Backups können gesamte Fachdaten enthalten. | Gesamtbetrieb nur Systemadministration; Firmenadministration erhält begrenzte Projektionen. | Log-/Snapshotinhalte und Empfängerwege klassifizieren; Audit um handelnde Identität, Firmenkontext und Zielobjekt erweitern. Zugriff auf KI-Kontext und Diagnosen berücksichtigen. | Firmenadmin kann keine fremden Änderungen/Screenshots/Dumps/Fehlerdetails abrufen. Gesamt-Restore isoliert prüfen; kein altes Backup als Rückfall nach neuen Schreibvorgängen. |
| A23 · P0 | Architektur mit vielen Controllern/Services, vorhandenen Regressionstests und separaten Einstiegspunkten. | Jeder neue Schnitt deckt Benutzer-, Token-, Job- und Dateizugriffe ab; keine Fachlogik im Frontcontroller. | Testmatrix aus D/Z/F-IDs erstellen; Referenzbestand Wenzel sichern; Router-/Objekt-/Integrationsprüfungen kombinieren. | Mindestens zwei Firmen, mehrere Rechte-/Profilkombinationen, direkte Zugriffe und parallele Vorgänge. Bestehende Tests allein sind kein Mandantennachweis. Freischaltung erst nach bestandenem Gesamtpfad. |
| A24 · P0 | Physische `public/admin/bootstrap-test/index.php` und `session-test/index.php` haben keine dort erkennbare Loginprüfung; `.htaccess` lässt reale Dateien/Verzeichnisse direkt passieren. Weitere Auth-/Browser-Testpfade besitzen eigenen Bootstrap. | Tatsächlich erreichbare Diagnosepfade ausdrücklich sperren oder passend autorisieren; alle direkten Authpfade in Kontextinitialisierung einbeziehen. | O02; effektive Serverregeln und Erreichbarkeit ohne sensible Ausgaben prüfen. Nicht aus Routerregistrierungen auf Schutz schließen. Separates, belegtes Härtungspaket vorbereiten. | Nicht angemeldeter/firmenbeschränkter Zugriff darf keine Diagnosedetails oder Rechteausweitung ermöglichen. Lokaler Befund ist kein bestätigter Produktionszugriff. Sichere Sperre bleibt auch beim Rückweg bestehen. |

## 3. Prüfbasis und Zuständigkeiten

Vorhandene Tests sind Wiederverwendungspunkte, keine bereits bestandene Abnahme der Mandantenfähigkeit:

- Auth/Routen: `tests/router_declarative_permissions_test.php`, `tests/user_controller_access_test.php`, `tests/sales_assignment_http_access_test.php`.
- Öffentliche Zugänge/Dateien: `tests/portal_download_http_test.php`, `tests/customer_access_services_test.php`, `tests/public_request_access_session_test.php`, `tests/offer_portal_action_service_test.php`.
- Suche/Export/Snapshots: `tests/customer_list_export_test.php`, `tests/offer_type_excel_export_test.php`, `tests/offer_freight_snapshot_isolation_test.php`, `tests/address_map_snapshot_test.php`.
- Mail/Queues/Profile: `tests/mail_account_http_access_test.php`, `tests/lead_notification_digest_test.php`, `tests/offer_sales_sent_notification_delivery_test.php`, `tests/user_notification_delivery_test.php`, `tests/signature_contact_test.php`.
- Ausschreibungen: `tests/tender_permission_test.php`, `tests/tender_portal_test.php`, `tests/tender_portal_reminder_test.php`.

Entwicklung verantwortet technische Schnitte und Regressionen; Fachverantwortliche entscheiden G/M/F-Geltung und bestätigen Wenzel-Bestandsschutz; Betrieb prüft Schema, Dateipfade, Cron, Deployment und Rückweg. Konkrete Namen, Termine, Messgrenzen und Abnahmebelege werden vor Durchführung ergänzt. Jeder Eintrag erhält dann Status, Verantwortlichen, Test-/Migrationsbeleg und Freigabedatum; bis dahin bleibt er offen.

## 4. Reihenfolge aus dem Register

1. O01/O02 erfassen und A01–A07 technisch konkretisieren: tatsächlicher Bestand, Mandantenkontext, Rechte, Kundenbeziehung, Einstellungen und Online-Übergang.
2. A08–A11, A13, A15, A22–A24 als querschnittliche Schutzanforderungen in jeden ersten Umsetzungsschnitt aufnehmen.
3. Fachmodule vollständig umstellen; A12/A14/A16–A21 vor ihrer Freischaltung abnehmen. Nicht umgestellte Module dürfen für neue Mandanten weder direkt noch über Suche, Mail, Jobs oder Exporte erreichbar sein.
4. Gesamtprobelauf bei gleichzeitiger Bearbeitung, anschließend getrennte Entscheidung über Produktivumstellung und Aktivierung weiterer Firmen.

## 5. Ergänzende Betriebsbefunde vom 17.09.2026

Der [Live-Abgleich](mandantenfaehigkeit/live-abgleich-2026-09-17.md) konkretisiert bestehende Einträge, ohne sie abzuschließen:

- **A07:** Nur vier protokollierte Migrationen bei 342 lokalen Dateien. Ist-Schema und Migrationswirkungen zuerst abgleichen; `change_logs` mit etwa 17,08 GiB in die Sperr-/Platzplanung aufnehmen.
- **A05:** 415 gespeicherte Einstellungsschlüssel; statische Präfixliste nicht als vollständige Einzelzuordnung behandeln.
- **A04/A13/A15:** `outlook_addin_transfers` als zusätzlichen mandantenbezogenen Übergabespeicher berücksichtigen; drei alte Organisations-/Kontaktzuordnungstabellen prüfen.
- **A22:** 14 `zz_cleanup_20260916_*`-Tabellen mit Betriebszugriff und Wenzel-Inhaltsbezug ergänzen; Aufbewahrung/Wiederherstellung klären.
- **A08–A11/A24:** FTP-Dateibestand und vier übereinstimmende Code-/Konfigurationshashes ergänzen die Belege. Referenzintegrität, effektive Serverregeln und Cronpläne bleiben offen.

### Konkretisierung A07: Offline-Migrationsabgleich

[Gesicherte Kernmetadaten und Prüfliste](mandantenfaehigkeit/schema-baseline-und-migrationsabgleich.md) liegen vor. Vier Prüfsummen stimmen; 338 Dateien sind unprotokolliert. Direkte Namensprüfungen zeigen Lücken bei Migration 085, 289 und 303; die Pixelspalte aus 032 ist gegenüber der vorhandenen Millimeterspalte aus 034 historisch einzuordnen. A07 bleibt offen: vollständige Definitionen, Datenwirkungen und Probelauf sind nicht abgenommen. Kein pauschales Nachholen oder Baseline-Buchen.

## 6. Konkretisierung A01: einzelne Funktionsrechte

Der [Funktionskatalog](mandantenfaehigkeit/funktionsrechte.md) ist die Grundlage für den weiteren Rechteschnitt. Die vorhandene lokale Stufenauswertung allein erfüllt die Anforderung noch nicht. Beispiel Angebote: PDF öffnen/herunterladen teilen heute `offers.view`; PDF-/Link-/interner Versand teilen `offers.mail`; Version, Duplizieren und Statusänderung teilen `offers.edit`. Verstecken/Wiederherstellen deklarieren ebenfalls `offers.view` im Router; tatsächliche nachgelagerte Prüfungen sind gesondert zu beachten.

**Auswirkung:** Aktionskatalog und boolean Rollen-/Benutzerausnahmen zusätzlich zu den Datenstufen modellieren; je Aktion sämtliche UI-, Direkt-, Datei-, Export- und Jobpfade zuordnen. Sammel-Endpunkte anhand des Formular-/Backendregisters auflösen. Keine automatische Aktionsfreigabe durch „Schreiben“. Bestehende Objekt-/Status-/Prüfer-/Tokenbedingungen bleiben erhalten.

**Abnahme:** Jede Aktion muss trotz lesbarer Daten einzeln verweigert werden können. Fremde Mandanten/Objekte, Quell-/Zielübernahmen, offene Formulare, Entzug vor Jobausführung und öffentliche Freigaben gesondert prüfen. A01 bleibt bis zur implementierten Durchsetzung und zum dokumentierten Wenzel-Rollenabgleich offen.

### Wenzel-Rollenmatrix Angebote

Die [Rollenmatrix Angebote](mandantenfaehigkeit/rollenmatrix-angebote-wenzel.md) konkretisiert A01 mit 39 Aktionen und acht Codebefunden R01–R08. Besonders zu berücksichtigen: Papierkorb und Entsperren erreichen Schreibvorgänge aus `offers.view`, Versandkennungen `offers.send`/`offers.mail` unterscheiden sich, Kundennotizen hängen am allgemeinen Kundenleserecht. Sieben Rollen und 80 relevante Rechtezuweisungen sind live abgeglichen. Alle fünf Fachrollen einschließlich Disponent haben bestätigte Aktionsstandards. Der lokale Resolver prüft 195 Rollen-/Aktionskombinationen zusätzlich zu den Datenstufen. Objektzuordnung, effektiver Benutzerabgleich und operative Durchsetzung bleiben offen; A01 ist nicht abgeschlossen.

Ergänzung 17.09.2026: [Angebotsumfang](mandantenfaehigkeit/angebots-datenumfang.md) mit drei Außendienst-Modi lokal umgesetzt. Lokale Migrationen 006/007 ergänzen Angebots-/Kundenzuordnung sowie mandantenbezogene Rollenumfänge, Ersteller, Außendienstzuordnungen und Einstellungs-Audit. Neue lesende Prüfansicht verbindet Objektfilter und Aktionsrechte in der Abfrage. A01/A02 und die operative Absicherung bleiben offen; produktive Bestandszahlen unverändert.

Fortschritt 17.09.2026: Die bestehenden Angebots-Lesewege sind im explizit aktivierten lokalen Modus angeschlossen: Übersicht mit Suche, Zählern und Auswahlwerten sowie reine Grunddatenansicht. Übrige Aktions-/Datei-/Token-/Jobwege bleiben offen. Details und Grenzen im Dokument „Angebots-Datenumfang“ und Betriebshandbuch Kapitel 29. Keine produktive Aktivierung.

Fortschritt 21.09.2026: Der lokale Detail-Leseweg umfasst Angebotsdaten und `offer_items` über das autorisierte Elternangebot. Beide Abfragen verwenden den vollständigen Rechtefilter; interne Kalkulation, Bausteine, Frachttarife, Kommentare, Dateien und operative Aktionen sind weiterhin getrennt zu prüfen. Details: [Angebots-Datenumfang](mandantenfaehigkeit/angebots-datenumfang.md). Produktiver Bestand unverändert.

Fortschritt 21.09.2026: Zentrale lokale Oberflächenadministration unter Einstellungen → Mandanten & Rechte, zusätzlich beim Benutzer. 39 Angebotsaktionsrechte je Rolle und persönliche Ausnahmen wirksam administrierbar, getrennt von Entwürfen; versionierter Formularbezug und atomare Änderungshistorie. Datenstufen und Außendienstumfang zentral erreichbar. Weitere Fachbereiche, Rollenzuweisungen und Produktivumstellung bleiben offen. Einzelheiten im Angebots-Datenumfang und Betriebshandbuch 29.


### Umsetzungsstand 21.09.2026: lokale Mandantenpflege

Einstellungen → Mandantenpflege (`/admin/settings/tenants`) bietet Registry-Übersicht, Anlage deaktivierter Mandanten, Namensänderung und Änderungshistorie. Kürzel sind unveränderlich. Separate explizite Registry-Administratorenberechtigung; keine Ableitung aus mandantenbezogenen Angebotsrechten. Neue Struktur: `TenantRegistryController`, `TenantRegistry`, View `tenancy/registry.php`, deklarative GET-/POST-Routen; lokale Migration 009. Revision, CSRF, signierter Kontext und atomarer Audit abgesichert und mit MariaDB-/HTTP-Regression geprüft. Keine automatische operative Datenzuordnung, Mitgliedschaft oder Rolle bei Anlage. Aktivierung weiterer Mandanten, produktive Migration und Mitgliedschaftspflege bleiben offen. Details im Betriebshandbuch Kapitel 29.


### 21.09.2026 – Mandantendesign lokal umgesetzt

Gemeinsames Grunddesign und getrennte Profile mit 22 zulässigen Designwerten. Mandantenreiter, Vererbungskennzeichnung, eigene Werte, unabhängige Gruppenkopie mit ausdrücklich ausgewähltem Logo, Vorschau/Änderungsvergleich, Wiederherstellung und Konfliktschutz. Wenzel-Ausgangswerte aus dem synthetischen lokalen Bestand einmalig gesichert. Separate Design-Lese-/Schreibrechte, Prüfung von Quelle/Ziel, eigene Logo-Inhalte im Profil/Audit, keine globale Rollenabkürzung. Neue Controller-/Service-/View-Struktur und lokale Migration 010, keine Monolitherweiterung. Die neuen Profile wirken derzeit in den Muster-/PDF-Bildschirmvorschauen; operative Darstellung und tatsächliche PDF-Erzeugung bleiben anzubinden. Produktive Wenzel-Daten unverändert. Betriebsdetails und Tests: Kapitel 29.


### 21.09.2026 – Lokale Mailprofile und Nummernkreise je Mandant

Separate Einstellungsoberfläche mit Mandantenreitern, Vorschauvergleich und Audit; Wenzel als expliziter primärer Mandant. Mailkonfiguration kann eigenständig von Wenzel übernommen werden, ohne Kennwörter/OAuth-Verbindungen/Versandfreigaben. Eigene SMTP-Kennwörter mandantengebunden verschlüsselt; Rechte getrennt für Mail und Nummernkreise. Angebote/Kunden/Kooperationen besitzen eigene Präfixe, Formate und Zähler, eindeutige Reservierungen, Altbestandsprüfung und Sperren; Präfixänderung schreibt keine Bestandsnummern um. Lokale Migration 011; Controller und Services außerhalb des Monolithen. Neue explizite APIs für Mailversand und Nummernreservierung vorhanden; Altaufrufer ohne Mandantenbezug, OAuth je Mandant und produktiver Umschaltpunkt bleiben offen. Lokale externe Versandsperre bleibt bestehen. Datenbank-/HTTP-Regression und parallele Reservierung geprüft. Details: Betriebshandbuch Kapitel 29.

## Arbeitsmandant / Kopfzeilenumschalter – lokaler Stand 21.09.2026

Kopfzeile zeigt den aktiven Arbeitsmandanten links vom Benutzermenü; Auswahl nur bei mehreren aktiven, operativ freigegebenen Mitgliedschaften. Administration und Arbeitsmandant bleiben getrennt. Neue Zuordnung: `tenant_workspace_releases` ist mandantenbezogen, `tenant_workspace` in der Sitzung benutzer- und mandantenbezogen; Browser-Revision enthält keine Geschäftsdaten. Neue Routen `/admin/tenant-home` (GET) und `/admin/tenant-switch` (POST), Controller/Service/Renderer `TenantWorkspace*`, eigene Views/Assets, Layout und Angebotslesecontroller betroffen.

Auswirkungen: Signierter Wechsel mit CSRF, erneut geprüfter Mitgliedschaft/Freigabe und Revisionskonflikt; feste Startseite statt alter Objekte, Warnung vor Datenverlust und Bearbeitung in alten Tabs. Sitzungskontext ersetzt keine Objekt-/Aktionsrechte. Nur Wenzel operativ freigegeben; Mehrmandantenwechsel nur in isolierter Regression getestet. Browser-Tab-Sperre ersetzt keine serverseitigen Prüfungen der noch globalen Altwege. Vollständige Isolierung von Schreiben, Dateien/PDF, Suche/Export, öffentlichen Links, Microsoft und Jobs bleibt Voraussetzung für weitere operative Freigaben. Handbuch 29 enthält Installation, Rücknahme und Prüfnachweise.

### 21.09.2026 – Mitgliedschafts- und Rollenzuordnung lokal

Neue Benutzerzuordnung unter `/admin/settings/tenant-memberships`, verlinkt aus Mandantenpflege und Benutzer. Aktive/gesperrte Mitgliedschaft und vorhandene Rollen je Mandant; nur explizite Registry-Administratoren, keine eigene Zuordnung bearbeitbar. Neue Service-/Controller-/View-Struktur und Migration 013: Mitgliedschaftsrevision sowie mandanten-/benutzerbezogenes Audit. Datenbank-, HTTP- und Designregression geprüft.

Auswirkung: Rollenänderungen greifen in angeschlossenen Mandantenentscheidungen; persönliche Ausnahmen bleiben erhalten und gelten nach Reaktivierung wieder. Mitgliedschaft aktiviert weder Konto, Mandant noch operative Freigabe. Fremde Rollen, veraltete Formulare und globale Rollenübernahme gesperrt. Einrichtung der Rollen weiterer Mandanten sowie vollständige Isolierung der übrigen Datenwege bleiben offen; keine produktive Bereitstellung. Details und Installation in Handbuch 29.

### 21.09.2026 – Erster Angebots-Schreibbaustein

Vorbereitende Status Entwurf/Angelegt/In Prüfung lokal mandantenbezogen änderbar. Neuer `TenantOfferStatus`-Service, Controller und View am vorhandenen Status-POST-Pfad; Migration 014 mit Angebotsrevision und mandantenbezogenem Statusaudit. Aktionsrecht, Objektumfang, aktiver Arbeitsmandant, signierter Versionsbezug und transaktionale Prüfungen; alte oder manipulierte Formulare gesperrt. Versand-/Freigabestände und ausgeblendete Angebote ausgeschlossen, keine PDF-/Mail-/Freigabenebenwirkungen. Statuskatalog bleibt im Wenzel-Pilot gemeinsam. Flag `TENANT_OFFER_STATUS_WRITES`; kein Legacy-Rückfall innerhalb des aktivierten Mandantenpiloten. Prüfungen und Betriebsgrenzen in Handbuch 29. Weitere Datenwege und operative Aktivierung weiterer Mandanten bleiben offen.

### 21.09.2026 – Angebotskommentare lokal schreiben

`action.offers.comment.create` im lokalen Angebotsdetail angeschlossen, zusätzlich Leserecht und eigener/freigegebener Objektumfang. Neue mandantenbezogene Tabellen `tenant_offer_comments` und `tenant_offer_comment_audit` (Migration 015). Signierter Formular-/Arbeitsmandantenbezug, Wiederholungsschutz und atomare Speicherung mit erneuter Rechteprüfung. Klartext wird maskiert angezeigt. Bestehende Lead-Kommentare bleiben über den gefilterten Reader lesbar; neue Kommentare erzeugen keine Leads, Kalenderaktivitäten oder Benachrichtigungen. Diese Folgewege bleiben ausdrücklich offen. Controller/Service/View außerhalb des Monolithen, Flag `TENANT_OFFER_COMMENTS`, bestehender Kommentar-POST ohne globalen Rückfall im Pilot. Datenbank-/HTTP-/Kommentarregression und Design geprüft; Betriebsdetails in Handbuch 29. Keine operative Aktivierung weiterer Mandanten.

### 21.09.2026 – Angebotspapierkorb lokal angeschlossen

Verschieben, Anzeigen/Suchen und Wiederherstellen prüfen nun separate Mandantenaktionen und Objektumfang. Controller/Service/Views am vorhandenen Papierkorbpfad; Migration 016 ergänzt Angebotsrevision und mandantenbezogenes Aktionsaudit. Signierter Angebots-/Aktions-/Arbeitsmandantenbezug, Versionskonflikte und atomare Speicherung. Keine physische Löschung; öffentliche Links, PDFs und übrige Folgewege bleiben gesondert abzusichern. Flag `TENANT_OFFER_TRASH`, lokale Installation und Prüfnachweise in Handbuch 29. Keine operative Aktivierung weiterer Mandanten.


## Ergänzung 21.09.2026: GlobalMind-Domain und öffentliche Angebote

- Eigene GlobalMind-Adresse: `https://weconnect.global-mind.at`, vom Betreiber auf denselben Server und dasselbe `public`-Verzeichnis gelegt. Feste Hostzuordnung und kanonische URL-Basis in `TenantDomain`; keine automatische Berechtigung oder Änderung des globalen `APP_URL`.
- Einrichtungssperre für GlobalMind im Bootstrap und vor der Apache-Dateiauslieferung. nginx-Direktauslieferung benötigt zusätzlich eine vHost-Sperre. Keine Livebereitstellung; operative GlobalMind-Freigabe weiterhin offen.
- Öffentliche Angebotslinks (alter Pilot): Migration 017, explizite aktivierte Token-Hash-/Mandanten-/Angebotsbindung, Hostprüfung, aktueller Token, aktive Mandanten-/Arbeitsbereichsfreigabe und Papierkorbausschluss. Unternehmen und Ansprechpartner sind gemeinsame Stammdaten; ihre Identität wird daher nicht als Mandanteneigentum behandelt. Lokal nur Wenzel, keine automatische Freigabe alter Links.
- Lokale reine Zuordnungsvorschau unter `/angebot`; öffentliche PDF-/Foto-/Antwortwege und implizite Token-Erzeugung im Pilot gesperrt. Außerhalb des Piloten bleibt der alte Wenzel-Ablauf unverändert und weiter zu isolieren. Wiederherstellen kann einen weiterhin aktiven Kundenlink erneut lesbar machen.
- Betroffen: `TenantDomain`, gemeinsamer Bootstrap, `.htaccess`, `TenantPublicOfferAccess`, `TenantPublicOfferController`, Portal-/Asset-Controller, Token-/Aktionsservice und lokale Installationswerkzeuge. Regressionen mit synthetischen Daten bestanden; HTTP-Fixture wiederhergestellt.
- Betriebsdetails und noch offene Domain-/Session-/Microsoft-/Datei-/Cacheprüfungen: `_manual/32-mandantendomains.md`.


## Ergänzung 21.09.2026: Einstiegsdomain ist Mandanteneinstellung

Die zuvor feste Hostzuordnung wird durch `app_tenants.entry_domain` (Migration 018) ersetzt. Verwaltung unter Einstellungen → Mandanten & Rechte → Mandantenpflege, Feld **Einstiegsdomain**, Anzeige auch in Übersicht und Historie. Vorbelegt: Wenzel und GlobalMind; andere Mandanten ohne Wenzel-Fallback. Eindeutigkeit, Hostvalidierung, zentrale Verwaltungsberechtigung, signierter Formularbezug, Versionsschutz und atomare Auditierung geprüft. Der neue Domainresolver und die öffentliche Pilot-Linkprüfung lesen den gespeicherten Wert. Keine DNS-/Webserveränderung oder automatische Mandantenaktivierung; Anmeldung, Arbeitsmandantenwechsel und weitere URL-Erzeuger bleiben noch umzustellen. Die bisherige GlobalMind-Einrichtungssperre bleibt als Übergangsschutz bestehen. Installation/Betrieb: `_manual/32-mandantendomains.md`.


### Interne Angebotslinks, 21.09.2026

Neue `TenantOfferUrl`-Klasse und Anbindung von `ApplicationUrlService::offer` im lokalen Pilot. Mandant/Domain aus dem Angebot, explizite Mandantenkennung, gleiche Kundenzuordnung, aktive Freigaben und Papierkorbausschluss. Ohne gültige Domain/Zuordnung kein globaler Fallback. Synthetische Links bleiben lokal. Vorlagen-Aufrufer profitieren von der zentralen Methode; direkt zusammengesetzte URLs, Anmeldung, weitere Module und produktive Aktivierung bleiben offen. Keine E-Mails verschickt. Prüfungen und Betrieb: `_manual/32-mandantendomains.md`.


### Domainbezogene Anmeldung im lokalen Pilot, 21.09.2026

`TenantLoginAccess` prüft gespeicherte Domain, aktives Konto, Mitgliedschaft und operative Freigabe vor der Sitzungsvergabe. Passwort-/2FA-/Geräteabschluss, Microsoft-Anmeldung und Browser-Testzugang verwenden dieselbe Regel; `Auth::check` prüft bestehende Sitzungen erneut. Entzug sperrt weitere Zugriffe und eine erneute Anmeldung. Lokale Loopback-Hosts bleiben neutral, benötigen aber eine freigegebene Mitgliedschaft. Policy-, lokale HTTP-Widerrufs-/Login- und bestehende Auth-Tests bestanden; Testmitgliedschaft wiederhergestellt. Produktive Authentifizierung/Microsoft-Konfiguration und vollständige fachliche Isolation bleiben offen. Details in `_manual/32-mandantendomains.md`.


### Unternehmensakt: verbindliche Zuordnung und erster Datenweg, 21.09.2026

Nutzervorgabe: **Leads, Angebote, Ausschreibungen, Dokumente und Umsätze sind mandantenbezogen.** Auch Zähler, Suche, Detailansichten, Dateien/Downloads und Exporte benötigen dieselbe Begrenzung; der Unternehmensstammsatz ist keine Freigabe für fremde Vorgänge.

Lokal umgesetzt: Angebotsliste über `TenantCustomerOffers` mit bestehendem `OfferReadFilter`, Kunden-/Mandantenbindung, eigener/gesamter Objektsicht und Papierkorbausschluss. Liste und Angebotszähler verwenden denselben Filter; bis 100 geladene Zeilen. Controller bindet an den Arbeitsmandanten, Detailverweise enthalten `tenant`. Pilot-Teilansicht stellt nur Suche und Detailzugriff bereit. Tests für Datenbankgrenzen, widerrufene Rechte, Zähler/Limit, Browsernavigation und Suchanzeige bestanden. Adressen/Routen bleiben zusammengefasst.

Offen: Leads, Ausschreibungen, Dokumente und Umsätze einschließlich des gemeinsamen Angebots-/Ausschreibungszählers, globaler Unternehmensaktionen und aller nachgelagerten Zugriffswege. Keine vollständige Isolation der Unternehmensansicht und keine produktive Freigabe. Betriebsdetails in `_manual/29-lokaler-testserver.md`.


### Ausschreibungsübersicht beim Unternehmen, 21.09.2026

Lokal ergänzt: `tenders.tenant_id` mit überprüfter Wenzel-Erstzuordnung (Migration 019), `TenantCustomerTenders` und separate Übersichtsteilansicht. Liste und Zähler verwenden explizites Mandanten-Leserecht `tenders`, persönliche Ausnahmen, Mitgliedschaft/Freigabe und passenden Kundenmandanten. Keine automatische Übernahme globaler Rollenrechte. Nur Titel, Status und Frist; keine Portalzugänge oder Altpfad-Links. Der gemeinsame Angebots-/Ausschreibungszähler ist nun ebenfalls gefiltert.

Weiterhin offen bleiben die anderen Ausschreibungszugriffe (Details, Schreiben, Dateien, Versand, Portale/Exporte) sowie Leads, Unternehmensdokumente und Umsätze. Die Übersicht ist keine vollständige Mandantenfreigabe des Ausschreibungsmoduls. Tests und Betrieb siehe `_manual/29-lokaler-testserver.md`; keine Produktivbereitstellung.


### Lead-Vorschau beim Unternehmen, 21.09.2026

Migration 020 und `TenantCustomerLeads`: zugeordneter Mandant/Kunde, explizites Leserecht **leads**, persönliche Ausnahmen und Löschstatus begrenzen Liste und Zähler. Angebotsbezüge beachten zusätzlich Angebotsleserecht/Objektumfang/Papierkorb; Ausschreibungsbezüge Leserecht **tenders**. Fremde Kontakt-/Adressbezüge werden ausgeschlossen. Vorschau zeigt nur Datum, Betreff und Status; Suche nur im geladenen Bestand, maximal 100 Zeilen. Keine automatische Bereichs-/Rollenfreigabe oder Übernahme globaler Rechte.

Gemeinsamer `TenantScopeReadFilter` für Leads und Ausschreibungen. Datenbank-, Browser-, Such-/Escaping- und bestehende Strukturprüfungen bestanden. Offen bleiben vollständige Lead-Datenwege und Integrationen, Unternehmensdokumente und Umsätze sowie weitere Ausschreibungszugriffe. Keine Produktivbereitstellung; Details in Handbuch 29.


### Dokumentvorschau beim Unternehmen, 21.09.2026

Migration 021: Dokumente/Adresskarten mit Mandantenzuordnung über verifizierten Wenzel-Kunden. `TenantCustomerDocuments` prüft explizites Leserecht **documents**, persönliche Ausnahmen, aktive Mitgliedschaft/Freigabe, Kunden-/Kontaktbezüge und Angebotsobjektrecht. Liste/Zähler umfassen nur zulässige Metadaten; widerrufene Dokumente bleiben ausgeblendet. Keine automatische Rechtevergabe. Titel/Art/Datum, keine Dateipfade, Tokens, Inhalte, Koordinaten oder Downloadprotokolle; keine Altpfad-Aktionen in der Vorschau.

Offen bleiben sämtliche direkten Datei-/Download-/öffentlichen Dokumentzugriffe, Schreib-/Freigabeabläufe, Angebotskarten-Verknüpfungen und Exporte sowie Unternehmensumsätze. Keine physische Dateitrennung oder vollständige Dokumentmodulfreigabe. Datenbank-, Struktur- und Designprüfungen bestanden; Betriebsdetails in Handbuch 29. Keine Produktivbereitstellung.


### Umsatzvorschau beim Unternehmen, 21.09.2026

Migration 022 ergänzt `revenue_facts.tenant_id` mit verifizierter Wenzel-Erstzuordnung. `TenantCustomerRevenue` bindet Jahresauswahl, Zähler und Summen an aktiven Mandanten/Kunden, explizites Leserecht **revenue**, persönliche Ausnahmen und aktive Freigaben. Fremde Adressen oder widersprüchliche externe Kunden-/Quellenzuordnungen werden ausgeschlossen. Zusätzlich bleibt `revenue.view` erforderlich. Keine automatische Rechtevergabe.

Separate Teilansicht `customers/tenant-revenue.php`, angebunden über `CustomerShowService` und `customers/show.php`: Umsatz, Kosten und Deckungsbeitrag getrennt je Währung und Quelle, explizite Mandantenkennung in Zeitraumlinks. Keine Konzernaggregation, globalen Jahrespräferenzen, Rohdaten oder Buchungs-/Exportlinks im lokalen Pilot. Datenbank-, View-, Struktur-, Design- und Browserregressionen bestanden; Betrieb siehe Handbuch 29.

Die fünf Unternehmensvorschauen (Leads, Angebote, Ausschreibungen, Dokumente, Umsätze) sind lokal gefiltert. Das ersetzt die früheren offenen Hinweise zur jeweiligen Vorschau, nicht zu den vollständigen Modulen. Umsatzimporte/Schreiben, eigenständige Berichte, Konzernaggregation, Buchungsdetails und Exporte bleiben offen; alte Importwege erzeugen unzugeordnete und deshalb unsichtbare Buchungen. Auch die zuvor dokumentierten nachgelagerten Datenwege anderer Module bleiben offen. Keine Produktivbereitstellung oder operative GlobalMind-Freigabe.


### Priorität Kunden, Angebote und Leads / direkter Leadaufruf, 21.09.2026

Umsatzimporte zugunsten von Kunden, Angeboten und Leads zurückgestellt. Kundenstammdaten bleiben gemäß D02 ein gemischter Bereich (gemeinsame Stammdaten plus mandantenbezogene Beziehung); keine pauschale neue Einstufung als ausschließlich mandanteneigener Stammsatz.

Lokal abgesichert: `/admin/leads/show` über `TenantLeadController`, `TenantLeadReader` und gemeinsamen `LeadReadFilter`. Unternehmensvorschau und Detail prüfen identische Mandanten-, Kunden-, Bereichs- und verknüpfte Angebots-/Ausschreibungsrechte. Fremde IDs und widersprüchliche Kontakt-/Adressbezüge bleiben unsichtbar; POST auf diesem Detailpfad ist im Pilot gesperrt. Mandantengebundene Verweise Kunde → Lead → Angebot. Detail enthält nur Betreff, Art, Status, Datum und escaped Beschreibung; keine Dateien, Mailhistorie oder Kalenderanbindung.

Keine automatische Rechtevergabe, Migration oder Produktivbereitstellung. Weitere Leadendpunkte einschließlich Liste/Kalender und Schreiben sind noch nicht isoliert. Kundenfelder/Geschäftsbeziehungen und vollständige Angebotsschreibwege bleiben offen. Prüfungen und Einschränkungen siehe Handbuch 29.


### Einfache Leads anlegen/bearbeiten, 21.09.2026

Lokal implementiert: `TenantLeadFormController`, `TenantLeadWriter`, `tenancy/lead-form.php` und `tenant-lead-form.js`. Die bisherigen Anlage-/Bearbeitungspfade delegieren im Pilot an den neuen Ablauf; der neue deklarative Kundensuchpfad nutzt gemeinsamen Company-Picker, Mandantenfilter und explizites Lead-Schreibrecht. Typ Anfrage, Status Offen, Quelle `tenant_manual`, Ersteller als Zuständiger; Betreff und Beschreibung bearbeitbar. Verknüpftes Angebot muss zum Kunden/Mandanten gehören und lesbar sein. Altleads und angebundene Kalender-/Mail-/Importabläufe bleiben gesperrt in dieser Textbearbeitung.

Migration 023 ergänzt `tenant_lead_write_audit`: serialisierbare Transaktion, erneute Rechteprüfung, signierter Formular-/Arbeitsbereichsbezug, Versionskontrolle, Wiederholungsschutz und atomare Historie. Keine automatische Rollen-/Bereichsfreigabe; Angebotsstandards werden nicht übernommen. Lead-Rollenstandards sind ausdrücklich separat festzulegen. Datenbank-, echte HTTP-/Browser-, Design- und Strukturprüfungen bestanden; temporäre synthetische Rechte/Testdaten entfernt. Details und offene nachgelagerte Wege siehe Handbuch 29. Keine Produktivbereitstellung oder GlobalMind-Freigabe.


### Leadliste und konfigurierbare Rollenstandards, 21.09.2026

Zentrale Liste `/admin/leads` lokal über `TenantLeadController::index`, `TenantLeadReader::page` und `tenancy/leads.php`: Suche nach Betreff/Kunde/Nummer, Statusfilter, Zähler und 50er-Cursorseiten verwenden dieselbe Mandanten-/Objektprüfung wie Vorschau und Detail. Keine Beschreibung, Mailtexte oder Dateien in der Listenprojektion. Filter- und Detaillinks enthalten den Mandanten.

Benutzerfestlegung umgesetzt als **änderbare Rollenstandards im bestehenden Rechtssystem**, nicht als fest codierte Rollenprivilegien: Administrator, Innendienst, Disponent und Außendienst erhalten lokal in Wenzel **leads / Schreiben**. Persönliche Ausnahmen bleiben vorrangig; keine neuen Rollenzuordnungen, keine Freigabe weiterer Mandanten. Bestehende Administration `/admin/tenant-permissions?tenant=1&scope=leads`; Schutz gegen Selbständerung bleibt erhalten. Der lokale Initialisierer ergänzt nur fehlende genehmigte Werte und überschreibt keine spätere abweichende Konfiguration.

Anlage und Textbearbeitung verwenden derzeit dieselbe Bereichsstufe; separate Aktionsschalter dafür bleiben offen. Keine neue Freigabe für Löschen, Versand, Kalender oder Dateien. Die frühere offene Frage nach den vier Lead-Schreibrollen ist damit entschieden. Datenbank-/Darstellungs-/Browserprüfungen und Betrieb siehe Handbuch 29. Nicht produktiv bereitgestellt.


## Fortschreibung 21.09.2026: Kundenstamm und Mandantenbeziehung

Im lokalen Pilot umgesetzt: gemeinsame Kundenidentität in `customers`; Status, Kundentyp, Konditionen/Skontostaffeln, Betreuung/Zuständigkeit, interne/CAS-/Finanzangaben in `customer_tenant_relations` und `customer_tenant_discount_tiers`. Interne Ansprechpartner werden über `tenant_internal_contacts` freigegeben. Kundenpotential auf ausdrückliche Benutzerentscheidung nur als nullable Betrag/Währung/Zeitraum vorbereitet, ohne Eingabefeld oder Ableitung aus Leads/Angeboten.

Migration 024 übernimmt ausschließlich eindeutig Wenzel zugeordnete Bestände nach Wenzel. Ungeklärte Bestände bleiben ungeklärt; keine automatische Freigabe durch WeCombi-Firmenauswahl. Bestehende private Kundenfelder bleiben Legacy-Snapshot. Ohne eigene Beziehung keine privaten Standardwerte oder fremden Notizen. Kindtabellen für Angebote, Leads, Dokumente, Ausschreibungen und Umsätze verwenden den Beziehungsschlüssel; derselbe Kunde ist für getrennte Vorgänge mehrerer Mandanten verwendbar.

Betroffene Codebereiche: `TenantCustomerRelation`, `TenantCustomerSearch`, `CustomerController`, `CustomerFormService`, `CustomerShowService`, `CustomerListService`, `CustomerLookupService`, `CustomerLiveSearchService`, `CustomerHierarchyService`, `CustomerPaymentTermsService`, `LeadLookupController`, Kunden-Views sowie mandantenbezogene Leser/Objektfilter. Der bestehende Kunden-XLSX-Export erhält bereits gefilterte/projizierte Zeilen. Anlage/Bearbeitung sichern Mandant und Versionsstand mit signiertem Formular; gemeinsame/private Änderungen und Audit werden atomar geschrieben. Bestehende Kundenrechte bleiben erforderlich, keine festen Rollensonderrechte ergänzt.

Auswirkungen/Prüfung: voneinander unabhängiger Status, Betreuung und Konditionen pro Mandant; keine privaten Rückfallwerte aus `customers`; kein stilles Überschreiben nach Mandantenwechsel oder Paralleländerung. MariaDB-Integration mit zwei Mandanten, Kind-FKs, Suche/Export, Rollback und Rechteentzug sowie echter lokaler Browserablauf für Anlage/Bearbeitung und Formularschutz bestanden. Bestehende Objektisolationstests bestanden.

Weiter offen: sonstige Legacy-Verbraucher, Import-/Integrationswege, vollständige Angebotsschreibwege, eigenständige Kundenportal-/Preislistenpfade, granularere Kundenaktionsrechte und Verwaltung weiterer interner Kontaktfreigaben. Vor Produktion vollständigen Verbraucher- und Datenabgleich sowie Migration/Restore planen. Altcode liest den alten Snapshot: Abschalten des Piloten ist deshalb kein vollständiger Rollback. Nur lokale synthetische Installation, keine Produktion und keine zusätzliche operative Mandantenfreigabe. Betriebsdetails und Testaufrufe: `_manual/29-lokaler-testserver.md`, Abschnitt „Gemeinsame Kundenstammdaten und Mandantenbeziehungen“.


## Angebotsabläufe: erster angeschlossener Schreibbereich, 21.09.2026

**Gesamtauftrag weiterhin in Arbeit:** Anlage/Bearbeitung, Kalkulation, Kopieren/Versionieren, Freigaben, PDFs, Versand und Exporte mandantenbezogen absichern.

Benutzerentscheidung: Bestehende Kalkulationsgrundlagen, Tarife, Bausteine und Angebotsvorlagen gehören ausschließlich Wenzel. Andere Mandanten benötigen eine ausdrückliche Freigabe oder Kopie. Die WeCombi-Firmenauswahl definiert weiterhin keinen Mandanten.

Lokale Migration 025 (`tenant-offer-resources.sql`) ergänzt `tenant_offer_resources` (Eigentümer), `tenant_offer_resource_grants` (ausdrückliche Empfängerfreigabe) und `tenant_offer_workflow_audit`. Erfasste Ressourcenarten: anbietende Firmenkonfiguration, Angebotsvorlage, Baustein, Bausteinvorlagensatz, Textvorlage, Frachttarif und Zonenmodell. Bestehende Datensätze werden Wenzel zugeordnet; kein anderer Mandant wird aktiviert. Weitere Kataloge/abhängige Kalkulationsgrundlagen und eine Freigabe-/Kopieroberfläche sind noch anzuschließen. Neuanlage in alten Katalogverwaltungen wird nicht automatisch freigegeben.

Angeschlossen: `/admin/offers/create` und `/admin/offers/edit` über einen eigenen Controller/Writer, Firmen-/Kontakt-/Adresssuche und Kundennotiz über `TenantOfferLookupController`, Angebote-nach-Typ-Auswertung und deren Kunden-/Angebots-XLSX-Exporte. Bestehende globale Rechte gelten zusätzlich zu konfigurierbaren Mandanten-/Aktionsrechten und Außendienst-Sichtumfang. Buttons Anlage/Bearbeiten werden nur bei passender Berechtigung angeboten; Schreiben prüft erneut. Eigentlicher Ersteller wird unveränderlich in `tenant_offer_creators` erfasst; Objektzuordnungen folgen nur expliziten Benutzer-Kontaktverbindungen, nicht E-Mail-/Namensähnlichkeit.

Anlage/Bearbeitung übernehmen Nummern ausschließlich aus `TenantNumberService` und Kundenkonditionen/Betreuung aus der eigenen Beziehung. Gesperrte/archivierte Kundenbeziehungen, fremde interne Kontakte, fremde Kundenkontakte und nicht freigegebene Vorlagen werden abgewiesen. Bestehende Firmen-Leistungsbereichsregeln bleiben erhalten. Status, Versand/Freigabe und Ersteller sind eigenständige Vorgänge; Bearbeiten kann diese nicht durch zusätzliche POST-Felder umgehen. Die Firmenwahl ändert keine Mandantenzuordnung oder bestehende Angebotsnummer. Neue Angebote starten als Entwurf.

Speicherung: SERIALIZABLE-Transaktion, erneute Rechteprüfung, Zeilensperre, Versionsvergleich, eindeutiger Formularschlüssel, Hauptdaten, Kontakte, Ersteller-/Außendienstobjektbezug und Audit in einem Commit. Signierter Kontext bindet Akteur, Mandant, Angebot und Arbeitsbereichsrevision. Wiederholte/veraltete Formulare liefern 409, falsche Signatur/fremder Mandant 403. Ein Auditfehler rollt die gesamte Anlage zurück. Runtime-Schemaänderungen und globale Nachbefüllungen der Firmen-/Kontaktverwaltung werden im Mandantenpilot nicht beim Aufruf ausgeführt. Das Schema muss vorab installiert sein.

`TenantOfferRouteBoundary` sperrt alle noch nicht angeschlossenen `/admin/offers/...`-Pfade im lokalen Pilot auch bei direktem Aufruf. Außerhalb `APP_ENV=local` + `TENANT_OFFER_READS=1` bleibt die bisherige Delegation erhalten. Bestehende scoped Status-/Kommentar-/Papierkorbpfade bleiben zugänglich. Dies ist keine Freigabe der alten Kalkulations-, Freigabe-, PDF-, Versand-, Kooperations-, Datei- oder Preisabfrageabläufe. Diese müssen jeweils vollständig umgestellt werden, bevor sie in die Positivliste aufgenommen werden. Weitere Modul-/Job-/Integrationspfade werden durch diese HTTP-Grenze nicht automatisch abgesichert.

Prüfungen: `tests/tenant_offer_workflow_mariadb_test.php`, `tests/tenant_offer_write_browser_test.js` (Playwright über lokale Laufzeit; eigene Fixture wird bereinigt), bestehende Formular-/Kontakt-/Typauswertungs-/XLSX-Regressionen und `router_declarative_permissions_test.php`. Browsertest erzwingt einen Auditfehler ausschließlich für seinen eigenen synthetischen Angebotstitel und prüft den Rollback. Lokale Webkopie aktualisiert; Migration 025 nur synthetisch installiert.

Offene Arbeit in diesem Auftrag: vollständige Baustein-/Kalkulationsquellen und deren Kindbezüge, vollständiges Kopieren/Versionieren inklusive Matrizen und Gruppenverweisen, Freigabezuordnung/Entscheidungen, unveränderliche mandantenbezogene PDF-Artefakte und Archive, mandanteneigene Versandkonfiguration samt Wiederholungs-/Fehlerbehandlung, öffentliche Links und Hintergrundjobs. PDF-Lesen darf keine automatische Bausteinergänzung auslösen. Keine Produktivbereitstellung oder operative GlobalMind-Freigabe.


### Ergänzung: Kopieren/Versionieren angeschlossen

Die bestehenden URLs `/admin/offers/duplicate` und `/admin/offers/create-version` verwenden lokal `TenantOfferCloneController`. GET zeigt ein signiertes Bestätigungsformular und legt nichts an; POST benötigt CSRF, richtigen Arbeitsmandanten, Quellobjekt-/Aktionsrecht und zusätzlich Anlagerecht. Die Kopie verbleibt im Quellmandanten. Kopieren erhält eine neue Nummer aus dessen Nummernkreis; Versionieren sperrt die eigene Versionsfamilie und setzt die nächste Versionsnummer. Fremde Familienbezüge, nicht freigegebene Vorlagen und fremde Kunden-/interne Kontakte werden abgewiesen.

`TenantOfferClone` und `TenantOfferCloneChildren` kopieren in einer Transaktion mit Workflowaudit: sichere Angebotskopfdaten, Kundenkontakte, interne Kontaktzuordnungen, Bausteine einschließlich Struktur-/Gruppenbezügen, Abschnitte/Positionen, gespeicherte Frachtzeilen, Matrizen/Zeilen/Zellen, Preisänderungen und Angebotsorte. Angebotslokale IDs werden auf neue IDs umgeschrieben; keine Matrixzelle verweist auf die ursprüngliche Angebotszeile. Freigaben, Versandstände, öffentliche Tokens und Dokumentarchive werden nicht als gültiger Zustand übernommen. Neuanlage beginnt als Entwurf. Wiederholte Bestätigungen werden abgewiesen. Für einen vollständig vorhandenen Datenbestand sind alle Kalkulationsvarianten weiterhin separat abzunehmen; die operative Kalkulationsbearbeitung bleibt noch gesperrt.

Der echte lokale Browsertest umfasst jetzt zusätzlich Duplizieren und Versionieren mit Abschnitt/Position und einer vollständigen Frachtmatrix. Er prüft die neuen Beziehungen über Joins, gleiche gespeicherte Preise, identischen Mandanten, Entwurfsstatus und Wiederholungsschutz. Legacy-Kopierregression bestanden. Direkte Serviceaufrufe für Anlage/Kopie benötigen im Pilot expliziten Mandantenkontext; der alte PDF-Anhang-/Mailversandservice wird dort auch außerhalb der Angebots-HTTP-Pfade abgewiesen.

**Noch offen im Gesamtauftrag:** vollständige Kalkulationsbearbeitung und sämtliche Abhängigkeiten, Freigaben, PDF-Erzeugung/-Archive, Versand einschließlich Jobs/öffentlicher Links sowie weitere nicht angeschlossene Exporte. Typauswertungen und deren zwei XLSX-Exporte sind angeschlossen. Alte Listenfilter können weiterhin eigenständige zusätzliche Module betreffen; keine pauschale Produktivfreigabe.


### 22.09.2026 – Freigabeentscheidungen vorbereitet, Oberfläche weiterhin gesperrt

- Zuordnung: Freigabezeilen gehören über das geprüfte Angebot zu dessen Mandant; interne Kontakte benötigen `tenant_internal_contacts`, Entscheider explizite `users.wenzel_contact_id` plus aktive Mitgliedschaft, Objektumfang und konfigurierbares Aktionsrecht.
- Code: neuer `app/Tenancy/TenantOfferApproval.php`; indirekte Altaufrufe in `OfferApprovalActionService` im Pilot gesperrt. Anforderung/Entscheidung/Audit atomar, all/any, Zuständigkeitsprüfung ohne Administrator-Override, Konflikt-/Wiederholungsschutz. Keine Migration nötig.
- Nachweis: synthetischer MariaDB-Workflowtest mit eigener Freigabefixture; Legacy-Service- und Routenregression bestehen. Kein Produktivdeployment.
- Offene Auswirkung: Dienst noch nicht über HTTP angeschlossen; PDF-Artefakt/Archiv, dauerhafte Benachrichtigung und signierte Oberfläche samt Kontakt-Livesuche fehlen weiterhin. Bestehende Freigaberouten bleiben gesperrt. Keine Behauptung einer vollständigen Freigabe- oder Angebotsumsetzung. Details im Betriebshandbuch 29 und Projektauftrag, Eintrag 22.09.2026.


### 22.09.2026 – Bestehende Angebots-PDF-Archive lesend angebunden

Mandantenbezug über geprüftes Angebot; getrennte Archiv-Lese-/Downloadrechte, unveränderliche PDF-Metadaten, strikte Angebotsverzeichnisbindung und verpflichtende Prüfsumme/Größe. Neue Bereiche: `TenantOfferArchive`, `TenantOfferArchiveController`, `tenancy/offer-archives`; bestehende Routen und Angebotsdetail-Einstieg angeschlossen. Indirekte Legacy-Archivzugriffe im Pilot gesperrt. MariaDB-, View-, Legacy-, Routen- und Designregression bestehen. Keine Migration/Produktivbereitstellung; fehlende temporäre Webkopie noch nicht wiederaufgebaut, keine Browserabnahme. Neue PDF-Erzeugung mit Mandantendesign, Archivschreiben, Freigabeoberfläche und Versand bleiben offen. Details: Betriebshandbuch 29, Eintrag „Angebots-PDF-Archiv mandantenbezogen lesend angeschlossen“.


### 22.09.2026 – Lokale Wiederherstellung und PDF-Designstand

Neue synthetische Testdatenbank nach unvollständigem temporärem Bestand; alte Konfiguration gesichert, keine Produktivdaten übernommen. Seed-Reihenfolge in `prepare-tenant-offer-pilot.php` korrigiert: Kunden-Mandantenbeziehung vor Angebotszuordnung. Archivansicht nun in lokaler Webkopie vorhanden und mit echtem Browser (Desktop/Mobilgerät, Kontext-Sperren) geprüft. `TenantOfferPdfDesign` liefert validiertes Grund-/Mandantendesign mit Revisionen/Fingerabdruck nach PDF-Objektrecht; kein globaler oder Wenzel-Fallback. MariaDB-Negativtests bestanden. Vollständiger Renderer, neue Archivstände, Freigabeoberfläche und Versand weiter offen; kein Produktivdeployment.


### 22.09.2026 – Kalkulationsstand und Kopierreferenzen

Interner `TenantOfferContentSnapshot` liest gespeicherte Angebotsinhalte einschließlich Matrixzeilen/-zellen ohne automatische Reparaturen. Writer/Kopie/Version und Freigabedienst erkennen jetzt Kalkulationsänderungen auch ohne Änderung der Angebotsgrunddaten. Tarif-Aliase `freight_matrix_id`/`matrix_id` werden beim Kopieren geprüft; beschädigtes JSON wird abgewiesen. MariaDB- und lokale Browserregression mit veralteter Kopierbestätigung bestehen. Webkopie aktualisiert, keine Migration/Produktivänderung. Der Inhaltsstand ersetzt noch nicht die vollständige Prüfung aller Renderer-Katalog-/Dateireferenzen; neue PDFs, Archivschreiben, Freigabeoberfläche und Versand weiter offen.


### 22.09.2026 – Kalkulationsbezüge und interne PDF-Vorbereitung

`TenantOfferCalculationAccess` prüft bekannte gespeicherte Querbezüge einschließlich Matrixzeile→Matrix, Zelle→Frachtbaustein und Zone/Preiszeile→Tarif. Vor Kopie/Versionierung angeschlossen. `TenantOfferPdfPreparation` liest Inhaltsstand und Mandantendesign schreibgeschützt mit Aktions-/Objekt-, Ressourcen- und Kontakt-/Empfängerprüfung. Kein öffentlicher Datenendpunkt und keine PDF-Erzeugung. MariaDB-Negativfälle und lokale Browser-/Fixtureprüfungen einschließlich unveränderter Daten und Kontaktentzug bestehen. Offen bleiben vollständige Bibliotheks-/Datei-/Spezialfeldauflösung, Renderer, Archivschreiben, Freigabeoberfläche und Versand. Keine Migration/Produktivänderung.


### 22.09.2026 – PDF-Empfänger-/Kontaktwerte gebunden

`TenantOfferPdfParties` löst explizite Kunden-/Niederlassungs-/Kontakt-/Absenderdaten innerhalb der autorisierten Read-only-Vorbereitung auf. Die Werte fließen in den PDF-Standfingerabdruck ein; keine globalen Kontaktstandards, fremden Ansprechpartner, unzugeordneten Personen, internen Kundennotizen oder Dateipfade in dieser Ausgabeprojektion. Lokale Browser-/Fixturetests für Wertänderung, Unveränderlichkeit des alten Standes, Kontakt-Ausschluss und Empfängeradressentyp bestehen. Renderer und neue PDFs/Archivschreiben/Freigabeoberfläche/Versand bleiben offen. Keine Produktivänderung.


### 22.09.2026 – PDF-Katalogwerte im Datenstand

`TenantOfferPdfCatalogs` erfasst bekannte referenzierte Vorlagen/Bausteine/Textvorlagen/Tarife/Zonenmodelle sowie zugehörige Tarifzonen/-preiszeilen/-preise mit ausdrücklicher Ressourcenprüfung. Werte sind an den PDF-Fingerabdruck gebunden. Fremde Preisreferenzen, beschädigtes JSON und entzogene Freigaben werden abgewiesen; unbenutzte Tarife ausgeschlossen und wiederholte Referenzen begrenzt. MariaDB- und lokale Angebotsregression geprüft, Webkopie aktualisiert. Vollständige Renderer-/Dateianbindung und neue PDFs/Archivschreiben/Freigabeoberfläche/Versand weiterhin offen. Keine Produktivänderung.


### 22.09.2026 – PDF-Briefpapier-/Logoinhalt gebunden

`TenantOfferPdfAssets` erfasst Firmenbriefpapier nach Ressourcen-/Firmenpfadprüfung sowie das validierte Inline-Mandantenlogo als Bytes/Größe/Prüfsumme für den PDF-Stand. Keine globalen Branding-Rückfälle oder Pfade im Ergebnis; unzulässige/fehlende/verknüpfte/übergroße Dateien werden abgewiesen. MariaDB-Dateifälle und lokaler Angebots-Browserablauf bestehen. Noch keine vollständige PDF-Import-/Renderprüfung; andere Logos/Kontaktbilder/Anhänge/Lagepläne, Renderer, neue Archive, Freigabeoberfläche und Versand bleiben offen. Keine Migration/Produktivänderung.


### 22.09.2026 – Kundenlogo und zugeordnete Kontaktbilder

`TenantOfferPdfImages` erfasst Dateien über den Angebotskunden beziehungsweise explizit zugeordnete aktive Mandantenkontakte. Gemeinsamer `TenantOfferAssetFile` prüft Dateigrenzen; Rasterformat/-dimensionen und selbstenthaltene bereinigte SVGs werden geprüft. Geprüfte Bytes und Prüfsummen werden Teil des PDF-Standes. Keine globale Kontaktsuche oder Ersatzpfade, Anzeige-/Signaturrollen weiter im Renderer umzusetzen. MariaDB- und lokale Browserregression bestanden; Webkopie aktualisiert. Anhänge/Lagepläne, vollständiger Renderer, neue Archivierung, Freigabeoberfläche und Versand weiter offen. Keine Migration/Produktivänderung.

## 22.09.2026 – Gemeldete Mandantenlücken in Lookups und Potenzialfeldern

`LeadLookupController::contactSearch()` und `customerContext()` verlangen im lokalen Mandantenmodus den gültigen Arbeitsmandanten. Kontaktsuchen (auch ohne Kunden-ID) und Adressen setzen eine nutzbare Kundenbeziehung voraus; gesperrte/archivierte Beziehungen sind ausgeschlossen. `TenantLeadLookupScope` begrenzt die Angebotsauswahl zusätzlich auf `OfferReadFilter` einschließlich Aktionsrecht, eigener/zugeordneter Angebote und Papierkorb-Ausschluss. Die bisherigen ergänzenden Wenzel-Adressen werden nur mit nutzbarer Beziehung des Arbeitsmandanten angeboten. Fehlender/falscher Arbeitsmandant: 403; nicht verfügbarer Kundenkontext: 404 ohne Daten.

`TenantCustomerSearch` verlangt die Beziehung jetzt standardmäßig, auch beim Laden einer Auswahl anhand ihrer ID. Damit sind alle vier operativen Aufrufer eingeschränkt. Gemeinsame Kundenidentitäten bleiben im Datenmodell erhalten; der explizite interne Modus `requireRelation=false` bleibt möglich, wird von diesen Aufrufern jedoch nicht verwendet. Der frühere Suchstandard einschließlich blockierter bzw. nicht zugeordneter Kunden ist hiermit abgelöst.

`OfferSalesPotentialAccess` sperrt Vertriebspotenzial im Mandantenmodus zentral für Formularanzeige und Verarbeitung manipulierter POSTs, entsprechend der vorhandenen Listen- und separaten Bearbeitungssperre. Bestehende Werte werden bei normalen Bearbeitungen ohne Potenzialfelder nicht gelöscht. Eine spätere Freigabe braucht eine eigene Mandanten-Aktionsberechtigung; globale Rollenrechte reichen derzeit nicht. Der bisherige Nicht-Mandantenmodus bleibt erhalten.

**Statistikmeldung nicht bestätigt:** Der Aufruf in `OfferTypeStatisticsController::tenantAccess()` ist eine Zugangsprüfung. `OfferTypeStatisticsService::options()` und `classifiedOffers()` wenden den Scope selbst an; Bericht, Detail, Jahrestrend und beide XLSX-Ausgaben verwenden diese Abfragen. Keine spekulative Änderung am Statistikcontroller.

Regression: `php tests/tenant_lookup_reporting_mariadb_test.php` prüft echte Controller/SQL und Inhalte beider XLSX-Dateien mit zwei Mandanten, gemeinsamem Kunden, eigenen/zugeordneten/fremden/versteckten Angeboten, Kontaktsuche, falschem/fehlendem Workspace, gesperrter Beziehung und Rechteentzug. Der Test ersetzt nur den Login-Einstieg durch eine authentifizierte Fixture; globale Berechtigungen und Mandantengrenzen bleiben real. `php tests/tenant_customer_relations_mariadb_test.php` prüft Suchtext und direkte ID; `php tests/offer_sales_potential_test.php` prüft Anzeige, gefälschten POST, Werterhalt und Legacy-Berechtigung. Nur synthetische lokale Datenbanken; keine Migration und keine Produktivbereitstellung. Alle neuen Mandantengates hängen wie der bestehende Pilot an `APP_ENV=local` und `TENANT_OFFER_READS=1`; dies ist keine produktive Aktivierung der Mandantenfähigkeit.

### 22.09.2026 – Login-/Lookup-Antworten und Leseschalter

Angebotsanzeige an `TENANT_OFFER_READS` gekoppelt, Notizlesen von Schreibrechten getrennt. Erwartete Login-Ablehnungen als `TenantLoginDenied`/403; Browser-Testtoken erst nach Mandantenprüfung verbraucht. Gemeinsame Kunden-Lookups bleiben bei fehlendem Workspace gesperrt, liefern in Adresskarte/Portal/Transportanfrage verständliche 403-Antworten. Kunden-Lead-/Angebotszähler und vierstellige Angebotsdatumsanzeige korrigiert. Details, Nachweise und Grenzen im Betriebshandbuch `_manual/CHANGELOG.md` unter dem gleichnamigen Datumseintrag. Keine produktive Aktivierung.

### 22.09.2026 – Abfragedrift und N+1-Abfragen reduziert

Beziehungsexistenz, aktive Mitgliedschaft, Workspace-Kontext und private Kundenspalten sind an gemeinsamen Prüfstellen definiert. Routenbereitschaft wird direkt in der Routentabelle deklariert; unmarkierte Angebotsrouten bleiben im Pilot gesperrt. Legacy-Service- und Berichtsprüfungen bleiben zusätzlich notwendig. Gegenüber der früheren Statistiknotiz delegiert der Controller jetzt seine Zugangsprüfung an `TenantOfferReportScope`; die bereits vorhandene SQL-Einschränkung bleibt erhalten.

Ressourcen-/Kundenüberlagerungen und Referenzprüfung bei Kopien verwenden gebündelte Abfragen. Tests messen die Abfrageanzahl und prüfen Rechteentzug bei erneuter Verwendung derselben Instanz. Historische Beziehungsexistenz wird nicht mit einer neuen Archivierungsregel vermischt; Umsatz wird nicht in eine Listenabfrage umgebaut. Kein Schemawechsel, keine Produktivbereitstellung. Vollständige Umsetzung und Testnachweise im gleichnamigen Changelog-Eintrag.

### 22.09.2026 – Lagepläne in der PDF-Vorbereitung

`TenantOfferPdfMaps` erfasst nur ausdrücklich zugeordnete Pläne desselben Mandanten und Angebotskunden mit gültigem Angebotsaktionsrecht und Dokumenten-Lesestufe. Die gespeicherten Zeilen und geprüften lokalen PNG-Bytes werden in den PDF-Fingerabdruck aufgenommen. Fremde/fehlende Zuordnungen und unzulässige Dateien führen zum Abbruch. Keine globale Kundenfreigabe und kein Dateipfad im Ergebnis. Regression und Betriebsgrenzen im Changelog „Zugeordnete Lagepläne im Angebots-PDF-Datenstand“. Renderer und neue PDF-Ausgabe bleiben offen; nur lokal implementiert.

### 22.09.2026 – PDF-Layout an den Datenstand angeschlossen

`TenantOfferPdfLayout` liest keine globalen Laufzeitdaten. CSS, Kopf- und Fußzeile sind Bestandteil des vorbereiteten PDF-Standes; getrennte Mandantendesigns und fehlende/ungültige Bezüge werden getestet. Gemeinsame Styles-View um bislang fehlende CSS-Ausgabe korrigiert. Geometrie bleibt explizite Rendererregel, bis dafür Mandanteneinstellungen bestehen. Visuelle Prüfung anhand synthetischer zweiseitiger PDF erfolgt; vollständige Inhaltsausgabe und operative PDF-Routen bleiben offen. Details im gleichnamigen Changelog-Eintrag.

### 22.09.2026 – PDF-Deckblatt ohne globale Kontaktabfragen

`TenantOfferPdfCover` verwendet erfasste Empfänger, explizite Kundenkontakte und für PDF sichtbare interne Rollen. Ländername und Logo stammen ebenfalls aus dem Stand; keine erneute globale Daten-/Dateisuche. Deckblatt-HTML ist in den Fingerabdruck eingebunden. Automatisierte und visuelle Tests siehe Changelog „PDF-Deckblatt aus erfassten Empfängern und Kontakten“. Einleitung/Signaturen, Kalkulationsausgabe und operative PDF-Erzeugung bleiben offen. Nur lokale Implementierung.

### 22.09.2026 – PDF-Adapter für gespeicherte Angebotsmatrizen

`TenantOfferPdfMatrices` rendert einzelne Matrizen aus dem geprüften Stand, mit gespeicherten Preisen/Grunddaten und ohne Datenbankzugriffe. Kein Nachladen fremder oder aktueller Tarifpreise. Nullpreise und fehlende Zellen bleiben unterscheidbar, inkonsistente Bezüge/Währungen werden abgewiesen. Ausgabe und Zugriffsverzicht automatisiert, synthetische PDF visuell geprüft. Einbindung in die Dokumentreihenfolge, Legacy-Zeilen und PLZ-Ergänzungen bleiben offen. Details im Changelog; keine operative Freigabe.

### 22.09.2026 – Bausteinbezogene Matrixauswahl

Matrixrenderer um `renderForBlocks()` erweitert: direkte Zuordnung, neuester gespeicherter Stand und ID-Gleichstandsregel; Legacy-Tarifzuordnung nur ohne direkte Matrix. Mehrdeutigkeit oder defekter neuer Stand wird abgewiesen. Explizite Reihenfolge des Aufrufers und originaler Datenstand bleiben erhalten, keine Live-Tarifabfragen. Auswahlregressionen bestehen. Vollständige Bausteinstruktur und PDF-Komposition bleiben offen; keine operative Freigabe. Details im gleichnamigen Changelog-Eintrag.

### 22.09.2026 – Gemeinsame Strukturberechnung ohne Laufzeitabfragen

`OfferStructureLayout` enthält den gemeinsamen Algorithmus mit expliziten Regeln; Legacy-Service und neuer `TenantOfferPdfStructure` verwenden ihn. Die neue Matrixpipeline kann die hieraus bestimmte Reihenfolge verwenden. Kindzuordnungen werden ohne globale Lagerlogistik-Expansion ausgewertet. Fehlende Regeln oder unvollständige Bezüge werden abgewiesen. Automatische mandantenbezogene Erfassung/Freigabe von `structure_rules` ist noch offen; kein globaler Fallback und keine operative PDF-Freigabe. Tests und Anschlussgrenzen im Changelog.

### 22.09.2026 – Regelerfassung für PDF-Struktur angeschlossen

Vorhandene Strukturregeln gehören über lokale Migration 026 Wenzel; andere Mandanten benötigen ausdrückliche Freigaben als `structure_rule`. `TenantOfferPdfRules` erfasst erlaubte Regeln in der lesenden Transaktion. Regeln und berechnete Struktur sind im PDF-Fingerabdruck gebunden. Die bisher offene automatische Erfassung ist geschlossen; benötigte, aber nicht freigegebene Bereiche führen zum Abbruch. MariaDB-/Browser-/Strukturtests bestanden. Freigabeoberfläche und vollständige Dokumentausgabe bleiben offen; keine Produktivbereitstellung.

### 22.09.2026 – Reine PDF-Textausgabe

`TenantOfferPdfText` rendert unterstützte Textbausteine aus der erfassten Struktur und ersetzt definierte Platzhalter ausschließlich aus dem Stand. Kein globales Markenbild, keine Live-Variablen/Signaturen. Unbekannte Inhalte werden abgewiesen; Werte können weder Markup noch Editor-Dokumente einschleusen. Tests und visuelle PDF-Kontrolle bestehen. Weitere Platzhalter, Spezialbausteine und vollständige Komposition bleiben offen; keine operative Freigabe. Details im Changelog.

### 22.09.2026 – Interne PDF-Dokumentkomposition

`TenantOfferPdfDocument` und `TenantOfferPdfRenderer` erzeugen PDF-Bytes aus dem intern autorisierten, erfassten Mandantenstand: Deckblatt, unterstützte Texte, Nummerierung, gespeicherte Matrizen, Design und Briefpapier. Keine Live-Geschäftsdatenabfragen; Fingerabdruckprüfung ersetzt keine Autorisierung. Statische Schriftdateien und beschreibbares mPDF-Temporärverzeichnis bleiben erforderlich. Lagepläne, separate Altpositionen/Preisaufschläge/Standorte und nicht unterstützte Spezialinhalte führen weiterhin zum vollständigen Abbruch. Weitere Platzhalter, Signaturen und Spezialbausteine sowie operative Ausgabe/Archiv/Versand bleiben offen. Echte zweiseitige PDF, Reihenfolge, Seitenzahl, Briefpapierimport und Fehlerfälle getestet; beide Seiten visuell geprüft. Keine Migration oder Produktivfreigabe. Details im gleichnamigen Changelog-Eintrag.

### 22.09.2026 – Lagepläne an interne PDF angeschlossen

Erfasste Karten werden jetzt in gespeicherter Reihenfolge mit eigener Startseite und Adresslegende angehängt. `TenantOfferPdfMapPages` prüft Mandant, Angebotskunde, IDs, Adressdaten und Bildintegrität vor der Ausgabe. Keine Live-Dateien, Kartenkacheln oder Geschäftsdatenabfragen. Bestehende Kartenansicht wiederverwendet; Farben stammen aus dem erfassten Mandantendesign, Bildgröße begrenzt, lange Legenden laufen weiter. Mehrere Karten, Hochformat, lange Listen und Fehlerfälle getestet; synthetische PDFs visuell geprüft. Die bisherige Anschlussgrenze für Lagepläne ist geschlossen. Spezialbausteine, Signaturen und operative PDF-/Archiv-/Versandrouten bleiben offen. Keine Migration oder Produktivfreigabe; lokale Testkopie aktualisiert. Details im gleichnamigen Changelog-Eintrag.

### 22.09.2026 – Erfasste Rollen-Signaturen

Innendienst-/Außendienst-Signaturen sind als eigene Textzeile bzw. Editor-Absatz an die interne PDF-Komposition angeschlossen. Kontakttext, Grafikmaße und bereinigte SVG-Bytes stammen aus dem erfassten Stand; Schrift und Farbe aus dem Mandantendesign. Keine Live-Abfragen oder automatische Verfasserzuordnung. Rollenplatzhalter sind unabhängig von der Sichtbarkeit des Kontaktblocks; fehlender Außendienst verwendet den expliziten Innendienst. Fehlende Zuordnungen oder beschädigte Bilder führen zum Abbruch. Kombinierte/Benutzer-Signaturen, Vorrang verknüpfter Benutzertexte und Inline-Signaturen bleiben offen. Tests und visuelle Prüfung siehe Changelog. Keine Migration oder operative Freigabe; lokale Testkopie aktualisiert.

### 22.09.2026 – Benutzertexte und kombinierte Signaturen

Verknüpfte Benutzertexte werden jetzt innerhalb der PDF-Snapshot-Transaktion mit aktiver Mandantenmitgliedschaft und Kontaktzuordnung erfasst; zulässiger Benutzertext hat Vorrang vor Kontakttext. Herkunft und Fingerabdruck bleiben prüfbar, keine Live-Abfragen beim Rendern. Kombinierte Signaturen verwenden sichtbare Innendienst-/Außendienstkontakte ohne doppelte Personen und richten die Textspalten unter unterschiedlich hohen Grafiken gemeinsam aus. Ohne sichtbaren Kontakt nur Grußformel, kein globaler Kontakt-Fallback. Alte Signaturstände ohne Benutzerprojektion neu erfassen. Tests und visuelle Kontrolle siehe Changelog. Direkte Benutzerplatzhalter, Inline-Signaturen und weitere Spezialbausteine bleiben offen; operative PDF-/Archiv-/Versandwege weiterhin gesperrt. Keine Migration oder Produktivbereitstellung; lokale Testkopie aktualisiert.

### 22.09.2026 – Kundenkontakt und Briefanrede im PDF-Stand

Deckblatt und Text teilen jetzt die geprüfte Reihenfolge der erfassten Kundenkontakte. Kontaktname, E-Mail, Nachname und Anrede-Platzhalter verwenden ausschließlich diesen Stand, einschließlich Mehrfachanrede und bestehender Aliasnamen. Fachliche Anredelogik wiederverwendet, keine Live-Kontaktauflösung. Fremde oder fehlende Referenzen werden abgewiesen. Tests und visuelle PDF-Prüfung bestehen. Präzisierung: Direkte `user.*`-Platzhalter gehören bisher zum Mailkontext und bleiben in PDFs ohne neue implizite Benutzerbedeutung gesperrt; ihre Mandantenabsicherung folgt im Versandpaket. Keine Migration oder operative Freigabe. Details im gleichnamigen Changelog-Eintrag.

### 22.09.2026 – Allgemeine PDF-Tabellen angeschlossen

Allgemeine Tabellen verwenden jetzt gespeicherte Angebotswerte bzw. bereits erfasste freigegebene Vorlagenwerte und die bestehende Tabellenansicht. Einleitungs-/Nachtext und Nummerierung bleiben erhalten. Ungültige Zeilen oder überzählige Zellen brechen ab; keine Live-Abfragen und keine stille Kürzung. Nullwerte, negative Werte, lange Tabellen und Fehlerfälle getestet, Test-PDF visuell geprüft. Weitere Spezialbausteine und operative PDF-/Archiv-/Versandwege bleiben offen. Keine Migration oder Produktivfreigabe; lokale Testkopie aktualisiert. Details im Changelog.

### 22.09.2026 – Strukturierte PDF-Staffeln angeschlossen

Staffelbausteine einschließlich Treibstoff-Zusatzinfos verwenden jetzt den erfassten Angebots-/Vorlagenstand. Keine Live-Tarife oder aktuellen Treibstoffwerte. Explizit geleerte Zeilen bleiben leer; Pipe-Importtext wird nicht ersatzweise gedruckt. Tabellenprüfung wird gemeinsam verwendet. Legacy-Text-/Editorzeilen und ungültige Daten bleiben gesperrt. Tests sowie visuelle Prüfung bestanden; Details im Changelog. Weitere Spezialbausteine und operative PDF-/Archiv-/Versandwege bleiben offen. Keine Migration oder Produktivfreigabe; lokale Testkopie aktualisiert.

### 22.09.2026 – PDF-Abholung und Lieferung angeschlossen

Gespeicherte Abhol-/Lieferadressen verwenden jetzt die bestehende zweispaltige Darstellung. Benötigte Ländernamen werden in der PDF-Snapshot-Transaktion erfasst und an den Fingerabdruck gebunden. Keine Live-Kundenadressen oder globalen Symboldateien beim Rendern. Fehlende Adresshälften/Ländernamen und ungültige Daten führen zum Abbruch. Destinations-, Tabellen- und Staffelregressionen sowie visuelle PDF-Prüfung bestanden. Keine Migration; lokale Testkopie aktualisiert. Weitere Spezialbausteine und operative PDF-/Archiv-/Versandwege bleiben offen. Details im Changelog.

### 22.09.2026 – Gespeicherte PDF-Leistungen angeschlossen

Laufzeiten und als Angebotsstand gespeicherte Zusatzleistungen werden mit der bestehenden Ansicht ausgegeben. Preise, Mindestbeträge, Status, Beschreibungen und Länder stammen aus dem erfassten Bestand. Schriftgrößen und Textadapter werden explizit übergeben; keine Live-Katalog-/Markenabfragen beim Rendern. Benötigte Ländernamen sind im Snapshot gebunden. Verknüpfte Leistungen, Leistungsstaffeln und reine Katalogverweise bleiben gesperrt. Regressionen und visuelle PDF-Prüfung bestanden. Keine Migration oder operative Freigabe; lokale Testkopie aktualisiert. Details im Changelog.

### 22.09.2026 – Leistungsstaffeln angeschlossen

Gespeicherte Leistungsstaffeln werden jetzt bei Laufzeiten und Zusatzleistungen mit der bestehenden dreispaltigen Darstellung ausgegeben. Kleine Zeilengruppen erlauben Seitenwechsel. Alias-/JSON-Formate werden strikt geprüft; explizit leere Listen bleiben leer. Keine Live-Abfragen oder Neukalkulation. Tests bestätigen beide Ansichten und alle 120 Zeilen einer mehrseitigen Test-PDF genau einmal; Darstellung visuell geprüft. Pipe-/Editor-Importtexte und verknüpfte Katalogleistungen bleiben gesperrt. Keine Migration oder operative Freigabe; lokale Testkopie aktualisiert. Details im Changelog.

### 22.09.2026 – Verknüpfte Leistungsbezeichnungen erfasst

Verknüpfte Leistungstitel werden nach Eigentums-/Freigabeprüfung als `service` im PDF-Stand erfasst und ohne Live-Katalogabfrage gerendert. Lokale Migration 027 ordnet bestehende Leistungen Wenzel zu, ohne Freigaben an andere Mandanten. Spätere Leistungen benötigen explizite Ressourcenzuordnung. Tests decken Freigabe/Entzug, unveränderte Titelstände, Herkunft und PDF-Ausgabe ab; Darstellung visuell geprüft. Keine automatische Katalogpreis-/Kettenauflösung. Freigabeoberfläche und operative Ausgabe bleiben offen. Keine Produktivmigration; andere Mandanten bleiben deaktiviert. Details im Changelog.

### 22.09.2026 – PDF-Ansprechpartner angeschlossen

Kontakt-Überbaustein und Ansprechpartner verwenden jetzt explizite erfasste Angebotszuordnungen, PDF-Rollen/Sichtbarkeiten und direkt referenzierte Bereichs-/Abteilungsnamen. Vorhandene Gruppierung und Deduplizierung wiederverwendet; Mandantenschrift explizit übergeben. Keine globalen oder automatischen Kontakt-Ergänzungen. Unnötige Live-Lagerabfragen aus der Kontakt-Typprüfung entfernt. Regressionen und visuelle PDF-Prüfung bestanden. Firmen-/Buchungskontakte und operative PDF-/Archiv-/Versandwege bleiben offen. Keine Migration oder Produktivfreigabe; lokale Testkopie aktualisiert. Details im Changelog.

### 22.09.2026 – Mandantenprofil für PDF-Firmenkontakte

Zentrale und Niederlassungen liegen getrennt in `tenant_company_contacts`. Lokale Migration 028 übernimmt gespeicherte aktive Altwerte nur für Wenzel. Der PDF-Stand erfasst das Profil bei vorhandenem Firmenkontakt-Baustein; fremde/fehlende Profile oder ungültige Daten werden abgewiesen. Ausgabe mit bestehender Kontaktgestaltung und erfasster Mandantenschrift, ohne Live-Einstellungen. Migration, Regressionen, lokale Browserprüfung und visuelle PDF-Prüfung bestanden; Testkopie aktualisiert. Keine Produktivmigration oder weitere Mandantenaktivierung.

Offen: Pflege-/Kopieroberfläche für Firmenkontaktprofile, Buchungskontakte und operative PDF-Ausgabe. Globale Kontaktpflege schreibt noch nicht in das neue Profil. Keine automatische Vererbung oder Ergänzung aus Absender-/Signaturdaten. Details: `_manual/CHANGELOG.md`.

### Verbindliche Klarstellung – gemeinsame Unternehmensstammdaten (22.09.2026)

Unternehmen einschließlich ihrer Ansprechpartner, Adressen und zugehörigen Stammdaten sowie die Beziehungen und Zuordnungen zwischen diesen Datensätzen sind für alle Mandanten gemeinsam. Auch die Unternehmens-/Kundenbeziehung selbst ist keine mandantenexklusive Zuordnung. Keine Kopien oder gesonderten Beziehungsfreigaben je Mandant für diese gemeinsamen Daten anlegen. Davon getrennt gelten die zuvor ausdrücklich als mandantenbezogen festgelegten Zusatzangaben (Status, Konditionen, Betreuung, Potential und interne Notizen) sowie Leads, Angebote/Ausschreibungen, Dokumente und Umsätze. Die gemeinsame Stammdaten- und Beziehungshaltung gewährt keine Einsicht in Geschäftsdaten anderer Mandanten; fachliche Aktionsrechte gelten weiterhin.

Das neue `tenant_company_contacts`-Profil betrifft ausschließlich die eigenen, im Angebots-PDF veröffentlichten Kontaktdaten des anbietenden Mandanten. Es ist kein Ersatz für die gemeinsame Unternehmens-, Ansprechpartner- oder Adressverwaltung. Eine spätere Pflegeoberfläche muss diese Abgrenzung deutlich machen und darf keine parallelen Kundenstammdaten erzeugen.

### 22.09.2026 – Gemeinsame Beziehungen: technische Anpassung offen

Die aktuelle Klarstellung hat Vorrang vor älteren Einträgen, die die Kundenbeziehung als mandantenexklusive Zugangsfreigabe beschreiben. `customer_tenant_relations` enthält derzeit sowohl mandantenbezogene Zusatzangaben als auch implizite Zugangsvoraussetzungen. Diese Aufgaben müssen getrennt werden: Fehlende Zusatzangaben eines Mandanten dürfen die gemeinsamen Unternehmen, Ansprechpartner, Adressen und Beziehungen nicht allein ausschließen.

Bei der Prüfung bestätigt: `TenantCustomerSearch::criteria()` verlangt standardmäßig einen Datensatz in `customer_tenant_relations`; `TenantCustomerRelation::belongsToRow()` verwendet dessen Existenz in Objektfiltern. `TenantCustomerRelation::overlayMany()` und `TenantCustomerQuerySource` projizieren dagegen ausdrücklich mandantenbezogene Zusatzangaben. Die Zugangsfilter müssen mit ihren Aufrufern und Regressionstests angepasst werden, ohne private Angaben oder Vorgänge fremder Mandanten freizugeben. In diesem Klarstellungsschritt wurde keine Laufzeitberechtigung geändert.

### 22.09.2026 – Gemeinsame Suche und Kontakt-/Adresszugriff umgesetzt

Unternehmens-Livesuche sowie die Lead-Lookups für Ansprechpartner und Adressen verlangen keinen mandantenspezifischen Zusatzdatensatz mehr. Gemeinsame Unternehmen und zugehörige aktive Kontakte/Adressen bleiben zugänglich; nur eigene optionale Betreuungswerte werden ergänzt. Ausdrückliche operative Sperr-/Archivstatus, Arbeitsbereichsrechte und Angebotsfilter bleiben wirksam. MariaDB-Regressionen für gemeinsame Suche/Zuordnungen und weiterhin getrennte private Angaben, Angebote und Auswertungen bestanden. Keine Migration oder Produktivbereitstellung; lokale Testkopie aktualisiert.

Weiter offen: Vorgangs-Fremdschlüssel und weitere Leser-/Schreibprüfungen benötigen noch teilweise einen Datensatz in `customer_tenant_relations`. Gemeinsame Suchbarkeit ist bereits umgesetzt, die Vorgangsanlage ohne Zusatzdatensatz noch nicht durchgängig. Details und Prüfnachweise im Changelog.

### 22.09.2026 – Pflicht-Kundenprofilbindung der Vorgänge aufgehoben

Migration 029 bindet Angebote, Leads, Ausschreibungen, Dokumente und Umsatzfakten an den gemeinsamen Kunden; unabhängige Mandantenbindungen bleiben erhalten. Leser, Objektfilter und Angebots-/Lead-Schreibprüfungen benötigen keinen Zusatzprofildatensatz mehr. Optionale eigene Konditionen/Notizen bleiben mandantenspezifisch, ohne Legacy-/Fremdmandantenfallback. Gemeinsame Kundenlogos sind ebenfalls ohne Zusatzprofil nutzbar. Explizite Statussperren und sämtliche Vorgangs-/Aktionsrechte bleiben bestehen.

Die zuvor offene Pflichtbindung ist für diese Wege behoben. Gezielte MariaDB-Regressionen für alle fünf Bereiche, Angebotsworkflow, private Zusatzangaben, Reporting/XLSX und der Angebots-Browsertest mit absichtlich fehlendem Zusatzprofil bestanden. Migration 029 lokal angewendet, Wiederholung ohne weitere Migration. Testkopie aktualisiert; keine Produktivbereitstellung. Migration und Code gemeinsam bereitstellen; Rückkehr zur alten zusammengesetzten Kundenbindung benötigt nach neuen Vorgängen eine Datenprüfung. Details: `_manual/CHANGELOG.md`.

### 23.09.2026 – Gemeinsame Unternehmensbeziehungen auch in der Auswahl

Die Muttergesellschaftssuche (`/system/customers/search`, `CustomerLookupService`) verwendet gemeinsame Stammdaten unabhängig vom operativen Status eines Mandanten. Nur gemeinsame Identitäts-/Anzeigefelder werden ausgegeben; Arbeitsbereichs- und Benutzerrechte sowie Selbstausschluss bleiben erhalten. Operative Angebots-/Lead-Suchen behalten ihre Statusfilter unverändert. Regressionen prüfen gesperrte/archivierte Kandidaten, Ergebnisfelder, gemeinsame Hierarchien über Mandantenwechsel und Zyklusverhinderung. Beide betroffenen MariaDB-Suiten bestanden. Keine Migration oder Produktivbereitstellung; lokale Testkopie aktualisiert. Details im Changelog.

### 23.09.2026 – Gemeinsame Kontakt-/Adresszuordnung geprüft

Kontakt- und Adresspflege verwendet gemeinsame Datensätze mit Unternehmensbindung. Die Niederlassungsauswahl wurde vereinheitlicht: deaktivierte Adressen sind bei Angeboten und neuen Ansprechpartnern nicht mehr auswählbar; fremde Unternehmen und andere Adresstypen bleiben ausgeschlossen. Historische Angebotsempfänger bleiben lesbar. Bei erneuter Speicherung einer inaktiven Zuordnung ist eine aktive Auswahl oder Entfernung nötig. Regression für Auswahl, Statuswechsel, Unternehmensbindung und historische Darstellung bestanden. Keine Migration oder Produktivbereitstellung; Microsoft-Synchronisation wurde nicht ausgeführt. Details im Changelog.

### 23.09.2026 – Mandantenübergreifender Adress-Löschschutz bestätigt

Gemeinsame Adressen dürfen nicht gelöscht werden, solange Vorgänge irgendeines Mandanten darauf verweisen. Neue Regressionen bestätigen dies für ausgeblendete Angebote, Leads und historische Umsatzdaten unterschiedlicher Mandanten; der jeweils letzte Bezug verhindert weiterhin die Löschung. Stammdaten und Referenzen bleiben bei abgewiesenen Löschungen erhalten. Löschservice-/Controller- und Niederlassungsauswahltests bestanden. Kein Laufzeitcode oder Schema geändert, keine Produktivdaten gelöscht. Gleichzeitige Legacy-Schreibzugriffe ohne Fremdschlüssel wurden in diesem Paket nicht geprüft. Details im Changelog.

### 23.09.2026 – Parallelzugriffe bei gemeinsamen Adressen geprüft

Der neue lokale MariaDB-Test `customer_address_concurrency_mariadb_test.php` prüft zwei konkurrierende Prozesse mit tatsächlichen InnoDB-Sperrwartezeiten. Bei Fremdschlüsselbindung schützt der echte Löschservice eine zuerst gespeicherte Zuordnung, lässt die Löschung nach Schreiber-Rollback zu und verhindert verwaiste Vorgänge bei zuerst erfolgter Löschung. Auch ein fremdmandantenbezogenes Angebot mit `ON DELETE SET NULL` wird nicht still abgekoppelt. Tests bestanden; ausschließlich temporäre synthetische Datenbank, keine Laufzeit-/Schemaänderung.

Offen bleiben parallele Legacy-Schreibwege ohne Fremdschlüssel, insbesondere nur indizierte Adressbezüge von Kundenzugängen. Die Verwendungsprüfung allein liefert für diese keinen vollständigen Parallelitätsschutz. Details und Ausführungshinweise im Changelog.

### 23.09.2026 – Parallelitätsschutz für Kundenzugangsadressen umgesetzt

Lokale Migration 030 bindet konkrete Abhol-/Zustelladress-IDs von Kundenzugängen über persistierte generierte Referenzen an gemeinsame Adressen. 0 bedeutet weiterhin Hauptadresse; NULL bleibt erhalten. Verwendete Adressen sind gegen Löschung geschützt, neue verwaiste Referenzen werden abgewiesen. Ungültiger Altbestand stoppt die Migration ohne automatische Datenkorrektur. Unternehmenszugehörigkeit bleibt zusätzlich im bestehenden Konfigurationsservice geprüft.

Migration sowie Parallelzugriffe für beide Felder, Schreiber-Rollback, 0/NULL, ungültige Änderungen und direkte Löschversuche sind auf der synthetischen MariaDB geprüft. Lokal angewendet, Wiederholung ohne weitere Migration; keine Produktivbereitstellung. Weitere Legacy-Bezüge ohne Fremdschlüssel bleiben gesondert zu prüfen. Ausführung und Rückbauhinweise im Changelog.

### 23.09.2026 – Routenadressbindungen und lesende Inventur

Das neue lokale Audit-Werkzeug erfasst bekannte Adressreferenzspalten, Fremdschlüssel und aggregierte Fehlreferenzzahlen ohne Nutzdateninhalte. Migration 031 schützt gemeinsame Absender-/Empfänger-Zusatzadressen von Routen mit RESTRICT-Fremdschlüsseln; fehlende Adressen bleiben NULL. Ungültige Altverweise stoppen die Migration ohne automatische Korrektur. Lokal angewendet und per erneuter Inventur bestätigt; keine Produktivbereitstellung.

Routen-Parallelitätstests bestanden nach Trennung der Statistikermittlung von der Zeilensperrprüfung: nur die temporären Testtabellen nutzen feste Optimiererstatistiken. Diagnose und erfolgreiche Wiederholungsläufe sind im Changelog dokumentiert. Weiter ungebunden im synthetischen Bestand: `mssql_address_number_errors.customer_address_id` und `shippingnet_company_import_rows.customer_address_id`. Diese historischen/diagnostischen Bezüge benötigen fachliche Prüfung vor Migration. Produktionsbestand wurde nicht geprüft.

### 23.09.2026 – Importhistorien-Adressen abgesichert

Migration 032 schützt `shippingnet_company_import_rows.customer_address_id` mit RESTRICT-Fremdschlüssel. Historische Quellinformationen bleiben unverändert, NULL ist erlaubt, ungültige Altverweise stoppen die Migration. Tests für Datenerhalt, ungültige Änderungen, beide Parallelzugriffsreihenfolgen und Rollback bestanden. Lokal angewendet; Inventur und wiederholbarer Installer bestätigt. Keine Produktivbereitstellung oder externe Synchronisation.

Als letzter ungebundener Bezug der bekannten lokalen Spalteninventur bleibt `mssql_address_number_errors.customer_address_id`: lokale Zusatzadresse/NULL, aber BIGINT statt INT. Typangleichung mit Überlauf-/Altbestandsprüfung und Referenzschutz bleiben offen. Details im Changelog.

### 23.09.2026 – Bekannte lokale Adressbindungen vollständig

Migration 033 gleicht den Adressbezug im MSSQL-Fehlerprotokoll strikt an INT UNSIGNED an und ergänzt den RESTRICT-Fremdschlüssel. Überlauf/ungültige Altverweise stoppen die Migration ohne Abschneiden oder Diagnoseänderung; NULL bleibt erhalten. Grenzwert-/SQL-Modus-/Fehlerfälle und echte Parallelzugriffe sind geprüft. Lokal ausgeführt, Wiederholung ohne weitere Migration.

Die lesende Inventur weist jetzt für alle 13 erfassten lokalen Adressspalten eine Bindung aus. Das schließt die bisherige bekannte Spaltenliste ab, nicht beliebige JSON-Verweise oder den ungeprüften Produktionsbestand. Keine externe Synchronisation oder Produktivbereitstellung. Hinweise zu Abbruch, SQL-Modus und Rückbau im Changelog.

### 23.09.2026 – Adressreferenzen in Karten- und Import-JSON geprüft

Adresskarten speichern Texte und Koordinaten ohne lebenden Adress-ID-Bezug. Neuer Regressionstest bestätigt Normalisierung ohne eingeschleuste lokale IDs und unveränderte Wiederherstellung aus JSON. Gespeicherte Shippingnet-Entscheidungen werden vor Anwendung gegen Quelle und aktuellen Stammdatenstand geprüft: geänderte/verschobene Zieladressen führen zum Abbruch ohne Mapping-/Berichtsänderung; fehlende Ziele werden bei Planung abgewiesen. Karten-, Entscheidungs- und Queue-Regressionen bestanden, ausschließlich synthetisch und ohne externe Aufrufe.

Kein Laufzeitcode/Schema geändert. Prüfung auf diese konkreten JSON-Pfade begrenzt; weitere Metadaten und Integrations-/Job-Mandantentrennung sind damit nicht vollständig abgenommen. Details im Changelog.

### 23.09.2026 – Lead-Planung, Abschluss und Verlauf

- Manueller Mandanteneditor erweitert; bisherige Beschränkung auf Anfrage/Offen für `tenant_manual` entfällt. Integrations-/Altquellen bleiben geschützt.
- Schreibrecht bleibt konfigurierbar im vorhandenen Bereichssystem; Personenprüfung innerhalb derselben serialisierbaren Transaktion. Status, Abschlussdatum, Kontaktauswahl und Verlauf gehen gemeinsam mit Audit zurück, wenn Speichern fehlschlägt.
- Abschlusszeit bleibt bei weiterer Bearbeitung erhalten, Wiederöffnung entfernt sie. Ungültige Planungsdaten und Kontakte anderer Unternehmen abgewiesen.
- Bestehendes Lead-Schema erforderlich, keine Migration dieses Pakets. Lokale Teilabnahme erfolgreich; Gesamtmodul/Integration/Deployment offen, siehe `lead-endabnahme-mandantenfaehigkeit.md`.


### 23.09.2026: Design- und Menüverwaltung

Design-Musterseite, Designbearbeitung und neue Menüverwaltung verwenden explizite Mandanten-/Profilkontexte. SYSADMIN ist administrative Instanz ohne eigene Mitgliedschaft; delegierte Designrechte bleiben bestehen, Menüänderungen sind SYSADMIN vorbehalten. Neue Menükataloge dienen als gemeinsame Quelle; Präferenzen verändern nur Bezeichnung, Untergruppe, Reihenfolge und Sichtbarkeit vorhandener Einträge. Migrationen 344/345; keine Erweiterung operativer Datenrechte. Designvorschauen und Menüs sind gekoppelt, Arbeitsmandant bleibt unverändert. Betriebsgrenzen und Freischaltung: `_manual/35-mandantenverwaltung-produktiv.md`.

### 23.09.2026 – PDF/Freigabe/Archiv/PDF-Kundenversand

Durchgängiger Standardweg lokal aktiv. Neuer persistierter Freigabedokumentbezug und Versandversuch erfordern Migration `036_local_tenant_offer_delivery.sql`. PDF-Datenänderungen während Rendern führen zu Konflikt; Freigabe und Archivbindung sind atomar, externe Mailannahme benötigt dauerhaften getrennten Versandstatus. Ungeklärte Versuche sperren erneute Übergabe. Bei unbekanntem Commit-Ergebnis werden möglicherweise referenzierte Dateien erhalten. Routenrechte/CSRF/Arbeitsmandant und individuelle Aktionsrechte bleiben kumulativ. Verbleibende PDF-Spezialfälle und andere Versandarten werden nicht automatisch freigegeben. Prüfnachweise und Betriebsgrenzen: `angebot-operative-abnahme.md`.


### Ausschreibungen – Nachweisstand 23.09.2026

Lokales Register und manuelle Anlage/Basisbearbeitung jetzt mandantenbezogen mit Browser-/MariaDB-Nachweis. Firmen/Ansprechpartner bleiben gemeinsam. Alte Dokument-, Portal-, öffentliche Link-, Versand- und Reminderwege sind im Pilot gesperrt; vollständige Fachabnahme bleibt offen. Migration lokal 038; keine Produktionsbereitstellung. Verbindliche Teilabnahme und Restumfang: [Ausschreibungen-Endabnahme](ausschreibungen-endabnahme-mandantenfaehigkeit.md).


Ausschreibungsdokumente, Ergänzung 23.09.2026: Liste/Einzelupload/Download lokal geprüft und freigegeben, eigenes `tenders.documents`-Recht, lokale Migration 039 und privater Dateispeicher mit Uploadbelegen. ZIP-Gruppen, Löschen, Versionierung und Antwortanhänge weiter offen. Details im Ausschreibungs-Abnahmenachweis.


Ausschreibungen, ZIP-Ergänzung 23.09.2026: Gruppen-Download nun lokal mandantenbezogen nachgewiesen; gemeinsame Dateiprüfung, bestehende Dokumentleserechte, Grenzen 100 Dateien/32 MiB, temporäre Archive. Keine Migration; PHP-ZIP erforderlich. Der zuvor offene ZIP-Punkt ist damit für den lokalen Pilot erledigt.


Ausschreibungen, Ergänzung 23.09.2026: nachvollziehbares Entfernen ungenutzter neuer Dokumente lokal umgesetzt (Migration 040). Dateien/Belege bleiben erhalten; entfernte Einträge sind aus Liste, Einzel- und ZIP-Download ausgeschlossen. Verknüpfte sowie Ergebnis-/Archivstände geschützt; Altbestände, Wiederherstellungsoberfläche und physische Bereinigung weiterhin offen.


Ausschreibungen, Versionierung 23.09.2026: lineare Dokumentfolge lokal umgesetzt (Migration 041), unveränderliche Vorversionen und feste Gruppe; nur jüngster ungenutzter Stand fortschreibbar. Rechte, Replay, Konflikte, Dateierhalt und Rollback nachgewiesen. Fachlich verwendete sowie geschützte Stände und Altbestände bleiben ausgeschlossen.


Ausschreibungen, Preisabfrage-Entwürfe 23.09.2026: interne Benutzerempfänger, exakte Dokumentstände und transaktionale Anlage lokal nachgewiesen (Migration 042). Kein Versand/Linkfreigabe; Bearbeitung/Storno, Antworten und Anhänge weiter offen. Rechte bleiben konfigurierbar, keine festen Rollenzuweisungen.


Preisabfrage-Entwürfe, Ergänzung 23.09.2026: Bearbeiten/Storno lokal geprüft (Migration 043), aktueller Empfänger-/Dokumentzugriff, signierte Version und atomare Änderungshistorie. Versand-/Antwortaktivität geschützt; Storno erhält Verknüpfungen. Wiedereröffnung, Versand/Antworten und Historienoberfläche bleiben offen.


Preisabfragen, interne Bearbeitung 23.09.2026: Bereitstellung ohne Zustellung und Textantwort des zugeordneten Empfängers lokal nachgewiesen. Aktuelle Mandanten-/Dokumentrechte, Gesprächsversion, Replay und Audit-Rollback geprüft. Keine neue Migration. Benachrichtigung, Anhänge, Ergebnisübernahme und Abschluss/Widerruf bleiben offen.


Preisabfragen, Ergebnisübernahme 23.09.2026: konkrete Empfängerantwort lokal als Ergebnis übernehmbar; signierter Gesprächsstand, aktuelle Schreibrechte, atomare Ergebnis-/Bearbeiter-/Zeitpunktzuordnung und Abschluss für weitere Antworten. Lesender Verlauf bleibt erhalten. Keine neue Migration; keine automatische Kalkulationsübernahme. Antwortanhänge, Versand und Wiedereröffnung weiterhin offen.


Preisabfragen, Antwortanhänge 23.09.2026: `TenantTenderRequests`, `TenantTenderDocuments`, Request-Controller und Antwortansicht um feste Dokumentstände ergänzt. Antwort/Links/Audit atomar; verwendete Dateien gegen Entfernen/Versionierung geschützt. Ergebnisübernahme prüft Rechte und Datei erneut. Backup erweitert sich um `tenant_tender_reply_documents`; lokale Migration `044_local_tenant_tender_reply_documents.sql`. MariaDB- und Browsernachweise bestanden. Kein direkter Antwort-Upload oder Produktivrollout.


Preisabfragen, direkter Antwort-Upload 23.09.2026: `TenderReplyUploads` prüft PHP-Uploadstruktur und vollständige Übertragung. `TenantTenderDocuments` unterstützt Dateianlage innerhalb der Antworttransaktion; `TenantTenderRequests` bindet Upload-Prüfsummen an Replay und bereinigt zurückgerollte Dateien. Controller und View bieten Multipart-Upload unter bestehenden Rechten. Größen-/Anzahlgrenzen, ungültige zweite Datei, Auditfehler, Replay, Download und Ergebnisübernahme lokal geprüft. PHP-Uploadgrenzen im Betriebshandbuch dokumentiert; keine neue Migration und keine Produktionsänderung.


Preisabfragen, persönlicher Posteingang 23.09.2026: neuer `TenantTenderInbox`, benannter Controller und View; deklarative GET-Route `/system/tenders/inbox` mit `tenders.view` und Mandantenfreigabe. Einstieg an Ausschreibungsübersicht und Preisabfrageseite. Aktuelle Empfänger-/Mandanten-/Leserechte gelten auch für Suche, Zählung und Pagination; Unterhaltung behält eigene Schreib-/Dokumentprüfung. Datenbank-/Browserregression ergänzt. Keine Schemaänderung, Benachrichtigung oder Produktivbereitstellung.


Preisabfragen, Ereignishistorie 23.09.2026: neuer `TenantTenderRequestHistory`, benannter Controller und View; deklarative GET-Route mit `tenders.view` und Mandantenfreigabe. Einstieg in der Preisabfrageliste auch für Entwürfe/Stornos. Aktueller Lesefilter gilt für Metadaten, Ereignisse und Zählung. Rohpayloads werden nicht projiziert; bestehende Antwort-/Dokumentrechte bleiben erhalten. Datenbank-/Browserregression ergänzt, keine Schema- oder Produktionsänderung.


Preisabfragen, Schreibtisch-Hinweise 23.09.2026: `TenantTenderInbox::attention()` ergänzt gefilterte Projektion offener eigener Anfragen ohne Empfängerantwort. `WorkspaceController` integriert sie nur im lokalen Pilot und mit Modul-/Arbeitsbereichsprüfung; `workspace.js` zeigt separate Gruppe mit tatsächlichem Fristdatum und direktem Gesprächslink. Keine neue Anheft-Art, kein Versand/Job, keine Migration. Rechteentzug, Antwortübergang, Begrenzung, Fehlerbehandlung und responsive Darstellung geprüft; keine Produktivbereitstellung.


Preisabfragen, Ergebnishinweise 23.09.2026: `TenantTenderInbox` erweitert um Ansicht `review` anhand des Erstellers im Anlagebeleg und vorhandener Empfängerantwort. Schreibtischprojektion liefert unterscheidbare Hinweisarten, `workspace.js` zeigt separate Gruppen. Posteingangsview bietet vollständige Such-/Seitenansicht. Bestehende Ergebnisberechtigungen bleiben unverändert. Rechte, Zuordnungen, mehrere Antworten und Abschlussübergang geprüft; keine Migration oder Produktivbereitstellung.


Preisabfragen, Rückzug 24.09.2026: `TenantTenderRequests::withdraw()` mit Gesprächsversion, Replay und atomarer Begründung; bestehender Request-Controller koordiniert signierten POST. Unterhaltung zeigt lesenden Abschlussgrund, Historie kennt Rückzugsereignis und Posteingang den Empfängerfilter `withdrawn`. Bestehende offene Filter entfernen Arbeitshinweise automatisch. Regressionen für Rechte, Konflikte, Rollback, Dateierhalt und gesperrte Folgeaktionen ergänzt. Keine Migration oder Produktivbereitstellung.


Preisabfragen, Mehrbenutzer-Abnahme 24.09.2026: neuer Browserregressionstest und geschützte temporäre Actor-Fixture. Normale globale Modulrechte und gezielte Mandantenrechte ersetzen im Test den bisherigen Administratorzugriff. Bereinigungsreihenfolge berücksichtigt Scope-Fremdschlüssel. Kein Anwendungscode-/Schemawechsel; normale Sitzungen, Rechtewiderruf und getrennte Akteure bis zum Ergebnisabschluss erfolgreich geprüft.


Ausschreibungen, Freigabevorprüfung 24.09.2026: neuer `TenantTenderApprovalReadiness`, benannter Controller und View; ausdrückliche GET-Route `approval-check` und Einstieg in Detailansicht. Nutzt verifizierte Dokument-Snapshots und kontrolliert Anfrageabschluss einschließlich Ergebnisnachricht. Rein lesend; keine Mail-/Legacy-Freigabewege geöffnet. Datenbank-/Browserregression ergänzt. Keine Migration, automatische Prüferregel oder Produktivfreigabe.


### 24.09.2026 – Freigaberegel am Angebot / an der Ausschreibung

Regel **1 von X** / **X von X** wird je Vorgang und Runde gewählt, nicht zentral je Mandant. Angebotsfunktion bestätigt und Beschriftung vereinheitlicht. Neue mandantenbezogene Ausschreibungsrunden und Benutzerentscheidungen (`tenant_tender_approvals`, `tenant_tender_approval_decisions`, lokale Migration `046_local_tenant_tender_approvals.sql`) mit Dokumentmanifest, Integritäts-/Rechteprüfung, Formularbindung, atomarer Speicherung und geschütztem Bearbeitungsstand. Scope `tenders.approval` Stufe 3 ausdrücklich administrierbar, keine pauschalen Rollenzuweisungen. Controller/View unter `app/`, deklarative GET-/POST-Route `/system/tenders/approval-workflow`; keine neue Fachlogik im Monolithen.

Nach Ablehnung neue Bearbeitung/Runde möglich, nach Zustimmung weiterhin gesperrter interner Stand ohne Abgabe. MariaDB-, Angebotsworkflow-, Routen- und lokale Browserregressionen erfolgreich. Produktivmigration, Benachrichtigung und externe Abgabe bleiben gesondert offen. Details: `_docs/ausschreibungen-endabnahme-mandantenfaehigkeit.md` und `_manual/29-lokaler-testserver.md`.


24.09.2026 – Freigaberunden sind unter Ausschreibung → Freigabe lesend nachvollziehbar: Regel, Ergebnis, Prüfer, Begründungen und Zeitpunkte, zehn Runden je Seite. Eigener `TenantTenderApprovalHistory` mit aktuellen Mandanten-/Dokumentleserechten; keine internen Anfragekennungen oder Dokumentmanifeste in der Ausgabe. Frühere Runden nach erneuter Vorlage bleiben sichtbar. MariaDB- und Mehrbenutzer-Browsernachweise; keine Migration, Rechteausweitung oder Produktivbereitstellung.


24.09.2026 – „Meine Freigaben“: persönliche offene Ausschreibungsentscheidungen unter `/system/tenders/approvals`, mit mandantenbezogener Suche/Zählung und 25 Treffern je Seite. `TenantTenderApprovalInbox` prüft aktuelle Ausschreibungs-, Dokument- und Freigaberechte direkt in den Abfragen. Nur neueste offene Runde und eigene offene Entscheidung; keine technischen Schlüssel oder Dokumentmetadaten. Lokale MariaDB-/Mehrbenutzer-Browsernachweise, keine Migration, automatische Rollenvergabe oder externe Zustellung.


24.09.2026 – Offene persönliche Ausschreibungsfreigaben im Schreibtisch: bis zu 20 Hinweise aus derselben mandanten- und rechtegeprüften Abfrage wie „Meine Freigaben“. Eigene Anzeigegruppe, tatsächliche Einreichfrist und direkter Prüfzugang; abgeschlossene Entscheidungen/Rechteentzug werden beim nächsten Abruf berücksichtigt. Datenbank-, API-Mehrbenutzer- und responsive Frontendregression ergänzt. Keine Migration, automatische Rollenvergabe oder Zustellung.


25.09.2026 – Freigegebenes Ausschreibungspaket: aktuelle genehmigte Runde explizit im Downloadlink, erneute Rechte-/Mandanten-/Manifest-/Integritätsprüfung, gemeinsame Transaktion mit bestehender ZIP-Erstellung. Ausgabe ausschließlich finale Dokumente; keine internen Entscheidungsdaten, Statusänderung oder Zustellung. Bestehende Dokumentleserechte und ZIP-Grenzen bleiben maßgeblich. Datenbank- und Mehrbenutzer-HTTP-Nachweise ergänzt; keine Migration oder Produktivbereitstellung.

28.09.2026 – Ausschreibungsabgabe ergänzt `tenant_tender_submissions`, Scope `tenders.submission`, Formular/Anzeige in der Freigabeoberfläche und den Fachstatus `submitted`. Auswirkungen: Migration und explizite Rechtevergabe vor Aktivierung; Backups müssen den Nachweis enthalten. Externe Übertragung bleibt außerhalb dieses Ablaufs. Fehlbuchungen besitzen noch keinen produktiv freigegebenen Stornoablauf. Mandanten-, Runden-, Arbeitsbereichs-, Dokument- und Wiederholungsgrenzen lokal geprüft.

28.09.2026 – Ausschreibungsergebnis ergänzt `tenant_tender_results`, Scope `tenders.result` und den Abschluss `won`/`lost` nach dokumentierter Abgabe. Auswirkungen: lokale Migration 048, ausdrückliche Rechtevergabe und Aufnahme der Ergebnistabelle in Backup/Restore. Der Abschluss sperrt weitere fachliche Schreibwege, hält Freigabe-/Abgabeunterlagen lesbar und entfernt `won`/`lost` aus der manuellen Statusauswahl des Mandanteneditors. Korrektur/Widerruf bleiben eigener offener Fachablauf. Datenbank-, Routen-, Mehrbenutzer- und responsive Browserprüfung bestanden; keine Produktivbereitstellung.

28.09.2026 – Korrektur/Widerruf ergänzt zwei append-only Rücknahmetabellen und getrennte Scopes für Ergebnis- beziehungsweise Abgabekorrektur. Migration 049 ersetzt die Einmal-Eindeutigkeit von Abgabe/Ergebnis durch normale Fremdschlüsselindizes; aktive Einmaligkeit wird über Status, gesperrte Ausschreibungszeile und nicht zurückgenommenen Nachweis durchgesetzt. Auswirkungen: Migration zwingend vor Codeaktivierung, neue Tabellen und alle historischen Belege in Backup/Restore, Rechte ausdrücklich vergeben. Oberfläche zeigt Pflichtgründe und Korrekturverlauf. Falsche Buchungen werden nicht gelöscht. Datenbank-/Browserprüfung bestanden; keine Produktivbereitstellung.

28.09.2026 – Abschlussarchive für Ausschreibungen ergänzt: lokale Migration `050_local_tenant_tender_archives.sql`, neuer Scope `tenders.archive`, Service/Controller und Downloadroute. Auswirkungen: Dateibestand unter `storage/tender_archives` wird betriebskritisch und muss konsistent mit `tenant_tender_archives` gesichert und wiederhergestellt werden. Archive sind je Ergebnis einmalig, prüfsummengeschützt und bleiben nach einer Ergebniskorrektur erhalten. Erstellung erfordert ausdrückliche Stufe 3; Lesen folgt vorhandenen Ausschreibungs-/Dokumentrechten. Keine automatische Rechtevergabe, externe Zustellung oder Produktivbereitstellung. MariaDB-, Routen- und Mehrbenutzer-Browsernachweis bestanden.

28.09.2026 – Ausschreibungen per Mandantenmail einreichen: lokale Migration `051_local_tenant_tender_deliveries.sql`, Scopes `tenders.delivery` und `tenders.delivery.reconcile`, benannter Controller/Service/View und deklarative GET-/POST-Route. Auswirkungen: Mandanten-Mailkonfiguration ist zwingend; es gibt keinen globalen Fallback. Versandprotokoll wird vor Transport dauerhaft, bestätigte Annahme mit Abgabenachweis atomar abgeschlossen. Ungewisse Ergebnisse blockieren Wiederholungen bis zur begründeten Klärung. `tenant_tender_deliveries` in Backup/Restore und Betriebsüberwachung aufnehmen. Keine automatische Rechtevergabe, reale Testmail, Portalübertragung oder Produktivbereitstellung.

28.09.2026 – Widerrufbare Ausschreibungs-Kundenlinks: lokale Migration `052_local_tenant_tender_public_links.sql`, Scope `tenders.public_link`, Verwaltung unter `/system/tenders/public-links` und öffentliche Routen `/tender/package`, `POST /tender/package-access` sowie `/tender/package-download`. Auswirkungen: neue betriebskritische Tabellen für Link-/Zugriffsnachweise und neue unveränderliche Dateien unter `storage/tender_public_packages`; Datenbank und Dateien gemeinsam sichern. Tokens nur einmal anzeigen und nie protokollieren. Das URL-Fragment hält sie aus Request-/Proxylogs; POST-Austausch erteilt eine 30 Minuten gültige Sessionfreigabe, der Download enthält nur die Link-ID. Mandanten-Domain, aktueller Freigabebeleg, Ablauf und Widerruf werden bei jedem Zugriff geprüft; ungültige Varianten antworten neutral. Öffentliche Seiten benötigen `no-store`, `no-referrer` und Suchmaschinenausschluss. Keine automatische Rechtevergabe, Produktivbereitstellung oder Aktivierung der Legacy-Ergebnislinks.

28.09.2026 – Angebotsversand klären: Migration `053_local_tenant_offer_delivery_reconciliation.sql` erweitert das dauerhafte Versandprotokoll und ergänzt den separat administrierbaren Scope `offers.delivery.reconcile`. Ein ungeklärter Versuch bleibt bis zu einer begründeten externen Prüfung gesperrt. Bestätigter Fehlschlag erlaubt einen neuen manuellen Versuch; bestätigter Versand erzeugt ohne erneutes externes I/O einen unveränderlichen Versandarchivstand und setzt `sent`. Auswirkungen: Migration vor Codeaktivierung, ausdrückliche Rechtevergabe, Aufnahme der Klärungsfelder in Backup/Restore und Überwachung alter `sending`-/`uncertain`-Zeilen. Keine automatische Freigabe oder Produktivbereitstellung.
28.09.2026 – Sichere Angebots-Kundenlinks: lokale Migration `054_local_tenant_offer_customer_links.sql`, benannter Service/Controller, Verwaltung über die bestehende Adresse `/system/offers/send-link-mail` und öffentlicher Fragment-/Sitzungsablauf unter `/angebot`. Auswirkungen: neue betriebskritische Tabellen `tenant_offer_customer_links` und `tenant_offer_customer_link_accesses` sowie unveränderliche Dateien unter `storage/offer_public_documents`; Datenbank, Angebotsarchiv und Linkkopien konsistent sichern. Anlage benötigt `offers.mail`, `action.offers.link.send`, aktiven Arbeitsmandanten, Objektzugriff und einen unveränderten genehmigten PDF-Stand. Das Token wird einmal angezeigt, nur gehasht gespeichert und aus Request-/Proxylogs herausgehalten; Domain, Ablauf, Widerruf, Dateigröße und SHA-256 werden bei jedem Zugriff geprüft. Bestehende Klartext-Tokens werden nicht übernommen. Öffentliche Kundenrückmeldungen bleiben offen. MariaDB-, Routen- und echte Browserprüfung einschließlich anonymem PDF, Widerruf sowie 1440/390 Pixel bestanden; keine Produktivbereitstellung.

28.09.2026 – Angebots-Kundenlink per Mandantenmail: lokale Migration `055_local_tenant_offer_customer_link_deliveries.sql`, `TenantOfferPublicLinkDelivery` und deklarative POST-Routen `send-link-mail/deliver` sowie `/reconcile`. Der Versand ist nur bei der einmaligen Tokenanzeige möglich, bindet den festen Linkempfänger und verwendet ausschließlich `tenant_mail_settings` des aktiven Mandanten. Der Versuch wird vor externem I/O dauerhaft gespeichert; pro Link gibt es höchstens einen Versuch. Token und Nachrichtentext werden nicht gespeichert. Ungewisse Ergebnisse werden nie automatisch wiederholt und benötigen zur begründeten Klärung zusätzlich `offers.delivery.reconcile` Stufe 3. Bei bestätigt fehlgeschlagenem Versand ist ein neuer Link nötig. Tabelle, Audit, Angebotsarchiv und Linkdateien gemeinsam sichern; alte `sending`-/`uncertain`-Zeilen überwachen. MariaDB mit isoliertem Transport sowie Routen-/Browserprüfung mit lokaler Echtversandsperre bestanden; keine reale Nachricht oder Produktivbereitstellung.

28.09.2026 – Interner Angebotsversand mandantenbezogen: lokale Migration `056_local_tenant_offer_internal_deliveries.sql`, `TenantOfferInternalDelivery`, benannter Controller/View und deklarative Routen unter `/system/offers/send-internal-mail`. Der freie globale Empfängerweg ist im Mandantenmodus geschlossen. Zulässig sind ausschließlich aktive Mitglieder des aktuellen Mandanten mit gültiger E-Mail-Adresse und aktuellem `action.offers.pdf.open`-Zugriff auf das konkrete Angebot. Der Akteur benötigt `offers.mail`, `action.offers.internal.send`, Mitgliedschaft, Arbeitsbereich und Objektzugriff. Versand verwendet das erneut geprüfte Mandanten-PDF, den Mandanten-Mailtransport und einen authentifizierten Angebotslink; kein globaler Mail-/Microsoft-Fallback und keine globale Benutzerkopie. Versuch, Inhalts-/PDF-Hash und Empfänger werden vor externem I/O gespeichert, Nachrichtentext und PDF-Bytes nicht. Ungewisse Versuche blockieren denselben Empfänger bis zur begründeten Klärung mit `offers.delivery.reconcile` Stufe 3. Tabelle und Workflow-Audit in Backup/Restore und Überwachung aufnehmen. MariaDB-, Routen- und Browserprüfung einschließlich 1440/390 Pixel bestanden; keine reale Nachricht oder Produktivbereitstellung.

28.09.2026 – Automatische Angebotsfreigabebenachrichtigungen mandantenbezogen: Migration `057_local_tenant_offer_approval_notifications.sql` ergänzt dauerhafte Aufträge für „Freigabe angefordert“ und „Freigabe erteilt“. Der Auftrag entsteht atomar mit Freigabe, PDF-Bindung und Audit; Transport folgt nach Commit. Empfänger sind die ausdrücklich gewählten Prüfer beziehungsweise Anforderer und aktuelle Angebots-Außendienstbenutzer. Gleiche Adressen werden dedupliziert. Vor Versand werden aktive Mitgliedschaft, persönliche Ereignispräferenz sowie aktueller Objekt-/Aktionszugriff erneut geprüft. Absender, Reply-To, Archiv-BCC und Transport kommen ausschließlich aus `tenant_mail_settings`; globale Vorlagen, globale Mail-/Microsoft-Fallbacks und fremde Domains werden nicht verwendet. Nachrichtentext wird nicht gespeichert, nur SHA-256. Der CLI-Worker verarbeitet ausschließlich `pending`; `sending`/`uncertain` wird nicht automatisch wiederholt. Mailfehler verändern die fachliche Freigabe nicht. MariaDB-, Altservice-, Routen- und responsive Browserregression bestanden; keine reale Nachricht oder Produktivbereitstellung.

28.09.2026 – Folgeaktionen nach bestätigtem Angebots-PDF-Versand: Migration `058_local_tenant_offer_sent_followups.sql` ergänzt `tenant_offer_sent_notifications` und eine eindeutige Mandantenbindung für Versandnachweise. Der abgeschlossene Lead-Eintrag und die Aufträge für aktuelle Außendienstzuordnungen entstehen atomar mit `sent`, Archiv und Audit; dies gilt auch bei einer späteren Bestätigung eines ungewissen Versuchs. Der Transport der internen Information folgt nach dem Commit ausschließlich über `tenant_mail_settings`. Vorher werden aktive Mitgliedschaft, Zuordnung, `action.offers.view`, persönliche Präferenz `offer_sent` und die bestätigte Zustellung erneut geprüft. Nachrichtentext und PDF werden nicht in der Auftragstabelle gespeichert. Fehler oder ungewisse Ausgänge ändern den Kundenversand nicht; `sending`/`uncertain` werden nicht automatisch wiederholt. MariaDB- und responsive Browserabnahme bestanden; keine reale Nachricht oder Produktivbereitstellung.

28.09.2026 – Historische Angebots-Frachtstände: neuer transaktionaler Prüf-/Reparaturdienst und CLI `tools/recover-offer-freight-snapshots.php`. Auswirkungen: keine automatische Frachtstandänderung. Eindeutige Zellverbindungen und fehlende Zellen/Zeilen entstehen nur aus gespeicherten Angebots- und Matrixwerten. Aktuelle Tarifstammdaten sind ausdrücklich keine Reparaturquelle. Uneindeutige Zuordnungen, Preisabweichungen und beschädigte Referenzen bleiben unverändert und erzeugen maschinenlesbare Prüfcodes. Neue Matrix-Synchronisierungen speichern `tenant_id` unmittelbar. Für den Produktivhost ist der reine Prüflauf zusätzlich als Sysadmin-GET-Seite `/system/system/offer-freight-snapshot-check` verfügbar; sie besitzt keinen Schreibmodus und zeigt nur technische Zählwerte, IDs und Codes. MariaDB-, Oberflächen- und PDF-Regressionen bestanden. Der produktive read-only Gesamtlauf vom 29.09.2026 ergab bei 3.767 Positionen 75 vollständige, 1.922 inaktiv-historische, 1.770 fachlich zu prüfende und 0 exakt reparierbare Positionen. Die 1.794 Befunde verteilen sich auf `ambiguous_saved_zone` 346, `conflicting_line_link` 237, `missing_matrix_snapshot` 24, `missing_saved_zone` 1.132 und `tariff_snapshot_mismatch` 55. Es wurde kein Schreibmodus gestartet.

29.09.2026 – Angebots-Eigentum produktiv migriert: Migration `355_offer_tenant_ownership.sql` wurde wegen des unvollständigen historischen Migrationsprotokolls einzeln ausgeführt und mit SHA-256 als Batch 2 erfasst. 584 Angebote und 65 Frachtmatrizen gehören vollständig Wenzel; Nullwerte und Abweichungen sind 0. Fremdschlüssel erzwingen den Angebotsmandanten und die identische Matrix-/Angebotszuordnung. Anlage, Kopie und Versionierung erhalten die Zuordnung auch vor vollständiger Umschaltung. Gemeinsame Unternehmen, Ansprechpartner, Adressen und Beziehungen bleiben unverändert. Lokale MariaDB-/Schreibpfadregressionen und produktive Strukturprüfung bestanden. Der fachliche read-only Frachtstandlauf wurde durchgeführt; kein Frachtstand-Schreiblauf wurde gestartet.
