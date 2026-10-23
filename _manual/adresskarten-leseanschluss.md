# Adresskarten: eigene Rechte und mandantengebundene Leseaufbereitung

Stand 20.10.2026: **74 neue Prüfungen und 39 bestehende Angebots-Kartentests bestanden. Drei neue Laufzeitklassen im normalen Projektordner zum Nutzerupload bereitgestellt. Am 20.10.2026 um 06:04:12 UTC serverseitig identisch bestätigt; noch nicht an HTTP-Routen angeschlossen, aktiviert oder produktiv abgenommen.** Der bestehende Kartenbetrieb bleibt unverändert. Dieses Teilpaket ist die geprüfte Grundlage des Kartenwerkzeug-Anschlusses, nicht dessen vollständiger Abschluss.

## Ausgelieferter Bestand und bestätigte Entscheidungen

Lesender Serverabgleich um 05:27:26 und 05:35:36 UTC: neun bestehende Karten-/Such-/Routendateien stimmen mit dem Projekt überein. Der zu diesem Zeitpunkt noch fehlende dreiteilige Angebotsdokument-Lesemodell-Nachtrag ist im späteren Serververgleich um 06:04:12 UTC ebenso identisch vorhanden. Nachweis: `../_docs/mandantenfaehigkeit/adresskarten-bestandszuordnung-2026-10-20/server-final.json`.

Read-only-Bestandsaufnahme um 05:28:51 UTC: zwei gespeicherte Karten für einen Kunden, zwei gültige Lead-Zuordnungen, keine Angebotszuordnung. Beide Bilddateien vorhanden, regulär und ohne Symlink, zusammen 3.650.066 Bytes. Die produktive Tabelle `customer_address_maps` besitzt **noch keine `tenant_id`**. Es wurden nur Schema, aggregierte Zuordnungen und Dateimetadaten gelesen; keine Adressen, Dateiinhalte oder personenbezogenen Zugangsdaten ausgegeben. Keine Bestandszuordnung ausgeführt. Die bereits am 06.10. bestätigte ausschließliche Wenzel-Zuordnung des bisherigen Adresskartenbestands gilt weiter; beim späteren Übernahmeschritt parallel entstandene Karten und vorhandene Vorgangsbezüge erneut prüfen.

Ausdrücklich bestätigt am 20.10.2026:

- Vier eigene Mandantenrechte: Karten verwenden (einschließlich Kundensuche, Vorbereitung, Lokalisierung und Laden), speichern, löschen und PDF exportieren, zusätzlich zum passenden Kundenzugriff.
- Ausschließlich den bestehenden Rücksprung „Zurück zur Übersicht“ mit gleichem Ziel in den Seitenkopf verlegen. Das reine Textfeld für Excel-/CSV-Daten bleibt als ausdrücklich gewählte Ausnahme zur Editorregel erhalten; Tabulatoren, Zeilen und die bisherige Grenze von 10.000 Adressen erhalten.
- Bei alten Kartenformularen ohne Mandanten-/Versionsbindung vor dem ersten Speichern einmalige Prüfung mit erhaltenen Eingaben und dauerhaftem Vergleichshinweis; neue Formulare mit Versionsprüfung. Bestehende Lead-/Angebotszuordnungen behalten ihre Semantik.

Diese Entscheidungen sind festgehalten; die sichtbaren Änderungen und der Schreibanschluss sind **noch nicht umgesetzt**. Für die Angebotszuordnung gilt unverändert die frühere Entscheidung: Kunden lesen plus konkretes Angebot bearbeiten; daraus folgt kein zusätzliches Recht zum Bearbeiten der gespeicherten Karte.

## Vorbereitete Klassen und Rechte

`TenantAddressMapActionCatalog` führt genau vier Aktionen unter dem vorhandenen Datenbereich `customers`:

| Aktion | Kennung | Kunden-Datenstufe |
| --- | --- | --- |
| Karten verwenden | `action.address_map.use` | Lesen |
| Karten speichern | `action.address_map.save` | Schreiben |
| Karten löschen | `action.address_map.delete` | Schreiben |
| Karten-PDF exportieren | `action.address_map.pdf` | Lesen |

Die Datenstufen entsprechen der bisherigen Trennung `customers.view`/`customers.edit`. Die eigenen Aktionen werden zusätzlich getrennt entschieden. Katalog und Resolver vergeben keine Rollenrechte, legen keine Mitgliedschaften an und aktivieren keine Policy. Rechteverwaltungs-Oberfläche und konkrete Wenzel-Erstbelegung stehen noch aus.

`TenantAddressMapAccess` liest aktuelle Daten-/Aktionsrechte, persönliche Ausnahme, aktive Mitgliedschaft, Kontostatus, globale Sysadmin-Autorität, Mandantenfreigabe, Kundenbereich, Kunden-Aktionspolicy und Workspace-Freigabe gemeinsam. Aktive globale Sysadmins benötigen keine Einzelrechte oder Mitgliedschaft und werden durch persönliche Verweigerungen nicht eingeschränkt. Technische Bereichssperren bleiben wirksam. Superadmin erhält keine solche Ausnahme.

`TenantAddressMapReader` liefert vollständige, unverändert sortierte Metadatenlisten, gespeicherte Rohdaten/Zeilen, Kundenadressvorbereitung sowie Daten und gespeicherte Bildbytes für den späteren PDF-Aufruf. Karte und ausgewählter Mandant müssen ausdrücklich übereinstimmen; unzugeordnete Karten werden nicht aus dem gemeinsamen Kundenstamm abgeleitet. Kundenidentitäten und Adressen bleiben gemäß bestehendem Modell gemeinsam, mit Daten-/Aktionszugriff im gewählten Mandanten. Kein zusätzlicher Filter anhand der historischen `customers.tenant_id`.

Jeder Aufruf besitzt eine kurze `REPEATABLE READ, READ ONLY`-Transaktion für Rechte und Daten. Laufende Aufrufertransaktionen werden abgewiesen und nicht verändert. Folgende Requests sehen zwischenzeitliche Entzüge. Fehlendes Mandantenschema wird abgewiesen. Alle Schemaabfragen verwenden `DatabaseSchema`; keine Abfrage pro Kartenzeile. Die Metadatenliste lädt keine JSON-Inhalte oder Bilder. Gespeicherte Rohdaten bleiben inhaltlich gleich; zusätzlich wird ein Hash des gelesenen Standes für den späteren Versionsschutz geliefert. Interne Bildnamen werden nicht ausgegeben.

Der Exportdaten-Aufruf liest ausschließlich die zum autorisierten Kartendatensatz gehörende vorhandene Datei über den gemeinsamen begrenzten `TenantOfferAssetFile`-Leser: keine Symlinks/Pfadwechsel, maximal 10 MiB und PNG-Kennung. Er rendert kein PDF, lädt keine Kacheln und bestimmt noch kein Briefpapier. Ungespeicherte Listen dürfen wie bisher auch ohne Kundenbezug exportiert werden; die eigenen PDF-/Kundendatenrechte gelten trotzdem. Eine gespeicherte Karten-ID bleibt wie bisher maßgeblich gegenüber veralteten mitgesendeten Kunden-/Titel-/Zeilenwerten.

## Prüfnachweise und Performance

Isolierte Arbeitskopie `/private/tmp/weconnect-address-map-tenant-20261020/work`; eigene MariaDB 10.11 ausschließlich am lokalen Unix-Socket, ohne Netzwerklistener oder Events. Keine Produktionskonfiguration, Sessions oder operativen Dateiinhalte in die Arbeitskopie übernommen. Composer-Abhängigkeiten nur lesend verwendet. Die Testinstanz wird nach den Prüfungen gestoppt.

74 neue Fälle: vier getrennte Aktionen, Datenstufen und persönliche Ausnahmen; exakte Inhaltsparität zu den unveränderten ausgelieferten Diensten; fremde/unzugeordnete Karten desselben Kunden; gemeinsame Kundenidentität; alte und neue JSON-Struktur; Rohdaten und unveränderte Bildbytes; Kundenadressvorbereitung inklusive gelöschter Adressen; fehlende Kunden/Dateien, falsche PNG-Kennung, Symlink und Größenlimit; normaler Benutzer, gesperrtes Konto, Sysadmin ohne Grants/Mitgliedschaft, persönliche Verweigerung, Rollenentzug und Superadmin; technische Sperren; unveränderte Aufrufertransaktion, vom DB-Server erzwungenes READ ONLY; zwei gleichzeitige Verbindungen mit konsistenter Momentaufnahme und Entzug beim nächsten Request; fehlende Mandantenspalte; weiterhin abgeschalteter Produktionsmodus.

Zusätzlich 39 bestehende Angebots-Kartenzuordnungsfälle unverändert bestanden. Sechs PHP-Dateien syntaxgeprüft, alle drei neuen Klassen über den tatsächlichen Composer-Autoloader ladbar. Der gemeinsame Testtreiber erhielt nur zwei bedingte Einstiege für diesen Test. Keine Mail, Kartenzuordnung, Dateiänderung oder andere produktive Schreibaktion ausgelöst.

Vergleich auf derselben synthetischen DB mit echtem `AuditedPDO`, kaltem Schemacache und tatsächlichem SQL-Sessionzähler. Zwei zusätzliche fremde/unzugeordnete Karten desselben Kunden werden vom bisherigen Dienst mitgeliefert und vom neuen Leser erwartungsgemäß ausgeschlossen. Alle zulässigen Metadaten sind identisch:

| Zulässige Karten | Bisher SQL | Neuer Leser SQL | Bisher ms | Neuer Leser ms |
| --- | ---: | ---: | ---: | ---: |
| 2 | 3 | 8 | 1,474 | 10,595 |
| 100 | 3 | 8 | 1,144 | 15,739 |
| 1.000 | 3 | 8 | 1,386 | 33,839 |

Zusätzlicher PHP-Spitzenspeicher bei 1.000 Karten: 603.144 → 602.984 Bytes. **Keine Beschleunigung behauptet:** Neue Rechteprüfung und Transaktionsgrenze erhöhen die Arbeit pro Request; die Abfragezahl bleibt unabhängig von der Kartenanzahl. Laufzeiten sind einzelne lokale Messwerte, kein Produktions- oder Lastversprechen. Die vollständige vorhandene Auswahlliste bleibt erhalten; Metadatenspeicher wächst mit ihrer Länge. `EXPLAIN` nutzt bei fast ausschließlich zum selben Kunden gehörenden Testkarten einen vollständigen Scan mit Sortierung. Vor dem späteren operativen Anschluss gehören ein geeigneter Mandanten-/Kunden-/Sortierindex und eine repräsentative Verteilungsprüfung zum Schemapaket. Es wurde kein Produktions-Ausführungsplan behauptet.

Nachweise: `../_docs/mandantenfaehigkeit/adresskarten-leseanschluss-2026-10-20/` einschließlich Serverhashes, aggregiertem Inventar, Testfällen, Messwerten und Übergabevergleich.

## Upload und sicherer Rückweg

Nur diese drei **neuen, noch nicht aufgerufenen** Klassen sind Laufzeitumfang; [Reihenfolge und Hashes](adresskarten-leseanschluss-upload.json):

1. `app/Tenancy/TenantAddressMapActionCatalog.php`
2. `app/Tenancy/TenantAddressMapAccess.php`
3. `app/Tenancy/TenantAddressMapReader.php`

Der Nutzer führt den Upload selbst aus. Für das Ablegen dieser unverbundenen Klassen ist keine Migration oder Aktivierung nötig. Kein Controller, keine Route, View, CSS-/JavaScript-Datei oder PDF-Ausgabe wird durch dieses Paket geändert. Deshalb keine neue Oberflächen- oder PDF-Abnahme behauptet. Geprüfte Dateien vor der Übernahme gegen Projekt und aktuellen Serverstand abgeglichen; vorhandene parallele Änderungen erhalten.

Rückweg vor Anschluss: Die unbenutzten Klassen können unverändert liegen bleiben. Kein Datenbank-Restore und keine Änderung an Karten, Dateien, Audits oder Sitzungen erforderlich. Neue Mandantenwege bleiben durch den bisherigen Angebotsmodus gesperrt; sie dürfen nicht durch einen Rückfall auf ungefilterte Kartenleser freigeschaltet werden.

## Offene Schritte und Abschlusskriterien

1. Additives Eigentümerschema samt Index und kontrollierte Bestandsbindung inzwischen separat isoliert geprüft und bereitgestellt: [Migration 461 und Übernahmewerkzeug](adresskarten-bestandszuordnung.md). Noch nicht produktiv ausgeführt; kompatible neue Dateischreibziele bleiben offen. Ausdrückliche Altbestandsentscheidung verwenden, keine später entstandenen Karten pauschal zuordnen. Gegenüber parallelen Schreibvorgängen abgesicherte Übernahme und datenverträglicher Rückweg.
2. Eigene Rechte in die vorhandene Administration einbinden; Wenzel-Erstbelegung anhand des tatsächlichen bisherigen Benutzerkreises konkret prüfen und bestätigen. Noch keine Rechte vergeben.
3. Speichern/Löschen mit aktueller Autorität innerhalb der Transaktion, atomarem fachlichem Audit, Datei-/Commit-Fehlerbehandlung, Versionsschutz und bestätigtem Altformular-Übergang. Bestehende Aktualisierung bereits zugeordneter Karten erhalten; keine ungefragte Neuanlage statt Bearbeitung.
4. PDF-Aufruf an Mandantenbriefpapier/-einstellungen anbinden, vorhandenes Layout erhalten. Aktuell wird globales Angebotsbriefpapier verwendet. Der neue Leser allein ersetzt diesen Renderer nicht.
5. Controller, Seite, JavaScript und alle verbleibenden Kartenlinks vollständig anschließen. Genehmigter Kopf-Rücksprung, ausdrückliche Textfeld-Ausnahme und erhaltener Übergangshinweis; Versions-/Workspacebindung ohne Eingabeverlust. Vorher/Nachher auf Desktop/Mobil und im Zielsystem, gespeicherte und ungespeicherte Karten, PDF und relevante Fehlerzustände prüfen. Produktive Schreibtests nur als ausdrücklich festgelegter synthetischer Testfall.
6. Danach vollständige Angebots-Dokumentseite anschließen und Angebotsaktivierung getrennt abnehmen. Dieses Paket aktiviert weder das Kartenwerkzeug noch die Angebots-Mandantenwege. Kundendokument-Abnahme bleibt abgeschlossen; drei frühere Testmails sind ausgeschöpft.

## Betrieb und Sicherheit

Berücksichtigt sind aktuelle Berechtigungen, Mandantentrennung, konsistente Lesedaten, Dateipfad-/Symlink-/Größengrenzen, begrenzte Schemaabfragen und ein Rückweg ohne Bestandsverlust. Keine neue Runtime-Abhängigkeit, externe URL, Authentifizierungsänderung oder Nachricht. Atomare Schreibprotokollierung, Migration/Backup und administrative Zuständigkeiten sind erst mit dem vollständigen Schreibpaket abzunehmen. Bestehende NIS2-Einordnung und Betriebs-/Meldeprozesse nach `07-sicherheit-und-notfall.md` gelten weiter; die unmittelbar zuvor am 19.10.2026 geprüften offiziellen Rechtsquellen werden hier nicht neu interpretiert. Keine rechtliche Neueinstufung oder NIS2-Konformitätsbehauptung.


Fortsetzung 20.10.2026: Der [Schreibanschluss](adresskarten-schreibanschluss.md) ergänzt den Leser um neue Mandanten-Dateiziele, eine gemeinsame Sperre während der Bildaufnahme und einen PDO-unabhängigen Versionsfingerabdruck. Dieser neuere Leserstand ist nur bereitgestellt; die frühere Serverbestätigung oben bezieht sich auf die vorausgehende Fassung.
