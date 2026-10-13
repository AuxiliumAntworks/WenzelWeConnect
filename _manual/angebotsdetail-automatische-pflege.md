# Angebotsdetail: automatische Pflege im Mandantenkontext

Stand 12.10.2026: lokal geprüft und im Projektordner zum Nutzerupload bereitgestellt. Drei Laufzeitdateien; keine Route angeschlossen, kein Upload und keine Aktivierung durch den Assistenten. Die vollständige bestehende Angebotsansicht bleibt in OP-008 offen.

## Verhalten

`TenantOfferShowMaintenance::run()` bereitet automatische Struktur und Einleitung für die spätere Anbindung der bestehenden Detailansicht vor. Es prüft zuerst Leserecht, Bearbeitungsrecht, bestehenden Sperrstatus und Tabellenbereitschaft. Nur bei Bearbeitungsrecht und ungesperrtem Angebot laufen die vorhandenen mandantenbezogenen Schreibdienste: zuerst Struktur, danach Einleitung. Fehlende Editorbereitschaft überspringt nur die Struktur. Ein Fehler eines Schritts nimmt dessen Transaktion zurück; der andere Schritt bleibt unabhängig. Die vorhandenen Fehlermeldungspräfixe bleiben erhalten. Reine Leseberechtigung löst keine Pflege aus.

Jeder Schreibdienst prüft aktuellen Akteur, Mandanten-/Angebotsbezug, Rechte und Sperre innerhalb seiner eigenen Transaktion erneut. Der aufrufende Controller muss anschließend die Anzeigedaten frisch lesen; vorab geladene Bausteine dürfen nicht wiederverwendet werden. Eine bereits offene Transaktion wird abgewiesen. Globale Katalogpflege, Schemaanlage, Versand, PDF-Erzeugung und öffentliche Tokens werden hier nicht ausgelöst.

`TenantOfferAutomaticIntro::apply()` bleibt rückwärtskompatibel. Die zusätzliche Methode `applyForDisplay()` liefert Anzahl und Vorlagentitel aus derselben autorisierten Transaktion für die bestehende Rückmeldung.

## Abgleich mit dem aktuellen Server

Der aktuelle Server enthält inzwischen Schutzregeln für Leistungsgruppen, die in den früheren eingefrorenen Testreferenzen noch fehlten. Diese Bestandsregeln sind jetzt auch in beiden Mandantendiensten enthalten:

- Strukturpflege überspringt Angebote, sobald die aktiven Bausteine eine Leistungsgruppe oder eine Gruppenzuordnung enthalten. Die bestehenden Hilfsklassen und ihre unveränderten Prädikate werden verwendet.
- Einleitungspflege berücksichtigt dabei auch deaktivierte historische Gruppeneinträge. Ein nicht-null gesetzter, leerer Gruppentyp zählt hier wie im Bestand; die Strukturprüfung unterscheidet diesen Fall weiterhin.

Die Testreferenzen wurden vollständig aus den frisch gelesenen Serverdiensten übernommen, ausschließlich mit umbenanntem Klassennamen. Kein Rückschluss aus lokalen Neuentwicklungen auf den Produktivbestand. Der erneute lesende Serververgleich vor Übergabe zeigt unveränderte Referenzen. Die bereits separat vorbereitete `OfferShowMaintenanceService`-Datei unterscheidet sich erwartungsgemäß vom Server, weil die freigegebene einmalige Katalogvorbereitung noch nicht ausgerollt wurde; sie gehört nicht zu diesem Drei-Dateien-Paket.

## Prüfungen

- Native isolierte MariaDB-Prüfung mit sieben exakten kombinierten Struktur-/Einleitungsvergleichen und sechs aktuellen Leistungsgruppenfällen. Gespeicherte Inhalte, Reihenfolge, Zähler und Vorlagentitel verglichen; manuelle Texte bei Wiederholung erhalten.
- Bestehende sieben Einleitungs- und neun Strukturreferenzen sowie die eingebundene Angebots-Workflowkette bestanden.
- Leserecht ohne Bearbeitungsrecht, gesperrte Angebote, fehlende Bereitschaft, getrennte Fehler/Rollbacks und Fortsetzung des zweiten Schritts geprüft.
- Zwei echte Datenbankverbindungen: Rechteentzug nach Vorprüfung verhindert beide Schreibschritte; neue Angebotssperre nach Strukturcommit verhindert die anschließende Einleitungspflege.
- Aktiver globaler Sysadmin ohne Mitgliedschaft und trotz Einzelverweigerung, gesperrtes Konto, Rollenentzug, fremder Mandant/Datensatz, Betriebsfreigabe und bestehende Transaktion geprüft. Kein globaler PDO-Zugriff und keine Katalogänderung im neuen Pfad.
- 35 bestehende Detail-Kontrollflussfälle, bestehende Einleitungsvorlagenregression und Syntaxprüfung der acht geänderten/neuen PHP-Dateien bestanden.

Nachweise: `_docs/mandantenfaehigkeit/angebotsdetail-automatische-pflege-2026-10-12.json`. Isolierte Arbeitskopie und vollständige lokale Logs: `/private/tmp/weconnect-offer-maintenance-integration-20261012/evidence/`. Ausschließlich synthetische Testdaten, keine produktiven Schreibtests oder Nachrichten.

## Bereitstellung und Rückweg

Die geprüften Dateien liegen an ihren vorgesehenen relativen Pfaden. Der Nutzer führt den Upload aus. Vorhandene Serverdateien sichern und ausschließlich die drei Dateien in dieser Reihenfolge nach `angebotsdetail-automatische-pflege-upload.json` übertragen:

1. `app/Tenancy/TenantOfferAutomaticIntro.php`
2. `app/Tenancy/TenantOfferAutomaticStructure.php`
3. `app/Tenancy/TenantOfferShowMaintenance.php`

Dieses Delta benötigt keine Migration, neue Einstellung oder Asset-Version. Die bereits vorhandenen Hilfsklassen `OfferServiceGroupPolicy` und `OfferServiceGroupLayout` wurden auf dem Server geprüft. Vorhandene Angebots-Mandantenfreigaben nicht ändern. Das Paket aktiviert keine neue Ansicht. Kein kumulativer Komplettupload: der separat geführte Herkunftsnachweis offener Gesamtdelta-Dateien bleibt erforderlich.

Die freigegebene einmalige Kontaktkatalog-Vorbereitung bleibt ein eigenes Bereitstellungspaket mit zwingender Reihenfolge und CLI-Lauf gemäß `angebotsdetail-katalogvorbereitung.md`. Dieses Paket führt sie nicht aus und ersetzt ihren Abschlussnachweis nicht.

Vor späterer Routenaktivierung ist ein Rückweg über die gesicherten drei Dateien möglich; keine Datenbank zurückspielen. Bereits gespeicherte Angebotstexte und zwischenzeitliche Änderungen erhalten. Nach Aktivierung ist der Rückweg zusammen mit der vollständigen Routen-/Datenanbindung erneut zu prüfen; die Bestandsregeln für Leistungsgruppen dürfen dabei nicht stillschweigend entfallen.

## Offener Abschluss und NIS2

Offen bleiben vollständige Bestandsseiten-/Aktionsanbindung, frisches Einlesen nach der Pflege, tatsächliche Produktionslast/Sperrzeiten, offene Formulare sowie produktive Abnahme. Keine View, kein Asset und kein PDF-Layout geändert; der gemeinsame Seitenkopf und Rücksprung bleiben unberührt. Keine visuelle Desktop-/Mobilprüfung oder produktive Abnahme dieses Backendpakets behauptet. Diese Prüfungen gehören zur vollständigen späteren Anbindung.

Im betroffenen Umfang berücksichtigt: Mandantentrennung, aktuelle Zugriffsprüfung einschließlich globaler Sysadmin-Regel, konkurrierender Rechteentzug, atomare Rollbacks, historische Daten und sicherer Bereitstellungsrückweg. Bestehende Protokollierung der Schreibdienste bleibt erhalten. Keine Änderung an MFA, Secrets, Abhängigkeiten oder Meldestrukturen. Die am selben Tag geprüften offiziellen Grundlagen und Einordnungsgrenzen stehen in `angebotsdetail-kommentare-disponenten.md`; betriebliche Zuständigkeiten, Vorfälle und Wiederherstellung in `07-sicherheit-und-notfall.md`. Keine NIS2-Konformität oder rechtliche Betreiberbetroffenheit behauptet.
