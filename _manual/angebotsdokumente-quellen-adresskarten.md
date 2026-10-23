# Angebotsdokumente: Quellen und Adresskarten

Stand 20.10.2026: **Das Paket vom 19.10. ist auf dem Server vorhanden; die gemeinsame Route liegt inzwischen in der nachfolgenden Originalmail-Fassung vor. Keine Angebotsaktivierung oder produktive Fachabnahme dieser neuen Mandantenwege.** Lesender Nachweis 04:56:33 UTC unter `../_docs/mandantenfaehigkeit/angebotsdokumente-lesemodell-2026-10-20/server-before.json`. Die Kundendokument-Abnahme bleibt abgeschlossen. Für den Quellenleser liegt inzwischen ein gesonderter, noch nicht hochgeladener Nachtrag vor: [gemeinsame Datenaufbereitung](angebotsdokumente-lesemodell.md).

## Umfang und Entscheidung

`TenantOfferDocumentSources` bereitet Originalmails, direkte Angebotsdateien/Archive und verknüpfte Lead-Dateien mit Angebotskopf in einer gemeinsamen READ-ONLY-/REPEATABLE-READ-Momentaufnahme auf. Aktueller Mandant, Angebotsobjekt sowie `view` und `documents.view` werden gemeinsam geprüft. Bestehende Felder, Sortierung, fehlende historische Benutzer und gelöschte Leads bleiben erhalten. Ein inzwischen abweichender Lead-Kunde bleibt innerhalb desselben Mandanten zulässig wie beim bestehenden Download; fehlende oder fremde Lead-Mandanten werden niemals aus dem Angebotsbezug abgeleitet. Keine Datei wird gelesen, kein historischer Datensatz nachgepflegt. Der Dienst ist noch nicht an die vollständige Dokumentübersicht angeschlossen.

Nutzerentscheidung 19.10.2026: **„Bestehendes Angebots-Bearbeitungsrecht verwenden“** für die Adresskarten-Zuordnung, zusammen mit Kunden-Lesezugriff und Mandantenzuordnung der Karte. Es werden keine neuen Rechte vergeben. `TenantOfferAddressMaps` prüft diese Rechte innerhalb der SERIALIZABLE-Transaktion, bindet Angebot und Karte, erhält die bisherigen Status-/Versandsperren und protokolliert Änderung und tatsächlichen Akteur atomar. Globale aktive Sysadmins benötigen keine Mitgliedschaft oder Einzelgrants; Kontosperre, Rollenentzug und technische Bereichsfreigaben gelten weiterhin.

Vorhandene Zuordnen-/Entfernen-Semantik bleibt bestehen: derselbe Zuordnungseintrag wird neu angelegt, gespeicherte Karte und Bild bleiben unverändert; eine historisch einem anderen Kunden zugehörige Karte desselben Mandanten kann weiterhin entfernt werden. Kein zusätzliches Freigabestatus-Verbot: Die vorhandenen Status-/Versandsperren werden exakt wiederverwendet, einschließlich Review und bestehender Versandentsperrung. Fehlende Bilddatei oder Auditfehler rollen Zuordnung und Angebotszeitstempel zurück. Es wird kein PDF erzeugt oder verändert.

Der neue Controller verbindet die bestehende POST-Route `/system/offers/address-map` deklarativ mit dem Dienst. Anmeldung, bestehende globale Rechte, CSRF, Arbeitsmandant, Rollenansicht und technische Betriebsprüfung bleiben vorgeschaltet. Alte offene Formularfelder bleiben unverändert nutzbar; kein neuer Bestätigungsschritt. Bei ausgeschaltetem Angebotsmodus führt derselbe Controller ausschließlich zum unveränderten bisherigen Controller. Fehler enthalten keine SQL-/Secret-Details. Keine zusätzliche Mail oder produktive Zuordnung ausgeführt.

## Uploadumfang und Rückweg

Vier Laufzeitdateien, neue Abhängigkeiten zuerst und Routen zuletzt:

1. `app/Tenancy/TenantOfferDocumentSources.php`
2. `app/Tenancy/TenantOfferAddressMaps.php`
3. `app/Http/Controller/TenantOfferAddressMapController.php`
4. `app/Http/routes.php`

Exakte Hashes: [Uploadmanifest](angebotsdokumente-quellen-adresskarten-upload.json). Tests und Dokumentation sind getrennt aufgeführt. Keine neue Migration, Assetversion, Rechtebelegung oder Aktivierung. Bestehende vollständige Mandanten-/Kunden-/Angebots-/Karten- und Audit-Schemata sind Voraussetzung; insbesondere eine ausdrückliche `customer_address_maps.tenant_id`-Zuordnung. Keine automatische Bestandszuordnung. `OfferReadMode` bleibt produktiv ausgeschaltet.

Vor Upload den aktuellen Serverstand erneut gegen das Manifest abgleichen und die bisherige Routenfassung sichern. Der Nutzer lädt ausschließlich das abgegrenzte Paket hoch; kein Ordner-/Projektupload. Bei paralleler Routenänderung nur den einen deklarierten Adresskarten-Einstieg übernehmen und erneut prüfen. Rückweg vor Aktivierung: den bisherigen Routenverweis wiederherstellen; neue unbenutzte Klassen können liegen bleiben. Keine Datenbankrücksicherung oder Mandantengrenzen-Umgehung.

## Prüfungen und Grenzen

Isolierte Arbeitskopie `/private/tmp/weconnect-offer-document-overview-20261019/work`, eigene lokale MariaDB 10.11 ohne Netzwerklistener, ausschließlich synthetische Daten; Testdatenbanken werden entfernt. Produktionskonfiguration, Sessions und Dokumentdateien wurden nicht in diese Arbeitskopie übernommen. Lokale Composer-Abhängigkeiten werden nur lesend verwendet.

- 33 Quellenprüfungen: exakte produktive SQL-Projektionen und Reihenfolge, historische Anzeige, fremde/unzugeordnete Leads, Objekt-/Aktions-/Kontogrenzen, Sysadmin, Entzug, technische Sperre, optionales Altschema, fehlende Tabellen, Rollback und zwei gleichzeitige Verbindungen. Sämtliche synthetischen Tabellen bleiben beim Lesen unverändert.
- 39 Adresskartenprüfungen: Zuordnen/Entfernen gegen den ausgelieferten Dienst, Zeitstempel/Reihenfolge, unveränderte Karte/Bilddatei, eigene/fremde/unzugeordnete Karten, bestehende Sperren/Entsperrung, alte Kundenbezüge, Rollen-/Kundenrechte, gesperrter Sysadmin, persönliche Verweigerung, technische Sperren, atomarer Audit-Rollback, parallele Eigentümeränderung und Sperre konkurrierenden Rechteentzugs.
- 16 Controller-/Routerfälle: tatsächliche Routendeklaration und Router-Ausführung, alte Felder, bisheriger Fallback, Anmeldung/Rechte/CSRF/Modulzugang, Rollenansicht, Kontextwechsel und generische technische Fehler. Authentifizierung und Speicheraufruf sind in diesen Controllerfällen Testdoubles; die echten Datenbank-/Berechtigungsdienste sind separat nativ geprüft. Dies ist kein Nachweis einer echten Browser-/Login-/HTTP-Sitzung.
- Bestehender Lead-Dokument-Downloadtest einschließlich seiner gesamten Angebotsworkflow-Regression bestanden. Der erste Lauf hatte in der isolierten Kopie fehlende Test-Migrationsdateien; nach Ergänzung dieser Voraussetzungen bestanden. Erwartete simulierte Fehler bei Versand/Klärung werden im Regressionstest abgefangen; kein Echttransport.
- Zehn PHP-Syntaxprüfungen bestanden. Fünfzehn vorhandene produktive Referenzdateien abschließend lesend projektgleich; drei neue Klassennamen auf dem Server noch nicht vorhanden. Serverzeit und Hashes im Nachweisverzeichnis.

Keine View, CSS-/JavaScript-Datei, Beschriftung oder Anordnung geändert. Der vorhandene Kopf-Rücksprung in `offers/documents` bleibt unverändert. Daher keine neue visuelle Abnahme behauptet; die künftige vollständige Seitenanbindung muss weiterhin auf Desktop/Mobil und im Zielsystem geprüft werden. Bekannte mobile Bestandsdarstellung wird durch diesen Nachtrag nicht umgestaltet.

## Offener vollständiger Seitenanschluss

Serverinventar: 139 GET-/POST-Deklarationen unter `/system/offers…`, davon 67 ohne `tenantReady`. Dieser vorbereitete Nachtrag markiert genau die Adresskarten-POST-Route als bereit (lokal danach 66); das ist keine Gesamt-Fachabnahme. `/system/offers/documents` bleibt unverändert am bisherigen Einstieg.

Als Nächstes: vorhandene Mail-Inbox-/Originalmail-Zuordnung `/system/offers/source-mail-attach` mandantengebunden und kompatibel anschließen; vollständigen Seitenkoordinator einschließlich Kundendokument-Panels, Adresskarten und zulässigen Aktionen zusammenführen. Erst nach vollständiger HTTP-/Fach-/Desktop-/Mobilparität die Dokumentübersicht und später den allgemeinen Angebotsmodus umschalten. Kein bestehender Button darf wegen einer bloßen Routenzählung verschwinden oder ins Leere führen. Die drei früher genehmigten Testmails sind verbraucht; keine neue Testmail oder öffentliche Freigabe hieraus autorisiert.

## Betrieb und Sicherheit

Die Änderung berücksichtigt Mandantentrennung, aktuelle Rechte einschließlich globaler Sysadmins, Transaktionsintegrität, atomare Akteursprotokollierung, Secret-Schutz und einen datenverträglichen Dateirückweg. Keine neue Abhängigkeit, externe Runtime-URL oder Änderung an MFA, Kryptografie, Jobs oder Aufbewahrung. Bestehende Betriebsverantwortung, Backup-/Wiederherstellungs- und Vorfallprozesse nach `07-sicherheit-und-notfall.md` bleiben erforderlich; keine NIS2-Konformitätsbehauptung.

Offizielle Rechtsreferenzen am 19.10.2026 erneut aufgerufen: [NISG 2026 im RIS, einschließlich §§ 24–28, 32 und 51](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065) abrufbar; der direkte [EUR-Lex-Abruf der Richtlinie (EU) 2022/2555](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de) war durch eine Browserprüfung begrenzt. Die technische Vorbereitung trifft keine neue rechtliche Einstufung des Unternehmens; maßgeblich bleibt die betriebliche Einordnung im Sicherheitshandbuch.


## Fortschreibung 20.10.2026: Dateileser der Kartenzuordnung

Die gemeinsame Quellen-/Panel-Aufbereitung ist inzwischen serverseitig bestätigt. Für `TenantOfferAddressMaps.php` gilt nach Bereitstellung der neuere Hash aus [Adresskarten-Angebots-PDF-Upload](adresskarten-angebots-pdf-upload.json): alter/neuer Mandantenpfad über `TenantAddressMapFiles`, reine Identitätsprüfung ohne Bildvollabruf. Rechte, Zuordnungs-/Entfernen-Regeln und Audit bleiben wie hier beschrieben. Das neue Paket ist noch nicht produktiv fachlich abgenommen und aktiviert keine Angebotswege.
