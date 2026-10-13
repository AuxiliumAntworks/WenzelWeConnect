# Einzelne Auftragsmail-Adressen im Angebots-PDF

Stand 12.10.2026: lokal geprüft und im Projektordner zum Nutzerupload bereitgestellt. Noch nicht hochgeladen oder produktiv abgenommen.

## Bedienung und Umfang

Unter „Interne Ansprechpartner → Auftragsmail“ besitzt jede abgeleitete Adresse eine angehakte PDF-Auswahl. Haken entfernen und das Angebot wie bisher speichern. Die Auswahl gilt nur für dieses Angebot. Neue beziehungsweise geänderte Adressen sind zunächst sichtbar. Gleiche Adressen werden gemeinsam behandelt, auch wenn mehrere Disponenten sie ableiten.

Teilweise ausgeblendete Adressen entfallen mitsamt zugehöriger Auftragskontaktzeile und QR-Code. Sind alle abgeleiteten Adressen ausgeblendet, erscheint der vorhandene Ersatztext des Angebots; dies wurde vom Nutzer ausdrücklich gewählt. Tatsächlich fehlende Abteilungsadressen behalten ihre bisherigen Ersatzzeilen. Lager-Auftragskontakte, Kontaktzuordnungen, Empfänger, Versandregeln und Personenrollen bleiben erhalten.

Die Ausblendungen stehen unter `hidden_order_mails` in der bestehenden Spalte `offers.contact_pdf_roles_json`. Keine Migration oder neue Betriebsfreigabe. Die vorhandenen Kopier-/Versionswege übernehmen den Wert. Historische PDF-Dateien und bereits erfasste Dokumentstände werden nicht verändert. Die Auswahl entfernt ausschließlich Zeilen aus der vorhandenen autorisierten Kontaktauflösung; sie fügt keine Adressen hinzu.

Alte offene Formulare ohne neue Markierung erhalten die Auswahl. Nur im Formular tatsächlich angebotene und zum Speicherzeitpunkt weiterhin abgeleitete Adressen werden geändert. Eine währenddessen in den Stammdaten ersetzte Adresse wird dadurch nicht unbeabsichtigt ausgeblendet. Native Mandantenformulare, deren bisherige Kontaktableitung bewusst deaktiviert ist, senden keine neue Auswahlmarkierung; diese Grenze wird nicht aktiviert oder umgangen.

## Darstellung und Nachweise

Bestehende Karte und Reihenfolge erhalten; neues Bedienelement nutzt `wc-check`, `uk-checkbox` und gemeinsame UIkit-Layoutklassen. Keine neue CSS-Datei, Farben oder individuellen Checkboxstile. Das bestehende Inhalts-Hash-Verfahren versioniert `offer-contact-departments.js`. Richtliniengrundlage: `_docs/grafik-und-designregeln.md`, „Formulare“, „Responsive Regeln“, „Barrierearmut und Bedienbarkeit“ sowie „PDF-Elementnamen“.

Produktives Angebot und Bearbeitungsdialog ausschließlich lesend aufgenommen; keine Speicherung, Freigabe oder Nachricht im Echtbetrieb ausgelöst. Acht vorhandene Laufzeitdateien vor Umsetzung und nochmals vor Bereitstellung per SFTP GET mit strikter Hostschlüsselprüfung identisch zum Ausgangsstand bestätigt. Parallele Änderungen anderer Arbeitspakete erhalten.

- Zwölf Regressionstests bestanden; genaue Liste im Uploadmanifest. Enthalten: Speichern/Neuladen und Transaktionsrücknahme, einzelne/alle/keine Ausblendung, individuelle Personenrollen, Altformular und Stammdatenänderung, Angebotsgrenzen, Berechtigungsprüfung vor Ausblendung, Kopieren/Versionieren, Mandanten-PDF-Erfassung und unveränderliche alte Dokumentstände.
- PHP- und JavaScript-Syntax bestanden. Grafikprüfung Exit 0 mit 468 Bestands-Risikosignalen; kein Beleg pauschaler Richtlinienkonformität. Der Kopiertest meldet weiterhin Fixture-Hinweise wegen fehlender `wc.email`-Spalte, seine Assertions bestehen.
- Gesamter betroffener Kontaktbereich in synthetischer Browser-Vorschau bei 1365 und 390 px visuell geprüft: leere/befüllte Auswahl, lange Namen und Mailadressen, zwei Adressen, Hinzufügen/Entfernen, Abteilungswechsel, Auswahlzustand nach Speichern und Leertastenbedienung. Neue Auswahlzeilen mindestens 44 px hoch; bei langer Adresse 66,4 px; kein horizontaler Überlauf bei 390 px.
- Drei synthetische mPDF-Proben vollständig gerendert und visuell verglichen: bisherige zwei Adressen, eine sichtbare Adresse, ausschließlich Ersatztext. Gemeinsame PDF-View und Typografie unverändert; ausgeblendete Adresse/QR fehlen. Mandanten-Renderer liest nach Erfassung keine Live-Daten nach.

Prüfgrenzen: Der native SimplePdf-Textweg gibt bereits im Ausgangsstand keine dynamischen Kontaktplatzhalter aus (`OfferBlockRenderer::structuredPlain`). Deshalb ist er für diesen Kontaktbereich weiterhin nicht fachlich gleichwertig und wurde hier nicht erweitert. Keine vollständige Produktivabnahme von Versand, Freigabe, Archiv oder Kundenlink; die Änderung benutzt deren bestehende PDF-Datenauflösung. Produktive Design-Musterseite nicht erneut geöffnet. Der gemeinsame Rücksprung der Angebotsübersicht sowie die Schließen-Aktion des bestehenden Bearbeitungsdialogs wurden lesend erfasst; Navigation und Header sind unverändert. Ein separater visueller Vorher-/Nachher-Vergleich des vollständigen produktiven Formular-Headers auf Mobil steht aus. Bestehende lokale Kartenradien und das unveränderte Ersatztext-Textarea wurden nicht nebenläufig umgestaltet.

## Upload und Rückweg

Genau die neun Laufzeitdateien aus `auftragsmail-pdf-auswahl-upload.json` hochladen, in dessen `upload_order`: zuerst neue Klasse und PHP-Abhängigkeiten, zuletzt JavaScript und Teilansicht. Keine Tests, Vorschau, temporären Dateien oder Zugangsdaten hochladen. Dateien vollständig/atomar austauschen; kein pauschaler Projektupload mit parallelen Arbeitspaketen. Keine Migration und kein Datenbank-Restore.

Arbeitskopie, gesicherte Ausgangsdateien, Testprotokolle und PDF-Proben: `/private/tmp/weconnect-order-mail-pdf-20261012`. Vor einem Rückbau aktuellen Serverstand abgleichen und sichern. Nur dieses Dateipaket beziehungsweise dessen Diff zurücknehmen; zwischenzeitliche Änderungen erhalten. Gespeicherte Ausblendungen nicht löschen. Achtung: Ein vollständiger Rückbau auf den alten Leser berücksichtigt die Ausblendungen nicht mehr und kann Adressen in neu erzeugten PDFs wieder anzeigen; vor PDF-Erzeugung oder Versand berücksichtigen. Alte PDFs bleiben erhalten.

Offener Abschluss: Nutzerupload, anschließend beim normalen Neuladen geladenen Skript-Hash und initialisierte Auswahl prüfen. In einem autorisierten synthetischen Testangebot Speichern/Neuladen und Zielsystem-PDF mit einer sowie allen ausgeblendeten Adressen abnehmen. Keine operativen Angebote als Wegwerftest ändern.

## Nachprüfung auf „weiter“ am 12.10.2026

Erneuter lesender SFTP-Abgleich: Alle acht vorhandenen Laufzeitdateien entsprechen noch dem gesicherten Ausgangsstand; `app/Services/OfferOrderMailPdfService.php` fehlt auf dem Server. Alle neun lokalen Dateien stimmen mit dem geprüften Uploadmanifest überein. Das Paket wurde somit noch nicht hochgeladen. Kein Agenten-Upload oder produktiver Schreibtest. Der zusätzliche Browseraufruf des Angebotsformulars scheiterte mit `ERR_CONNECTION_CLOSED`; keine Zielsystem-UI-Abnahme möglich. Nächster Schritt bleibt der Nutzerupload der neun Dateien, danach Prüfung der ausgelieferten Oberfläche und des PDF-Verhaltens im autorisierten Testfall.

## NIS2 im betroffenen Umfang

Offizielle Einordnung am 12.10.2026 anhand [NISG 2026, § 51](https://ris.bka.gv.at/Dokumente/Bundesnormen/NOR40273912/NOR40273912.html) und [BGBl. I Nr. 94/2025](https://ris.bka.gv.at/eli/bgbl/I/2025/94): maßgebliche österreichische Bestimmungen seit 01.10.2026; sektor-/größenabhängige Betroffenheit und Übergangsregeln sind organisatorisch zu klären. Grundlage außerdem [Richtlinie (EU) 2022/2555](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de), insbesondere Art. 20, 21 und 23. Keine Konformitätsaussage.

Risikogerechte Maßnahmen dieses Pakets: isolierte synthetische Tests, begrenzte und validierte Eingaben, Escaping, bestehender Angebotszugriff/CSRF und Autorisierung vor PDF-Filterung, keine neuen Rechte, Abhängigkeiten, externen Dienste oder Secrets, unveränderte Empfänger/Archive, dokumentierter Dateirückweg. Bestehende Speicher-Auditwege werden verwendet; keine neue Authentifizierungs- oder Sysadmin-Regel. Betriebliche Verantwortung, Vorfall-/Meldewege und rechtliche Betroffenheit bleiben gemäß `_manual/07-sicherheit-und-notfall.md` separat zu behandeln.
