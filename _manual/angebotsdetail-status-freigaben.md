# Angebotsdetail: Status und Freigabeanzeige

**Fortschreibung 12.10.2026 – gemeinsame Detailregression:** Der zuletzt fehlende Lagerlogistik-Testkatalog ist in der isolierten Fixture ergänzt; die gesamte Prüflisten-/Relations-/Historienkette besteht jetzt. Sperrstatus und Sperrgrund sind mit 33 Bestandsvergleichen ergänzt. Die älteren Nachweisgrenzen unten bleiben als Historie stehen; aktueller Stand: [Sperranzeige und Nachweise](angebotsdetail-sperranzeige.md).

> Nachtrag 12.10.2026: Die unten historisch offenen Kommentar-/Notizrechte sind am 12.10.2026 bestätigt und der gemeinsame Leseadapter lokal implementiert/geprüft. Der dokumentierte Formular-Workflowtest besteht nach Aktualisierung ausschließlich seiner Testfixture. Die vollständige Seitenanbindung bleibt offen. Details und aktuelle Prüfgrenzen: [Kommentare und Disposition](angebotsdetail-kommentare-disponenten.md).

Stand 07.10.2026: lokal geprüft und vier Laufzeitdateien im Projektordner zum Nutzerupload bereitgestellt. **Kein Upload durch diesen Arbeitsschritt, keine Aktivierung und keine produktive Abnahme.** Die vollständige Bestandsansicht bleibt noch anzubinden.

## Umfang

`TenantOfferShowState` liefert für den bestehenden Detailvertrag `offerStatusOptions`, `currentStatusKey`, `currentStatusLabel`, `offerRejectionReasons`, `approvalRows` und die Berechtigungsangabe `canViewOfferApprovals`. `TenantOfferShowOverview` bindet dies in seine vorhandene REPEATABLE-READ/READ-ONLY-Transaktion ein. Betriebsfreigabe, aktiver Akteur, Mandant, Angebotsleserecht und eigene Freigabeleseberechtigung bleiben erforderlich. Ein aktiver globaler Sysadmin darf trotz fehlender Mitgliedschaft/Einzelrecht und individueller Verweigerung lesen; Konto-/Rollenentzug und technische Freigaben bleiben wirksam.

Gemeinsame Status- und Ablehnungskataloge verwenden die vorhandenen Dienste. Neue optionale Parameter verhindern deren Initialisierung beim Lesen; bestehende Aufrufer behalten standardmäßig ihr bisheriges Verhalten. Aliase, Reihenfolge, Beschriftungen einschließlich „In Prüfung“, unbekannte oder deaktivierte aktuelle Statuswerte und die bisherigen Auswahlrückfälle bleiben erhalten. Eine vorhandene leere Statustabelle wird mit denselben Standardwerten lediglich im Speicher dargestellt, ohne neue Datenbankzeilen. Ablehnungsgründe benötigen echte gespeicherte IDs: keine erfundenen Auswahlwerte und keine Schema-/Seedpflege beim Lesen. Ein fehlender oder uninitialisierter Ablehnungskatalog muss im bestehenden Einrichtungs-/Migrationsweg vorbereitet werden; dieser Adapter führt keine Installation aus.

Freigabezeilen kommen aus dem bisherigen `OfferApprovalDataService`, erst nach autorisiertem Angebotszugriff und zusätzlichem `approval.view`. Ohne dieses Recht sind die Zeilen leer und die Berechtigungsangabe falsch; die anderen Statusdaten bleiben verfügbar. Die bestehende Freigabehistorie erhält frühere, inzwischen inaktive oder entfernte Prüfer und den tatsächlichen Entscheidungsakteur. Keine Neuberechnung, neue Freigabe, Statusänderung, Nachricht oder Übernahme von Freigaben zwischen Angeboten. Die Anzeige verleiht weder Änderungs- noch Entscheidungsrechte.

## Nachweise und Grenzen

- Zwölf relevante Serverdateien vor/nach der Umsetzung lesend per SFTP abgeglichen, unverändert. Wissensgraph nicht erreichbar; begrenzte Quelltextanalyse verwendet.
- Sechs vollständige native Vergleiche gegen gespeicherte Serverreferenzen für Status-/Ablehnungsauswahl und Freigabezeilen, einschließlich Integration in den Detailkoordinator. Zusätzliche Fälle für individuelle Beschriftungen, historischen/deaktivierten Status, leeren und vollständig deaktivierten Statuskatalog sowie deaktivierte Ablehnungsgründe.
- Fehlendes Freigabeleserecht, fremdes/verborgenes Angebot, falscher Mandant, Betriebsflag, Sysadmin, gesperrtes Konto und Rollenentzug geprüft. Parallel geänderte Angebotsstatus, Ablehnungsbezeichnungen, Freigaben und Rechte bilden innerhalb der Seite einen konsistenten Stand; der nächste Aufruf sieht die Änderungen.
- Expliziter Testwächter gegen INSERT/UPDATE/DELETE/DDL, keine globalen PDO-Rückfälle, Daten- und Schemainventur unverändert. Die vorhandene native Workflow-/Detail-/Prüflistenkette bestand ebenfalls.
- Drei bestehende eigenständige Tests bestanden: Statuskatalog, Ablehnungskatalog, Ablehnungseinstellungen. Elf neue/geänderte PHP-Dateien syntaktisch geprüft. Keine Views, CSS, JavaScript oder PDFs geändert; eine visuelle oder produktive Abnahme wird damit nicht behauptet.
- **Offen: älterer Formular-Workflowtest.** `tests/offer_status_workflows_test.php:42` scheitert bei „Previously unlocked draft reaches existing form workflow“. Derselbe Fehler wurde isoliert mit den unveränderten Serverdiensten reproduziert. Der Testaufbau besitzt nicht die inzwischen benötigte `Auth::isSysadmin()`-Schnittstelle; nach vorläufiger Ergänzung fehlt zudem die Benutzer-Testtabelle. Die vorläufige Ergänzung wurde verworfen, der Test bleibt unverändert. Das ist keine nachgewiesene Laufzeitregression dieses Pakets, aber auch kein erfolgreicher Nachweis des Entsperr-/Formularablaufs. Abschluss: Testaufbau separat vollständig an aktuelle Schnittstellen anpassen und den unveränderten Fachablauf erneut nachweisen. Keine Produktionslogik ändern, um einen veralteten Test grün zu machen.

Evidenz: `/private/tmp/weconnect-offer-state-f0eqp54z/evidence/`. Bericht: `_docs/mandantenfaehigkeit/angebotsdetail-status-freigaben-2026-10-07.json`.

## Nutzerupload

Vier Dateien gemeinsam, in dieser Reihenfolge:

1. `app/Services/OfferStatusService.php`
2. `app/Services/OfferRejectionService.php`
3. `app/Tenancy/TenantOfferShowState.php`
4. `app/Tenancy/TenantOfferShowOverview.php`

Keine Migration oder Flagänderung. Zuvor vorhandene Dateien sichern; bei Rücknahme zuerst die gesicherte Übersicht wiederherstellen, danach bei Bedarf die beiden Katalogdienste. Zwischenzeitliche Änderungen berücksichtigen; keine Datenbank zurückspielen. Die neue unbenutzte Klasse darf nach Rücknahme verbleiben. Sieben Test-/Referenzdateien und die Dokumentation gehören zur lokalen Übergabe, nicht zum notwendigen Laufzeitupload.

Das kumulative Angebotsmanifest bleibt wegen der separat dokumentierten Herkunftsprüfung zweier älterer Dateiabweichungen für einen pauschalen Komplettupload gesperrt. Dieses Delta erfordert keinen Komplettupload.

## Nächste Arbeit / offene Entscheidungen

Kommentare und interne Notizen: Zuordnung des gemeinsamen Anzeigerechts ist beim Nutzer angefragt; bis zur Antwort keine neue Lesepolitik dafür implementiert. Vollständige Bestandsansicht, weitere Aktionen/Kundenlinks, historische Disponentenentscheidung und produktive Desktop-/Mobilabnahme bleiben offen. Design, Layout und bestehende Bedienabläufe werden nicht geändert.
