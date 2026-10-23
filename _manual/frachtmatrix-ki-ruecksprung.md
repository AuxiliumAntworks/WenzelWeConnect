# Rücksprung aus der Frachtmatrix-KI-Vorschau

Stand 20.10.2026: lokal geprüft und im Projektordner bereitgestellt; kein Agenten-Upload, produktive Abnahme offen.

## Ursache und Korrektur

Der produktive Button „Zurück zum Frachtimport“ öffnete bei breiter Ansicht die globale Detailansicht. Zusätzlich entsprach sein Ziel der POST-Vorschau-URL bis auf die Sprungmarke; ohne Abfangen konnte der Browser im selben Dokument bleiben. Live ausschließlich lesend nachvollzogen, die testweise geöffnete Detailansicht wieder geschlossen.

Die vorhandene `page_back_action()` bleibt an derselben Stelle mit unveränderter Gestaltung und Beschriftung. Das bestehende Attribut `data-detail-pane-disabled` nimmt ausschließlich diesen Rücksprung von der Detailfenster-Navigation aus. `freight_import_return=1` erzeugt gegenüber dem unveränderten POST-Ziel eine eigene GET-URL und öffnet den vorhandenen Importbereich. `detail_full=1` verhindert die automatische Weiterleitung in die geteilte Ansicht. Angebots-ID, Baustein-ID und Sprungmarke bleiben erhalten. Die bestehende Session-Wiederherstellung liefert Text, Preisbasis und Frachtdaten; kein erneuter KI-Aufruf, kein Import und kein Speichern durch den Rücksprung. Eine ausgewählte Datei muss weiterhin erneut ausgewählt werden.

## Nachweise und Grenzen

- Ausgangsstand und Bereitstellungsstand der beiden Views, des KI-Controllers und von `offer-pane.js` per SFTP ausschließlich gelesen und abgeglichen; keine Abweichung zum lokalen Ausgangsstand.
- Isolierte Arbeitskopie `/private/tmp/weconnect-freight-return-20261020`, synthetische Browser-Fixture ohne Produktivkonfiguration, externen Anbieter oder Datenbank-Schreibzugriff.
- Echter Formular-POST und anschließender Rücksprung bei 1440 px (Fehler), erneutem Versuch und 3000 px (Detailfenster-Abfangen), 390 px (erfolgreiche Vorschau). Frachtseite per GET geladen, Importbereich offen, Text und Preisbasis erhalten, keine zusätzliche Detailansicht. Kein Bestätigungsimport ausgelöst.
- Gemeinsamer Kopfbutton auf Desktop/Mobil visuell geprüft; keine Layout-, CSS- oder JavaScript-Änderung. Bestehende statische Beschriftung „Zugeklappt“ am Importbereich bleibt auch bei geöffnetem Bereich bestehen; diese allgemeine Bestandsabweichung wurde nicht umgestaltet. Die zuvor dokumentierte mobile Matrixüberdeckung bleibt auf Nutzerwunsch unverändert.
- Bestanden: `freight_matrix_ai_return_test.php`, `freight_matrix_ai_controller_test.php`, `offer_freight_import_validation_test.php`, `offer_freight_texts_view_test.php`, `freight_matrix_ai_price_preview_test.php`; PHP-Syntax beider Views und neuer Test-Fixture.
- Grafikprüfung Exit 0 mit 468 bestehenden projektweiten Hinweisen. Keine allgemeine Richtlinienkonformität oder produktive Abnahme behauptet. Prüfung eines bereits in einem eingebetteten Detailfenster gestarteten Imports nicht Bestandteil dieses Nachweises; dessen globaler Headerumbau bleibt unverändert.

## Upload und Rückweg

Nur die zwei Laufzeitdateien aus `frachtmatrix-ki-ruecksprung-upload.json` hochladen: zuerst `app/Views/offers/freight.php`, dann `app/Views/offers/freight-ai-preview.php`. Keine Migration, neue Einstellung, Abhängigkeit oder Asset-Version erforderlich. Die normale Projektdatei enthält vorhandene parallele Änderungen unverändert; kein pauschaler Ordnerupload.

Nach Nutzerupload den tatsächlichen Rücksprung im Zielsystem prüfen, einschließlich erhaltener Eingaben und geöffnetem Importbereich. Kein neuer KI-Aufruf oder produktiver Testimport allein zur Prüfung. Rückweg über die vor dem Upload gesicherten Versionen dieser beiden Dateien, ohne Datenbank-Restore.

## Performance und Sicherheit

Zwei konstante Darstellungsentscheidungen ohne zusätzliche Datenbank-, Schema-, Datei- oder externe Aufrufe. Der gewollte Rücksprung lädt die bestehende Frachtseite; keine zusätzliche Detailfenster-Anfrage. Keine pauschale Performanceverbesserung behauptet. Keine neuen HTTP-Pfade oder Rechte: vorhandene Anmeldung, aktive Konten, Sysadmin-/Mandantenprüfung und Bearbeitungsfreigaben bleiben erhalten. Der GET-Marker schaltet nur den offenen Darstellungszustand; Schreibaktionen behalten ihre CSRF-Prüfung. Kontext-IDs weiterhin als Integer ausgegeben.

NIS2: auf diesen Navigationsfix begrenzte sichere Wartung, Regressionen und Rückweg dokumentiert. Keine Änderungen an Lieferkette, Kryptografie, Secrets, MFA, Vorfall- oder Backupabläufen. Rechtliche und betriebliche Einordnung gemäß `07-sicherheit-und-notfall.md`; am selben Tag geprüfte offizielle Grundlagen und Grenzen siehe `frachtmatrix-bund.md`. Keine Konformitätsbehauptung.
