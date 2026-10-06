# Angebotsportal: Download über bestehende Kundenlinks

Stand 06.10.2026: lokal geprüft und im normalen Projektordner für Nutzerupload bereitgestellt. Kein Agenten-Upload, keine Aktivierung, keine produktive Fachabnahme. Der bestehende Wenzel-Weg bleibt in Betrieb.

## Umfang und Bestandsschutz

Der vorhandene `/angebot/download?token=…`-Pfad mit 48-stelligem Token kann im weiterhin ausschließlich lokalen Wenzel-Pilot den vollständigen aktuellen PDF-Stand über die vorhandene Mandanten-PDF-Vorbereitung erzeugen. Kein Ersetzen durch den neueren Archivlink, kein Benutzer-Impersonieren, keine neue Gültigkeitsdauer und keine Änderung von Ansichten, Buttons, PDF-Renderer oder Layout. Bestehende Link-/Mandanten-/Domain-/Arbeitsbereichsfreigaben bleiben erforderlich. Der gesonderte 64-stellige Archivlink bleibt unverändert.

Die gemeinsame `TenantPublicOfferAccess`-Abfrage liefert intern bei Bedarf die vollständige Angebotszeile; die bisherige öffentliche Projektion bleibt klein. Design, Kalkulation, interne Kontaktfreigaben, Kundenbezüge, Bilder und Ressourcen werden in derselben konsistenten Lesetransaktion wie beim internen PDF erfasst. Öffentliche Lagepläne müssen ausdrücklich dem Angebot angehängt sein und zu dessen Mandant und Kunde gehören; der Bearer erhält keine allgemeine Dokumentberechtigung.

Nach der PDF-Erzeugung werden Kundenlink und PDF-Grundlagen erneut gelesen. Unter einer kurzen Schreibtransaktion werden Linkbindung und Angebotsinhalt nochmals geprüft. Gleichzeitige Annahme/Bearbeitung oder geänderte Linkbindung führen zu einem Konflikt statt zu einer veralteten Statusänderung. Die aufwendige PDF-Erzeugung hält keine Schreibsperren.

Downloadstatus, vorhandene Versandzeit, Abrufzeit, tokenbereinigtes Zugriffsprotokoll und Audit bleiben erhalten. Angenommen/abgelehnt/Änderungswunsch/abgelaufen/storniert/archiviert/angesehen werden nicht überschrieben. Erinnerungstermine verwenden ausdrücklich den Angebotsmandanten; keine Auswahl anhand eines fremden angemeldeten Benutzers oder des allgemeinen Mailmandanten. Status, Abrufprotokoll und Termine werden gemeinsam zurückgenommen, wenn ihre Speicherung fehlschlägt. Der bisherige Download trotz technischem Protokollfehler bleibt möglich, sofern der Kundenlink erneut gültig geprüft wurde; ein Zugriffs- oder Inhaltskonflikt wird nicht verschluckt. Kein Mailversand und keine Änderung archivierter PDFs.

## Nachweise und Grenzen

- Acht Testprogramme erfolgreich: neue native Download-/Workflowregression, bestehende native öffentliche Link-/Kontaktbildregression sowie sechs vorhandene Tests für Downloads, Kundenrückmeldungen, PDF-Dateinamen, Erinnerungsverarbeitung/-regeln und Assetstruktur.
- Native MariaDB 10.11 ausschließlich über die markierte synthetische Socket-Instanz; zufällige Testdatenbanken danach gelöscht. Vollständige reale PDF-Erfassung öffentlich/intern identisch; tatsächlicher HTTP-Controller mit mPDF, Dateiname, Inhaltstyp, Länge und Bearer-Privacy-Headern geprüft.
- Linkwiderruf vor und während des Renderns, falsche Domain, deaktivierter Mandant/Arbeitsbereich, Papierkorb, ungültige/gemischte Parameter, internes Einzelverbot ohne Auswirkung auf einen gültigen öffentlichen Bearer, falscher Lageplanmandant/-kunde, parallele Annahme und gesperrte Änderungen über eine zweite DB-Verbindung geprüft. Erzwungener Protokollfehler hinterlässt keine Teiländerungen.
- Synthetisches einseitiges PDF intern gegen öffentlich gerendert: pixelgleich, visuell kontrolliert. Das belegt diesen Testfall, keine erneute Gesamtabnahme sämtlicher historischer Kalkulationsbausteine oder produktiver PDFs. Bestehende PDF-Renderer und Layoutdateien unverändert.
- 14 neue/geänderte PHP-Dateien syntaxgeprüft. Acht betroffene vorhandene Serverdateien über Plesk ausschließlich gelesen und hashgleich mit der lokalen Ausgangsbasis verglichen; kein Speichern im Editor.
- Der ältere Test gegen eine laufende Installation auf Port 8088 wurde auf den weiterhin gesperrten widerrufenen Token angepasst und syntaxgeprüft, in dieser Runde nicht ausgeführt. Positiver und negativer Download laufen stattdessen im vollständig isolierten HTTP-Test.
- Desktop/Mobil der vollständigen Portalansicht nicht neu abgenommen, da keine View/Assets geändert wurden. Kundenrückmeldungen, Portalvariablen und vollständige Bestandsansicht bleiben OP-009; volle operative PDF-/Versandabnahme bleibt offen. Keine Aktivierung des reduzierten Portals.

Nachweise: `/private/tmp/weconnect-offer-download-1pha150d/evidence/`, insbesondere `download-test-final.log`, `server-readonly.json`, `regressions.json` und PDF-Vergleich. Wissensgraph nicht erreichbar; direkte Quellcodeprüfung verwendet.

## Nutzerupload und Rückweg

Verbindlicher kumulativer Dateiumfang und SHA-256: `_manual/angebotsversand-backend-upload.json`. Neun Laufzeitdateien dieses Deltas in der dort angegebenen Reihenfolge bereitgestellt; das kumulative Manifest enthält weiterhin die vorausgehenden Angebots-/PDF-Pakete. Vor Upload die acht vorhandenen Dateien sichern, zwischenzeitliche Serveränderungen vergleichen und nur dieses geprüfte Paket übertragen. Tests und Dokumentation sind keine öffentlich aufzurufenden Servertools.

Kein SQL-/Migrationsschritt, keine neue Einstellung, keine Cronänderung und keine Aktivierung gehören zu diesem Delta. Bestehende Pilotfreigaben ausgeschaltet lassen. Die vorbereitete Postfachmigration anderer Pakete bleibt eine getrennte Voraussetzung für persönliche Absender.

Rückweg: zuerst `TenantPublicOfferController.php` auf die Sicherung zurücknehmen, danach die übrigen acht Deltadateien zusammenhängend auf den Vorbereitungsstand zurückführen; die neue ungenutzte Downloadklasse kann liegen bleiben. Keine Datenbank oder Archive zurückspielen. Kein Rollback durch Umgehen der Mandantentrennung.
