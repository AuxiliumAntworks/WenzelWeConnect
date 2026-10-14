# Angebotsdetail: bestätigter Übergang alter Entfernen-Links

Stand 14.10.2026. Nutzerentscheidung „ja“ umgesetzt und lokal geprüft; drei Laufzeitdateien im Projektordner für den Nutzerupload bereitgestellt. Kein Upload durch den Agenten, keine Routenumschaltung, Aktivierung oder produktive Abnahme.

## Verhalten und Berechtigung

Ein vollständig unsignierter alter Entfernen-Link führt nach Anmeldung, Betriebs-/Modul-/Editorprüfung, ausgewähltem Arbeitsmandanten, aktueller Bearbeitungsberechtigung, Angebotszuordnung, Sperrprüfung und Bausteinzuordnung mit HTTP 303 zur aktuellen Angebotsansicht. Der neue Prüfdienst verwendet eine eigene, konsistente READ-ONLY-Transaktion. Er entfernt nichts, erzeugt keinen Aktionstoken und ändert keine Angebots-, Katalog- oder Protokolldaten. Der anschließend reguläre Ansichtsaufruf behält seine bereits vereinbarte automatische Struktur-/Einleitungspflege mit Bearbeitungsrecht; diese ist kein Teil dieses Leseprüfdienstes.

Direkt bei den Angebotsbausteinen erscheint der genehmigte Hinweis: Die Ansicht wurde aktualisiert, kein Baustein entfernt; den aktuellen Stand prüfen und erneut „Entfernen“ klicken. Der vorhandene Bearbeitungszusatz `confirm_sent_block_edit=1` bleibt beim Aktualisieren erhalten. Der Marker `remove_link_refreshed=1` zeigt lediglich diesen Hinweis und erteilt keine Rechte. Die bestehende `uk-alert-primary`-Komponente mit `role="status"` folgt `_docs/grafik-und-designregeln.md`, „Status, Badges und Hinweise“. Der Rücksprung bleibt über `page_back_action()` einmal im gemeinsamen Kopfbereich.

Erst ein erneuter bewusster Klick auf einen aus der neuen Momentaufnahme signierten Link darf den vorhandenen Schreibdienst aufrufen. Sitzung, tatsächlicher Akteur, Mandant, Arbeitsbereich, konkrete Instanz und Revision bleiben gebunden. Der Schreibdienst prüft aktuelle Rechte und Revision erneut in seiner Transaktion. Zwischenzeitlich gespeicherte Inhalte und Rechteentzug werden nicht übergangen. Verwaltete Gruppen führen weiterhin zuerst zum bestehenden Gruppen-Löschdialog.

Nur wenn beide Signaturfelder fehlen, kommt der Übergang infrage. Teilweise vorhandene, leere oder beschädigte Signaturen werden abgewiesen; keine Rückstufung auf einen unsignierten Schreibweg. Nichtkanonische/fehlende/zu große IDs, fremde Mandanten oder Instanzen, fehlende Rechte, Kontosperre und entzogene Sysadmin-Rolle werden abgewiesen. Aktive globale Sysadmins benötigen weiterhin keine Einzelgrants oder Mitgliedschaften; fachliche Sperren bleiben bestehen. Der bestehende Controller blockiert POST/HEAD, Prefetch, Rollenansicht und Impersonation unverändert.

## Upload und Rückweg

Die vorhandenen signierten Linkkomponenten und der vollständige Baustein-Entfernungsdienst sind Voraussetzung (Vorgänger: `angebotsdetail-entfernen-links.md`). Beim lesenden Serververgleich am 14.10.2026 waren die abgefragten Komponenten einschließlich `TenantOfferBlockRemoval.php` vorhanden und gleich dem Ausgangsstand im Projekt. Das frühere Hindernis „Backenddatei fehlt auf Server“ ist damit für diese geprüften Dateien erledigt. Dies ist keine Aktivierungsfeststellung.

Nur diese drei Laufzeitdateien in der angegebenen Reihenfolge hochladen; Prüfsummen stehen in `angebotsdetail-entfernen-uebergang-upload.json`:

1. `app/Tenancy/TenantOfferBlockRemovalRefresh.php` – neuer, ausschließlich lesender Prüfdienst.
2. `app/Http/Controller/TenantOfferBlockRemovalController.php` – vorbereiteter Altlinkzweig.
3. `app/Views/offers/show.php` – genehmigter Hinweis innerhalb der vorhandenen Bausteinfläche.

Keine Migration, neue Einstellung, Cronaufgabe, Bibliothek, PDF-, CSS- oder JavaScript-Laufzeitänderung. Bestehende Assetversionen bleiben erhalten. Tests und Nachweise sind keine Webserver-Voraussetzung. Kein pauschaler Upload des kumulierten Backendmanifests. Vor Upload die beiden vorhandenen Laufzeitdateien sichern und das vorherige Nichtvorhandensein des neuen Prüfdienstes festhalten. Vor Aktivierung kann der vorherige Controller-/Viewstand wiederhergestellt und der dann ungenutzte Prüfdienst entfernt werden; keine Datenbank zurückspielen. Ein Rückweg nach späterer Routenaktivierung muss im Gesamtpaket erneut nachgewiesen werden.

Beim Abschlussabruf waren betroffene Laufzeitdateien unverändert. Parallel wurde eine Route für PDF-Vorlageneinstellungen ausgeliefert; die Differenz betrifft nicht die Angebots-/Entfernen-Routen und gehört nicht zu diesem Paket. Parallele Kundenbetreuer-, Transportarten- und Vorlageneinstellungsarbeiten bleiben erhalten. Der eigene Eingriff in die Angebotsview ergänzt ausschließlich den genehmigten Hinweis.

## Prüfnachweise und Grenzen

41 Controllerfälle einschließlich alter Links ohne Mandantenparameter, erhaltener Bearbeitungsbestätigung, unverändertem Signaturschutz und falschen IDs. Fünf native erste-/zweite-Klick-Zweige: normaler Baustein, Altgruppe, verwaltete Gruppe, bereits deaktivierte Instanz und ausgeschaltete Leistungsgruppenfunktion. Erster Prüfdurchlauf jeweils ohne Änderungen an Daten/Katalog/Audit; zusätzlich echter `AuditedPDO`, Sysadmin ohne Grant/Mitgliedschaft, gesperrtes Konto, Rollenentzug, Mandanten-/Instanzgrenzen, fachliche Sperre und eigene Transaktionsgrenze. Speicherung nach dem zweiten Klick sowie inzwischen gespeicherter Inhalt und Rechteentzug geprüft. Die bestehende native signierte Entfernen-/Workflowkette besteht ebenfalls.

Fünf Legacy-Ansichtsausschnitte sind bytegleich, 13 gerenderte signierte Links überprüft. Zehn Desktop-/Mobilpaare (1440/390 px; normal, lang, leer, gesperrt, Intermodal) sind pixelgleich. Acht neue Hinweiszustände (normal, lang, leer, gesperrt auf beiden Breiten) gerendert; normale Desktop-/Mobilgesamtflächen visuell gelesen. Maus/Tastatur übergeben den alten Link an den isolierten Controlleradapter; dessen geprüfter 303-Zielpfad wird ausdrücklich in der lokalen Ansicht dargestellt und anschließend ein signierter zweiter Klick ausgeführt. Zehn betroffene PHP-/JavaScript-Dateien bestehen Syntaxprüfungen.

Die Browserprüfung verwendet synthetische Daten und Originalsektionen/Komponenten; Controllerumgebung ist simuliert, Datenbanknachweise laufen dagegen auf isolierter echter MariaDB. Kein vollständiger produktiver Seitenaufruf, produktiver Schreibtest, Nachrichtenversand oder PDF-Vergleich. Die erste Browserfassung konnte eine simulierte HTTP-Weiterleitung nicht abbilden; die Prüfung wurde auf den tatsächlichen Zielpfad und dessen explizite lokale Darstellung umgestellt. Ein mehrdeutiger Statusselektor wurde auf die betroffene Bausteinfläche begrenzt. Der abschließende Lauf besteht. Nachweise: `../_docs/pruefnachweise/angebots-entfernen-uebergang/`.

## Betrieb und NIS2

Sicherheitsbeitrag: keine Mutation aus einem alten unsignierten Link; frische Mandanten-/Akteursprüfung, unveränderter HMAC- und Versionsschutz beim zweiten Klick, keine neuen Secrets/Abhängigkeiten. Vorhandene Anmeldung/MFA/Geräteprüfung und Protokollierung des tatsächlichen Schreibvorgangs bleiben erforderlich. Betriebsverantwortliche sichern Dateien, überwachen Fehler und behandeln Vorfälle nach `07-sicherheit-und-notfall.md`; Logmaskierung von Signaturparametern bleibt Voraussetzung der Gesamtaktivierung.

Offizielle Grundlagen am 14.10.2026 erneut geprüft: [NIS2-Richtlinie](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de), insbesondere Artikel 20/21/23 (erneuter Volltextabruf durch Browserprüfung begrenzt), und [NISG 2026 im RIS](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065), Anwendungsbereich §§ 24–28 sowie Inkrafttretens-/Übergangsbestimmungen § 51. Die konkrete Betroffenheit und organisatorische Pflichten bleiben betreiberbezogen zu klären; keine neue rechtliche Einordnung oder NIS2-Konformitätsbehauptung durch dieses technische Paket.

## Noch offen vor Aktivierung

Die Altlinkentscheidung ist umgesetzt und lokal geprüft. Offen bleiben der vollständige autorisierte Detailaufrufer mit Gruppen- und Entfernen-Kontext aus derselben Momentaufnahme, zusammenhängende deklarative Routenanbindung, Kompatibilitätsabnahme der vollständigen Seite und offenen Sitzungen sowie Zielsystemprüfung. Kein Umschalten einzelner Routen, solange die Gesamtanbindung und der Rückweg nicht nachgewiesen sind. Die produktive Bestandsroute bleibt unverändert.
