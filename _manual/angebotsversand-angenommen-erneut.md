# Erneuter Kundenversand angenommener Angebote

Stand 14.10.2026: isoliert geprüft; Dateien für den Nutzerupload im Projektordner bereitgestellt. Kein Upload, kein produktiver Versand und keine produktive Abnahme durch diesen Arbeitsschritt.

## Fachlicher Umfang

Auslöser ist Angebot 703 mit Status „Angenommen“ und Freigabe „Nicht angefordert“. Auf der produktiven Detailansicht waren „PDF senden“ und „Link senden“ gesperrt. Der Nutzer hat ausdrücklich entschieden, dass ein bereits angenommenes Angebot weiterhin an den Kunden versendet werden darf.

Die gemeinsame Versandprüfung lässt „Angenommen“ auch ohne gesonderte Freigaberunde zu. Eine aktuell angeforderte oder abgelehnte Freigabe bleibt gesperrt. Die Prüfung wird in der Detailansicht, beim Öffnen des Versandformulars sowie beim direkten PDF- und Linkversand verwendet. Berechtigungen, Mandantenbezug, aktive Konten, Formularbindung, Empfängervalidierung, unveränderter PDF-Stand, technische Mailfreigabe und Audit bleiben auf den bestehenden Wegen wirksam. Der interne Versand wurde nicht geändert.

Die beiden mandantenfähigen Versandpfade bewahren den Angebotsstatus „Angenommen“ bei bestätigtem PDF- oder Linkversand und bei nachträglicher Klärung. Versandnachweise selbst tragen weiterhin den Ergebnisstatus „Gesendet“. Das entspricht dem vorhandenen `OfferDeliveryStatusService`, der „Angenommen“ bereits bewahrt. Historische PDFs und Versandnachweise werden nicht umgeschrieben.

## Design und Betriebsgrenze

Die Detailansicht verwendet unverändert `w-offer-action-button` im bestehenden Aktionsbereich. Für Status „Angenommen“ erscheinen dieselben vorhandenen PDF- und Linkaktionen wie bei anderen versandfähigen Angeboten. Das ist die auftragsbezogene Ausnahme von `_docs/grafik-und-designregeln.md`, „Button- und Aktionssemantik“: Dort ist die Sperre bei fehlender Freigabe vorgesehen. Die ausdrückliche Nutzerentscheidung erlaubt den erneuten Versand nach Annahme, solange keine Freigabe angefordert oder abgelehnt wurde. Keine CSS-, JavaScript-, Layout- oder Beschriftungsdatei wurde geändert. Der Rücksprung „Zurück zur Übersicht“ steht weiterhin einmal über `page_back_action()` im gemeinsamen Seitenkopf.

Die produktive Seite wurde vor dem Eingriff lesend geprüft; die drei betroffenen Laufzeitdateien wurden vom Server lesend geladen und waren bytegleich mit dem lokalen Ausgangsstand. Keine produktive Testnachricht wurde ausgelöst. Ein normaler Reload, die Desktop-/Mobilansicht im ausgelieferten neuen Stand und ein echter Versand können erst nach dem Nutzerupload geprüft werden. Ein echter Versand benötigt einen konkret autorisierten Testfall und festgelegten Empfänger.

## Prüfung

- `tests/offer_approval_workflow_service_test.php`: Status „Angenommen“ mit nicht angeforderter Freigabe erlaubt; angeforderte und abgelehnte Freigabe bleiben gesperrt; bestehender Freigabeworkflow besteht.
- `tests/offer_accepted_resend_view_test.php`: Beide Kundenversandaktionen werden für „Angenommen“ ausgegeben, bei angeforderter Freigabe nicht.
- `tests/tenant_offer_workflow_mariadb_test.php`: vollständige isolierte synthetische Workflowkette bestanden; zusätzlicher PDF- und Linkversand nach Annahme bewahren Status und PDF-Bytes.
- PHP-Syntax der drei Laufzeitdateien und der geänderten Tests geprüft. Keine Datenbankmigration oder neue Abhängigkeit.

## Risiko und NIS2-Bezug

Der zusätzliche Versandfall verändert eine fachliche Zugangsschranke. Die bestehenden Live-Prüfungen für Benutzer, Mandant, Versandrecht, Formularstand und Dokumentintegrität sowie Audit und unklare Transportergebnisse bleiben maßgeblich; synthetische Regressionen prüfen den erlaubten Status und die weiterhin gesperrten Freigabezustände. Die lokale Prüfung belegt keinen produktiven Versand und keine NIS2-Konformität.

Offizielle Grundlage: [Richtlinie (EU) 2022/2555, insbesondere Art. 20, 21, 23](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de) und [österreichisches NISG 2026, BGBl. I Nr. 94/2025](https://www.ris.bka.gv.at/eli/bgbl/I/2025/94/20251223). Das [NISG 2026 § 51](https://ris.bka.gv.at/Dokumente/Bundesnormen/NOR40273912/NOR40273912.html) regelt Inkrafttreten und Übergang; die betroffenen Normen gelten seit 01.10.2026. Ob Wenzel als wesentliche oder wichtige Einrichtung erfasst ist, lässt sich aus diesem Codeänderungspaket nicht feststellen und bleibt betriebliche/rechtliche Einordnung. Zuständigkeiten, Vorfallmeldung, Backup und Wiederherstellung richten sich nach `_manual/07-sicherheit-und-notfall.md`.

## Upload und Rückweg

Zusammengehöriger Laufzeitupload, an den vorhandenen relativen Pfaden:

1. `app/Services/OfferApprovalService.php`
2. `app/Tenancy/TenantOfferDelivery.php`
3. `app/Tenancy/TenantOfferPublicLinkDelivery.php`

Die Tests und diese Dokumentation bleiben im Projektordner als Prüfnachweis, sind für den Runtime-Upload nicht erforderlich. Keine Migration, Konfigurationsänderung oder Aktivierung. Vor dem Upload die drei Serverdateien erneut gegen den abgegrenzten Stand prüfen und sichern. Bei Rücknahme die gesicherten drei Dateien gemeinsam wiederherstellen; zwischenzeitlich gespeicherte Angebote, Freigaben, PDFs, Versandlogs und Audits erhalten. Nach einer tatsächlich erfolgten Annahme-Nachsendung dürfen Daten nicht pauschal zurückgespielt werden.
