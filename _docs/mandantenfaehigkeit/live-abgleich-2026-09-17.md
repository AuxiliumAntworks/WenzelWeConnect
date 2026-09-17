# Mandantenfähigkeit – Live-Abgleich vom 17.09.2026

## Umfang und Beleggrenzen

Lesender Abgleich über die geöffnete phpMyAdmin-Sitzung für `wenzel_db` sowie über den konfigurierten Deployment-FTP-Zugang. Erhoben wurden Schemametadaten, Einstellungsschlüsselnamen, Migrationsprotokoll und aggregierte Dateibestände. Keine fachlichen Datensätze oder Einstellungswerte in diese Dokumentation übernommen. Keine Migration, Datenbereinigung, Cronausführung oder Serveränderung durchgeführt.

Die Datenbankbefunde unten sind das Ergebnisprotokoll der angezeigten Metadatenabfragen. Der vollständige maschinenlesbare Schemaabzug konnte nicht dauerhaft gesichert werden: Der Ergebnisdownload wurde vom Browser blockiert, anschließend stand der flüchtige Auswertungskontext nicht mehr zur Verfügung. Vor einer Migration ist deshalb ein reproduzierbarer Strukturbeleg einschließlich Spalten, Indizes und Constraints erneut zu sichern. Die aggregierte [FTP-Erhebung](dateibestand-2026-09-17.json) liegt dagegen als Datei vor. Die spätere Browseranbindung war gestört; die Plesk-Cronprüfung bleibt offen.

**Nachtrag:** Der [erneute Strukturabzug und Offline-Migrationsabgleich](schema-baseline-und-migrationsabgleich.md) hat die Kernmetadaten inzwischen dauerhaft gesichert. Die obige Beschreibung betrifft den ersten Exportversuch. Vollständige DDL-Definitionen und Wirkungsnachweise bleiben offen.

## Datenbankbestand

| Erhebung | Ergebnis |
| --- | --- |
| Tabellen | 222; alle 204 statisch inventarisierten Namen vorhanden, 18 zusätzliche Tabellen |
| Spalten | 3.102 |
| Indizes | 801 unterschiedliche Kombinationen aus Tabelle und Indexname; 1.154 Indexspalten |
| Fremdschlüssel | 122 unterschiedliche Constraints; 123 Spaltenzuordnungen |
| Einstellungsschlüssel | 415: 335 in `offer_settings`, 80 in `design_settings`; keine Werte übernommen |
| Protokollierte Migrationen | 4; im lokalen Verzeichnis liegen 342 SQL-Migrationsdateien |

Die 236 statischen Einstellungsschlüssel/-präfixe und die 415 gespeicherten Schlüsselnamen sind unterschiedliche Messgrößen. Ihre Differenz ist kein Nachweis verwaister Einstellungen. Dynamische Familien und JSON-Unterstrukturen benötigen eine fachliche Zuordnung.

In den geprüften Wurzeltabellen `customers`, `leads`, `offers`, `tenders`, `user_roles`, `offer_settings` und `outlook_addin_transfers` wurde keine Spalte mit `tenant`/`mandant` im Namen festgestellt. Das ersetzt keine Prüfung aller Zugriffsregeln. `offer_freight_matrices.tenant_id` ist nullable und erschien ohne Indexkennzeichnung; die vorhandene Spalte ist kein Nachweis einer durchgängigen Mandantentrennung.

### Zusätzliche Tabellen und Zuordnung

Die folgende Ergänzung gehört zur [Bestandsmatrix](../mandantenfaehigkeit-bestandsmatrix.md). G/M/F haben dieselbe Bedeutung wie dort. Die operativen Bestandsinhalte bleiben Wenzel; weder Anbieterwahl noch Tabellenname begründen eine fremde Mandantenzuordnung.

| Zusätzliche Tabelle | Zielumfang | Bereich / erforderliche Behandlung |
| --- | --- | --- |
| `outlook_addin_transfers` | M | D04/D15: Übergabedaten der Outlook-Anbindung M; Token und Nutzdaten an Benutzer, Vorgang und Firma binden. Erzeuger, Empfänger und Bereinigung im Add-in gesondert belegen. |
| `wenzel_area_department_leads` | M | D13/D14: Bestehende Organisations-/Kontaktzuordnung M (Wenzel); fachliche Verwendung vor Übernahme prüfen. Ein leerer Bestand ist kein Löschauftrag. |
| `wenzel_area_department_lead_scopes` | M | D13/D14: Bestehende Organisations-/Kontaktzuordnung M (Wenzel); fachliche Verwendung vor Übernahme prüfen. Ein leerer Bestand ist kein Löschauftrag. |
| `wenzel_contact_area_assignments` | M | D13/D14: Bestehende Organisations-/Kontaktzuordnung M (Wenzel); fachliche Verwendung vor Übernahme prüfen. Ein leerer Bestand ist kein Löschauftrag. |
| `zz_cleanup_20260916_address0_bmd_uid_import_rows` | G (Betrieb) + M (Inhalt) | D19/A22: Sicherungs-/Bereinigungskopie; nur Betriebsadministration. Operative Historie Wenzel, keine allgemeine Stammdatenfreigabe. Zweck, Aufbewahrung und Wiederherstellungsbedarf noch bestätigen. |
| `zz_cleanup_20260916_company_import_rows` | G (Betrieb) + M (Inhalt) | D19/A22: Sicherungs-/Bereinigungskopie; nur Betriebsadministration. Operative Historie Wenzel, keine allgemeine Stammdatenfreigabe. Zweck, Aufbewahrung und Wiederherstellungsbedarf noch bestätigen. |
| `zz_cleanup_20260916_customers` | G (Betrieb) + M (Inhalt) | D19/A22: Sicherungs-/Bereinigungskopie; nur Betriebsadministration. Operative Historie Wenzel, keine allgemeine Stammdatenfreigabe. Zweck, Aufbewahrung und Wiederherstellungsbedarf noch bestätigen. |
| `zz_cleanup_20260916_customer_external_ids` | G (Betrieb) + M (Inhalt) | D19/A22: Sicherungs-/Bereinigungskopie; nur Betriebsadministration. Operative Historie Wenzel, keine allgemeine Stammdatenfreigabe. Zweck, Aufbewahrung und Wiederherstellungsbedarf noch bestätigen. |
| `zz_cleanup_20260916_customer_reconciliation_rows` | G (Betrieb) + M (Inhalt) | D19/A22: Sicherungs-/Bereinigungskopie; nur Betriebsadministration. Operative Historie Wenzel, keine allgemeine Stammdatenfreigabe. Zweck, Aufbewahrung und Wiederherstellungsbedarf noch bestätigen. |
| `zz_cleanup_20260916_customer_system_numbers` | G (Betrieb) + M (Inhalt) | D19/A22: Sicherungs-/Bereinigungskopie; nur Betriebsadministration. Operative Historie Wenzel, keine allgemeine Stammdatenfreigabe. Zweck, Aufbewahrung und Wiederherstellungsbedarf noch bestätigen. |
| `zz_cleanup_20260916_customer_vat_checks` | G (Betrieb) + M (Inhalt) | D19/A22: Sicherungs-/Bereinigungskopie; nur Betriebsadministration. Operative Historie Wenzel, keine allgemeine Stammdatenfreigabe. Zweck, Aufbewahrung und Wiederherstellungsbedarf noch bestätigen. |
| `zz_cleanup_20260916_monthly_vat_check_rows` | G (Betrieb) + M (Inhalt) | D19/A22: Sicherungs-/Bereinigungskopie; nur Betriebsadministration. Operative Historie Wenzel, keine allgemeine Stammdatenfreigabe. Zweck, Aufbewahrung und Wiederherstellungsbedarf noch bestätigen. |
| `zz_cleanup_20260916_monthly_vat_check_runs` | G (Betrieb) + M (Inhalt) | D19/A22: Sicherungs-/Bereinigungskopie; nur Betriebsadministration. Operative Historie Wenzel, keine allgemeine Stammdatenfreigabe. Zweck, Aufbewahrung und Wiederherstellungsbedarf noch bestätigen. |
| `zz_cleanup_20260916_mssql_address_completions` | G (Betrieb) + M (Inhalt) | D19/A22: Sicherungs-/Bereinigungskopie; nur Betriebsadministration. Operative Historie Wenzel, keine allgemeine Stammdatenfreigabe. Zweck, Aufbewahrung und Wiederherstellungsbedarf noch bestätigen. |
| `zz_cleanup_20260916_mssql_address_number_errors` | G (Betrieb) + M (Inhalt) | D19/A22: Sicherungs-/Bereinigungskopie; nur Betriebsadministration. Operative Historie Wenzel, keine allgemeine Stammdatenfreigabe. Zweck, Aufbewahrung und Wiederherstellungsbedarf noch bestätigen. |
| `zz_cleanup_20260916_revenue_facts` | G (Betrieb) + M (Inhalt) | D19/A22: Sicherungs-/Bereinigungskopie; nur Betriebsadministration. Operative Historie Wenzel, keine allgemeine Stammdatenfreigabe. Zweck, Aufbewahrung und Wiederherstellungsbedarf noch bestätigen. |
| `zz_cleanup_20260916_shippingnet_company_import_rows` | G (Betrieb) + M (Inhalt) | D19/A22: Sicherungs-/Bereinigungskopie; nur Betriebsadministration. Operative Historie Wenzel, keine allgemeine Stammdatenfreigabe. Zweck, Aufbewahrung und Wiederherstellungsbedarf noch bestätigen. |
| `zz_cleanup_20260916_shippingnet_orgunit_state` | G (Betrieb) + M (Inhalt) | D19/A22: Sicherungs-/Bereinigungskopie; nur Betriebsadministration. Operative Historie Wenzel, keine allgemeine Stammdatenfreigabe. Zweck, Aufbewahrung und Wiederherstellungsbedarf noch bestätigen. |

### Migrationsprotokoll und Größen

Im Protokoll stehen ausschließlich `001_core.sql`, `002_customers.sql`, `102_user_invitation_mail.sql` und `129_public_lead_requests.sql`, jeweils Batch 1 und Ausführungszeit `2026-07-29 12:44:33`. Die vier gespeicherten Prüfsummen stimmten mit den lokalen Dateien überein. Die übrigen 338 lokalen Dateien sind damit **nicht als fehlende Schemaänderungen nachgewiesen**: Laufzeit-DDL, manuelle Änderungen und nachträgliche Protokollierung können den Unterschied erklären.

**Vorbedingung für A07:** Ist-Schema gegen die Wirkungen jeder Migration abgleichen; bereits erfüllte, teilweise erfüllte und noch fehlende Änderungen getrennt nachweisen. Kein pauschales Nachlaufenlassen und kein pauschales Eintragen als erledigt.

`change_logs` meldete 18.036.555.776 Byte Daten und 300.859.392 Byte Indizes (zusammen etwa 17,08 GiB). `audit_logs` meldete zusammen 523.714.560 Byte (etwa 499,45 MiB). Diese Metadaten dienen der Speicher-/Sperrplanung und sind keine exakten Nutzdatenmengen. Änderungen dieser Tabellen benötigen einen Probelauf mit Platzbedarf, Laufzeit und konkurrierenden Schreibzugriffen; keine automatische Löschung.

`information_schema.TABLES.TABLE_ROWS` liefert bei InnoDB Schätzungen. Abweichende Anzeigen in phpMyAdmin sind daher kein Beweis für verlorene oder verwaiste Daten. Exakte Referenzsummen und Integritätsprüfungen bleiben offen.

## Dateien und ausgelieferter Code

Rekursive FTP-Verzeichnisinventur der nachstehenden Familien, abgeschlossen ohne gemeldete Lesefehler. Keine Dokumentinhalte oder einzelnen Kundendateinamen übernommen. Die Verzeichnisansicht beweist weder effektive Webserverrechte noch das Fehlen serverseitiger Symlinks außerhalb der FTP-Sicht.

| Speicherort | Dateien | Byte | Einordnung |
| --- | ---: | ---: | --- |
| `storage/offer_pdf_archive` | 945 | 525042352 | M bzw. gemäß Bestandsmatrix aufteilen; operative Historie Wenzel, F nur ausdrücklich |
| `storage/customer_document_templates` | 3 | 2155212 | M bzw. gemäß Bestandsmatrix aufteilen; operative Historie Wenzel, F nur ausdrücklich |
| `storage/shippingnet-companies-queue` | 463 | 43443682 | M bzw. gemäß Bestandsmatrix aufteilen; operative Historie Wenzel, F nur ausdrücklich |
| `storage/customer_documents` | 14 | 25061858 | M bzw. gemäß Bestandsmatrix aufteilen; operative Historie Wenzel, F nur ausdrücklich |
| `storage/improvement_suggestions` | 24 | 32926680 | M bzw. gemäß Bestandsmatrix aufteilen; operative Historie Wenzel, F nur ausdrücklich |
| `storage/lead_documents` | 51 | 29190841 | M bzw. gemäß Bestandsmatrix aufteilen; operative Historie Wenzel, F nur ausdrücklich |
| `storage/contacts` | 6 | 344715 | G/M nach Inhalt; gemeinsame Stammdaten von Firmenprofilen/Interna trennen |
| `storage/public_requests` | 0 | 0 | M bzw. gemäß Bestandsmatrix aufteilen; operative Historie Wenzel, F nur ausdrücklich |
| `storage/customer-load-securing` | 1 | 5863452 | G/M nach Inhalt; gemeinsame Stammdaten von Firmenprofilen/Interna trennen |
| `storage/newsletters` | 6 | 6604646 | M bzw. gemäß Bestandsmatrix aufteilen; operative Historie Wenzel, F nur ausdrücklich |
| `storage/customer_address_maps` | 2 | 3650066 | G/M nach Inhalt; gemeinsame Stammdaten von Firmenprofilen/Interna trennen |
| `storage/branding` | 16 | 2335475 | M bzw. gemäß Bestandsmatrix aufteilen; operative Historie Wenzel, F nur ausdrücklich |
| `storage/customer_reconciliation` | 2 | 154940 | M bzw. gemäß Bestandsmatrix aufteilen; operative Historie Wenzel, F nur ausdrücklich |
| `storage/tender_documents` | 78 | 26579341 | M bzw. gemäß Bestandsmatrix aufteilen; operative Historie Wenzel, F nur ausdrücklich |
| `storage/tender_message_attachments` | 2 | 30814 | M bzw. gemäß Bestandsmatrix aufteilen; operative Historie Wenzel, F nur ausdrücklich |
| `storage/offer-company-letterheads` | 1 | 505029 | M bzw. gemäß Bestandsmatrix aufteilen; operative Historie Wenzel, F nur ausdrücklich |
| `storage/offer_mail_originals` | 7 | 1411029 | M bzw. gemäß Bestandsmatrix aufteilen; operative Historie Wenzel, F nur ausdrücklich |
| `storage/generated` | 192 | 6923042 | M bzw. gemäß Bestandsmatrix aufteilen; operative Historie Wenzel, F nur ausdrücklich |
| `storage/fonts` | 9 | 2709356 | G: technische Schriftressourcen |
| `storage/system-error-reports` | 15 | 7893 | G (Betrieb) + M (enthaltene Inhalte); Zugriff/Cachekontext prüfen |
| `storage/cache` | 4 | 4374958 | G (Betrieb) + M (enthaltene Inhalte); Zugriff/Cachekontext prüfen |
| `storage/customers` | 32 | 1494580 | G/M nach Inhalt; gemeinsame Stammdaten von Firmenprofilen/Interna trennen |
| `import` | 26 | 115152210 | M bzw. gemäß Bestandsmatrix aufteilen; operative Historie Wenzel, F nur ausdrücklich |
| `public/cron` | 11 | 10381 | G: ausführbarer Code; kein Nachweis aktiver Zeitpläne |

`storage/customer_reconciliation` ergänzt die statische Pfadliste: Rohdaten des Kundenabgleichs gehören zum berechtigten Quellen-/Firmenkontext, auch wenn ihr Ziel gemeinsame Kundenstammdaten sind.

Die vier ausgelieferten Dateien `public/index.php`, `app/Http/routes.php`, `public/.htaccess` und `.htaccess` stimmen per SHA-256 mit dem lokalen Bestand überein. Hashes stehen im JSON-Beleg. Dies ist eine Stichprobe des Deployments, kein vollständiger Versionsnachweis und kein Beleg effektiver vHost-/Nginx-Regeln.

Dateizahlen sind noch nicht mit Datenbankreferenzen abgeglichen. Beispielsweise beweisen 945 Dateien im Angebotsarchiv allein weder Vollständigkeit noch verwaiste Dateien. Für den nächsten Abgleich sind Pfadreferenzen und Datei-Hashes kontrolliert zusammenzuführen; archivierte Dokumente bleiben unverändert.

## Status der offenen Nachweise

| Nachweis | Stand | Noch erforderlich |
| --- | --- | --- |
| O01 – Schema und Daten | Teilweise erhoben | Kernmetadaten dauerhaft gesichert; vollständige Definitionen ergänzen und Migrationswirkungen abgleichen; dynamische Settings zuordnen; exakte Referenzsummen und verwaiste Beziehungen prüfen |
| O02 – Dateien und Betrieb | Teilweise erhoben | Datenbank-Dateireferenzen, historische öffentliche Ablagen, tatsächliche Dokumentwurzeln/Symlinks/Serverregeln und aktive Cronpläne einschließlich Laufkonto/Aufrufart prüfen |
| Microsoft-Zuordnung | Statische Codeanalyse vorhanden | Reale Verbindungen, Zielpostfächer, Kalender und Firmenprofile intern zuordnen; keine Tokens dokumentieren |

Nächster technischer Schnitt: reproduzierbare Schema-Baseline und Migrationsabgleich, danach Mandantenmodell, Mitgliedschaften und Wenzel-Bestandszuordnung als additive Änderung auf einem geschützten Testbestand vorbereiten. Neue Mandanten bleiben bis zur durchgängigen Zugriffstrennung gesperrt.
