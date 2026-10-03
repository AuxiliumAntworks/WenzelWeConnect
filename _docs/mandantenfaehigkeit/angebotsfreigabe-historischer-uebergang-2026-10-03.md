# Historische Angebotsfreigaben – Übergang und Diagnose, 03.10.2026

## Status und Auftrag

Bestandsdiagnose lokal korrigiert, isoliert geprüft und im normalen Projektordner für Nutzerupload bereitgestellt. **Operativer Übergang OP-005 weiterhin offen; keine Aktivierung.** Es wurden keine produktiven Daten, Dateien, Freigaben oder Nachrichten geändert. Die aktuelle Anzahl historischer Fälle wurde in diesem Arbeitspaket nicht neu erhoben.

Verbindlich bleiben bestehende fachliche Entscheidungen und Arbeitsabläufe. Ein fehlender neuer technischer Nachweis darf nicht als Auftrag zur Wiederholung einer alten Freigabe ausgegeben werden. Ebenso wenig darf ein heutiger Inhalts-Hash einem alten PDF als angeblicher historischer Nachweis zugeordnet werden.

## Produktive Referenz

Am 03.10.2026 nach erneuter Nutzeranmeldung über den Plesk-Dateimanager die folgenden Dateien vollständig lesend geöffnet/kopiert und mit den relevanten lokalen Quelltextpfaden verglichen; Editor jeweils über Abbrechen verlassen, nicht gespeichert:

- `app/Services/OfferApprovalActionService.php`: Anforderung ersetzt die Prüferliste, speichert Regel/Status und versendet Benachrichtigungen; dabei kein PDF-Archiv. Teilentscheidungen und Ablehnungen benötigen ebenfalls kein Archiv. Vollständige Zustimmung committet die Entscheidung und versucht anschließend `OfferPdfArchiveService::snapshot(..., 'approved', ...)`. Ein Archivfehler wird gemeldet, hebt die Entscheidung aber nicht auf.
- `app/Tenancy/TenantOfferApprovalTransitionInventory.php`: Fehlende neue Bindungen werden produktiv noch als zwingende erneute Freigabe klassifiziert. Dokument-/Dateiprüfung entspricht dem aufgenommenen lokalen Ausgangsvertrag.
- `tools/check-historical-offer-approvals.php`: Zeigt produktiv entsprechend „Neue Freigaberunde erforderlich“. Der CLI besitzt keinen Schreibmodus und beendet den Bericht mit 0/2 bzw. technische Fehler mit 1.

Dies ist ein Quelltextabgleich über die Benutzeroberfläche, kein neuer produktiver Prüflauf oder Server-Dateihashnachweis. Keine produktiven Testentscheidungen, PDF-Erzeugung oder Nachrichten ausgelöst.

## Korrektur dieses Pakets

Die reine Diagnose und das zugehörige CLI verwenden `report_version=2`:

| Vorher | Jetzt |
| --- | --- |
| `historical_approved_evidence_reapproval_required` | `historical_approved_archive_unbound` |
| `approved_without_approved_archive_reapproval_required` | `historical_approved_without_archive` |
| `historical_request_reapproval_required` | `historical_request_unbound` |
| `requires_new_approval_round` | `requires_compatible_transition` |
| `next_action=request_new_approval` | `next_action=prepare_compatible_transition` |

`binding.current_content_verified` ist ausschließlich für eine tatsächlich aktuelle, intakte Dokument-/Inhaltsbindung wahr. Fehlende Freigabearchive bleiben von beschädigten Dateien und widersprüchlichen vorhandenen Bindungen unterscheidbar. Letztere behalten `manual_review` und Exitcode 2. Exitcode 0 ist keine Aktivierungsfreigabe. Die SQL-Auswahl, Mandantengrenzen, Datei-Integritätsprüfung und Nur-Lese-Transaktion bleiben unverändert. Das Werkzeug führt keine Übergangsregistrierung aus.

Die alten Hinweise zu pauschaler Neufreigabe in `_manual/05-deployment-und-updates.md` und `_docs/angebot-archiv-freigabe-bestand.md` sind als überholt korrigiert; alte Berichte selbst bleiben historische Nachweise.

## Nachweise

Isolierte Arbeitskopie: `/private/tmp/weconnect-historical-approval-36viy73n`; Ausgangsdateien unter `before/`, lokale Ausgangshashes in `baseline.json`. Vor Übernahme in den uploadfähigen Projektordner alle drei betroffenen Ausgangsdateien erneut verglichen: keine parallele Änderung.

`tests/tenant_offer_approval_transition_inventory_mariadb_test.php` unter PHP 8.5.7 gegen die geschützte, netzwerklose synthetische MariaDB bestanden (Exit 0). Der Test prüft Schutzmarker, Datenverzeichnis und deaktivierten Event-Scheduler; nur die selbst angelegte Zufallsdatenbank und eigene Dateien werden entfernt.

Geprüft: historische Freigabe mit/ohne Archiv, offene Runde und bestehende Regel/Entscheidung, aktueller/veralteter Inhalts-Hash, Mandantenfilter, beschädigte historische/gebundene Datei, korrekt geschlossene eigene und unveränderte fremde Transaktion, ungültiger Mandant. Alle vier betroffenen Tabellen und sämtliche Archivdateien sind vor/nach der Diagnose vollständig gleich; auch beschädigte Dateien werden nicht verändert. PHP-Syntax aller drei Paketdateien bestanden. Keine Oberflächen-/PDF-Änderung in diesem Paket; daher keine neue visuelle Abnahme behauptet.

## Upload und Rückweg

Genau zwei Laufzeitdateien zusammen hochladen; Reihenfolge/Prüfsummen: `_manual/historische-angebotsfreigaben-pruefung-upload.json`. Zugehöriger Integrationstest bleibt im Projekt. Vor tatsächlichem Nutzerupload die beiden produktiven Ausgangsdateien sichern und bei zwischenzeitlichen Änderungen erneut vergleichen. Keine Migration, kein Aktivierungsschritt. JSON-Verbraucher müssen Berichtsversion 2 berücksichtigen; die Code-Suche fand im Projekt nur CLI und Integrationstest.

Rückweg ausschließlich beide gesicherten Werkzeugdateien zusammen zurücknehmen; kein Datenbank-Restore, keine rückwirkende Entscheidung, kein Versand. Ein danach wieder ausgegebener alter Neufreigabehinweis bleibt fachlich überholt.

## Noch erforderlicher operativer Anschluss

1. Den produktiven PDF-/Kundenversandvertrag einschließlich erneutem Versand und historisch freigegebenen Angeboten ohne Freigabearchiv vollständig lesend aufnehmen.
2. Den bestehenden fachlichen Status von neuer technischer Beweissicherung getrennt führen. Bestandsübergang und neue Runden müssen belastbar unterscheidbar sein; eine fehlende Bindungszeile allein darf keinen unbeschränkten Ersatzweg freischalten.
3. Offene historische Runden mit vorhandenen Teilentscheidungen ohne erneute Anforderung fortsetzen. Aktuelle Zustimmung, Ablehnung, `all`/`any`, bestätigte Sysadmin-Ausnahme und bestehende Rechte erhalten. Einen neu erfassten PDF-/Inhaltsstand als neuen Nachweis kennzeichnen, niemals als rückwirkende Prüfung ausgeben.
4. Bereits genehmigte Angebote mit und ohne historisches Archiv sowie Kundenlinks/erneuter Versand bestandskompatibel prüfen. Bestehende Archivdateien und alte Entscheidungseinträge unangetastet lassen.
5. Bei parallelen Änderungen, Rücknahme/Wiederholung, beschädigter Bindung und Mandanten-/Rechtewechseln sicher abbrechen, ohne historische Daten oder neu gespeicherte Arbeit zu verlieren. Erst nach diesen Nachweisen über Aktivierung entscheiden.
