# Angebote: gespeicherte Rückmeldung nach Versandklärung

Stand 06.10.2026: lokal isoliert geprüft und im normalen Projektordner zum Nutzerupload bereitgestellt. Drei Laufzeitdateien. Keine produktive Änderung, Migration, Aktivierung oder echte Nachricht durch den Agenten.

## Genehmigter Umfang

Der Nutzer hat ausdrücklich bestätigt: „Ja, bestehende Warnhinweise ergänzen“. Das betrifft ausschließlich die bereits vorhandenen Hinweise aus der Angebotsansicht für gescheiterte Nachbereitung und fehlgeschlagene PDF-Archivierung auf der Ergebnisansicht der Versandklärung. Bestätigung, Formulare, Navigation, Beschriftungen und bestehendes Layout bleiben erhalten. Kein neuer fachlicher Schritt und kein zusätzlicher Versand.

Nach einer Klärung enthält die vorhandene 303-Rückleitung zusätzlich `result_delivery`, die ID des tatsächlich geklärten Versuchs. Beim folgenden GET liest `TenantOfferMailResult::reconciliation()` das gespeicherte Ergebnis in einer eigenen frischen, schreibgeschützten Lesetransaktion. Mandant, Angebot und aktuelles Klärungsrecht müssen passen. Ein bereits gespeichertes Ergebnis bleibt nach Neuladen abrufbar; kein neuer Mail-, Archiv- oder Lead-Vorgang wird dadurch ausgelöst.

Für die neue zusammengesetzte Versandart werden Archiv-, Nachbereitungs-, Leadadapter-, Kontaktversand- und Benutzerkopieergebnisse mit derselben Aufbereitung wie nach normalem Versand gelesen. Der tatsächliche Versender bleibt für seine Kopie maßgeblich; der aktuell klärende Benutzer wird separat geprüft. Ein aktiver globaler Sysadmin ohne Mitgliedschaft kann daher auch das Ergebnis eines inzwischen gesperrten ursprünglichen Versenders lesen. Ein gesperrter Klärender oder entzogene Klärungsrechte erlauben keinen Zugriff.

Die gespeicherte Entscheidung hat Vorrang vor einem widersprechenden `result`-URL-Parameter. Fremde oder nicht geklärte Versuche werden abgewiesen. Alte unmarkierte Versandversuche werden nicht nachträglich zu unvollständigen neuen Abläufen erklärt; alte Ergebnis-URLs ohne `result_delivery` bleiben kompatibel. Ein bestätigter Versand bleibt bestätigt, auch wenn das Archiv fehlt. Eine als nicht versendet bestätigte Übertragung erhält keine Versand-/Archivwarnung. Die Anzeige behauptet weiterhin keine tatsächliche Zustellung im Kundenpostfach.

## Prüfungen und Darstellung

- Acht Serverdateien vor und nach Umsetzung ausschließlich per SFTP GET mit strikter Hostschlüsselprüfung gelesen. Anfangs identisch mit dem Projektstand und während der Arbeit unverändert.
- `tests/tenant_offer_reconciliation_result_mariadb_test.php`: vollständige native Angebots-Mail-Testkette mit synthetischer MariaDB und Speichertransport. Gleiche gespeicherte Rückmeldungen für Versender und Klärenden; bestätigter Versand bei fehlgeschlagener Archivierung; keine Datenänderung/kein Transport durch Lesen oder Wiederholen; Mandant/Angebot/Versuch, Klärungsrecht, Kontosperre, Rollenentzug, Sysadmin, inaktiver ursprünglicher Versender, widersprüchliche Klärung, historische unmarkierte Versuche und fremde Transaktion geprüft.
- `tests/tenant_offer_mail_controller_test.php`: tatsächliche Route/Controller mit Testdoubles, bestehender POST/303-Weg und genaue Versuchs-ID, Zugriff/ungültige IDs, gespeicherte Ergebnisdaten für die View, unveränderter ausgeschalteter Legacy-Pfad.
- `tests/offer_clarification_view_test.php`: vier bestehende Zustände bleiben bis auf bedeutungslose HTML-Zwischenräume identisch mit der gelesenen Serverview. Die beiden hinzugefügten Alert-Texte und ihr Markup entsprechen exakt `offers/show.php`; ein einzelner Folgefehler erzeugt keinen erfundenen Archivfehler.
- Chrome-Komponentenvorschau mit tatsächlicher View und bestehenden lokalen UIkit-/Admin-/Designsystem-Assets: Erfolg, bestätigter Fehlschlag und Klärungsformular bei 1440 und 390 px jeweils screenshotgleich zur Serverreferenz. Beide neuen Hinweise vollständig auf Desktop und Mobil visuell geprüft, einschließlich langem Angebotsbetreff und unterem Verlauf. Kein horizontales Überlaufen: 1440/1440 und 390/390 px; Warnhinweise fluchten bei x=40 bzw. x=8.
- Elf PHP-Dateien syntaktisch geprüft. Keine CSS-/JS-Änderung, daher keine neue Assetversion erforderlich. Keine vollständige produktive Seitenrahmen-/Browser-POST-/Abnahme behauptet.

Gemeinsames Muster: vorhandene UIkit-Alerts gemäß `_docs/grafik-und-designregeln.md`, „Status, Badges und Hinweise“. Bestandsschutz: die vorhandene Rücksprungaktion außerhalb des gemeinsamen Headers und die bestehenden unbearbeiteten Klärungstextareas bleiben unverändert. Die allgemeinen Regeln für Seitenheader beziehungsweise Editor-/Variablenauswahl sind damit nicht als nachträglich erfüllt erklärt. Dieses abgegrenzte Warnhinweis-Paket beauftragt keinen Umbau der Formulare.

Nachweise: `/private/tmp/weconnect-offer-feedback-yiy4abt7/evidence/`, insbesondere `native-result-final.log`, `lint.json`, `browser-observations.json` und Serververgleich. Dauerhafte Zusammenfassung: `_docs/mandantenfaehigkeit/angebotsversand-klaerungsrueckmeldung-2026-10-06.json`. Wissensgraph wegen „Transport closed“ nicht erreichbar; gezielte Dateilesung verwendet.

## Upload und Rückweg

In dieser Reihenfolge zusammen mit den kumulativen Angebots-Abhängigkeiten bereitstellen:

1. `app/Tenancy/TenantOfferMailResult.php`
2. `app/Views/tenancy/offer-operation.php`
3. `app/Http/Controller/TenantOfferOperationController.php`

Der Nutzer startet den Upload. Hashliste: `angebotsversand-backend-upload.json`. Dieses Delta benötigt keine Migration; die kumulativen Voraussetzungen einschließlich Migration 393 bleiben bestehen. Vor Upload Serverdateien sichern und zwischenzeitliche Änderungen abgleichen. Keine Betriebsfreigaben, Einstellungen oder Jobs ändern. Der vorhandene ausschließlich lokale `OfferReadMode` bleibt unverändert.

Alle drei Dateien können vor Aktivierung gemeinsam auf die gesicherte kompatible Fassung zurückgenommen werden. Bereits gespeicherte Versand- und Klärungsdaten bleiben unberührt; keine Datenbankrücksicherung, kein automatischer erneuter Versand. Die alte View ignoriert neue optionale Rückmeldedaten; den neuen Controller nicht ohne den aktualisierten Reader bereitstellen.

## Offen – OP-008

Die sichtbare Warnung nach Klärung ist lokal umgesetzt; produktive Zielabnahme bleibt offen. Die vollständige Angebotsdetailansicht ist weiterhin nicht auf den neuen Mandantenweg umgestellt. Ihre gelesenen Daten- und Schreibabhängigkeiten sind in `_docs/mandantenfaehigkeit/angebotsdetail-bestandsanbindung-2026-10-06.md` festgehalten. Nächster Schritt ist die vollständige Bestandsdatenaufbereitung einschließlich sicherer automatischer Baustein-/Vorlagenpflege und unveränderter Aktionen; kein bloßer Austausch der Pilotview.

Weitere bestehende Aktivierungsblocker: echte Browser-/Editor-/POST-Kette und Übergang offener Formulare, autorisierter Transport-/Empfangs-/Archivnachweis, Kontakt-Worker samt Reihenfolge, Kalender-/Queue-Nachholung und unklarer Graph-Ausgang sowie Link-/Internversand. Kein Gesamtabschluss und keine Aktivierung durch dieses Paket.
