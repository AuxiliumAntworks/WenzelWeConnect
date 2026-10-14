# Angebots-PDF: vorhandenen Tab je Angebot wiederverwenden

Stand: 14.10.2026. Nutzerpräzisierung: Angebot 702 und 703 dürfen getrennte PDF-Tabs öffnen; weitere Aufrufe derselben ID laden den bereits geöffneten Tab neu.

Die zehn PDF-Links in neun Views verwenden `wc-offer-pdf-<Angebots-ID>` als gemeinsames benanntes Browserziel. Enthalten sind Angebotsdetail, Desktop-/Mobilliste, Bausteinbearbeitung, Frachttexte, Freigabe, Originalstände, Download-Protokoll, PDF-Diagnose und Kundenansicht. Linkziele einschließlich Mandantenparameter, Berechtigungsbedingungen, Beschriftungen, Klassen und PDF-Erzeugung bleiben erhalten. Keine Layoutänderung an PDF-Vorlagen.

## Bereitstellung und Betrieb

- Die neun Laufzeitdateien stehen in [der Uploadliste](angebots-pdf-fenster-upload.json) mit SHA-256 und liegen an ihren vorgesehenen Pfaden im Projektordner. Drei Testdateien und dieses Handbuch einschließlich Changelog gehören zum Nachweis.
- Upload durch den Nutzer. Keine Migration, Aktivierung oder neue CSS-/JavaScript-Datei. Bereits geöffnete Angebotsseiten nach Upload normal neu laden, damit ihre Links das neue Ziel enthalten.
- Bereits vor der Änderung anonym geöffnete PDF-Tabs können nicht nachträglich zugeordnet werden. Ab dem ersten Klick mit den aktualisierten Links wird je Angebot der benannte Tab wiederverwendet. Nach Schließen dieses Tabs darf ein neuer entstehen.
- Gilt für normale Linkaufrufe innerhalb zusammengehöriger Browserfenster. Bewusstes „In neuem Tab öffnen“, getrennte Browserprofile/Inkognitositzungen und unabhängig getrennte Browserkontexte können zusätzliche Tabs erzeugen.
- Rückweg: nur die Zielattribute dieser zehn Links auf den vorigen Stand zurücknehmen und die bisherigen `rel`-Attribute wiederherstellen. Keine Datenbankrücksicherung. Parallele Änderungen in den Dateien erhalten.

## Nachweise und offene Abnahme

Vor Änderung produktive Angebotsansicht 702 und PDF lesend aufgenommen. Alle neun Serverdateien per SFTP gelesen und mit den lokalen Ausgangsdateien als identisch abgeglichen. Isolierte Vorbereitung außerhalb des Uploadordners. Vor Übernahme lokale Dateien erneut unverändert gegenüber diesem Ausgangsstand bestätigt. Der zusätzliche abschließende SFTP-Abgleich wurde nicht ausgeführt: automatische Freigabeprüfung wegen Nutzungslimit nicht verfügbar; keine Einstufung der Aktion als unsicher. Zwischenzeitliche Serveränderungen seit dem erfolgreichen ersten Vergleich sind daher nicht ausgeschlossen.

Bestanden:

- `offer_pdf_window_reuse_browser_test.js`: zehn tatsächlich aus den Views gerenderte Links, ID 702 wiederverwenden, ID 703 getrennt öffnen/wiederverwenden, eingebettete Detailansicht, Schließen/Neuöffnen und Erhalt von Mandantenparametern. Jeweils Chrome bei 1440 und 390 px, mit HTML- und echten synthetischen PDF-Antworten. Wiederholte Aufrufe navigieren erneut; die Tabzahl steigt dabei nicht.
- Isolierte Linkdarstellung mit vorhandenen Klassen bei beiden Breiten visuell angesehen; Zieländerung pixelgleich. Dies ist keine vollständige visuelle Abnahme aller produktiven Seiten.
- `tenant_offer_approval_view_test.php`: Rechte, signierte Formulare, Sysadmin und 24 Bestandszustände; nur das ausdrücklich geänderte PDF-Ziel wird für den historischen Hashvergleich normalisiert.
- `offer_detail_header_test.php`, `offer_list_contacts_test.php`, `offer_freight_texts_view_test.php`, `offer_block_overview_test.php`, PHP-Syntax aller geänderten PHP-Dateien und `tools/design-system-audit.php`.

Vorbekannter Testfehler: `mobile_offer_customer_lists_test.php` erwartet `date('d.m.y'`; derselbe Fehler wurde auch im unveränderten Projektstand bestätigt. Nicht im Rahmen dieses Auftrags verändert.

Rücksprungprüfung im Quellbestand: Angebotsdetail, Bausteinbearbeitung und Kundenansicht verwenden den gemeinsamen Kopf-Rücksprung. Freigabe, Originalstände, Download-Protokoll und PDF-Diagnose enthalten bereits eigene Rücksprunglinks außerhalb des gemeinsamen Kopfes. Diese vorbestehende Layoutabweichung bleibt wegen des ausdrücklich begrenzten Auftrags unverändert; ihre Umgestaltung ist separat zu entscheiden. Keine neuen Rücksprünge oder Duplikate ergänzt.

Status: lokal geprüft und im Projektordner bereitgestellt; nicht hochgeladen und nicht produktiv abgenommen. Nach Upload im Zielsystem mit 702/703 den normalen Aufruf, wiederholtes Öffnen, Rückkehr zur Angebotsseite und eingebetteten Aufruf prüfen. Vollständige Desktop-/Mobilansichten aller betroffenen Seiten bleiben als Zielabnahme offen.

## Sicherheitsumfang / NIS2

Die Änderung beschränkt sich auf Browserziele eigener authentifizierter PDF-Routen. Für diese Links entfallen `noopener`/`noreferrer`, weil sie die Wiederverwendung benannter Ziele verhindern. Es werden keine externen oder frei wählbaren URLs ergänzt; die Zielnamen enthalten ausschließlich die ganzzahlige Angebots-ID. Externe Links bleiben unverändert. Authentifizierung, Geräte-/MFA-Regeln, aktuelle Sysadmin-/Mandantenprüfung, PDF-Inhaltsprüfung, Audit, Versand und Datenhaltung werden nicht verändert. Keine neuen Abhängigkeiten, Secrets, Jobs oder externen Dienste. Die Tabprüfungen dienen dem Wirksamkeitsnachweis dieser eng begrenzten Wartungsänderung.

Grundlagen: [Richtlinie (EU) 2022/2555](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de) und [NISG 2026 im RIS, Fassung 14.10.2026](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065). RIS-Fassung lesend geprüft; EUR-Lex-Abruf durch Robot-Prüfung eingeschränkt. Betreiberbezogene Betroffenheit, Übergangsfristen und organisatorische Meldepflichten sind mit dieser technischen Änderung nicht abschließend bewertet. Zuständigkeiten und Vorfallabläufe bleiben gemäß [Sicherheit und Notfälle](07-sicherheit-und-notfall.md#nis2-in-entwicklung-und-betrieb) beim Betreiber; keine Konformitätsbehauptung.
