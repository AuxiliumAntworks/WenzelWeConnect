# Angebotsfilter beim Seitenwechsel erhalten

Stand: 13.10.2026. Lokal geprüft und im Projektordner zum Nutzerupload bereitgestellt. Noch nicht hochgeladen oder produktiv abgenommen.

## Verhalten und Umfang

In „Alle Angebote“ bleiben auch Innendienst, Kundenbetreuer und Disponent beim Wechsel auf andere Seiten und bei der Rückkehr erhalten. Ursache: `processor_id`, `sales_id` und `dispatcher_id` fehlten in der erlaubten Parameterliste von `AdminFilterRouteService`. Die bestehende serverseitige Sitzungsspeicherung und die Bereinigung von Rückkehrlinks verwenden dieselbe Liste. Nur diese drei Parameter für `/system/offers` ergänzt; keine neue Speicherung im Browser oder in der Datenbank.

Bestehende Suchbegriffe, Status, Anbieter, Seitengröße, Sortierung und Seitenzahl bleiben erhalten. Die Zustände von „Alle Angebote“, „Meine Angebote“ und „Meine Freigaben“ bleiben getrennt. Leere Auswahl und „Zurücksetzen“ löschen die entsprechenden Filter weiterhin. Speicherung gilt für die laufende Sitzung, kein neues geräteübergreifendes Benutzerprofil.

## Prüfung

- Produktiv lesend reproduziert: angegebener Link mit Innendienstfilter, Wechsel zum Dashboard und zurück zu `/system/offers`; Personenfilter fehlte anschließend, Seitengröße blieb erhalten. Keine Angebotsänderung, Freigabe oder Nachricht ausgelöst.
- Betroffene Serverdatei vor Entwicklung und unmittelbar vor Bereitstellung per SFTP mit strikter Hostschlüsselprüfung gelesen: bytegleich zur lokalen Ausgangsdatei.
- Isolierte Arbeitskopie: `/private/tmp/weconnect-offer-filter-memory-20261013`.
- `php tests/offer_filter_memory_test.php`: Rückkehr über nackten und scope=all-Menülink, alle Filter, getrennte Ansichten und Sitzungen, Rückkehrlinks mit Parameterfreigabe, POST-Unveränderlichkeit, Leerauswahl, Zurücksetzen und Hintergrundspeicherung bestanden. Derselbe Test scheitert mit der ursprünglichen Datei am Verlust der Filter.
- `php tests/shared_infrastructure_services_test.php` und `php tests/offer_list_person_filter_test.php` bestanden; PHP-Syntax bestanden.
- Isolierte Browserprüfung mit synthetischer bestehender Angebotslisten-Fixture: Wechsel auf andere Seite und zurück bei 1440 und 390 px; Suchbegriff, alle drei Personenfilter und 100 Einträge erhalten. Zurücksetzen bleibt nach erneutem Seitenwechsel wirksam.
- Gemeinsames bestehendes Filter-/Paginierungsmuster unverändert, Filterfläche auf Desktop und Mobil visuell geprüft. Keine CSS-, JS-, View- oder Headeränderung; kein neuer Assetstand nötig. Übersicht hat keine eigene Seiten-Rücksprungaktion; „Zurück“ der Paginierung bleibt Paginierung. Produktiver Seitenkopf nur im Bestand geprüft, Fixture bildet nicht die gesamte produktive Navigation ab.
- `php tools/design-system-audit.php` erfolgreich; Grafikprüfung mit 468 bestehenden Risikosignalen, durch diese reine Parameterlistenänderung unberührt.

## Upload und Rückweg

Einzige Laufzeitdatei: `app/Services/AdminFilterRouteService.php`. Zusätzlich gehören der neue Test, dieses Dokument, der Paketnachweis und der ergänzte Changelog zum Auftrag. Keine Migration, neue Abhängigkeit oder Aktivierung erforderlich. Der Nutzer startet den Upload; kein Serverupload durch den Agenten. Bestehende/parallele Git-Änderungen sind nicht Bestandteil dieses Pakets und wurden erhalten.

Vor Upload Datei sichern; bei inzwischen abweichendem Serverstand erneut abgleichen. Rückweg: ausschließlich diese Datei aus der Sicherung wiederherstellen, keine Datenbank zurückspielen. Nach Upload normal neu laden, gewünschten Filter einmal neu setzen (bereits verlorene Auswahl lässt sich nicht rekonstruieren), eine andere Seite öffnen und über „Alle Angebote“ zurückkehren. Produktive Desktop-/Mobilabnahme und Prüfung des tatsächlichen Rückkehrzustands bleiben bis zum Nutzerupload offen.

## Sicherheitsbezug / NIS2

Risikogerechte Änderung ausschließlich an der erlaubten Filterparameterliste. Keine Secrets, zusätzlichen Endpunkte, externen Laufzeitquellen, Zugriffsrechte, Abhängigkeiten oder Geschäftsdatenänderungen. Bestehende Eingabebegrenzung, interne Rückkehrziele, Sitzungsgrenzen, Authentifizierung, Geräteprüfung, Sysadmin- und Datensatzberechtigungen bleiben wirksam. Der Schutz in `AdminFilterMiddleware`, unmandantierte Legacy-Sitzungsfilter nicht in aktivierte Mandanten-Anfragen zu übernehmen, bleibt unverändert; dieser Patch aktiviert keinen Mandantenpfad. Tests prüfen Sitzungstrennung, erlaubte Rückkehrparameter und unveränderte fachliche Personenfilter.

Offizielle Grundlage am 13.10.2026 geprüft: [NIS2-Richtlinie](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de) (Direktabruf durch JavaScript-Prüfung begrenzt) und [österreichisches NISG 2026 im RIS](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065), insbesondere Anwendungsbereich §§ 24–28 und Inkrafttreten/Übergänge § 51 (neun Monate nach Kundmachung, nächstfolgender Monatserster; spezielle Übergänge bleiben gesondert). Rechtliche Betroffenheit bleibt betreiberbezogen offen; die Filterkorrektur trifft hierzu keine Entscheidung und behauptet keine Konformität. Zuständigkeiten, Vorfallbewertung/Meldungen sowie Backup bleiben beim Betrieb nach `07-sicherheit-und-notfall.md`; keine neuen Betriebsjobs.
