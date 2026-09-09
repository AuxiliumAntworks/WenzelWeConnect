# 21 – Shipping.net-Unternehmensabgleich

Stand: 09.09.2026. Ersetzt den OrgUnits-Firmenimport vollständig. Keine Kopplung an Umsatzimport, Importprofile oder Translogica.

## Einrichtung und Ablauf

1. Migration `311_shippingnet_address_reconciliation.sql` ausführen. Sie legt `shippingnet_address_runs` an und ergänzt `customer_external_ids` um `is_customer_flag`, `shippingnet_seen_at`, `shippingnet_missing_since` und `shippingnet_missing_ack_at`. Bestehende Zuordnungen bleiben erhalten.
2. Neue Services, Controller, View, Frontend-Asset, Routes und Cron-Wrapper gemeinsam ausliefern. Die entfernten Dateien `RevenueService.php`, `ShippingnetCompanyImportService.php` und `public/cron/revenue-import/index.php` müssen auch auf dem Server entfernt werden. Alte Umsatzimport-Cronaufgaben deaktivieren; deren Routen und die bisherigen Profil-/Firmenimport-Aktionen entfallen.
3. Importeingang: `httpdocs/import/import_sn/adresses` (Schreibweise **adresses**). Bei abweichendem Installationslayout `SHIPPINGNET_COMPANIES_DIR` als absoluten Pfad setzen. Der Web-/Cron-Benutzer benötigt Lese-, Schreib- und Verschieberechte. Das Verzeichnis darf nicht öffentlich ausgeliefert werden: mitgelieferte `.htaccess` für Apache; bei direkter nginx-Auslieferung entsprechend sperren. CSV-Dateien nicht einchecken.
4. Unter `/admin/settings/shippingnet-companies` eine Datei auswählen und **Testlauf** starten. Superadmins und Sysadmins dürfen Ergebnisse, Zuordnungen und Einstellungen verwalten. Die Seite ist im Einstellungsmenü verlinkt.
5. Offene Zeilen prüfen, gegebenenfalls Unternehmen über die Freitextsuche beziehungsweise einen Ähnlichkeitsvorschlag auswählen. Möglich sind bestehendes Unternehmen/Adresse, neue Niederlassung oder neuer Kunde. **Auswahl im Testlauf prüfen** berechnet die Entscheidungen erneut. Die Anzeige ist auf 50 Zeilen je Seite begrenzt; vorbereitete Entscheidungen bleiben beim Blättern erhalten.
6. **Echten Lauf ausführen** schreibt die Zuordnungen und die freigegebenen Anlagen. Eine seit der Vorschau geänderte Datei wird abgelehnt. Zwischenzeitlich bekannte Kundennummern werden erneut geprüft. Bereits gespeicherte offene Zeilen können aus dem neuesten abgeschlossenen Bericht heraus zugeordnet werden; alte Berichte dienen der Nachvollziehbarkeit.
7. Berichtsempfänger als E-Mail-Liste pflegen und erst nach Prüfung den automatischen Abgleich aktivieren. Der Schalter ist initial aus. Fehlende Empfänger werden als `not_configured`, Versandfehler als `failed` im Lauf angezeigt; der fachliche Import bleibt gespeichert. Der Absender kommt aus den bestehenden Maileinstellungen.

## Dateien und Cron

Alle regulären CSV-Dateien im direkten Importeingang werden unabhängig vom Dateinamen erkannt, einschließlich `.CSV`. Unterordner und symbolische Links werden nicht verarbeitet. Reihenfolge: Änderungszeit, bei Gleichstand natürlicher Dateiname. Der Eingang muss vollständige Adressbestände enthalten, keine Teilauszüge. Bei der Übertragung Änderungszeiten erhalten und Dateien erst nach abgeschlossener Übertragung bereitstellen.

Das Mindestdateialter beträgt 60 Sekunden, separat über `SHIPPINGNET_COMPANIES_MIN_AGE_SECONDS` einstellbar (mindestens 1 Sekunde). Der produktive Lauf verwendet `.companies.lock` mit `flock`; gleichzeitige manuelle/Cron-Läufe und manuelle Zuordnungen schließen sich aus. Eine Datei älter als der letzte abgeschlossene Abgleich ist nur im Testlauf zulässig.

Plesk-Aufgabe „PHP-Skript ausführen“, einmal pro Stunde (`0 * * * *`):

```text
httpdocs/public/cron/shippingnet-companies/index.php --key=<SYSTEM_CRON_KEY>
```

Zusätzlich `--dry-run` reiht Simulationen für alle ausreichend alten Eingangsdateien ein unabhängig vom Aktivierungsschalter. HTTP-Pfad: `/cron/shippingnet-companies`, für Simulation `dry_run=1`; Authentifizierung über den bestehenden System-Cron-Schlüssel. Simulation schreibt auch keinen Cronstatus. Es gibt keine gemeinsam verwendete Umsatz-Cronkonfiguration.

Verarbeitete Dateien gehen nach `success/`, grundsätzlich unlesbare/formatfremde Dateien nach `error/`. Einzelne Zeilenfehler führen zu einem abgeschlossenen Bericht und `success/`. Datenbank- oder Sperrfehler lassen die Quelldatei für eine Wiederholung liegen. Die Datenbanktransaktion endet vor der Archivierung. Dateiname plus SHA-256 verhindert doppelte Schreibvorgänge bei Wiederholung; erneut angelieferte identische Dateien werden ohne Überschreiben des ersten Archivs separat abgelegt. Bei unterbrochener Archivierung den unveränderten Eingang erneut abarbeiten. Gleicher Inhalt unter neuem Dateinamen kann ein neuer vollständiger Abgleich sein.

## Hintergrund-Queue und Fehlerdiagnose

Testlauf und echter Lauf werden nur eingereiht. `ShippingnetAddressQueue` speichert Auftrags-ID, Dateiname, SHA-256, Akteur und explizite Entscheidungen in `storage/shippingnet-companies-queue/`; alternativ absoluter Pfad `SHIPPINGNET_COMPANIES_QUEUE_DIR`. Die Simulation schreibt ausschließlich Queue-Metadaten und gecachte Vorschauseiten, keine Datenbankänderungen, Mails oder Änderungen an Quelldateien. Ergebnisaufrufe laden höchstens 50 Zeilen aus dem Cache beziehungsweise seitenweise aus dem gespeicherten DB-Bericht. Seitenwechsel lösen keine neue Verarbeitung aus; noch ungeprüfte Entscheidungen werden in der Sitzung gehalten und beim tatsächlichen Lauf erneut gegen den aktuellen DB-Stand geprüft.

**Zusätzliche** Plesk-Aufgabe „PHP-Skript ausführen“, minütlich (`* * * * *`):

```text
httpdocs/public/cron/shippingnet-companies-worker/index.php --key=<SYSTEM_CRON_KEY>
```

Der stündliche Cron reiht Dateien nach Änderungszeit ein; der minütliche CLI-Worker verarbeitet einen Auftrag pro Aufruf ohne PHP-Zeitlimit. Er muss auch bei deaktivierter Automatik laufen, damit manuelle Testläufe bearbeitet werden. HTTP führt keine langen Workeraufträge aus. Die Oberfläche zeigt `queued`, `running`, `completed` oder `failed`, fragt Status automatisch ab und lädt nach Abschluss das Ergebnis. Fehlgeschlagene Aufträge bieten „Erneut einreihen“; bei verändertem Dateiinhalt ist ein neuer Testlauf erforderlich. Gleiche wartende Aufträge werden dedupliziert. `flock` verhindert parallele Worker. Nach Prozessabbruch wird ein laufender Auftrag wieder aufgenommen; nach drei unterbrochenen Versuchen stoppt die Automatik dieses Auftrags zur manuellen Prüfung. Bereits verbuchte und archivierte Importe werden über Dateiname/Hash dem vorhandenen Bericht zugeordnet.

Queue-Verzeichnis für Web- und Cronbenutzer beschreibbar halten (gleicher Benutzer, Verzeichnis 0700, Dateien 0600). `.htaccess` sperrt den Direktzugriff; Nginx bei Bedarf separat konfigurieren. Der Vorschaucache enthält CSV-Rohdaten und gehört in die geschützte Ablage/Backup- und Speicherüberwachung. Empfohlene Aufbewahrung abgeschlossener/fehlgeschlagener Aufträge: 30 Tage; bei gestopptem Worker und gesperrten Queue-Aktionen nur terminale alte Auftrags-JSON und zugehörigen Vorschauordner entfernen, niemals `queued`/`running` oder aktive Locks. DB-Berichte bleiben davon unberührt.

Die Einstellungsseite verarbeitet beim GET keine CSV-Datei. Verzeichniszugriffe liegen innerhalb der Fehlerbehandlung; ältere skalare Empfänger-/Ausschlusskonfigurationen werden normalisiert. Datenbank-/PHP-Fehler zeigen einen Hinweis mit Referenz und werden als 500 an die globale Diagnose übergeben; gewöhnliche Validierungsfehler bleiben direkt korrigierbar. Bei fehlender Tabelle `shippingnet_address_runs` zuerst Migration 311 prüfen. Die konkrete Ursache des gemeldeten produktiven 500ers wurde mangels Serverlog nicht nachgewiesen. Globale Benachrichtigungen und deren eigener Worker: [Kapitel 23](23-globale-fehlerberichte.md).

## Fachregeln und Daten

- Pflichtformat: die 27 Spalten der gelieferten `addresses.20260827233153.csv`, Semikolon, physische Einzelzeilen. Keine UID-, Änderungszeit- oder Aktiv-Spalte erforderlich. `IsCustomer` und `IsSubCarrier` müssen `true` oder `false` enthalten. `AddressCountryID` ist ein zweistelliger Ländercode.
- Primärschlüssel ist die **exakte** `BusinessPartnerNumber`: aktive Shipping.net-Zuordnung, ersatzweise `customers.external_customer_id`. Führende Nullen und Groß-/Kleinschreibung bleiben bedeutsam. `ID` wird als `external_address_id` gespeichert. Doppelte Nummern in der Datei oder widersprüchliche bestehende Zuordnungen werden als Fehler gemeldet, nicht zusammengeführt.
- `AddressName1` und PLZ/Ort/Land dienen ausschließlich Vorschlägen. `InternalName` wird angezeigt und für konfigurierbare interne Ausschlüsse geprüft, nie zum automatischen Kundenmatching benutzt. Standard: Name mindestens 82 %, Gesamtscore mindestens 80 %; Gewichtung Name 85 %, PLZ 5 %, Ort 7 %, Land 3 %. Damit erzeugt ein identischer Firmenname auch bei einer Niederlassung in einem anderen Ort einen Vorschlag. Schwellen sind in den Einstellungen wartbar. Kein Vorschlag erzeugt automatisch einen Kunden oder eine Niederlassung.
- `IsCustomer=false` wird genauso verarbeitet wie `true`. Der Status steht in jeder gültigen Ergebniszeile und nach Zuordnung in `customer_external_ids.is_customer_flag` sowie in der Kundenansicht. Nicht zugeordnete Quelldatensätze einschließlich aller weiteren CSV-Spalten bleiben im Laufbericht gespeichert.
- Ausschlussstandard ist ausschließlich das Präfix `WENZEL ILV` in Firmenname oder internem Namen. Weitere Präfixe sind konfigurierbar. Keine pauschale KST-Sperre. Erkennbare Platzhalter (Ort, PLZ 0000, rein numerischer Firmenname gleich Kundennummer) werden als Zeilenfehler gemeldet.
- Automatisch bekannte Adressen aktualisieren Name, Anschrift und bei Hauptadressen Telefon/E-Mail/Namenszusatz. Neue Niederlassungen verwenden die tatsächliche CSV-Anschrift. Eine manuelle Zuordnung zu einer bestehenden Adresse verknüpft zunächst nur; der nächste Abgleich aktualisiert deren Stammdaten. Mehrere externe Zeilen auf derselben internen Adresse werden nicht nacheinander überschrieben, sondern zur Korrektur gemeldet.
- Künftig optionale UID-Spalte: `UID`, `VATID`, `UIDNumber` oder `UIDNummer` (Groß-/Kleinschreibung und Unterstriche unerheblich). Leerwerte lassen eine bestehende UID unverändert; nichtleere Werte benötigen ein Länderpräfix und werden am Hauptkunden gespeichert. Widersprüchliche UID-Spalten sind Zeilenfehler. Keine automatische Zusammenführung nach UID, keine VIES-Abfrage; Niederlassungs-UIDs bleiben im Quelldatensatz und überschreiben nicht die UID des Hauptunternehmens.

## Fehler, fehlende Adressen und Simulation

Der Parser prüft Anführungszeichen und genaue Spaltenzahl pro physischer Zeile mit `str_getcsv`. Eine beschädigte Zeile nimmt keine Folgezeilen mit. Rohtext und unveränderte Rohbytes (Base64) stehen im Bericht zur Diagnose. Solche Exportfehler sind bei Shipping.net zu melden. Windows-1252 und reversibel falsch dekodiertes UTF-8 werden normalisiert; unwiederbringlich verlorene Zeichen werden nicht geraten.

In der bereitgestellten Beispieldatei wurden 4.402 Adresszeilen gelesen, davon 269 mit abweichender Spaltenzahl. Einschließlich weiterer Inhaltsfehler werden insgesamt 278 Zeilen als fehlerhaft und 92 WENZEL-ILV-Zeilen als ausgeschlossen eingestuft (Dateiprüfung ohne produktive Kundendatenbank). Die Datei enthält keine Umsatzspalten. Diese Qualitätsprüfung wurde nur lesend durchgeführt; keine Kundendaten wurden damit importiert.

Fehlt eine bekannte Nummer im vollständigen Export, wird am Kunden ein Hinweis mit Datum gesetzt. Der Bericht zeigt alle fehlenden Nummern; die Benachrichtigung nennt nur erstmals fehlende Fälle. Wiederholte Abwesenheit erzeugt keinen neuen Fall. Quittieren verbirgt den Kundenhinweis, ohne die Abwesenheit zu löschen. Wiederauftauchen entfernt Abwesenheit und Quittierung; ein späteres erneutes Fehlen ist ein neuer Fall. Bei fehlerhafter Zeile mit eindeutig lesbaren ersten beiden Feldern zählt die Nummer ausschließlich als anwesend; es erfolgen keine Adressänderungen. Ist eine Nummer gar nicht lesbar, wird die Erkennung fehlender Adressen für diesen Lauf zurückgestellt, um keine falschen Warnungen zu erzeugen.

`ShippingnetAddressMatcher` berechnet ausschließlich Arrays aus Dateiinhalt und gelesenem DB-Stand. Simulation ruft keine Persistenz, Nummernvergabe, Mailfunktion, Schemaänderung oder Dateiarchivierung auf. Regressionen prüfen eine SQLite-Datenbank mit aktivierter Schreibsperre und vergleichen sämtliche beteiligten Tabellen vor/nach dem Testlauf. Produktive Schreibvorgänge und manuelle Entscheidungen laufen in Transaktionen; bei Fehlern werden auch Kunden-/Niederlassungsanlage und Nummernvergabe zurückgerollt.

## Abgrenzung zum bisherigen Umsatzmodul

`RevenueService` und `ShippingnetCompanyImportService` sind entfernt. Bestehende lesende Auswertungen verwenden `RevenueReportingService`. Bereits anderweitig benötigte Kunden-/Adressformulare verwenden `CustomerExternalMappingService`; dessen Änderungen schreiben keine `revenue_facts`. Der neue Unternehmensabgleich verwendet eine eigene Repository-Persistenz.

Alte Tabellen werden in dieser Migration nicht gelöscht. Die Buchungsdetailansicht liest historische Importdatei-/Profilinformationen noch; daher ist `revenue_import_profiles` derzeit keine isoliert löschbare Tabelle. Die neue Umsatzfunktion ist separat in [Kapitel 22](22-shippingnet-umsaetze.md) beschrieben und benötigt noch die reale Umsatzdatei.
