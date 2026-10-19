# Dokumentrechte: Verwaltung über die bestehende Rechte-Seite

Stand 16.10.2026: lokal geprüft und im Projektordner zum Nutzerupload bereitgestellt. Kein Upload, keine produktive Migration, Rechtevergabe oder Aktivierung durch den Agenten. Die Zielsystemabnahme und die tatsächlichen Dokument-Schreib-/Versandaktionen bleiben offen.

## Verhalten und bestätigter Umfang

Die bestehende Seite `/system/tenant-actions` behält ihre 39 Angebotsrechte, Speichern, Versionsprüfung und Historie. Anschließend stehen die zehn bestätigten Kundendokumentrechte in einem eigenen Formular mit eigenem Speichern und eigener Historie. Rollenstandards und persönliche Ausnahmen verwenden dieselben bestehenden Auswahlelemente; keine automatischen Grants. Beide Formulare sind unabhängig versioniert und gegenseitig nicht verwendbar.

Der Nutzer hat ausdrücklich genehmigt, ausschließlich den bisherigen Rücksprung „Mandanten & Rechte“ vom Inhalt in den gemeinsamen Seitenkopf zu verschieben. `page_back_action()` erhält Ziel und Beschriftung; genau eine Rücksprungaktion auf Desktop und Mobil. Keine neuen Routen, Einstellungen, Navigationseinträge, CSS-/JavaScript-Dateien oder PDF-Änderungen.

Die vorhandene Anmeldung einschließlich MFA und Geräteprüfung, Verwaltungsdelegation, eigene Rollenansicht, CSRF und signierte Formularbindung bleiben wirksam. Globale aktive Sysadmins benötigen keine zusätzliche Mitgliedschaft oder Einzelgrants. Eigene Rechte/Rollen bleiben für delegierte Verwalter schreibgeschützt. Entzug, Mandant/Adressat, Version und Audit werden serverseitig erneut geprüft. Fehlgeschlagener Audit rollt die Rechteänderung zurück. Veraltete Formulare erhalten 409 mit sichtbarer Fehlermeldung und aktualisiertem Formular; erfolgreiche Änderungen werden per Redirect und gemeinsamem Toast bestätigt.

## Upload, Schema und Rückweg

Maßgeblich ist `angebotsdetail-dokumentrechte-oberflaeche-upload.json`: acht zusammengehörige Dateien einschließlich vier Voraussetzungen aus dem vorherigen Paket. Nur diese Liste übertragen; kein Projekt-/Ordnerupload. Neue beziehungsweise geänderte Dateien dieses Schritts sind Controller, beide Views und der Verwaltungsdienst. Tests und Nachweise müssen nicht auf den Webserver.

Reihenfolge laut Manifest: beide Kataloge, signierter Formularvertrag, additive Migration 453 und Verwaltungsdienst, neue Teilansicht, Controller, bestehende Ansicht. Bestehende Migrationen 340/343 sind Voraussetzung für 453. Migration 453 legt nur die separate Audit-Tabelle an; sie vergibt keine Rechte. Bereits angewandte Migration nicht nochmals als neue Migration ausführen. Keine Datenbankrücksicherung als Rückweg.

Ohne Tabelle 453 bleibt die ursprüngliche 39-Rechte-Verwaltung les- und speicherbar; Dokument-POSTs scheitern geschlossen mit 503. Nach vollständigem Dateiupload und Migration erscheint der Dokumentabschnitt nur innerhalb der bereits freigegebenen Rechteverwaltung und mit vorhandener Verwaltungsberechtigung. `TENANT_PERMISSION_UI` wird hier nicht verändert. Die allgemeine Angebots-Mandantenumschaltung bleibt unverändert gesperrt; die Verwaltung allein schließt keine fachlichen Dokumentaktionen an.

Vor Upload aktuelle betroffene Serverdateien sichern und gegen das Manifest abgleichen. Der abschließende lesende Vergleich dieses Pakets zeigt sechs unveränderte Serverreferenzen; die beiden neuen Backendklassen konnten weiterhin nicht heruntergeladen werden, ihr Upload ist nicht nachgewiesen. Bei inzwischen geänderten Serverdateien zuerst zusammenführen. Rückweg: Controller und bestehende View aus dieser Sicherung wiederherstellen, gegebenenfalls Verwaltungsdienst auf dessen vorherige Fassung zurücksetzen; neue Teilansicht bleibt danach unbenutzt. Additive Tabelle, explizite Grants und Historie erhalten. Keine globale Schreibsperre oder Abmeldung erforderlich; offene alte 39-Rechte-Formulare wurden gegen die neue Fassung geprüft.

## Prüfnachweise

- 68 bestandene HTTP-Prüfungen mit echter Anmeldung, Router, CSRF, Controller, Services und isolierter MariaDB. Darunter unabhängige Formulare, Speichern/Neuladen, Manipulation, konkurrierende Änderungen, Kontosperre, MFA-/Geräteentzug, Sysadmin-Rollenentzug, fremde Ziele, eigener Schreibschutz, fehlende Migration, Auditfehler mit Rollback und ausgeschaltete Betriebsfreigabe.
- Zehn PHP-Dateien syntaxgeprüft; Python-Test kompiliert. Vorheriger Backendnachweis: 61 MariaDB- und 35 Formularprüfungen, siehe Verwaltungs-Paket. Diese unveränderten Tests wurden hier nicht erneut als neue Prüfläufe gezählt.
- Browserprüfung bei 1440 × 1000 und 390 × 844 mit langen Rollen-/Benutzernamen. Alle 39 bisherigen Zeilen haben gegenüber der frisch heruntergeladenen Referenz gleiche Texte, Auswahlwerte und Maße. Die gesamte neue Formularfläche, alle drei Auswahlzustände, mobile Einspaltenansicht, Speichern/Neuladen, Erfolgsmeldung, sichtbarer Versionskonflikt, eigener Schreibschutz und leere/befüllte Historie wurden geprüft. Historie auch per Tastatur geöffnet. Keine horizontale Überbreite bei 390 px; Auswahl-/Speicherbuttons mindestens 44 px hoch.
- Gemeinsame Muster: `page_back_action`, `wc-section`, `wc-table--responsive`, `Ui::dropdown`, `Ui::toast`, `wc-accordion`. Grafikprüfung mit gleichem Dateiumfang: 468 vorhandene Warnsignale vorher/nachher, identische Ausgabe, keine neuen Signale. Dies ist keine globale Designabnahme.
- Sechs Serverreferenzen vor und nach der Arbeit unverändert; vorhandene lokale Änderungen vor Übernahme abgeglichen. Reproduzierbarer Referenzcontroller/-view und Headerauszug liegen unter `tests/support/`.

Nachweise: `_docs/pruefnachweise/angebots-dokumentrechte-oberflaeche/`. Test: `python3 tests/tenant_document_rights_http_test.py`; benötigt die ausdrücklich isolierte, markierte lokale MariaDB aus dem Testhelfer. Er erstellt und entfernt ausschließlich seine zufällig benannte Testdatenbank. Kein Produktions-Bootstrap, Versand oder operative Testdatensätze.

## Grenzen, Sicherheit und nächste Schritte

Die lokale Browserprüfung verwendet den echten Seiteninhalt, gemeinsame Assets und den aus der Serverreferenz übernommenen Kopf, aber eine synthetische äußere Navigation. Sie ersetzt keine Prüfung des gesamten produktiven Rahmens. Der lesende Aufruf der produktiven Rechteverwaltung führte zur Anmeldung; keine authentifizierte Zielabnahme möglich. Nach Nutzerupload: normal neu laden, geladene Assets/Komponenten, Desktop/Mobil, Rücksprung, Berechtigungszustände und Migration im Zielsystem prüfen. Ein produktiver Schreibtest benötigt einen ausdrücklich autorisierten Testfall. Unveränderte Assets benötigen hier keine neue Cache-Version.

Zugriffsschutz, Mandantentrennung, sichere Formularverarbeitung, aktueller Rechteentzug, MFA/Geräteprüfung und atomare Auditierung sind in diesem Paket nachgewiesen. NIS2-Einordnung, offizielle Rechtsgrundlage, betriebliche Verantwortungen und Vorfallprozesse siehe `angebotsdetail-dokumentrechte-verwaltung.md` und `07-sicherheit-und-notfall.md`; dieses Paket enthält keine neue rechtliche Bewertung und behauptet keine NIS2-Konformität.

OP-008 bleibt offen: die eigenen Rechte und zulässigen Prüfer/Empfänger in den tatsächlichen Dokument-Schreibwegen transaktional durchsetzen, dauerhaften Wiederholungs-/Versandschutz anschließen und die vollständige bestehende Dokumentansicht sowie den Angebotsablauf abnehmen. Keine Freigabe des allgemeinen Mandantenbetriebs.
