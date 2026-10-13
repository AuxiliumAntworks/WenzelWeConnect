# Angebotsbausteine mit Pfeilen sortieren – 13.10.2026

## Auftrag und Verhalten

Nutzerauftrag: Leistungsgruppen sowie jeden Bereich und jeden Baustein mit Hoch-/Runter-Pfeilen ausstatten. Ausdrücklich bestätigt: innerhalb der jeweiligen Ebene. Bereiche verschieben sich mit ihren Unterbausteinen; einzelne Bausteine bleiben in ihrem Bereich. Die bestehenden festen Deckblatt-/Einleitungspositionen bleiben erhalten; ihre Pfeile sind deaktiviert. Erste/letzte Positionen deaktivieren die jeweilige Richtung. Gesperrte Angebote behalten ihre vorhandene Sperranzeige.

Die gemeinsame Angebotsstruktur, Nummerierung sowie Logistik- und Kontakt-PDF-Ausgabe berücksichtigen bewusst gespeicherte Reihenfolgen. Ohne Pfeilaktion bleibt die bisherige Struktur maßgeblich. `offer_manual_order` in den vorhandenen Instanzdaten enthält ausschließlich eine numerische Position, keine Fremd-IDs. Kopien behalten damit keine Sortierbezüge auf das Original. Vorhandene Gruppenverschiebung und Zuordnung berücksichtigen die Pfeilreihenfolge. Inhalte, Zugehörigkeiten und Status werden nicht umgeschrieben.

## Upload

Die folgenden neun PHP-Dateien liegen an ihren vorgesehenen Pfaden im normalen Projektordner. Nur dieses Paket hochladen, keine pauschale Projektsynchronisierung. Reihenfolge: neuer Service zuerst, danach übrige Services/Renderer, Angebotsansicht und neue Teilansicht zuletzt zusammen bereitstellen. Die neue Teilansicht muss vor der geänderten Angebotsansicht vorhanden sein.

- `app/Services/OfferManualOrder.php`
- `app/Services/OfferStructureLayout.php`
- `app/Services/OfferServiceGroupLayout.php`
- `app/Services/OfferServiceGroupService.php`
- `app/Services/OfferBlockEditSaveService.php`
- `app/Services/OfferLogisticsContextService.php`
- `app/Views/OfferContactRenderer.php`
- `app/Views/offers/service-groups/arrows.php`
- `app/Views/offers/show.php`

Keine Migration, keine geänderten JS-/CSS-Dateien, keine neuen Abhängigkeiten, URLs oder Einstellungen. Der bestehende aktivierte Leistungsgruppen-Speicherweg wird verwendet. Hashes: `angebotsbausteine-sortierpfeile-upload.json`. Tests und Handbuch sind Entwicklungsnachweise, kein zusätzlicher Laufzeitupload.

## Prüfung und Grenzen

- Vorher: aktueller produktiver Angebotsablauf lesend aufgenommen; fehlende Gruppen-/Child-Pfeile bestätigt. Alle sieben geänderten bestehenden Laufzeitdateien unmittelbar vor Übergabe per SFTP mit dem lokalen Ausgangsstand verglichen; identisch. Zwei Laufzeitdateien sind neu. Kein Produktionsdatensatz geändert, keine Freigabe, Nachricht oder Statusaktion ausgelöst.
- Isolierte Arbeitskopie und zwei lokale MariaDB-Instanzen mit `--skip-networking`, deaktivierten Events und ausschließlich synthetischen Daten.
- Bestandene Prüfungen: PHP-Syntax, Klassenimporte, gemeinsame Struktur/Nummerierung, Destination-/Frachtreihenfolge, alter Drag-and-drop-Ablauf, Editor-Speichern mit Erhalt der Sortierdaten, Gruppen mit Inhalt, Drei-Gruppen-Wechsel zwischen Pfeilen und vorhandenem Dialog, erste/letzte Position, Umkehrung, erneutes Laden, automatische Strukturpflege und PDF-Kinderfolge.
- Native MariaDB: normaler Bearbeiter, globaler Sysadmin, gesperrtes Konto, Rollenentzug, fremde IDs, veraltete Revision, ungültige Richtung und atomarer Rollback bei Protokollfehler geprüft.
- Mandantenregression: bestehender vollständiger Workflow-Test einschließlich 14 Serverreferenz-Vergleichen; neue Pfeilaktion verwendet den berechtigten Strukturstand und lehnt fremde Mandanteninstanzen ab.
- Firefox-Vorschau der tatsächlichen Baustein-View: Desktop 1280 px und Mobil 390 px, lange Gruppennamen, Grenzpfeile, gespeicherte Gruppen-/Child-Verschiebung, eingeklappte Gruppe und Tastaturfokus geprüft. Die mobile Tabelle bleibt horizontal scrollbar; Pfeile lassen sich per Tastatur erreichen. Gemeinsames bestehendes `w-icon-button`-/`w-table-actions`-Muster, keine neuen Styles. Rücksprung weiterhin genau einmal über `page_back_action()` im gemeinsamen Kopf; lokal/produktiv lesend in der Accessibility-Struktur geprüft. Die isolierte Vorschau ersetzt nicht die abschließende Prüfung des produktiven Mandantenthemas.
- Kontakt-PDF mit tatsächlichem Renderer vor/nach Sortierung als mPDF gerendert und visuell verglichen; Reihenfolge und fortlaufende Nummern geändert, Abschnittsgestaltung erhalten. Das vollständige operative Angebots-PDF wurde nicht testweise verändert.
- Grafikprüfung: 459 vorhandene Risikosignale im kopierten Scope; keine neuen CSS-Regeln. Unbeteiligte Designstellen wurden nicht geändert.

Nachweise und Sicherung: `/private/tmp/weconnect-order-arrows-20261013/`, insbesondere `database-tests.log`, `tenant-tests.log`, `graphics.log`, `contact-before.pdf`, `contact-after.pdf` und `handoff-before/`. Dauerhafte Regressionen liegen unter `tests/offer_arrow_*` sowie `tests/support/offer_arrow_order_cases.php`.

## Sicherheit / NIS2 im betroffenen Umfang

POST mit bestehendem CSRF-Schutz und vollständiger Angebotsrevision. Aktuelle Konto-/Rollen-/Mandantenberechtigung, fachliche Angebotssperre und technische Betriebsfreigabe bleiben wirksam; Schreiben und Audit erfolgen in derselben Transaktion. Kein Zugriff auf fremde Instanzen, kein neuer Datenexport, kein Secret, keine zusätzliche Lieferkettenabhängigkeit. Die genannten Negativtests belegen diese technischen Maßnahmen; organisatorische Pflichten werden dadurch nicht als erfüllt behauptet.

Rechtsgrundlagen und betriebliche Einordnung bleiben wie im unmittelbar vorherigen Arbeitspaket: [Richtlinie (EU) 2022/2555, Art. 20/21/23](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de), [österreichisches NISG 2026, insbesondere § 51](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065), `_manual/07-sicherheit-und-notfall.md`. Keine NIS2-Konformitätsbehauptung; rechtliche Betroffenheit und betriebliche Zuständigkeiten bleiben beim bestehenden Betreiberprozess.

## Rückweg und offene Abnahme

Vor Upload die sieben ersetzten Serverdateien sichern. Bei einem Oberflächenproblem zunächst ausschließlich die vorherige `app/Views/offers/show.php` wiederherstellen und den neuen Sortier-Service sowie die Leser beibehalten. So werden keine neu gespeicherten Reihenfolgen durch einen alten Editor verloren oder ausgeblendet. Keine Datenbank zurückspielen. Das vollständige Paket erst nach Prüfung zwischenzeitlicher Änderungen zurücknehmen.

Status: lokal geprüft und im Projektordner bereitgestellt. Upload durch den Nutzer ausstehend. Produktive Abnahme offen: nach Upload normales Neuladen, Pfeile/Grenzen/Klappzustand und Kopf auf Desktop/Mobil kontrollieren; ein ausdrücklich freigegebenes Testangebot verschieben, neu laden und PDF vergleichen. Bestehende Versand-/Freigabe-/Archivwege wurden nicht produktiv ausgelöst. Keine Aussage, dass die neue Oberfläche bereits produktiv abgenommen ist.
