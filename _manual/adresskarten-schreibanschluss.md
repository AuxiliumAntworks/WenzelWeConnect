# Adresskarten: Speichern, Löschen und Formularbindung

Stand 20.10.2026: **Schreibdienst, Dateispeicher und Formularbaustein isoliert geprüft und in sechs Dateien im Projektordner zum Nutzerupload bereitgestellt. Noch kein HTTP-/Seitenanschluss, keine produktive Migration oder Mandantenaktivierung und keine produktive Schreibabnahme.** Die eng begrenzte Audit-ID-Korrektur wirkt nach Upload auch im bisherigen Wenzel-Speicherweg.

## Referenz und erhaltenes Verhalten

Aktuelle Serverdateien vor Entwicklung und vor Bereitstellung ausschließlich lesend verglichen; letzter Abgleich 2026-10-20T06:32:09+00:00. Der ausgelieferte Ablauf bearbeitet gespeicherte Karten unter derselben ID, behält Ersteller/Zeitstempel sowie Angebots-/Leadzuordnungen und ersetzt das Kartenbild. Änderungen einer bereits zugeordneten Karte wirken weiterhin auf diese Zuordnungen. Es wird keine zusätzliche Angebotsbearbeitungsberechtigung oder Statussperre eingeführt. Löschen bleibt gesperrt, solange eine Angebots- oder Leadzuordnung besteht; Beschriftungen und Fehlermeldungen dieser Sperren sind erhalten.

Die drei Dateien des vorausgehenden Eigentümerpakets sind inzwischen serverseitig vorhanden. Die lesende Datenaufnahme um 06:12:02 UTC zeigt weiterhin zwei Karten und zwei Wenzel-Leadzuordnungen, keine Angebotszuordnung und **noch keine produktive `tenant_id`-Spalte**. Upload ist damit bestätigt, Migration 461/Bestandsübernahme nicht. Keine operativen Karten oder Bilder verändert, kein Kundeninhalt in die Testkopie übernommen.

Bestehende Ansichten, Rücksprünge, PDF-Renderer, Felder, Rohdaten, Normalisierung, Auswahl, Reihenfolge und Grenze von 10.000 Adresszeilen bleiben erhalten. Die bereits bestätigte Kopf-Rücksprungänderung und die ausdrückliche Ausnahme für das reine Excel-/CSV-Textfeld sind weiterhin für den späteren Seitenanschluss vorgemerkt. Dieses Paket bearbeitet keine HTML-/CSS-/JavaScript-Oberfläche und behauptet keine visuelle Zielabnahme.

## Schreiben und Wiederholschutz

`TenantAddressMapWriter` verwendet die vier bereits bestätigten eigenen Kartenrechte: Speichern und Löschen benötigen jeweils das eigene Aktionsrecht sowie Kunden-Schreibzugriff im gewählten Mandanten. Aktive globale Sysadmins benötigen keine Einzelrechte/Mitgliedschaft; persönliche Verweigerungen schränken sie nicht ein. Kontoaktivität, aktueller Rollenstand, gültige Mandanten-/Kunden-/Kartenbezüge sowie technische Freigaben bleiben wirksam. Der vorhandene `OfferReadMode` lässt den neuen Pfad weiterhin ausschließlich im freigegebenen lokalen Testmodus zu; es wird keine Produktionsfreigabe ergänzt.

Vor jeder Bilderzeugung erfolgt eine lesende Rechte-, Schema-, Versions- und Wiederholprüfung. Der bestehende Renderer und sein Kachellader bleiben unverändert; externe Kachelanfragen laufen außerhalb einer Datenbanktransaktion. Anschließend prüft eine kurze `SERIALIZABLE`-Schreibtransaktion Autorität und Version erneut und sperrt die relevanten Daten. Eigene globale Autorität verwendet `SysadminAccess`; normale Daten-/Aktionsrechte werden innerhalb derselben Transaktion erneut entschieden. Ein Entzug oder eine parallele Bearbeitung während des Renderns führt zum Abbruch ohne Überschreiben.

Das neue Bild wird vor dem Datenbankabschluss vollständig geschrieben, geflusht und – soweit verfügbar – synchronisiert. Vor Commit wird seine Prüfsumme erneut geprüft. Datensatz, tatsächlicher Akteur, fachlicher Audit und Wiederholbeleg werden atomar gespeichert. Fehler im fachlichen Audit oder Beleg rollen auch automatische Änderungsprotokolle und Kartendaten zurück; nur die eigene neue Datei wird entfernt. Aufrufertransaktionen werden nicht übernommen oder beendet.

Migration **462** ergänzt ausschließlich `tenant_address_map_write_receipts`. Primärschlüssel `(tenant_id,actor_id,request_key)` trennt Mandant, tatsächlichen Benutzer und signierten Auftrag. Payload-Prüfsumme bindet den Auftrag an Aktion, Karte, Kunde, Ausgangsversion und Werte. Gleicher Auftrag liefert das bereits gespeicherte Ergebnis; abweichende Werte werden abgewiesen. Eine inzwischen weiterbearbeitete Karte wird nicht als unverändert erfolgreich zurückgemeldet. Neue bewusste Aufträge erhalten neue Kennungen. Die Migration ist additiv und wiederholbar; fünf Sekunden Metadatensperrwartezeit, vorheriger Sitzungswert nach Erfolg wiederhergestellt. Nach einem DDL-Fehler Verbindung beenden oder Wartewert wiederherstellen. Kein Recht, Eigentümerwert oder Betriebsstatus wird durch die Migration geändert.

## Audit-ID-Korrektur im bestehenden Weg

`AuditedPDO` führt nach fachlichen INSERTs automatisch weitere Datenbankarbeit aus. Daher ist die allgemeine `lastInsertId()` danach kein zuverlässiger Kartenbezug. Der neue Writer und der bestehende `AddressMapSnapshotService::save()` verwenden bei aktivem Audit dessen vorhandene tabellenspezifische `lastInsertIdForTable('customer_address_maps')`; normales PDO und bewusst abgeschaltetes automatisches Audit verwenden weiterhin die native ID. Nichtpositive Ergebnisse brechen die Transaktion ab.

Die Bestandsänderung ist auf diese ID-Ermittlung nach Neuanlage begrenzt. Kundenprüfung, globale Altberechtigung, normalisierte Inhalte, Rohtext, Bild, bestehende Dateipfade, Status und Rückgabevertrag bleiben gleich. Alte Neuanlagen bleiben vor der späteren Umschaltung bewusst unzugeordnet (`tenant_id=NULL`). Keine Änderung an `AuditedPDO`, `AuditedPDOStatement` oder `DatabaseSchema`. Mit realem automatischem Änderungsprotokoll und Audit-IDs ab 900.000 geprüft; die tatsächliche Karten-ID bleibt eindeutig und davon unabhängig.

## Dateitrennung und parallele Leser

Neue Mandantenbilder liegen unter `storage/customer_address_maps/tenants/<tenant_id>/<zufälliger Name>.png`. Historische flache Namen bleiben mit ihrem ausdrücklich zugeordneten Kartendatensatz lesbar. `TenantAddressMapFiles` akzeptiert ausschließlich das passende Mandantenverzeichnis oder die historische flache Namensform; keine fremden Mandantenpfade, Traversals, Symlinks oder beliebigen Dateinamen. Neue Dateien werden exklusiv angelegt, mit `0660` geschrieben, Verzeichnisse mit `0770`. PNG-Kennung und 10-MiB-Grenze bleiben beim Lesen wirksam. Kein geänderter öffentlicher Dateizugriff und keine automatische Freigabe aufgrund gleicher Kunden oder Bilder.

Der angepasste `TenantAddressMapReader` kann beide Pfadformen lesen. Beim Export hält er eine gemeinsame Datensatzsperre, bis die Bildbytes vollständig aufgenommen sind. Der Writer kann das alte Bild deshalb nicht während dieses Abrufs ersetzen/entfernen. Neue Abrufe nach Commit sehen den neuen Datensatz. Der Versionsfingerabdruck enthält den vollständigen gespeicherten Stand einschließlich Kunde/Mandant und ist unabhängig von PDO-Zahlenformaten oder Schlüsselreihenfolge.

Alte Bilder werden erst nach bestätigtem Commit entfernt, sofern kein anderer Kartendatensatz mehr denselben Namen verwendet. Die Bereinigung prüft nochmals Referenzen, reguläre Datei und ursprüngliches Gerät/Inode; ausgetauschte Dateien oder Verknüpfungen bleiben unangetastet. Eine fehlende alte Datei verhindert wie bisher weder Reparatur durch Speichern noch Löschen. Historische Zuordnungen innerhalb desselben Mandanten bleiben beim Bearbeiten erhalten, auch bei einem inzwischen abweichenden Elternkunden. Fremde oder fehlende Elternmandanten werden als Integritätsfehler abgewiesen. Die Zahl der zugeordneten Vorgänge wird nicht fachlich gekappt; zwei aggregierte Abfragen ersetzen keine Ergebnismenge durch eine Obergrenze.

**Aktivierungsvoraussetzung:** Auch alle übrigen Kartenleser/-schreiber, Angebots-/Lead-PDFs und Zuordnungswege müssen vor Umschaltung dieselben Dateibeziehungen sicher auflösen. Der bestehende PDF-/Zuordnungsdienst kennt derzeit noch die flache Namensform. Neue Mandantenbilder dürfen daher noch nicht durch produktive Schreibwege entstehen. Die unverbundenen Klassen allein sind keine Freigabe dieser Kombination.

## Unklarer Abschluss und Bereinigung

Bei verlorenem Commit-/Rollback-Ergebnis bleibt eine möglicherweise bereits referenzierte neue Datei erhalten. Die Meldung benennt den ungeklärten Abschluss; die Eingaben und ursprüngliche Auftragskennung müssen im späteren Controller erhalten bleiben. Keine automatische Neuanlage mit neuer Kennung und keine automatische Erfolgsmeldung.

Denselben Auftrag nach aktueller Berechtigungsprüfung erneut auflösen: Ein bestätigter Beleg liefert das Ergebnis ohne weiteren Schreibvorgang oder Kachelanfragen. Für ersetzte/gelöschte Bilder enthält der Beleg intern die alte Dateiidentität; die Wiederholung kann deren noch ausstehende Bereinigung abschließen. Diese internen Dateiangaben werden nicht an den Browser zurückgegeben. Die normale Bereinigung prüft auch beim Wiederholen aktuelle Referenzen.

Ist kein Beleg vorhanden oder hat sich die Karte inzwischen verändert, das Ereignis anhand des privaten Serverlogs, Mandanten, Akteurs, Auftrags und aktuellen Datenbankstands klären. Logs nennen bei einem unklaren Speicherabschluss den neuen internen Dateinamen. **Verwaiste Dateien nicht allein nach Alter löschen.** Nur nach eindeutigem Abgleich mit aktiven Datensätzen/Belegen und gesichertem Transaktionsausgang gezielt bereinigen; bei Unklarheit Datei erhalten. Kein allgemeines Dateiverzeichnis löschen, kein Datenbank-Restore über zwischenzeitliche Änderungen. Bereinigungsfehler nach erfolgreichem Commit werden protokolliert und nicht als fehlgeschlagenes fachliches Speichern ausgegeben.

Belege sind dauerhafte technische Nachweise, keine vollständigen Kartenversionen. Sie enthalten keine kopierten Adresslisten, aber interne Dateiidentitäten und Prüfsummen und gehören zum geschützten Datenbank-/Backupbestand. Bestehende betriebliche Aufbewahrung gilt; kein automatisches Löschen oder neues Aufbewahrungsintervall durch dieses Paket. Ein Entfernen von Belegen darf keinen noch gültigen Auftrag erneut ausführbar machen.

## Bestätigter Übergang für alte Formulare

`TenantAddressMapForm` bindet neue Formulare an tatsächlichen Benutzer, Mandant, aktuellen Workspace, Kunde, Karte, Aktion, Version und zufälligen Auftrag; Signatur und Ablaufprüfung verwenden `PermissionFormContext`. CSRF und aktuelle Rechte bleiben zusätzlich zwingend im späteren Controller. Manipulierte, teilweise signierte, abgelaufene oder zu einem anderen Workspace gehörende Formulare werden abgewiesen.

Für die ausdrücklich genehmigte Prüfung alter unsignierter Speicherformulare liefert der Baustein **nur einen Prüfzustand**, eine frisch gebundene Form und unveränderte Eingabewerte. Vorher liefert `Writer::review()` nach aktueller Autoritätsprüfung den aktuellen Kartenstand. Tabulatoren, Zeilenenden, Titel, Rohdaten und übrige Eingaben bleiben bytegleich erhalten. Erst die anschließende bestätigte Aktion darf ausgeführt werden. Bei normalen signierten Formularen bleibt die Versionsprüfung ohne zusätzlichen Übergangsschritt.

Dieser Baustein erzeugt noch keinen sichtbaren Hinweis und ersetzt kein Formular. Sein tatsächlicher Anschluss einschließlich dauerhaftem Hinweis, Kundenwechsel, Fehlerzuständen und Eingabeerhalt auf Desktop/Mobil steht aus. Die bisherige Genehmigung betrifft alte **Speicherformulare**; für alte Löschformulare ist bei deren Anschluss ein konkret kompatibler Übergang noch zu klären, falls dafür ein zusätzlicher Bedienungsschritt erforderlich wird.

## Prüfnachweise und Performance

90 neue MariaDB-/Datei-/Formularprüfungen bestanden, außerdem 74 bestehende Leser- und 39 Angebotszuordnungsfälle sowie die vorhandenen Suiten für Kartenbearbeitung und reine Adress-Snapshots. Acht PHP-Dateien syntaxgeprüft. Die bestehende Speicherklasse wurde für die Bestandsregressionen ausdrücklich aus der isolierten Kopie vorgeladen. Eigene MariaDB 10.11 am Unix-Socket, ohne Netzwerklistener oder Events; ausschließlich synthetische Daten und lokale Kachelbytes. Keine Produktionskonfiguration, Sessions, Adressen oder Bilder in die Testkopie übernommen.

Geprüft sind unter anderem vollständige Inhalts-/PNG-Parität, ID-/Zuordnungserhalt, unabhängige Rechte, Sysadmin ohne Grants, persönlicher Entzug, gesperrte Konten, Rollenentzug, Mandanten-/Kundengrenzen, technische Sperren, parallele Bearbeitung und Widerruf während des Renderns, Autoritätssperre bis Commit, tatsächliche Exportsperre während Bildaufnahme, doppelte Aufträge nach Vorprüfung, Audit-/Belegfehler, unklare Speicher-/Lösch-Commits, Wiederholung ohne zweite Änderung, Bildmanipulation, Symlink/fremder Pfad, Austausch des Inodes, gemeinsame alte Bildnamen, fehlende alte Dateien, unveränderte Textdaten und Signatur-/Workspace-/Ablaufprüfungen.

Vergleich unter gleichen synthetischen Bedingungen mit nativer PDO, demselben Renderer und denselben lokalen Kachelbytes; echte Audit-Adapter wurden separat funktional geprüft. Der bisherige und neue Weg liefern identische gespeicherte Nutzdaten. Die zusätzliche Absicherung erhöht den Aufwand; keine Beschleunigung behauptet. Einzelmesswerte stehen in `writer-result.json`; PHP-Spitzenspeicher ist kein Prozess-RSS- oder Produktionslastversprechen. Netzlaufzeiten sind nicht enthalten. Die Abfragezahl bleibt bei einer und 1.000 Adresszeilen konstant: bisher sechs, neuer Weg 22. Bild-/JSON-Arbeit und Speicher wachsen mit der begrenzten Adresszahl. Renderer und externe Kachelanfragen laufen ohne Datenbanksperren; die abschließende Dateiprüfung bleibt innerhalb der kurzen Schreibtransaktion.


| Adresszeilen | Bisher SQL | Neu SQL | Bisher ms | Neu ms | Bisher PHP-Spitze zusätzlich | Neu PHP-Spitze zusätzlich |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| 1 | 6 | 22 | 31.505 | 42.771 | 80424 Bytes | 64768 Bytes |
| 1000 | 6 | 22 | 35.584 | 56.451 | 1621624 Bytes | 1881160 Bytes |

Der Wiederholbeleg wird über den vollständigen Primärschlüssel gelesen; der gesondert geprüfte `EXPLAIN` zeigt `const`, Schlüssel `PRIMARY`, eine Zeile. Keine JSON-Suche durch die gesamte Audit-Historie. Aktuelle Rechte werden nicht requestübergreifend gecacht; Schemaabfragen laufen ausschließlich über `DatabaseSchema`. Neue Migration 462 und ihre Wiederholung lassen bestehende Belege unverändert. Der repräsentative Zielsystem-Plan-/Lastvergleich für den vollständigen Kartenbetrieb bleibt vor Aktivierung offen.

Nachweise: `../_docs/mandantenfaehigkeit/adresskarten-schreibanschluss-2026-10-20/`. Unveränderte PDF-Ausgaben/Oberflächen wurden in diesem Paket nicht neu visuell abgenommen.

## Upload, Rückweg und nächste Schritte

[Uploadmanifest](adresskarten-schreibanschluss-upload.json), sechs Dateien in Abhängigkeitsreihenfolge:

1. `app/Tenancy/TenantAddressMapFiles.php`
2. `app/Tenancy/TenantAddressMapReader.php`
3. `app/Tenancy/TenantAddressMapForm.php`
4. `app/Tenancy/TenantAddressMapWriter.php`
5. `app/Services/AddressMapSnapshotService.php`
6. `_database/migrations/462_customer_address_map_write_receipts.sql`

Nutzerupload, Migration und Aktivierung bleiben getrennt. Die Bestands-ID-Korrektur benötigt keine Migration. Der neue Writer benötigt vor späterer Verwendung Migrationen 461 und 462, die kontrollierte aktuelle Bestandszuordnung sowie den vollständigen Anschluss aller Leser/Schreiber. Nicht nebenbei weitere ausstehende Migrationen ausführen. Dieses Paket aktiviert keinen neuen Produktionsweg und vergibt keine Rollenrechte.

Rückweg vor Anschluss: neue unbenutzte Klassen und additive Belegtabelle können bestehen bleiben. Für ein Zurücksetzen des Readers dessen zum selben Stand gehörende Abhängigkeiten beachten; keine Dateien, Eigentümer oder Belege pauschal löschen. Die geprüfte Audit-ID-Korrektur unabhängig davon erhalten. Nach späteren produktiven Mandantenschreibvorgängen wäre ein Rückfall auf ausschließlich flache Dateileser nicht kompatibel und ist kein erlaubter Rückweg.

Offen: eigene Kartenrechte in der vorhandenen Administration und bestätigte Wenzel-Erstbelegung; vollständige Controller-/Seiten-/JavaScript-Anbindung einschließlich genehmigter Altformularprüfung; kompatibler Übergang vorhandener Löschformulare; alle weiteren Dateileser, Angebots-/Lead-PDFs und Mandantenbriefpapier; gezielte Migration/Bestandsübernahme; Desktop/Mobil, relevante Zustände, PDF und produktive Schreibabnahme nach konkret freigegebenem synthetischem Testfall. Anschließend vollständige Angebots-Dokumentseite und getrennte Angebotsaktivierung. Die Kundendokument-Abnahme bleibt abgeschlossen, drei genehmigte Testmails sind ausgeschöpft.

Berücksichtigt sind aktuelle Autorität, Mandantentrennung, Integrität, atomare tatsächliche Akteursprotokollierung, begrenzte Arbeit, Wiederherstellbarkeit und Betrieb bei ungeklärtem Abschluss. Keine neue externe URL, Abhängigkeit oder Authentifizierungsänderung. Bestehende NIS2-Einordnung und betriebliche Melde-/Notfallzuständigkeiten nach `07-sicherheit-und-notfall.md` gelten weiter; keine rechtliche Neueinstufung oder Konformitätsbehauptung.


## Fortschreibung 20.10.2026: Schreibpaket hochgeladen, Angebotsdateileser vorbereitet

Lesender Serverabgleich 06:47:14 UTC bestätigt alle sechs Uploaddateien dieses Schreibpakets einschließlich Audit-ID-Korrektur identisch. Dies ersetzt den bisherigen Upload-offen-Status, belegt aber keine Migration/Bestandsübernahme/Aktivierung. Nachtrag für den neuen Angebots-PDF-Datenweg und die Kartenzuordnung jetzt bereitgestellt: [Adresskarten im Angebots-PDF](adresskarten-angebots-pdf.md). Er unterstützt beide Dateipfadformen und schützt die Bildaufnahme vor Ersetzen. Lead-/Einzel-PDF sowie alter Angebots-PDF-Weg, Rechte-/Seitenanschluss und Zielabnahme bleiben vor Umschaltung offen. Neue Mandantendateien weiterhin nicht produktiv durch den Writer erzeugen.
