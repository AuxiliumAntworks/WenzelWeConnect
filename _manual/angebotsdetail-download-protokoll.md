# Angebotsdetail: mandantengebundenes Download-Protokoll

Stand 14.10.2026. Die bestehende Route und `OfferController::downloadLog` bleiben aktiv. Der neue Controller ist noch nicht registriert. Der Rücksprung „Zum Angebot“ steht jetzt im gemeinsamen Seitenkopf; dieser sichtbaren Verschiebung hat der Nutzer ausdrücklich zugestimmt. Die übrigen Beschriftungen, Informationen, Reihenfolge und PDF-Aktion bleiben erhalten. Kein Upload und keine produktive Abnahme.

**Fortschreibung 15.10.2026:** Der Controller ist im Projektordner inzwischen deklarativ geroutet; der abgeschaltete Mandantenmodus fällt weiterhin auf den Bestandscontroller zurück. Browser-Nachprüfung bei 1440/390 px bestanden; auch der schmale mobile Umbruch von „Technische Daten“ ist bereits im Bestandsbild vorhanden. Paket und unveränderte Produktivgrenze: [angebotsdetail-aktionsrouten.md](angebotsdetail-aktionsrouten.md).

## Lesepfad

`TenantOfferDownloadLog` prüft den aktuellen Benutzer, Arbeitsmandanten, das aktive Angebot sowie `view` und `download_log.view` in einer wiederholbaren, datenbankseitig schreibgeschützten Momentaufnahme. `pdf.open` steuert unabhängig die PDF-Aktion. Der globale Sysadminzugriff verwendet die gemeinsame Live-Berechtigung; Konto- und Rollenentzug bleiben wirksam. `TenantOfferDownloadLogController` verwendet den bestehenden View und fällt im nicht aktivierten Modus auf den Legacy-Controller zurück.

`OfferPdfDownloadService::pageData` filtert nur im neuen Aufruf nach `tenant_id` und nicht verborgenem Angebot. Der alte Aufruf ohne Mandantenargument bleibt erhalten. Der neue Aufruf liest Statuslabels ohne Katalog-Seed. Historische Zugriffe, Zähler und technische Details bleiben erhalten. Bei der Kontaktanreicherung des neuen Pfads muss der Kontakt zum Angebotskunden gehören; ein fehlerhafter historischer Verweis gibt so keine fremden Kontaktstammdaten preis. Gespeicherte Protokolle bleiben unverändert. Keine Migration, neuen Abhängigkeiten, Secrets oder externen Runtime-URLs.

## Bereitstellung und Rückweg

Die fünf Laufzeitdateien im Manifest als zusammengehöriges Paket hochladen. Zuvor die drei bestehenden Dateien erneut gegen den Serverstand vergleichen und zwischenzeitliche Änderungen zusammenführen. Der geänderte View verschiebt den genehmigten Rücksprung bereits auf der noch alten Route; die neue Mandantenlogik bleibt ohne Routenänderung inert. Erst zusammen mit vollständiger autorisierter Originalansicht und allen zugehörigen Aktionen die Route deklarativ mit `offers.view` und `tenantReady` auf den neuen Controller umstellen. Vor Aktivierung offene Sitzungen, Rechtewechsel und Gesamtpaket prüfen. Rückweg vor Umschaltung: alte drei Dateien aus Sicherung wiederherstellen, zwei unbenutzte Klassen entfernen. Nach Umschaltung nur den gesamten geprüften Angebotsstand zurücknehmen, ohne einen mandantenoffenen Protokolllesepfad zu aktivieren. Kein Datenbank-Restore.

## Prüfungen und offene Punkte

Synthetische MariaDB-Kette bestanden: bisherige Anzeige/Zähler/Reihenfolge, eigener und fremder Kontaktbezug, Angebots-/Mandanten-/Objektgrenzen, getrennte Rechte, Live-Widerruf, gesperrtes Konto, Sysadmin ohne Mitgliedschaft und Rollenentzug. Public-Download- und Strukturtests sowie PHP-Syntax bestanden. Lokaler Browservergleich des alten und neuen Views mit gemeinsamen CSS-/Header-Assets auf 1440 und 390 px für normale, leere und lange Daten bestanden; Fachtext gleich, nur freigegebener Rücksprung versetzt, PDF-Recht und mobile Tabellenbedienung geprüft. Dies ist eine synthetische Vorschau, keine operative Seite. Vor Übergabe waren alle drei bestehenden Dateien auf Server und im Projekt identisch; die beiden neuen Klassen fehlten dort. Zielsystemprüfung nach Upload und die vollständige Angebotsansicht samt übrigen Altaktionen bleiben offen.

## Sicherheit und Betrieb

Risikogerechter technischer Beitrag zu [NIS2-Richtlinie (EU) 2022/2555](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de) und [NISG 2026](https://ris.bka.gv.at/Dokumente/Bundesnormen/NOR40277627/NOR40277627.html): Mandantentrennung, restriktiver Zugriff auf IP-/Browser-Protokolle, keine ungewollten GET-Schreibvorgänge und Regressionstests. Das NISG 2026 gilt laut RIS seit 01.10.2026. Rechtliche Betreiber-Einordnung, MFA-/Gerätebetrieb, Vorfallmeldung, Backup und Wiederherstellung bleiben betriebliche Aufgaben nach `_manual/07-sicherheit-und-notfall.md`; Code allein belegt keine NIS2-Konformität.
