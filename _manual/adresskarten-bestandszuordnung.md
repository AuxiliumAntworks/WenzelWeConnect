# Adresskarten: Eigentümerschema und kontrollierte Bestandszuordnung

Stand 20.10.2026: **Additive Migration 461 und Übernahmewerkzeug isoliert geprüft und im Projektordner zum Nutzerupload bereitgestellt. Drei Paketdateien inzwischen serverseitig identisch bestätigt; Bestandsaufnahme 20.10.2026, 06:12:02 UTC weiterhin ohne Mandantenspalte. Produktiv weder migriert noch zugeordnet oder aktiviert.** Dieses Paket bereitet die Bestandsbindung vor; der vollständige Kartenwerkzeug-Anschluss bleibt offen.

## Bestand und Umfang

Lesender Serverabgleich am 20.10.2026 um 05:46:49 und 06:04:12 UTC: bestehende Kartencontroller, Dienste, View, JavaScript, Route und gemeinsame Datenbank-/Sysadmin-Komponenten stimmen mit dem Projekt überein. Die drei zuvor bereitgestellten Kartenleseklassen und drei Angebotsdokument-Lesemodell-Dateien sind inzwischen auf dem Server vorhanden und identisch. Das bestätigt den Upload, keine neue Fach- oder Zielabnahme.

Aggregierte Bestandsaufnahme: zwei Karten für einen gemeinsamen Kunden, zwei gültige Lead-Zuordnungen zu Wenzel, keine Angebotszuordnung; beide PNG-Dateien vorhanden, regulär und ohne Symlink, zusammen 3.650.066 Bytes. Größtes `rows_json`: 3.131 Bytes. Die produktive Kartentabelle hat noch keine Mandantenspalte. Keine Adressinhalte oder Bilddateien aus dem Produktivbestand kopiert. Die am 06.10.2026 bestätigte Wenzel-Zuordnung des bisherigen Kartenbestands gilt weiter; später entstandene Karten werden nicht automatisch erfasst.

Unverändert: alle bestehenden Ansichten, Beschriftungen, Abläufe, Daten, Bilder, Lead-/Angebotszuordnungen, Sessions, PDF-Renderer und Betriebsfreigaben. Kein neuer HTTP-Pfad, keine Nachricht, keine zusätzliche Runtime-Abhängigkeit oder externe URL. Die bereits genehmigten Änderungen an Kopf-Rücksprung und Altformularen sowie die reine Excel-/CSV-Textarea als ausdrücklich gewählte Ausnahme bleiben für den folgenden Seitenanschluss vorgemerkt; hier wird keine Oberfläche bearbeitet.

## Migration 461

`461_customer_address_map_tenant_ownership.sql` ergänzt:

- nullable `customer_address_maps.tenant_id`, ohne Werte zuzuordnen;
- Index `(tenant_id,customer_id,created_at,id)` für die mandantengebundene Liste und einen Bildnamenindex für gemeinsame Dateireferenzen;
- rückwärts gerichtete Kartenindizes an `offer_address_maps` und `lead_address_maps`, damit die Übernahme nicht unnötig fremde Zuordnungen durchsucht und sperrt;
- eine einzelne vorbereitete Übergangszeile in `tenant_address_map_legacy_binding`, zunächst ohne Zielmandant, Akteur oder Aktivierung.

Spalte mit `ALGORITHM=INSTANT`, Indizes mit `ALGORITHM=INPLACE, LOCK=NONE`; kein stiller Rückfall auf kopierende DDL. Metadatensperren warten höchstens fünf Sekunden. Scheitert ein Schritt, bestehende Transaktionen nicht beenden: Ursache prüfen und dieselbe additive Migration wiederholen. Bereits erfolgreiche Teilschritte bleiben erhalten. Bei Erfolg wird der vorherige Sitzungswert für `lock_wait_timeout` wiederhergestellt; nach einem Fehler die Migrationsverbindung beenden oder ihren ursprünglichen Wert ausdrücklich wiederherstellen. DDL ist nicht als Ganzes transaktional rückrollbar.

Alte INSERTs bleiben gültig und erzeugen unzugeordnete Karten; alte UPDATEs erhalten eine bereits gesetzte Mandantenzuordnung. Daraus folgt **noch keine Übergangssicherheit für die spätere Aktivierung**: parallel entstandene Karten müssen vor Umschaltung erneut aufgenommen werden, und der alte Schreibweg muss dann vollständig ersetzt sein. Die neue Übergangszeile allein wird von bisherigen Produktionsrouten nicht verwendet.

## Plan, Prüfung und Übernahme

`TenantAddressMapOwnership` arbeitet ausschließlich mit 1 bis 100 ausdrücklich benannten Karten-IDs. Ein Prüfplan enthält nur Mandantencode, IDs, Daten-/Bildprüfsummen, Bildgrößen und eine Prüfsumme der vorhandenen Lead-/Angebotsbezüge. Änderungen an Karte, Bild oder Zuordnung machen den Plan ungültig. Die additive Mandantenspalte selbst verändert den Datenfingerabdruck nicht; dadurch bleibt derselbe Plan vor/nach der Migration und bei kontrollierter Wiederholung verwendbar.

Der Service prüft aktive globale Sysadmin-Autorität, aktiven Zielmandanten, Kundenexistenz, passende Elternmandanten und -kunden sowie gemeinsame Bildreferenzen. Ein gemeinsamer Kunde begründet keine Mandantenzuordnung. Eine bereits fremde Eigentümerbindung wird niemals überschrieben. Symlinks, fehlende Dateien, falsche PNG-Kennung, mehr als 10 MiB je Bild sowie mehr als 40 MiB JSON-Daten oder 40 MiB eindeutige Bilddaten je Plan werden abgewiesen. Pro Bezugstyp höchstens 1.000 Verknüpfungen, höchstens 1.000 gemeinsame Bildreferenzen; größere Fälle explizit aufteilen/prüfen. Keine Datenbankabfrage je Karte; alle Schemaprüfungen über `DatabaseSchema`.

Prüfen verwendet eine eigene `REPEATABLE READ, READ ONLY`-Transaktion. Anwenden verwendet `SERIALIZABLE`, sperrt die ausgewählten Datensätze und aktuellen Autoritätsbezüge, sichert den Vorherstand vor dem ersten UPDATE und schreibt Mandantenzuordnung, tatsächlichen Akteur und fachliche Audits atomar. Der aktive Sysadmin braucht keine Einzelrechte oder Mandantenmitgliedschaft. Gesperrte Konten und Superadmin erhalten keine Ausnahme. Bestehende Aufrufertransaktionen werden nicht übernommen.

Die vorbereitete Wenzel-Übergangsbindung wird gespeichert, **`activated_at` bleibt leer**. Technische Betriebsfreigaben, Rollenrechte und Routen werden nicht geändert. Wiederholung desselben weiterhin gültigen Plans schreibt keine doppelten Zuordnungen/Audits. Eine bereits aktivierte Übergangsbindung beendet die Möglichkeit dieser vorbereitenden Bestandsübernahme.

## CLI-Bedienung und private Sicherung

`tools/assign-address-map-ownership.php` ist nur per CLI verfügbar und standardmäßig lesend. `--help` zeigt die Modi. Platzhalter in diesen Beispielen durch die tatsächlich geprüften IDs, den tatsächlichen handelnden aktiven Sysadmin und eigene private Pfade ersetzen; keine Benutzer-ID aus einer früheren Sitzung übernehmen:

```text
php tools/assign-address-map-ownership.php --inspect=ID1,ID2 --tenant=wenzel --actor=SYSADMIN_ID
php tools/assign-address-map-ownership.php --plan=/privater/pfad/plan.json --actor=SYSADMIN_ID
php tools/assign-address-map-ownership.php --plan=/privater/pfad/plan.json --actor=SYSADMIN_ID --apply --confirm=ASSIGN_REVIEWED_MAP_OWNERSHIP_V1 --backup-dir=/privater/pfad/sicherungen
```

Den ersten lesenden JSON-Plan privat speichern und gegen die bestätigte Bestandsliste prüfen. Ohne erfolgreich angewandte Migration ist nur die Bestandsaufnahme möglich. Das Werkzeug führt keine Migration aus.

Das Sicherungsverzeichnis muss existieren, dem ausführenden Betriebskonto gehören, beschreibbar sein, Modus `0700` besitzen und außerhalb des Projekts liegen. Je Aufruf entsteht ein eigenes zufälliges Unterverzeichnis `0700` und `before.json` mit `0600`; vollständiges Schreiben, Flush und – soweit verfügbar – fsync müssen vor Datenänderungen erfolgreich sein. Die Ausgabe nennt den Sicherungspfad und Mengen/Prüfsummen, keine Adressinhalte. Keine Sicherungen in Webroot, Uploadpaket oder Repository übernehmen.

Der Vorherstand enthält vollständige private Kartendaten, Bezüge, alte Eigentümer-/Übergangswerte, Akteur und Prüfplan. **Die unveränderten Bilddateien werden nicht kopiert**, sondern durch Größe und Prüfsumme belegt; die reguläre Datenbank-/Dateisicherung bleibt erforderlich. Sicherungen gemäß bestehendem Betriebskonzept geschützt aufbewahren und nach dessen Fristen entfernen. Keine neue Aufbewahrungsfrist durch dieses Paket.

Bei Sicherungs-/Audit-/Berechtigungs-/Sperrfehlern erfolgt keine teilweise fachliche Zuordnung. Nach einem Verbindungsfehler beim Commit kann der Abschluss ungeklärt sein: Sicherung erhalten und denselben Plan zunächst **lesend** prüfen. Keine automatische Wiederholung, kein pauschales Zurückspielen der Datenbank. Bereits zugeordnete Karten und fehlende Neuzuordnungen werden getrennt ausgewiesen. Hat sich der fachliche Stand inzwischen verändert, den aktuellen Zustand administrativ mit dem gesicherten Vorherstand vergleichen, statt den alten Plan zu erzwingen.

## Prüfung und Leistungsgrenzen

Eigene Arbeitskopie und lokale MariaDB 10.11 ausschließlich am Unix-Socket, ohne Netzwerklistener oder Events. Synthetische Karten, Bilder, Konten und Beziehungen; keine Produktionskonfiguration oder operativen Daten kopiert. **68 neue Prüfungen, 74 bestehende Leserprüfungen und 39 Angebotszuordnungsprüfungen bestanden; sechs PHP-Dateien syntaxgeprüft.**

Abgedeckt: additive/wiederholbare und nach Teilausführung fortsetzbare DDL, alte INSERTs/UPDATEs, aktuelle Sysadmin-Autorität einschließlich Entzug/gesperrtem Konto, ungültige Pläne, fremde Eigentümer/Eltern, parallele Bearbeitung und nachträgliche Bezüge, Dateiintegrität, nicht geprüfte gemeinsame Bildreferenzen, private Vorhersicherung, vollständiger Audit-Rollback, gesperrte Autorität bis Commit, unklare Commit-Antwort, idempotente Wiederholung, native PDO und echter `AuditedPDO`. Der tatsächliche CLI-Aufruf wurde in separaten Prozessen mit echter `0600`-Sicherungsdatei geprüft; fehlende Bestätigung, doppelte Akteurparameter und öffentlich zugängliche Sicherungsverzeichnisse werden abgewiesen.

Die Planprüfung verwendet bei zwei und 100 Karten jeweils 13 gezählte SQL-Leseoperationen einschließlich Schemaprüfungen auf nativer PDO. Dateiinhalt wird je eindeutigem Namen einmal gelesen. Die Anzahl bleibt konstant, Datenmenge, Hasharbeit, Sicherung und Sperrdauer wachsen mit der begrenzten Batchgröße. JSON-Sicherung benötigt zusätzlichen Speicher; kein Produktionslast- oder Speicherversprechen. Lokale additive Migration: 252.325 ms; absichtlich blockierte DDL: 5032.845 ms bis zum kontrollierten Abbruch. Einzelmesswerte und `EXPLAIN` stehen in den JSON-Nachweisen. Keine Beschleunigung gegenüber einem früheren Übernahmewerkzeug behauptet: einen solchen Ablauf gab es nicht.

Neue Indizes sind keine Garantie, dass der Optimizer sie für jede Verteilung wählt. Bei sehr kleinen bzw. überwiegend einem Kunden gehörenden synthetischen Tabellen wurde ein vollständiger Scan gewählt; die größere Verteilungsprüfung verwendet 2.000 Karten mit etwa 3,1 KiB JSON je Karte und 1.000 Kunden. Die Optimizerwahl schwankt in diesen kleinen lokalen Läufen zwischen vollständigem Scan und vorhandenem Kundenindex (`ref`, einmal geschätzt vier Zeilen); der neue Mandantenindex wird als möglicher Index erkannt. Daher wird die Wahl nicht als stabiler Leistungstest behauptet; geprüft sind Indexaufbau und unveränderte gefilterte Ergebnisse. Der finale Plan bleibt im Nachweis. Vor Aktivierung des Kartenlesers ist ein repräsentativer Plan-/Laufzeitvergleich im Zielsystem noch offen. Produktive DDL-Laufzeit und Sperrwirkung bleiben vor Ausführung anhand des aktuellen Bestands zu beurteilen. Keine produktive Migration oder Lastprüfung durchgeführt.

Nachweise: `../_docs/mandantenfaehigkeit/adresskarten-bestandszuordnung-2026-10-20/`.

## Übergabe, Reihenfolge und offene Schritte

Drei neue Dateien im [Uploadmanifest](adresskarten-bestandszuordnung-upload.json): Migration 461, `TenantAddressMapOwnership.php` und das CLI-Werkzeug. Der Nutzer startet den Upload selbst. Die Testdateien, Handbuch und Nachweise gehören zur lokalen Übergabe, nicht zum erforderlichen Web-Laufzeitumfang. Keine bestehenden Runtime-Dateien überschrieben.

**Upload, Migration, Zuordnung und Aktivierung bleiben getrennt.** Das Ablegen dieser drei Dateien führt weder DDL noch eine Zuordnung aus. Migration 461 vor dem späteren Zuordnungsaufruf gezielt ausführen; nicht ungeprüft andere ausstehende Migrationen mitnehmen. Vorher aktuellen Server-/Schemastand und Betriebsbackup prüfen. Bestandsübernahme mit frischem ausdrücklich begrenztem Plan, tatsächlichem Akteur und privater Vorhersicherung ausführen. Vor Aktivierung müssen vollständige Karten-Schreibwege, PDF-/Formularanschluss und Übergangsabnahme nachgewiesen sein; dieses Paket ist dafür noch keine Freigabe.

Rückweg vor Aktivierung: unbenutzte Klassen und additives Schema dürfen liegen bleiben; bestehende Wenzel-Wege laufen weiter. Keine Spalte, historische Daten oder Audits löschen. Eine bereits erfolgte Eigentümerzuordnung nicht pauschal auf NULL zurücksetzen; bei fachlichem Korrekturbedarf aktuelle Zuordnungen/Änderungen anhand der privaten Sicherung prüfen und gezielt protokollieren. Kein Datenbank-Restore über zwischenzeitliche produktive Änderungen.

Offen bleiben kompatible neue Dateischreibziele, Speichern/Löschen mit Versions-/Altformularschutz und atomarem Audit, eigene Rechteverwaltung samt bestätigter Wenzel-Erstbelegung, Mandantenbriefpapier, vollständiger Controller-/Seiten-/Routenanschluss und Desktop-/Mobil-/PDF-Abnahme im Zielsystem. Danach vollständige Angebots-Dokumentseite und getrennte Angebotsaktivierung. Die abgeschlossene Kundendokument-Abnahme bleibt bestehen; keine weitere Testmail autorisiert.

Sicherheitsmaßnahmen dieses Pakets: Mandantengrenzen, aktuelle Autorität, Eingabe-/Dateiintegrität, atomare Protokollierung, begrenzte Batch-/Sperrzeiten und privater wiederherstellbarer Vorherstand. Bestehende NIS2-Einordnung und Betriebs-/Meldezuständigkeiten in `07-sicherheit-und-notfall.md` gelten weiter; keine rechtliche Neueinstufung oder Konformitätsbehauptung. Oberfläche und PDF wurden hier nicht geändert; deshalb keine neue visuelle Abnahme behauptet.


Fortsetzung 20.10.2026: [Speichern, Löschen, Dateiziele und Formularbaustein](adresskarten-schreibanschluss.md) inzwischen separat isoliert geprüft und bereitgestellt; vollständiger HTTP-/PDF-/Rechteanschluss weiterhin offen.
