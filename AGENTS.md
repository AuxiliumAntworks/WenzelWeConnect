## Globaler Abgleich lokaler und produktiver Änderungen

- Verbindliche Nutzerdefinition 22.10.2026: Online-Schreibzugriffe sind ausschließlich nach ausdrücklicher Zustimmung des Nutzers auf konkrete Nachfrage erlaubt und nur, wenn dieselben Änderungen auch lokal durchgeführt werden. Eine Zustimmung zum Online-Eingriff entbindet niemals vom lokalen Abgleich.
- Alle betroffenen Änderungen einschließlich Konfigurationen wie `.env` zuerst lokal vorbereiten und prüfen. Bei einem ausdrücklich genehmigten Online-Eingriff exakt dieselbe Änderung in beiden Ständen durchführen und anschließend die betroffenen Dateien beziehungsweise Konfigurationsschlüssel vergleichen. Keine ausschließlich online vorhandenen Agentenänderungen hinterlassen.
- Ohne konkrete Online-Freigabe gilt weiterhin der lokale Übergabeweg: geprüftes Auftragspaket im normalen Projektordner bereitstellen, Upload durch den Nutzer. Bestehende Autorisierungen für den konkreten Eingriff nicht erneut abfragen.
- Umgebungsspezifische Abweichungen ausdrücklich benennen; keine vollständige Gleichheit behaupten, wenn Unterschiede bestehen. Secrets nicht ausgeben, parallele Änderungen erhalten und keine vollständige `.env` einer anderen Umgebung ungeprüft übernehmen.

## Globale Sicherungspflicht des Agenten

- Nutzerauftrag 02.11.2026: Sicherungen für Rückwege legt der Agent selbst an, wenn sie notwendig sind. Der Nutzer erstellt keine Sicherungen und wird nicht damit beauftragt.
- Vor jeder Übergabe zum Upload, vor jeder Migration und vor jedem genehmigten Online-Eingriff alle Dateien und Daten sichern, die überschrieben oder verändert werden. Wenn der Serverstand nachweislich (Hashabgleich) einem lokalen Stand entspricht, die Sicherung aus diesem Stand erstellen. Andernfalls nur lesend vom Server holen, nach den bestehenden Regeln für Produktivzugriffe.
- Sicherungen mit SHA-256-Manifest, Herkunftsnachweis und Rücksicherungsanleitung außerhalb des uploadfähigen Projektordners ablegen. Keine Secrets in Sicherungen oder Dokumentation aufnehmen. Ablageort und Umfang in der Übergabe nennen.
- Additive Datenbankänderungen benötigen eine Datensicherung nur, wenn bestehende Daten verändert werden. Dann die betroffenen Datensätze vorher sichern.

## Globale Rückfrage zum Mandantenumfang

- Nutzerauftrag 12.11.2026: Vor jeder Änderung immer fragen, ob sie für alle Mandanten oder nur für bestimmte Mandanten umzusetzen ist. Betroffene Mandanten und die technische Wirkung (gemeinsamer Code, Wenzel-Pfad, Mandantenpfad, mandantenbezogene Einstellung) in der Rückfrage benennen.
- Eine gemeinsame technische Basis ist keine Entscheidung für alle Mandanten. Bereits für den konkreten Auftrag beantwortete Fragen nicht erneut stellen; die Entscheidung im Arbeitspaket dokumentieren. Mandantentrennung und generische Umsetzung für N Mandanten (keine mandantenspezifischen Codezweige) bleiben verbindlich.

## Globale Grundwerte und Grundmandant

- Nutzerauftrag 12.11.2026: Wo nötig, werden Grundwerte definiert, die ein Mandant übernehmen kann. Vor dem Anlegen noch nicht vorhandener Grundwerte immer beim Nutzer fragen, welche Werte in die Grundwerte übernommen werden sollen; keine eigenmächtige Auswahl.
- Zielbild: Die nachträgliche Einführung der Mandanten wird so korrigiert, als hätte es immer schon einen Grundmandanten gegeben, von dem neue Mandanten abgeleitet werden. Die konkrete Ausgestaltung (was der Grundmandant ist, Reihenfolge, betroffene Bereiche) wird mit dem Nutzer festgelegt und im Projektauftrag dokumentiert; diese Regel allein beauftragt keinen Umbau. Bestandsschutz, Echtbetriebsschutz und die übrigen globalen Regeln bleiben wirksam.

## Globale Rückfragepflicht bei unklaren Vorgaben

- Nutzerauftrag 02.11.2026: Ist etwas nicht klar definiert, beim Nutzer nachfragen, bevor der betroffene Teil umgesetzt, entschieden oder als Ergebnis dargestellt wird. Das gilt projektweit für Anforderungen, Begriffe, Umfang, Reihenfolge, gewünschtes Verhalten, Zielgruppe, Datenzuordnung, Rechte und Auswirkungen.
- Keine eigenmächtige Auslegung, keine Annahme als Ersatz für eine fehlende Festlegung und kein „sinnvoller Standard“ ohne Rückfrage. Was aus Code, Daten oder Dokumentation tatsächlich belegbar ist, selbst prüfen (Globale Fakten- und Prüfpflicht) statt danach zu fragen.
- Die Rückfrage nennt die konkrete Unklarheit, soweit bekannt die möglichen Lösungen mit ihren Auswirkungen und gegebenenfalls eine begründete Empfehlung. Unabhängige, eindeutig beauftragte Arbeit läuft währenddessen weiter.
- Bereits ausdrücklich beantwortete Fragen nicht erneut stellen; getroffene Entscheidungen im jeweiligen Arbeitspaket bzw. Projektauftrag dokumentieren.

## Globale Fakten- und Prüfpflicht

- Nutzerauftrag 22.10.2026: Keine Annahmen, nur Fakten; vor Aussagen, Entscheidungen und Änderungen alle dafür relevanten Grundlagen prüfen. Diese Pflicht gilt projektweit für Diagnose, Entwicklung, Korrekturen, Tests, Bereitstellung und Abschlussberichte.
- **Ist-Zustand statt Protokoll – Nutzerauftrag 12.11.2026:** Aussagen über Stände (Code, Upload-, Migrations-, Schalter-, Freigabe-, Daten- und Abnahmestatus) immer am tatsächlichen Ist-Zustand prüfen: lokaler Code, Serverdateien per Hashabgleich, lesende Datenbank- und Konfigurationsabfrage. Changelog, Paketdokumente, Upload-Manifeste, Projektauftrag, Logs und frühere Protokolle sind kein Nachweis des aktuellen Stands; sie dienen nur als Hinweis, was zu prüfen ist. Nicht prüfbare Punkte ausdrücklich als ungeprüft benennen. Weicht die Dokumentation vom geprüften Ist-Zustand ab, die Abweichung melden und die Dokumentation korrigieren.
- Ursachen nur als festgestellt benennen, wenn sie anhand des tatsächlich betroffenen Ablaufs und belastbarer Nachweise belegt sind. Eine mögliche Fehlerstelle im lokalen Code ist kein Nachweis für die Ursache eines konkreten Produktivvorfalls. Tatsächlichen Serverstand, Konfiguration, Datensatz und Entstehungsweg im betroffenen Umfang prüfen; lokale Stände und frühere Protokolle nicht als aktuellen Produktivnachweis ausgeben.
- Ungeklärtes ausdrücklich als ungeklärt benennen. Vermutungen weder als Erklärung noch als Grundlage einer Korrektur verwenden. Fehlende Nachweise selbstständig beschaffen; wenn das nicht möglich ist, die konkrete Prüfgrenze nennen und erforderliche Informationen gezielt erfragen. Keine fehlenden Fakten durch plausible Geschichten ersetzen.
- Vor der Umsetzung die vollständige betroffene Verarbeitungskette einschließlich Aufrufern, Bedingungen, Nebenwirkungen und bestehenden Schutzprüfungen nachvollziehen. Den belegten Fehler isoliert reproduzieren und die Korrektur gegen diesen Fehler sowie die relevanten Bestandsabläufe prüfen. Keine pauschalen Umbauten oder Produktivtests aus dieser Prüfpflicht ableiten.
- Aussagen über Ergebnisse ausschließlich durch tatsächlich durchgeführte Prüfungen decken. Zwischen lokal geprüft, im Projektordner bereitgestellt, hochgeladen, aktiviert und produktiv abgenommen unterscheiden; offene Punkte und nicht durchgeführte Prüfungen ausdrücklich nennen.

## Globale Performance-Vorgabe

- Nutzerauftrag 19.10.2026: Bei jeder Entwicklung und Änderung die Performance des gesamten Systems berücksichtigen, insbesondere Datenbankabfragen, Dateizugriffe, externe Aufrufe, Laufzeit und Speicherverbrauch. Unnötige und wiederholte Arbeit im betroffenen Ablauf vermeiden; Verhalten bei wachsenden Datenmengen und paralleler Nutzung berücksichtigen.
- Datenbankzugriffe gezielt und mengenbegrenzt gestalten: nur benötigte Daten laden, N+1-Abfragen und Abfragen in Schleifen vermeiden, geeignete Indizes und bei relevanten Änderungen Ausführungspläne prüfen. Bestehende fachliche Ergebnismengen erhalten; große Mengen bei Bedarf paginiert oder in Batches verarbeiten. Transaktionen und Sperrzeiten kurz halten.
- Unnötige wiederholte Datei-/Verzeichniszugriffe, vollständige Dateiladevorgänge und externe Aufrufe vermeiden; bei großen Dateien geeignete Streaming-Verarbeitung verwenden. Caching nur mit geklärter Gültigkeit, Invalidierung und Mandanten-/Benutzertrennung einsetzen. Aktuelle Berechtigungs-, Kontoaktivitäts- und Integritätsprüfungen sowie erforderliche Protokollierung dürfen dadurch nicht entfallen oder veralten.
- Bei performancekritischen Änderungen den betroffenen Ablauf vor und nach der Änderung unter vergleichbaren, repräsentativen Bedingungen messen, etwa Abfragezahl, Laufzeit, I/O und Spitzenspeicher. Prüfungen isoliert und ohne unautorisierte Produktivlast durchführen; Ergebnisse und offene Grenzen im jeweiligen Arbeitspaket dokumentieren. Keine unbelegten Performanceverbesserungen behaupten.
- Diese Vorgabe gilt innerhalb des beauftragten Umfangs. Sie beauftragt keinen pauschalen Bestandsumbau und erlaubt keine Änderung von Design, Bedienabläufen, fachlichen Ergebnissen, Berechtigungen oder Mandantentrennung. Weitergehenden Optimierungsbedarf konkret benennen und gesondert abstimmen.

## Globale Datenbankänderungen nur als Migration

- Nutzerauftrag 09.11.2026: Jede Änderung an der Datenbank wird als nummerierte Migration unter `_database/migrations/` (`NNN_name.sql`, nächste freie Nummer) ausgespielt. Das gilt für Struktur (Tabellen, Spalten, Indizes, Constraints) und ebenso für einmalige Datenänderungen wie Backfills, Startwerte, Bereinigungen und Korrekturen. Keine Ad-hoc-SQL-Dateien, manuell ausgeführten SQL-Befehle oder `tools/`-Skripte als Ausspielweg für Datenbankänderungen. Ausgeführt wird ausschließlich über `php tools/migrate.php` (Ablauf: `_docs/migration-runner.md`).
- Keine neue DDL im HTTP-Request-Pfad oder in Services/Controllern (keine neuen Schema-Installer, kein `CREATE`/`ALTER TABLE` zur Laufzeit). Bestehende Laufzeit-Installer werden nicht pauschal umgebaut. Wird ein betroffener Ablauf fachlich geändert, die nötige Schemaänderung im betroffenen Umfang als Migration ausspielen.
- Migrationen additiv, kompatibel mit dem laufenden Codestand, wiederholbar (`IF NOT EXISTS`, idempotente Datenänderungen) und mit kurzer Sperrzeit gestalten. Der Kopfkommentar nennt Nutzerauftrag, Zweck und Auswirkung auf Bestandsdaten. Ausgeführte Migrationsdateien nie verändern oder umbenennen; Korrekturen als neue Migration. Sicherungspflicht für betroffene Datensätze bei Datenänderungen bleibt bestehen.
- Vor der Übergabe die Migration lokal gegen die isolierte MariaDB (`tools/local-test/mariadb.sh`) prüfen, einschließlich erneuter Ausführung und `php tools/migrate.php migrate --dry-run`. Die Migration im Upload-Manifest (`migration`, `order`) und in der Übergabe nennen. Upload und Ausführung von `php tools/migrate.php migrate` übernimmt der Nutzer; produktive Ausführung durch den Agenten nur nach ausdrücklicher Freigabe im Einzelfall gemäß „Globaler Abgleich lokaler und produktiver Änderungen“.

## Globale Schemaprüfung zur Laufzeit

- Nutzerauftrag 19.10.2026: Prüfungen, ob Tabellen oder Spalten existieren, ausschließlich über `App\Core\DatabaseSchema` ausführen (`tableExists()`, `columns()`, `hasColumn()` bzw. die `cached…`-Varianten). Keine eigenen `SHOW TABLES`-, `SHOW COLUMNS`- oder `information_schema`-Prüfungen in Controllern, Services oder Views ergänzen; keine Einzelabfrage je Spalte und keine Schemaprüfung je Datensatz in Schleifen. Den Spaltensatz einer Tabelle einmal über `columns()` lesen und daraus prüfen.
- Verhalten: Auf der gemeinsamen Verbindung `Database::pdo()` (`AuditedPDO`) werden die Ergebnisse je Request und Verbindung wiederverwendet. DDL über `exec()`, `query()` oder `prepare()->execute()` dieser Verbindung invalidiert automatisch: ein einzelnes `CREATE`/`ALTER`/`DROP TABLE` auf eine unqualifizierte Tabelle nur diese Tabelle, jede andere oder nicht eindeutig zuordenbare DDL den gesamten Verbindungscache, auch bei Fehlschlag. Im selben Request angelegte Tabellen und Spalten sind dadurch sofort sichtbar. Andere PDO-Verbindungen werden nicht gecacht.
- Neue Schemaänderungen ausschließlich als Migration (siehe „Globale Datenbankänderungen nur als Migration“). Für bestehende Laufzeit-DDL gilt: nur über `Database::pdo()` ausführen. Erfolgt DDL ausnahmsweise auf anderem Weg, danach `DatabaseSchema::forget($pdo)` aufrufen. Schemaergebnisse nicht über den Request hinaus speichern (Datei, APCu, Session, Datenbank), solange dafür keine gesondert abgestimmte Invalidierung bei Deployment und Migration besteht.
- Bestehende eigene Schemaprüfungen nicht pauschal umbauen. Wird ein Ablauf mit eigener Hilfsfunktion fachlich geändert, diese Prüfung im betroffenen Umfang auf `DatabaseSchema` umstellen und Abfragezahl vorher/nachher messen.
- Änderungen an `DatabaseSchema`, `AuditedPDO` oder `AuditedPDOStatement` mit `tests/database_schema_request_cache_test.php` absichern. Beschreibung, Messwerte und offene Punkte: `_manual/schema-request-cache.md`.

## Globale NIS2-Vorgabe

- Nutzerauftrag 10.10.2026: NIS2 ist bei jeder Entwicklung und Änderung projektweit verbindlich zu berücksichtigen. Maßgeblich sind die Richtlinie (EU) 2022/2555 und die jeweils anwendbare nationale Umsetzung in ihrer geltenden Fassung; Anwendungsbereich, Inkrafttreten und Übergangsfristen anhand offizieller Quellen prüfen.
- Im betroffenen Umfang Sicherheitsrisiken, sichere Entwicklung und Wartung, Abhängigkeiten und Lieferkette, Schwachstellenbehandlung, Zugriffsschutz einschließlich MFA, Mandantentrennung, Kryptografie und Secret-Schutz, sicherheitsrelevante Protokollierung, Vorfallbehandlung sowie Backup, Wiederherstellung und Verfügbarkeit berücksichtigen. Maßnahmen risikogerecht auswählen und ihre Wirksamkeit mit geeigneten Prüfungen belegen.
- Relevante Anforderungen, umgesetzte Maßnahmen, Prüfnachweise und offene Punkte im jeweiligen Arbeitspaket dokumentieren; betriebliche Zuständigkeiten und erforderliche Meldeprozesse im Betriebshandbuch berücksichtigen. Organisatorische und rechtliche Pflichten nicht als durch Code allein erfüllt behandeln. Ohne belastbare Prüfung keine NIS2-Konformität behaupten.
- Unklare rechtliche Betroffenheit oder Konflikte mit bestehenden Vorgaben konkret benennen und vor Umsetzung des betroffenen Teils klären. Bestandsschutz, globale Sysadmin-Regel und Echtbetriebsschutz bleiben wirksam; diese Regel allein beauftragt keinen pauschalen Bestandsumbau und keine Änderung von Design, Berechtigungen oder fachlichen Abläufen.
- Offizielle Grundlage: [NIS2-Richtlinie, insbesondere Artikel 20, 21 und 23](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de). Hinweise zur betrieblichen Einordnung: `_manual/07-sicherheit-und-notfall.md`, Abschnitt „NIS2 in Entwicklung und Betrieb“.

## Globale Übergabe zum Nutzerupload

- Auf ausdrücklichen Nutzerauftrag vom 02.10.2026 nach Abschluss der Umsetzung und der vor dem Upload möglichen Prüfungen alle zum Auftrag gehörenden hochzuladenden Dateien im normalen Projektordner an ihren vorgesehenen relativen Pfaden bereitstellen. Ein ausschließlich externes temporäres Paket genügt nicht als Übergabe.
- Diese Anweisung autorisiert die Übernahme des geprüften, abgegrenzten Auftragspakets in den Projektordner ohne erneute pauschale Rückfrage. Vorhandene und parallele Änderungen erhalten; isolierte Entwicklung und Prüfung bis zur Übernahme beibehalten.
- Den Upload startet der Nutzer selbst. Bei der Übergabe den konkreten Uploadumfang und gegebenenfalls erforderliche Migrations-/Aktivierungsschritte nennen. Bereitstellung im Projektordner, tatsächlichen Upload und produktive Abnahme weiterhin getrennt ausweisen.

## Verbindlicher Echtbetriebsschutz – insbesondere Angebotsumstellung

WeConnect wird produktiv genutzt. Auf ausdrücklichen Nutzerauftrag vom 01.10.2026 erfolgt die Angebots-Mandantenumstellung parallel zum laufenden Betrieb, ohne Änderung bestehender fachlicher Workflows, Designs oder Layouts. Diese Vorgabe hat bei der Umstellung Vorrang vor allgemeinen Empfehlungen zur Umgestaltung oder Vereinheitlichung.

- **Bei Unsicherheit den Nutzer fragen:** Wenn Anforderungen, bestehendes Verhalten, gewünschtes Ergebnis oder mögliche Auswirkungen nicht sicher geklärt sind, vor der Umsetzung des betroffenen Teils gezielt beim Nutzer nachfragen. Keine unbelegten Annahmen als Entscheidung behandeln. Die Rückfrage nennt die konkrete Unsicherheit und, soweit bekannt, mögliche Lösungen und deren Auswirkungen. Unabhängige, eindeutig beauftragte Arbeit kann währenddessen weiterlaufen. Bereits eindeutig beantwortete Fragen nicht erneut stellen.
- **Produktiver Bestand als Referenz:** Vor dem ersten Eingriff den tatsächlich ausgelieferten Angebotsablauf, seine Ansichten, Aktionen, Rechte, Betriebsfreigaben und Nebenwirkungen lesend aufnehmen. Lokale Neuentwicklungen und alte Projektprotokolle sind kein Beleg für den aktuellen Produktivstand und keine Genehmigung eines geänderten Ablaufs.
- **Keine fachliche oder optische Neugestaltung:** Bestehende Reihenfolge, Statusübergänge, Freigabe-/Versandbedingungen, Empfängerregeln, Bearbeitungsmöglichkeiten, Navigation, Beschriftungen, Felder, Buttons, PDF-Inhalte und Layouts erhalten. Mandantenzuordnung und beauftragten Zugriffsschutz in die vorhandenen Wege einbauen. Keine Ersatzformulare, versteckten Funktionen, zusätzlichen Pflichtschritte oder stillschweigend strengeren Fachbedingungen. Auch bereits lokal implementierte neue Abläufe vor Aktivierung auf solche Unterschiede prüfen. Eine Abweichung konkret belegen und nur diesen Teil bis zur ausdrücklichen Entscheidung zurückstellen.
- **Weiterarbeit ermöglichen:** Keine allgemeine Schreibsperre, Wartungsphase oder erzwungene Abmeldung als regulären Einführungsweg vorsehen. Offene Formulare, Sitzungen, parallele Bearbeitung, Uploads, PDF-Erzeugung, öffentliche Links und laufende Jobs beim Übergang berücksichtigen. Keine ungespeicherten Eingaben oder inzwischen gespeicherten Änderungen durch Deployment/Migration verlieren. Kann die Kompatibilität nicht belegt werden, bleibt die neue Funktion ausgeschaltet und der bestehende geprüfte Wenzel-Weg in Betrieb; keine Mandantentrennung als Rückweg umgehen.
- **Entwicklung isolieren:** Zunächst in einer nicht produktiv synchronisierten Arbeitskopie und isolierter Testdatenbank arbeiten. Keine Teilstände durch automatische Synchronisierung ausliefern. Fremde/parallele Änderungen erhalten; vor Bereitstellung den tatsächlichen Serverstand erneut vergleichen. Nur den geprüften, abgegrenzten Umfang bereitstellen.
- **Uploadfähigen Projektordner als Bereitstellungsgrenze behandeln:** `uploadOnSave=false` beweist keine Isolation. Manuelle Uploads geänderter Dateien, Ordner-/Projektuploads und andere Synchronisierungswege können sämtliche Änderungen im gemeinsamen Arbeitsverzeichnis produktiv übertragen. Laufzeitänderungen deshalb bis zur geklärten, autorisierten Bereitstellung außerhalb dieses Uploadkontexts halten. Das Zurückkopieren in einen uploadfähigen Projektordner bereits als möglichen Produktiveingriff behandeln; Paketumfang und Übertragungsweg vorher abgleichen. Bestehende eindeutige Autorisierungen gelten weiter; keine zusätzliche pauschale Bestätigungsschleife.
- **Daten und historische Stände erhalten:** Migrationen zunächst additiv und kompatibel gestalten, Last/Sperrzeiten prüfen sowie fortsetzbar und wiederholbar ausführen. Parallel entstandene Daten berücksichtigen. Historische Angebote, Preise, Nummern, Freigaben, versendete PDFs und Archive nicht neu interpretieren, überschreiben oder aus aktuellen Stammdaten rekonstruieren. Bewusst zurückgestellte Entwürfe unverändert lassen.
- **Kleine vollständige Arbeitspakete:** Den priorisierten Angebotsablauf in fachlich zusammenhängenden Schritten absichern. Keine beiläufigen Refactorings, Neugestaltungen oder Ausweitung auf andere Module. Bekannte, unveränderte Prüfungen nicht ohne Anlass wiederholen. Erkenntnisse, tatsächliche Blocker und nächste Schritte knapp dokumentieren; bereits erteilte Entscheidungen nicht erneut abfragen.
- **Vorher/Nachher nachweisen:** Anlage/Bearbeitung, Kalkulation, Kopieren/Versionieren, Freigabe, PDF, Versand, Kundenlink und Archiv gegen den aufgenommenen Bestand prüfen. Fachliche Ergebnisse und Nebenwirkungen vergleichen, einschließlich Mandantengrenzen und aktueller Rechte. Betroffene Ansichten und PDFs visuell vergleichen, Desktop/Mobil sowie relevante Feld-/Auswahlzustände prüfen. Reine Syntaxprüfungen, Hashgleichheit oder erfolgreiche HTTP-Antworten reichen nicht als Fach- oder Designabnahme.
- **Bereitstellung und Aktivierung trennen:** Sicherung und einen mit den zwischenzeitlichen Produktivdaten verträglichen Rückweg vorsehen; kein pauschales Zurückspielen der Datenbank. Schema, Dateien, Einstellungen und Jobs als zusammengehörigen Stand prüfen. Neue Mandantenpfade erst nach nachgewiesener Kompatibilität aktivieren. Nach normalem Neuladen tatsächlich geladene Assets und Komponenten kontrollieren; Cachefehler nicht dem Nutzer überlassen.
- **Keine unbeabsichtigten Echtaktionen:** Tests mit synthetischen Daten isoliert ausführen. Operative Angebote nicht als Wegwerftests ändern; Freigaben, Versand, Kundenlinks und Statuswechsel nicht allein zur Prüfung auslösen. Produktive Schreib-/Versandtests benötigen einen konkret autorisierten Testfall und bei Nachrichten festgelegte Empfänger. Bestehende Autorisierung nutzen, keine unnötigen zusätzlichen Freigabeschleifen einführen.
- **Nachweisgrenzen ehrlich führen:** Zwischen lokal geprüft, bereitgestellt, aktiviert und produktiv abgenommen unterscheiden. Keine Fertigmeldung bei bekannten Abweichungen. Zurückgestellte Punkte mit Status und Abschlusskriterium in der offenen Arbeitsliste des Projektauftrags führen; sie blockieren unabhängige beauftragte Arbeit nicht. Der Nutzer ist nicht die erste Instanz der Qualitätskontrolle. Zeitdruck rechtfertigt weder verkürzte Schutzprüfungen noch unnötige Mehrarbeit.

## Globale Sysadmin-Berechtigung

- **Sysadmin-Geräteauthentifizierung – Nutzerauftrag 10.10.2026:** Die globale Zusatzpflicht ist in den Einstellungen ein- und ausschaltbar, standardmäßig aktiviert. Bei aktivierter Pflicht benötigen Sysadmins auch im Firmennetzwerk ein gültiges eigenes registriertes Gerät; Benutzer-Ausnahmen und Browser-Testzugänge dürfen sie nicht umgehen. Bei deaktivierter Zusatzpflicht gelten die bestehenden Benutzer-/Standortregeln. Änderungen nur durch aktive globale Sysadmins in eigener Rollenansicht, mit aktueller Berechtigungsprüfung und atomarer Protokollierung. Login und laufende Sitzungen müssen dieselbe Regel verwenden.

- **Persönliche Microsoft-Absender – ausdrücklich bestätigt am 06.10.2026:** Ein aktiver globaler Sysadmin darf seine eigenen Microsoft-Postfächer ohne ausdrückliche WeConnect-Mandantenfreigabe verwenden. „Eigen“ bedeutet: Die Microsoft-Verbindung gehört zum tatsächlich handelnden WeConnect-Benutzer. Fremde persönliche Verbindungen sind dadurch nicht freigegeben. Microsoft-Senderechte, Kontoaktivität, gültige Verbindung und technische/fachliche Versandprüfungen bleiben erforderlich. Für andere Benutzer ist die ausdrückliche Postfachfreigabe je Mandant erforderlich; keine automatische Übernahme aus Microsoft-Rechten oder vom primären Mandanten.

- Ein aktiver globaler Sysadmin hat generell Vollzugriff auf alle Bereiche, Funktionen und Datensätze aller Mandanten. Zusätzliche Einzelrechte, Mandantenmitgliedschaften, Verwaltungsdelegationen, Objektzuordnungen oder persönliche Verweigerungen dürfen diesen Zugriff nicht einschränken. Das gilt auch für neue Funktionen.
- Die gemeinsame Live-Prüfung `App\Auth\SysadminAccess` verwenden; `Auth::isSysadmin()` und `TenantAdministrationAuthority` bauen darauf auf. Bei SQL-basierten Datenfiltern die globale Berechtigung im selben Abfragestand berücksichtigen. Keine fest hinterlegten Benutzer-IDs, dauerhaften Hilfsgrants oder automatisch angelegten Mitgliedschaften.
- Kontoaktivität und Rollenentzug bei jedem Zugriff prüfen, beim Schreiben innerhalb der Transaktion erneut. Superadmin und andere Rollen erhalten durch diese Regel keine zusätzlichen Rechte.
- Vollzugriff betrifft Berechtigungen. Anmeldung/Geräteprüfung, bewusst gewählte Rollenansicht/Impersonation, CSRF, signierte Formulare, gültige Mandanten-/Datensatzbezüge, technische Betriebsfreigaben sowie fachliche Zustands-, Freigabe- und Integritätsprüfungen bleiben wirksam. Der Sysadmin darf jeden freigegebenen Bereich im passenden Kontext verwenden und alle Mandanten administrieren; technisch abgeschaltete Abläufe werden dadurch nicht automatisch aktiviert.
- **Angebotsfreigabe – ausdrücklich bestätigt am 01.10.2026:** Ein aktiver globaler Sysadmin darf eine offene Angebotsfreigabe ohne eigene Prüfer-/Kontaktzuordnung und unabhängig von „1 von X“ oder „X von X“ unmittelbar freigeben oder ablehnen. Gemeinsame `SysadminAccess`-Prüfung beim Schreiben innerhalb der Transaktion; tatsächlichen Akteur und Sysadmin-Entscheidung protokollieren. Keine Zustimmung anderer Prüfer fingieren. Gültiger Angebots-/Mandantenbezug, aktuelle Version, PDF-/Inhaltsintegrität, technischer Betriebsstatus und atomare Protokollierung bleiben erforderlich. Diese Ausnahme gewährt Superadmin und anderen Rollen keine zusätzlichen Rechte.
- Neue oder geänderte Zugriffspfade mit Sysadmin ohne Einzelgrant/Mitgliedschaft, normalem Benutzer, gesperrtem Konto und Rollenentzug absichern. Anzeige, direkter Aufruf und Speichern müssen dieselbe Regel verwenden.

## Änderungsumfang und Bestandsschutz

- Bei jeder Umstellung – einschließlich Mandantenfähigkeit, Migrationen, Refactorings, Sicherheits- und Backendänderungen – bleibt das bestehende Design unverändert. Eine Designänderung ist dabei nur zulässig, wenn sie notwendig ist und der Nutzer sie vor der Umsetzung ausdrücklich genehmigt hat. Technische Notwendigkeit allein ist keine Genehmigung.
- Vor einer solchen Ausnahme Ursache, betroffene Ansichten, konkreten Änderungsumfang und vorgeschlagene Lösung erläutern; bis zur ausdrücklichen Genehmigung keine Designänderung umsetzen. Dies gilt auch für Angleichungen an das Designsystem. Bestehendes Layout, Navigation, Beschriftungen, sichtbare Informationen und Bedienabläufe erhalten.
- Bestehende Funktionen, Navigation, Einstellungen und Abläufe erhalten. Nur die vom Nutzer ausdrücklich beauftragten Änderungen durchführen.
- Keine beiläufigen Umbauten, Umbenennungen, Verschiebungen oder Entfernungen bestehender Funktionen oder Menüpunkte.
- Für Änderungen außerhalb des beauftragten Umfangs vorher nachfragen. Architekturregeln sind kein Auftrag für zusätzliche fachliche oder visuelle Umbauten.

## Verbindliche Layoutprüfung bei jeder Oberflächenbearbeitung

Diese Regel gilt projektweit für neue und bestehende Seiten, Formulare, Komponenten und Ausgaben, sobald eine Änderung Darstellung, Anordnung oder Bedienung berührt – auch bei kleinen Korrekturen und fachlichen Erweiterungen.

- **Vor der Umsetzung** die einschlägigen Abschnitte von `_docs/grafik-und-designregeln.md` lesen und die betroffenen Bereiche mit den dort genannten Referenzmustern sowie vorhandenen globalen Komponenten vergleichen. Nicht erst auf einen Hinweis des Nutzers warten. Bestehende lokale Darstellung allein ist kein Nachweis der Richtlinienkonformität.
- Insbesondere Position und Reihenfolge von Navigation und Buttons, Seitenkopf, Formularaktionen, Abstände, Größen, Farbsemantik und Verhalten auf Desktop und Mobilgeräten prüfen. Rücksprünge im gemeinsamen Seitenkopf über `page_back_action()` und die bestehende Header-Komponente umsetzen; keine frei gewählte Ersatzposition oder zusätzliche doppelte Rücksprungaktion ergänzen.
- **Globaler Rücksprung-Check (Nutzerauftrag 07.10.2026):** Bei jeder Bearbeitung einer Seite ausdrücklich vor und nach der Änderung prüfen, ob „Zurück“, „Zurück zur Übersicht“ oder eine entsprechende Rücksprungaktion über `page_back_action()` im gemeinsamen Kopfbereich steht – auf Desktop und Mobil. Keine Rücksprünge in fachlichen Aktionsflächen belassen oder zusätzlich duplizieren. Linkziel, Tooltip, Datenattribute und vorhandenes Navigationsverhalten erhalten; Speicher-/Schließen-Aktionen bleiben eigenständige Formularaktionen. Unbeteiligte Seiten nicht pauschal umbauen.
- **Abweichungen aktiv ansprechen:** Vor einer betroffenen Umsetzung die konkrete Stelle, die einschlägige Richtlinie mit Dateipfad/Abschnitt und die vorgeschlagene konforme Lösung nennen. Nicht stillschweigend eine Ausnahme einführen oder eine Abweichung übernehmen.
- Eindeutig richtlinienkonforme Anpassungen innerhalb des beauftragten Umfangs selbstständig ausführen. Widerspricht der gewünschte Aufbau einer Richtlinie, sind Vorgaben mehrdeutig oder widersprüchlich, fehlt ein passendes gemeinsames Muster oder erfordert die Korrektur zusätzliche Änderungen außerhalb des Auftrags, **vor diesem Teil der Umsetzung gezielt rückfragen**. Die Rückfrage benennt Konflikt, empfohlene Lösung und relevante Alternative. Unabhängige beauftragte Arbeit fortsetzen.
- Bereits ausdrücklich vereinbarte Abweichungen beachten; nicht erneut um dieselbe Entscheidung bitten. Neue ausdrücklich gewählte Ausnahmen mit Umfang und Begründung im selben Arbeitspaket dokumentieren. Die Richtlinie nicht eigenmächtig ändern, um eine Implementierung nachträglich zu rechtfertigen.
- Bestandsschutz gilt weiterhin: Die Prüfung des betroffenen Bereichs ist kein Auftrag zum Umbau unbeteiligter Seiten oder Funktionen. Dort bemerkte Abweichungen melden und vor zusätzlichen Änderungen klären.
- **Nach der Umsetzung** die betroffene Darstellung auf Desktop und Mobilgeräten visuell prüfen und die einschlägigen technischen Prüfungen aus der Richtlinie durchführen. Relevante Zustände, lange Inhalte, Berechtigungen und vorhandene Abläufe berücksichtigen. Nicht durchgeführte Prüfungen und offene Abweichungen ausdrücklich nennen; keine ungeprüfte Richtlinienkonformität behaupten.
- Im Abschluss knapp berichten, welches gemeinsame Muster verwendet und wie die Darstellung geprüft wurde; erforderliche Dokumentation und `_manual/CHANGELOG.md` aktualisieren.

## Verbindliche Abnahme von Formularen und ausgelieferten Oberflächen

- **Globale Pflichtfeldfehler – Nutzerauftrag 20.10.2026:** Fehlt eine erforderliche Information, das betroffene sichtbare Formularfeld mit rotem Rand kennzeichnen und zum ersten betroffenen Feld in Formularreihenfolge springen sowie es fokussieren. Zugehörige eingeklappte Bereiche öffnen. Eine verständliche Meldung direkt am Feld anzeigen; auf derselben Seite bleiben und Eingaben erhalten. Auch bei Livesuchen das sichtbare Bedienelement markieren, nicht nur ein verborgenes Wertefeld. Nach gültiger Korrektur die Fehlermarkierung entfernen. Die serverseitige Prüfung bleibt verbindlich. Gemeinsame Fehlerfarbe und `aria-invalid` verwenden; keine neuen fachlichen Pflichtangaben aus dieser Darstellungsregel ableiten.

- Eine Oberflächenänderung ist erst fertig, wenn der tatsächlich ausgelieferte Stand im Zielsystem geprüft wurde. Lokale Vorschau, bestandene Syntaxprüfung, erfolgreicher Upload oder Dateihashes allein sind kein Nachweis für korrekte Darstellung und Bedienung. Im Zwischenstand genau zwischen lokal geprüft, bereitgestellt und produktiv geprüft unterscheiden.
- Zusammengehörige Felder fachlich gruppieren und auf Desktop grundsätzlich kompakt in zwei Spalten anordnen; volle Formularbreite nur bei einem konkreten inhaltlichen Bedarf. Auf Mobilgeräten in eine gut lesbare Spalte umbrechen. Keine unnötig gestreckten Einzelzeilen oder zufälligen Leerflächen. Diese Vorgabe gilt innerhalb einer beauftragten Formularänderung und erlaubt keinen Umbau unbeteiligter Bestandsseiten.
- Für nebeneinanderstehende Feldpaare müssen Beschriftungen, obere Eingabekanten und Bedienelementhöhen fluchten. Livesuche-Badges, Pflichtmarkierungen, Hilfetexte und ausgewählte Karten berücksichtigen. Nicht unterschiedlich hohe Grid-/Subgrid-Spans mit neutralen Wrappern in derselben Zeile mischen. Gemeinsame Komponenten und Tokens verwenden; keine Korrektur durch willkürliche Einzelabstände.
- Nach der Änderung die gesamte betroffene Formularfläche visuell prüfen, nicht nur den ersten sichtbaren Ausschnitt. Zusätzlich die Positionen der relevanten Feldpaare im Browser vergleichen. Mindestens Desktop und schmale Mobilansicht sowie leere und befüllte Felder, lange Namen und – soweit vorhanden – Mehrfachauswahl, Entfernen, abhängige Auswahlwechsel und Fehlermeldungen prüfen. Speichern und erneutes Laden fachlicher Änderungen durch passende Integrationstests absichern; keine ungefragten Teständerungen an operativen Datensätzen.
- Geänderte CSS-/JavaScript-Dateien mit einer zuverlässig aktualisierten Asset-Version ausliefern, vorzugsweise einem Inhalts-Hash. Nach Bereitstellung bei normalem Neuladen kontrollieren, dass die neue URL und die vollständig initialisierten Komponenten ankommen. Ein manueller Hard-Reload des Nutzers ist kein Ersatz für korrekte Cache-Versionierung.
- Vor Bereitstellung Syntax und relevante Regressionen am endgültigen Paket prüfen. Bei automatischer Dateisynchronisierung in einer isolierten, nicht produktiv synchronisierten Arbeitskopie vorbereiten. Keine Zwischenstände oder ungeprüften Teiländerungen als fertige Oberfläche ausliefern.
- Keine Aussage wie „passt“, „fertig“ oder „geprüft“, solange bekannte Darstellungsfehler bestehen oder das Zielsystem noch nicht geprüft wurde. Fehlende Prüfungen und Hindernisse konkret benennen und selbstständig weiterarbeiten. Den Nutzer nicht zur ersten Instanz der Qualitätskontrolle machen.

## Einheitliche Einstellungsnavigation

- **Global bestätigt am 14.10.2026:** Alle Navigationspunkte der Einstellungsübersicht müssen auch im Einstellungsmenü auf Desktop und Mobil erscheinen, einschließlich KI-Einstellungen. Neue oder geänderte Einstellungseinträge immer in allen drei Darstellungen prüfen; kein Eintrag darf ausschließlich in der Übersicht ergänzt werden.
- Die Einstellungsübersicht `/system/settings/offers` ist die verbindliche Referenz für das Einstellungsmenü auf Desktop und Mobilgeräten.
- Menü und Übersicht müssen für denselben Benutzer und Mandanten dieselben Einträge, Ziele, Bezeichnungen, Gruppen und Reihenfolgen enthalten. Keine separaten Auslassungen oder Zusatzfilter im Menü.
- Den gemeinsamen `SettingsNavigationCatalog` und dieselbe Mandantenaufbereitung verwenden. Änderungen durch einen Vergleich von Übersicht und beiden Menüvarianten absichern.

## Globale Preis- und Tarifausrichtung im PDF

- Nutzerauftrag 09.10.2026: In PDFs die letzte Preis-/Tarifspalte einschließlich Überschrift rechtsbündig ausrichten, ebenso Aufschläge und Prämien in dieser Spalte. Das gemeinsame Muster `pdf.table.numeric` verwenden. Texttarife wie „auf Anfrage“ gehören zur selben Spalte.
- Bestehende weitere rechtsbündige Preisspalten erhalten. Beschreibungs-, Kontakt-, Adress- und eigenständige Hinweiszeilen behalten ihre Ausrichtung. Die Vorgabe betrifft PDFs; Webformulare bleiben unverändert.

## Globale Linkdarstellung in E-Mails

- In HTML-E-Mails sämtliche Links als beschriftete Buttons im bestehenden gemeinsamen Mailstil darstellen. E-Mail-Adressen dürfen als normale Textlinks (`mailto:`) bleiben.
- Vorhandene Linkziele, Berechtigungen und Versandbedingungen erhalten. In reinen Textfassungen bleiben URLs lesbar erhalten, da dort keine Buttondarstellung möglich ist.
- Diese Vorgabe gilt für E-Mails; sie beauftragt keine Änderung der Linkdarstellung in der Weboberfläche.

## Globale Textarea-Felder

- Jedes Textarea-Formularfeld ist mit einem Editor und einer Variablenauswahl umzusetzen. Die Vorgabe gilt projektweit für neue und bestehende Textarea-Felder.
- Welcher Editor verwendet werden soll, ist vor der jeweiligen Umsetzung beim Nutzer zu erfragen. Keine eigenmächtige Editorwahl; bereits ausdrücklich getroffene Entscheidungen für den betroffenen Umfang gelten weiter.
- Diese Regeldefinition allein beauftragt keinen pauschalen Umbau bestehender Formulare. Bei der jeweiligen Umsetzung bestehende Inhalte, Berechtigungen und fachliche Abläufe erhalten.

## Globale Firmenauswahl

- Die Livesuche gilt ebenso für Kunden-Ansprechpartner und interne Wenzel-Ansprechpartner/Verantwortliche. Namen und verfügbare Kontaktangaben müssen durchsuchbar sein; Kundenkontakte bleiben auf den gewählten Kunden und interne Empfänger auf die jeweils zulässigen Personen beschränkt.

- Jede Auswahl eines Kunden oder Unternehmens erfolgt als Livesuche im Stil der Lead-Erfassung: Suchfeld, Livesuche-Kennzeichnung, Treffer mit Firmenkürzel und Metadaten sowie markierte Auswahl mit Entfernen-Funktion.
- Für neue oder überarbeitete Auswahlen die gemeinsame Komponente `public/assets/admin/company-picker.js` und `.css` verwenden. Keine separaten Suchbuttons oder einfachen Firmendropdowns ergänzen.
- Fachliche Suchendpunkte, Berechtigungen, zulässige Kandidaten und abhängige Ansprechpartner-/Adressauswahlen beibehalten; eine visuelle Vereinheitlichung darf den auswählbaren Datenumfang nicht erweitern.

## Verbindliche Architekturregel: Monolith nicht erweitern

Diese Regel gilt repositoryweit und für jede neue Funktion, Weiterentwicklung sowie fachliche Fehlerbehebung:

- Keine neue Route, Geschäftslogik, Datenbankabfrage, Formularverarbeitung oder fachliche HTML-/JavaScript-Ausgabe in `public/index.php` ergänzen.
- Die unter `app/Services/RouteHandlers/` liegenden Übergangs-Handler dürfen nicht um neue Fachlogik erweitert werden. Muss ein dort vorhandener Ablauf weiterentwickelt werden, ist der betroffene Teil zuerst in einen benannten Controller, Service und gegebenenfalls eine View unter `app/` auszulagern.
- Neue HTTP-Pfade ausschließlich deklarativ in `app/Http/routes.php` mit expliziter Zugriffsregel registrieren.
- Controller koordinieren Request und Response; Geschäfts- und Integrationslogik gehört in Services; Darstellung gehört in Views beziehungsweise klar abgegrenzte Frontend-Assets.
- Gemeinsam verwendete Logik nicht in neue globale Funktionen des Frontcontrollers schreiben, sondern in wiederverwendbare Klassen unter `app/` verschieben.
- Jede Weiterentwicklung benötigt zur neuen Struktur passende Regressionstests. Bestehende Tests dürfen nicht wieder auf fachliche Route-Blöcke in `public/index.php` ausgerichtet werden.

Ausnahmen sind ausschließlich technisch notwendige Änderungen am frühen Bootstrap, an Sicherheitsheadern oder an der Router-Initialisierung. Eine solche Ausnahme darf keine Fachlogik enthalten und muss im selben Arbeitspaket in `_manual/CHANGELOG.md` begründet werden.

## Betriebshandbuch pflegen

Bei jeder Änderung mit Auswirkungen auf Betrieb, Administration oder Übergabe muss im selben Arbeitspaket die Dokumentation unter `_manual/` aktualisiert werden.

Das gilt insbesondere für:

- Servertools, PHP-Erweiterungen, Webserver, Pfade und Dateirechte
- `.env`-Schlüssel, Secrets, Verschlüsselung und Authentifizierung
- Microsoft Entra/Graph/Exchange, Shared Mailboxes, Kalender und OneDrive
- Cronjobs, Webhooks, Backups, Restore und Monitoring
- Deployment, Migrationen, externe Dienste und Datenimporte
- neue Adminbereiche, Rollen oder Notfallabläufe

Immer auch `_manual/CHANGELOG.md` ergänzen. Keine echten Secrets, Tokens, Kennwörter oder personenbezogenen Zugangsdaten dokumentieren. Bei neuen externen Runtime-URLs zusätzlich `_docs/externe-quellen.md` aktualisieren.

## Globaler Accordion-Stil

- Aufklappbare Inhaltsbereiche verwenden verbindlich die globale Komponente `wc-accordion` aus `public/assets/design-system/wc-design-system.css`. Nutzerfreigabe 07.10.2026: Die kompakte, leichte Gestaltung der Zusatzleistungen ist der globale Standard: 16-px-Titel mit Schriftgewicht 600, neutrale 20-px-Icons ohne Kacheln, keine Schatten/Farbstreifen, 8-px-Listenabstand, hinterlegter Kopf und abgesetzter Inhalt. Titel und optionale Zusatzinformation stehen auf Desktop nebeneinander, bis 800 px untereinander; die gesamte Kopf-Klickfläche bleibt mindestens 44 px hoch. Keine zusätzliche Kompaktklasse erforderlich; bestehende `wc-accordion`-Komponenten übernehmen den Standard zentral.
- Referenz sind `/system/settings/design-system#akkordeon` und die Ansprechpartnerseite `/system/settings/contacts`. Die vollständigen Vorgaben stehen in `_docs/grafik-und-designregeln.md` unter „Akkordeons“.
- Für neue und im Auftrag überarbeitete Akkordeons die gemeinsame Struktur `wc-accordion__summary`, `wc-accordion__icon`, `wc-accordion__title`, `wc-accordion__chevron` und `wc-accordion__body` verwenden. Keine seitenlokalen Ersatzstile oder pauschale Umformatierung aller `details`-Elemente; Auswahlelemente wie Tag-Picker bleiben eigenständige Komponenten.
- Nutzerauftrag 07.10.2026: Zusatzleistungen und Lagerlogistik über das führende Icon innerhalb ihrer jeweiligen Liste sortieren. Den gemeinsamen `wc-accordion__handle` und `public/assets/admin/accordion-sort.js` verwenden; 44-px-Ziehfläche, Tastaturbedienung und Abbruch erhalten. Reihenfolge mit dem vorhandenen Formular speichern. Diese explizite Ausnahme erlaubt den Sortiergriff im Summary; sonstige Aktionen bleiben im Inhalt. Andere Akkordeons nicht ohne fachlichen Speicherweg und Auftrag sortierbar machen.
- Bestehende Öffnungszustände, Sprungziele, Formularvalidierung und Bedienabläufe erhalten. Die Designvorgabe ist kein Auftrag, unbeteiligte Bestandsseiten oder fachliche Accordion-Logik umzubauen.

## Globale Länderauswahl

Länderauswahlen als Livesuche mit `country-select.js` umsetzen. Fachlich erlaubte Länderoptionen beibehalten; abweichende Feldnamen mit `data-country-select="1"` markieren. Programmatische Änderungen am Länderwert müssen ein `change`-Ereignis auslösen.

- **Globales Öffnungsverhalten – Nutzerauftrag 19.10.2026:** Ein Klick in eine geschlossene Länderauswahl öffnet die Liste auch dann, wenn das Suchfeld noch fokussiert ist, insbesondere nach einer Auswahl oder Escape. Schnelles Verlassen und erneutes Fokussieren darf die Liste nicht durch einen alten Schließtimer schließen. Für statische und dynamisch ergänzte Felder, Maus, Touch und Tastatur berücksichtigen; keine Änderung des gespeicherten Länderwerts durch bloßes Öffnen/Schließen.
- Die gemeinsame Komponente zentral über das Layout mit Inhaltsversion laden; keine zusätzlichen unversionierten Skripteinbindungen oder lokalen Kopien der Öffnungslogik. Gemeinsame Fehler zentral beheben und die betroffenen Einbindungsarten prüfen. Zulässige Länder, historische Werte, Berechtigungen, Validierung, Ereignisse und Gestaltung erhalten. Nachweis und Uploadumfang: `_manual/laenderauswahl-klick.md`.

## Globale Länderanzeige in Adressen

- Länder in Adressausgaben ausschreiben, z. B. „Österreich“ statt „AT“; keine zusätzlichen ISO-Kürzel in der Ausgabe. Für PHP-Ausgaben `App\Services\CountryDisplayService::name()` bzw. die darauf aufbauende Kataloganzeige verwenden.
- Gespeicherte Werte, Formularwerte, Filter und Schnittstellen behalten ISO-Codes. Freie Straßen- und Adresstexte nicht pauschal ersetzen.

## Globale Speicherung von Telefonnummern

- Telefonnummern projektweit immer in internationaler Schreibweise mit führendem `+` und Landesvorwahl speichern. Gewünschtes Format gemäß Nutzervorgabe: `+43 000 00 00 00 000-000`, mit Leerzeichen zur Gliederung und gegebenenfalls einem Bindestrich vor der Durchwahl.
- Die Vorgabe betrifft die gespeicherten Werte, nicht nur deren Anzeige, und gilt ebenso für Formularverarbeitung, Importe und andere Schreibwege. Das Beispiel ist keine feste Vorgabe für Ziffernanzahl oder Gruppierung aller Länder; vorhandene Durchwahlen erhalten.
- Fehlende oder mehrdeutige Landesvorwahlen nicht ungeprüft ergänzen. Diese Regeldefinition allein führt keine Bestandsdatenmigration aus; eine technische Umstellung muss die bestehenden Daten, Integrationen und Bedienabläufe berücksichtigen.

## Globale mandantenbezogene Postfachwahl

- Nutzerauftrag 09.10.2026: Bei automatischer Absenderwahl die zum Versandmandanten passende persönliche Microsoft-Adresse zuerst bevorzugen, danach dessen Systemadresse und weitere passende Postfächer. Erst ohne passenden zulässigen Kandidaten gilt die bisherige zulässige Auswahl.
- Eine ausdrücklich gewählte andere zulässige Adresse bleibt für den jeweiligen Versand erhalten. Eine globale Letztverwendung darf beim nächsten automatischen Vorschlag keine besser passende Mandantenadresse verdrängen.
- Die gemeinsame `App\Services\TenantSenderPreference` verwenden. Mandant aus dem Datensatz bzw. bestehenden Versandkontext beziehen; Postfachadresse gegen konfigurierte Mandanten-Maildomains prüfen, nicht gegen den Microsoft-Anmeldenamen. Vorhandene Zugriffs-/Microsoft-Senderechte und die Sysadmin-Regel bleiben erhalten.

## Globale Wartbarkeit vorlagenspezifischer Einstellungen

- **Wartbare Vorlageneinstellungen – Nutzerauftrag 13.10.2026:** Alle vorlagenspezifischen Einstellungen müssen in den Einstellungen je Vorlage wartbar sein. Keine fest im Programmcode hinterlegten Sonderwerte oder Layoutentscheidungen für einzelne Vorlagen. Vorhandene Funktionen wiederverwenden und über gespeicherte Vorlagenwerte steuern; neue Einstellmöglichkeiten jeweils mit dem konkreten Bedarf ergänzen. Diese Regel allein beauftragt keinen pauschalen Umbau bestehender Vorlagen oder Bausteine.

## Globale Rückfrage bei Layoutänderungen an PDF-Vorlagen

- Nutzerauftrag 13.10.2026: Vor jeder Änderung eines PDF- oder Bausteinlayouts immer ausdrücklich fragen, ob die Änderung auch andere PDF-Vorlagen betrifft. Betroffene Vorlage(n) und vorgeschlagenen Umfang benennen; eine gemeinsame technische Rendererbasis ist keine Erlaubnis zur Übernahme in andere Vorlagen. Bereits konkret erteilte Entscheidungen gelten weiter.
- Jahresofferte und Tagespreisofferte sind PDF-Vorlagen. Alle Bausteine bleiben zulässig; keine Vorlagen-Vorauswahl von Bausteinen. Layoutunterschiede je PDF-Vorlage anschließend ausdrücklich festlegen. Ausgangsstand beider Vorlagen ist das bisherige Layout. Ein Vorlagenwechsel verändert keine gespeicherten Angebotsbausteine.


## Globale Bezeichnung Kundenbetreuer

- Nutzerauftrag 13.10.2026: Die bisherige sichtbare Bezeichnung „Außendienst“ heißt projektweit „Kundenbetreuer“, einschließlich passender Wortformen und der Kurzbezeichnung „KB“. Dies gilt für Oberflächen, Rollenanzeigen, E-Mails, PDF-Beschriftungen und aktuelle Hilfetexte.
- Ausschließlich Bezeichnungen ändern. Layouts, Funktionen, fachliche Abläufe, Rechte, Zuordnungen und technische Kennungen (z. B. `sales`, `sales_external`, `aussendienst` in bestehenden Vorlagenvariablen) unverändert erhalten. Historische Dokumente, Versandnachweise und Auditdaten nicht umschreiben.


## Globale Gleichheit der Angebotslisten

- Nutzerauftrag 04.11.2026: Die Angebotsliste `/system/offers` und die Angebotsliste im Unternehmensbereich (Kunde → „Angebote & Ausschreibungen“) sind inhaltlich gleich – Spalten, Zeileninhalt (Inhaber, Kundenbetreuer, Disponent, Projekt/Angebot, Datum, Umsatzpotenzial, Status) und Aktionen, Desktop und Mobil. Einzige Ausnahme: Im Unternehmensbereich entfällt der Kundenname.
- Beide Listen verwenden den gemeinsamen Baustein `app/Views/offers/list-table.php` und die gemeinsame Zeilenaufbereitung `App\Services\OfferListRowService`, im Wenzel- wie im Mandantenpfad. Änderungen an einer der Listen immer in beiden abstimmen und ausschließlich dort vornehmen; abgesichert durch `tests/offer_lists_shared_table_test.php`.
- Filterleiste, Seitenblättern bzw. Ladebegrenzung und Sortierung der jeweiligen Liste bleiben eigenständig. Bewusst nicht in den Listen: Spalte „Anbietende Firma“, Versionskennzeichnung, Papierkorb-Button (Nutzerentscheidung 04.11.2026).

## Globale ausgeschriebene Transportarten

- Nutzerauftrag 13.10.2026: Sichtbare Bezeichnungen projektweit ausschreiben: „LTL“ → „Teilladung“, „FTL“ → „Komplettladung“, „LTL/FTL“ (auch mit Leerzeichen um den Schrägstrich) → „Teil- und Komplettladung“.
- Ausdrücklich bestätigt: gilt überall, einschließlich aller PDF-Vorlagen und Bausteine, insbesondere Jahresofferte und Tagespreisofferte, sowie Oberflächen, E-Mails und aktuellen Hilfetexten.
- Technische Kennungen wie `ltl`, `ftl`, `ltl_ftl`, Feldnamen, Routen, Vorlagenvariablen, Berechtigungen und Zuordnungen erhalten. Historische Dokumente, gespeicherte Angebotsinhalte, Versandnachweise und Auditdaten nicht pauschal umschreiben. Bestehende Bezeichnungen bei der technischen Erkennung weiterhin akzeptieren.
- Nutzerfreigabe 14.10.2026: In der Angebotsbausteinliste dürfen ausschließlich die ausgeschriebenen Gruppenkennzeichen innerhalb begrenzter Breite umbrechen, damit die Bausteintitel lesbar bleiben. Bestehende Hilfsicon-/Griffgestaltung, Klickfläche, Zuordnung und Bedienung erhalten.

## Globale Reihenfolge von Lademittel-Auswahlen

- Nutzerauftrag 11.11.2026: Jedes Dropdown mit Lademittellisten zeigt die Lademittel in alphabetischer Reihenfolge der sichtbaren Bezeichnung. Gemeinsame Sortierung `App\Services\LoadUnitOptionOrder` verwenden (deutsche Sortierregeln, Zahlen numerisch); keine eigene Sortierlogik je Seite. Gilt auch für neue Lademittel-Auswahlen.
- Nur die Anzeigereihenfolge ändert sich: Platzhalter bleiben oben; Codes, gespeicherte Werte, Bezeichnungen, Vorbelegungen und die gepflegte Sortierung der Lademittel-Einstellungen bleiben unverändert. Nachweis und Umfang: `_manual/lademittel-alphabetisch.md`, Test `tests/load_unit_option_order_test.php`.
