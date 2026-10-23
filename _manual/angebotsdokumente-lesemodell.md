# Angebotsdokumentübersicht: gemeinsame Datenaufbereitung

Stand 20.10.2026: **isoliert geprüft und mit drei Laufzeitdateien im normalen Projektordner zum Nutzerupload bereitgestellt. Am 20.10.2026 um 06:04:12 UTC alle drei Laufzeitdateien serverseitig identisch bestätigt; noch nicht produktiv abgenommen. Nachweis: `../_docs/mandantenfaehigkeit/adresskarten-bestandszuordnung-2026-10-20/server-final.json`. Die neue Seitenaufbereitung ist noch nicht an die Route angeschlossen.** Keine Migration, Rechtevergabe oder Aktivierung.

## Verhalten und Umfang

`TenantOfferDocumentPage` verbindet Angebotskopf, Originalmails/Archive, verknüpfte Lead-Dateien, Kundendokument-Panel, zulässige Angebotsaktionen und Adresskarten-Metadaten in einer gemeinsamen `REPEATABLE READ, READ ONLY`-Transaktion. Alle Daten und Rechte stammen damit aus derselben Momentaufnahme. Die bestehenden Leser bleiben eigenständig aufrufbar; ihre neuen `inSnapshot()`-Einstiege erfordern eine laufende Transaktion, führen die eigenen Berechtigungsprüfungen aus und beenden die Transaktion des Aufrufers nicht. Der Seitenkoordinator besitzt die Transaktion und rollt bei Fehlern vollständig zurück.

Mandanten-/Angebots-/Kundenbezüge, aktive Konten und globale Sysadmin-Regel bleiben wirksam. Neue Requests sehen zwischenzeitlichen Rechte- und Rollenentzug. Kunden- und Angebotsdokumente behalten ihre bisherigen Felder, Reihenfolge, Downloadentscheidung und Uploadform-Signatur. Historische gelöschte Leads, fehlende Benutzer und abweichende Lead-Kunden innerhalb desselben Mandanten bleiben sichtbar. Fremde oder unzugeordnete Lead-Mandanten werden ausgeschlossen.

Adresskarten entsprechen der **tatsächlich ausgelieferten, bereits dokumentgebundenen** Übersicht: Mandant und aktueller Angebotskunde müssen übereinstimmen. Geladen werden nur ID, Kunde, Titel und Zeitstempel; keine `rows_json`, Bilddateien oder neu erzeugten PDFs. Die separat geprüfte Schreibfunktion kann weiterhin eine historisch anders zugeordnete Karte desselben Mandanten entfernen; dieser Nachtrag erweitert die Anzeige solcher Karten nicht.

Für das angebotsgebundene Kundendokument-Panel wird das Downloadrecht einmal für den identischen Mandanten-/Kunden-/Angebotskontext geprüft. Jede ausgewählte Zeile ist bereits auf genau diesen Kontext beschränkt; der bisherige Ausschluss anderer Dokumenttypen bleibt erhalten. Die Gesamtzahl ergibt sich aus der ohnehin vollständig geladenen Angebotsliste. Das Kundenpanel ohne Angebotsbindung behält seine bisherige Einzelprüfung, Sortierung, Gesamtzahl und Begrenzung auf 100 Zeilen. Kein requestübergreifender Berechtigungscache.

**Schon ohne neue Seitenroute wirksam nach Upload:** Diese Abfragereduktion greift im bestehenden Angebots-Kundendokumentpanel. Die neue vollständige Datenaufbereitung bleibt bis zum späteren Controlleranschluss unbenutzt. Keine View, Route, CSS-/JavaScript-Datei, Beschriftung oder Bedienung geändert. Keine zusätzlichen Nachrichten, Links oder produktiven Testdatensätze.

## Prüfung und Performance

Arbeitskopie `/private/tmp/weconnect-offer-document-page-20261020/work`; eigene MariaDB 10.11 mit Socket, ohne Netzwerklistener, Events aus; ausschließlich synthetische Daten. 56 neue Daten-/Rechte-/Parallelitätsfälle, 33 bestehende Quellenfälle und 154 bestehende Kundendokument-Fälle bestanden. Sieben PHP-Dateien syntaxgeprüft. Der bestehende Testtransport simuliert einen ungeklärten Versandbeleg; die entsprechende Logmeldung ist erwartet, keine echte Mail wurde versendet.

Geprüft sind insbesondere genaue Panelparität zur eingefrorenen Serverreferenz, leere Listen, unbekannter historischer Dokumenttyp, 100-Zeilen-Kundenlimit mit korrekter Gesamtzahl, fehlende optionale Kartentabellen, fehlendes erforderliches Dokumentschema, fremde/fehlende Mandanten, Objektgrenzen, einzelne Aktionsentzüge, gesperrte Konten, globaler Sysadmin ohne Mitgliedschaft, Rollenentzug und technische Sperren. Zwei parallele Datenbankverbindungen belegen die gemeinsame Momentaufnahme für Kopf, Kundendokumente, Karten und Rechte sowie den Entzug im folgenden Request. Der Datenbankbestand bleibt beim Lesen unverändert.

Vergleich auf derselben synthetischen Datenbank mit echtem `AuditedPDO`, jeweils geleertem Schema-Requestcache und unveränderten Berechtigungsdaten. SQL-Zahl aus dem Sessionzähler, Messabfrage abgezogen. Abschließender Messlauf ohne weitere gleichzeitig gestartete Tests:

| Angebotsdokumente | Panel vorher: SQL | Panel nachher: SQL | Neue vollständige Aufbereitung: SQL |
| --- | ---: | ---: | ---: |
| 3 | 87 | 67 | 112 |
| 30 | 546 | 67 | 112 |
| 100 | 1.736 | 67 | 112 |

Bei 100 Zeilen im einzelnen lokalen Messlauf: Panel vorher 342,028 ms / 402.160 zusätzliche Peak-Bytes, nachher 36,437 ms / 357.560 zusätzliche Peak-Bytes. Diese Laufzeiten und PHP-Speicherwerte sind **keine Produktivmessung und kein Last-/Latenzversprechen**; belastbarer struktureller Nachweis ist hier die konstante Abfragezahl. Dateien und externe Dienste werden von dieser Leseaufbereitung nicht verwendet. Keine unnötigen Schreibsperren.

`EXPLAIN` der tatsächlichen Panelabfrage samt Rechtefiltern und der betroffenen Metadaten-/Zählabfragen liegt im Testnachweis. Synthetische Indexformen entsprechen den einschlägigen Migrationen: Angebots-/Mandanten-Kunden-Zuordnung, Zugriffslog nach Dokument/Zeit, Karten nach Kunde/Zeit und Angebots-Karten-Primärschlüssel. Der Optimierer wählt bei der kleinen, überwiegend passenden Dokumenttabelle auch einen vollständigen Scan; das wird nicht als Produktionsplan ausgegeben. Keine neue Indexmigration aus diesem Test abgeleitet. Schemaabfragen laufen ausschließlich über `DatabaseSchema`; Lead-Spalten werden einmal gelesen. `DatabaseSchema`, `AuditedPDO` und `AuditedPDOStatement` bleiben unverändert und wurden als servergleich verifiziert.

Nachweise: `../_docs/mandantenfaehigkeit/angebotsdokumente-lesemodell-2026-10-20/`. Der vorher eingefrorene Panelcode liegt ausschließlich als Testreferenz unter `tests/support/tenant_customer_document_panels_reference.php`.

## Upload und Rückweg

[Manifest mit Hashes](angebotsdokumente-lesemodell-upload.json), ausschließlich diese drei Laufzeitdateien in Reihenfolge:

1. `app/Tenancy/TenantOfferDocumentSources.php`
2. `app/Tenancy/TenantCustomerDocumentPanels.php`
3. `app/Tenancy/TenantOfferDocumentPage.php`

Der Nutzer lädt das abgegrenzte Paket hoch. Keine Migration, kein Assetwechsel und keine Angebotsaktivierung. Tests, Nachweisdateien und Dokumentation sind keine Runtime-Uploadliste. Frischer lesender Serververgleich am 20.10.2026 um 05:03:50 UTC: 28 bestehende Referenzdateien projektgleich, neuer Seitenleser auf dem Server noch nicht vorhanden. Vor Übernahme wurden parallele Änderungen an den betroffenen Projektdateien ausgeschlossen; andere Änderungen blieben erhalten.

Rückweg: die zwei bestehenden Leser aus `server-baseline/` desselben Nachweisordners wiederherstellen; der neue, noch unverbundene Seitenleser kann unbenutzt liegen bleiben. Keine Datenbankrücksicherung oder Änderung an Dokumenten, Audits, Sitzungen und Mandantengrenzen nötig. Nach Upload die bestehende Angebots-Dokumentliste lesend auf Inhalt, Downloadaktionen und Uploadformular prüfen; keine neue Mail oder produktive Schreibaktion hieraus autorisiert.

## Noch offen und Abschlusskriterien

- **Originalmail-Oberfläche abgeschlossen:** Nach Nutzeranmeldung am 20.10.2026 genehmigte Tabellen-/Kopfkorrektur bei 1280/390/320 CSS-Pixeln, gefüllter/leerer Auswahl und Rücksprung produktiv lesend abgenommen. Keine Importaktion ausgelöst. Der neue mandantengebundene Import bleibt separat deaktiviert und produktiv ungeprüft; [Nachweisgrenzen](angebots-originalmail-mandanten.md#lesende-zielabnahme-am-20102026).
- **Kartenwerkzeug als verlinktes Ziel:** Der ausgelieferte `AddressMapController` lädt gespeicherte Karten und PDF-Exporte noch über nicht mandantengebundene Serviceaufrufe. Vor vollständigem Seitenanschluss diese vorhandenen Wege mit aktuellen Kunden-/Kartenrechten absichern und beibehalten; keine stillschweigend entfernten oder funktionslosen Kartenaktionen. Kein produktiver Schreibtest dieses Befunds ausgeführt. Inzwischen sind vier eigene Kartenrechte und der mandantengebundene Leser isoliert geprüft und bereitgestellt; Eigentümerschema, Schreib-/PDF-/Seitenanschluss bleiben offen: [Karten-Nachtrag](adresskarten-leseanschluss.md).
- **Controller/View/Route:** Neue Datenaufbereitung in die bestehenden Ansichten einbinden; sämtliche Ziel-URLs und Aktionen prüfen, Desktop/Mobil mit unverändertem Bestand vergleichen. `/system/offers/documents` bleibt bis dahin am bisherigen Einstieg. Der vorhandene einzelne Kopf-Rücksprung `page_back_action()` ist im unveränderten Quellstand vorhanden; keine neue visuelle Abnahme behauptet.
- **Angebotsaktivierung:** Bleibt separat gesperrt, bis die gesamten zusammenhängenden Angebotswege kompatibel geprüft sind. Die produktive Kundendokument-Abnahme bleibt abgeschlossen. Drei frühere Testmails sind ausgeschöpft; keine weitere Testmail autorisiert.

## Betrieb und Sicherheit

Der Umfang berücksichtigt Mandantentrennung, aktuelle Berechtigungen, konsistente Lesedaten, technische Freigaben, geringe Transaktionsdauer und einen datenverträglichen Dateirückweg. Kein Secret-/MFA-/Kryptografie-, Transport-, Job- oder Abhängigkeitswechsel. Bestehende NIS2-Einordnung und Verantwortlichkeiten nach `07-sicherheit-und-notfall.md` gelten weiter; die offiziellen Rechtsquellen wurden im unmittelbar vorherigen Dokumentpaket am 19.10.2026 geprüft. Dieser technische Nachtrag trifft keine neue rechtliche Unternehmensklassifikation und behauptet keine NIS2-Konformität.
