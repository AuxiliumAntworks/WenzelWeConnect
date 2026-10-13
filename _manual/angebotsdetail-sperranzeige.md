# Angebotsdetail: Sperranzeige und gemeinsame Regression

Stand: 12.10.2026. Abgegrenztes Backendpaket für die vorbereitete vollständige Angebotsansicht. Keine Routen-, Design- oder Aktivierungsänderung.

## Umsetzung und Bestandsschutz

`TenantOfferShowState` liefert zusätzlich `offerBlocksLocked` und `offerEditLockReason`. Beide Werte entstehen aus dem bereits autorisierten Angebot innerhalb derselben Lesetransaktion wie Status, Freigaben und die übrigen Detaildaten. Verwendet werden die unveränderten produktiven Regeln von `OfferEditLockService`. Eine Anzeige entsperrt nichts und erteilt keine Schreibberechtigung; Schreibdienste prüfen weiterhin aktuell und innerhalb ihrer eigenen Transaktion.

Statussperre, Versand-/Download-/Antwortzeitpunkte und vorhandene Entsperrzeit bleiben getrennt wirksam. Eine spätere Übermittlung kann die Versandentsperrung überholen; eine Statussperre bleibt auch nach einer Versandentsperrung wirksam. Das bestehende reine Anzeigeverhalten für `approval_status` wurde nicht stillschweigend verschärft. Globale Sysadmins umgehen keine fachliche Sperre.

## Nachweise

Der tatsächliche Serverstand von Sperrdienst, bestehendem Detailcontroller und Statusadapter wurde lesend per SFTP aufgenommen. Die neue eingefrorene Testreferenz verändert nur den Klassennamen. Keine produktiven Angebote geöffnet oder verändert, keine Nachrichten versandt.

Die alte Prüflistenfixture wird mit der bestehenden Migration 354 und ausschließlich synthetischen Daten ergänzt. Der eingefrorene Bestandsleser läuft – wie produktiv – mit ausgeschaltetem Angebots-Pilotmodus. Anschließend laufen expliziter Snapshot und Mandantenadapter mit eingeschaltetem Pilotmodus und verbotenem globalem PDO. Bestehende Mandanten- und Schreibschutzprüfungen bleiben erhalten. Migration 354 ist nur eine reparierte Testvoraussetzung dieses Pakets, kein neuer Produktions-Migrationsauftrag.

Der Historientest umfasst jetzt die gesamte Detailkette bis Preislisten-/Kooperationsbezügen, danach Kommentare und historische Disposition. Vorher war er wegen der fehlenden Lagerlogistik-Testvoraussetzung auf Kopf und Kontakte begrenzt. Bestanden: 33 neue Sperr-/Entsperrvergleiche; 23 vollständige Prüflisten- und 21 Adaptervergleiche; bestehende Kopf-, Kontakt-, Zähler-, Positions-, Baustein-, Status-, Relations-, Kommentar-/Disponenten- und Workflowprüfungen. Beide nativen Programme endeten mit Exit 0. Schreibschutz, globale PDO-Sperre, Mandantengrenzen, Konto-/Rollenentzug, Sysadmin und echte parallele Verbindungen sind eingeschlossen. Absichtlich ausgelöste Fehler-/Readonly-Meldungen im Log gehören zu den negativen Testfällen.

Prüfbefehle: `php tests/tenant_offer_show_relations_mariadb_test.php` und `php tests/tenant_offer_show_history_mariadb_test.php`, jeweils mit `WECONNECT_TRANSITION_TEST_RUNTIME` auf der markierten isolierten Testinstanz. PHP-Syntaxprüfung der fünf PHP-Paketdateien. Evidenz: `/private/tmp/weconnect-offer-detail-continuation-20261012/evidence/`.

Es wurde keine View bearbeitet. Bestehender gemeinsamer Seitenkopf mit `page_back_action()` bleibt erhalten. Die spätere Gesamtseiten-Anbindung benötigt weiterhin visuelle Desktop-/Mobilprüfung und Prüfung des ausgelieferten Zielstands. Daten-/HTML-Vergleiche sind keine produktive Oberflächenabnahme.

## Katalogpflege: Entscheidung bestätigt

Nutzerentscheidung 12.10.2026: einmalige Pflege bei Bereitstellung. Separates geprüftes Paket mit Vorschau, atomarem Abschlussnachweis und zwei Bereitstellungsstufen: [Katalogvorbereitung](angebotsdetail-katalogvorbereitung.md). Keine erneute Fachentscheidung erforderlich. Die Sperranzeige selbst bleibt unverändert.

## Upload und Rückweg

Einzige Laufzeitdatei: `app/Tenancy/TenantOfferShowState.php`. Tests/Referenz und Dokumentation verbleiben für Nachvollziehbarkeit im Projekt; sie müssen nicht auf den Webserver. Keine Migration, Konfigurationsänderung, neue Abhängigkeit oder Aktivierung für dieses Delta. Den Upload startet der Nutzer. Vor Ersetzen die vorhandene Datei sichern; Rückweg ist die vorherige Datei, ohne Datenbank-Restore. Prüfsummen und Voraussetzungen stehen in `angebotsdetail-sperranzeige-upload.json`. Keine Freigabe für einen kumulativen Projekt-Komplettupload ableiten.

## Sicherheit und Betrieb

Im betroffenen technischen NIS2-Umfang: Mandantentrennung, aktuelle Konto-/Rollenprüfung, konsistente Anzeige, Schutz vor unbeabsichtigten Schreibwirkungen sowie reproduzierbare Regressionen. Keine Änderung an MFA, Authentifizierung, Secrets, Kryptografie, Versand oder Jobs. Die am selben Tag geprüften offiziellen Grundlagen und die Grenzen der rechtlichen Einordnung stehen in `angebotsdetail-kommentare-disponenten.md`; betriebliche Zuständigkeiten, Vorfall- und Wiederherstellungsprozesse in `07-sicherheit-und-notfall.md`. Keine NIS2-Konformität oder rechtliche Betreiberbetroffenheit durch dieses Paket behauptet.
