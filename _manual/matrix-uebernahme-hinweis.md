# Hinweis „Übernahme ins Angebot“ entfernt – 12.10.2026

Auf ausdrücklichen Nutzerauftrag ausschließlich den statischen Hinweisbereich mit Überschrift und Erklärung aus `app/Views/offers/freight.php` entfernt. Gilt für die gemeinsame Frachtansicht, auch bei leerer Matrix. Datenübernahme, Preise, PDF-Ausgabe, Formulare, Aktionen und Berechtigungen bleiben unverändert.

## Prüfung und Bereitstellung

Produktive Referenz Angebot 693/Baustein 9590 lesend geöffnet; Hinweis zwischen Sperrigkeit und Speicherleiste bestätigt. Serverdatei vor Übergabe zweimal ausschließlich lesend abgeglichen: identisch zum lokalen Ausgangsstand. Isolierte Umsetzung unter `/private/tmp/weconnect-remove-matrix-hint-20261012`; genau eine Ausgabezeile und eine Leerzeile entfernt. Parallele Änderungen im Projekt erhalten.

Designregeln: `_docs/grafik-und-designregeln.md`, Grundsatz, Seitenstruktur, Sections, Formulare, Responsive Regeln und Prüfcheckliste berücksichtigt. Bestehende gemeinsame Sections, Formularleiste und `page_back_action()` im Seitenkopf erhalten; kein neues Darstellungsmuster. Desktop und 390-px-Mobilansicht lokal visuell geprüft, einschließlich leerer/befüllter Sperrigkeit und Fehleranzeige. Gerendertes Vorher-/Nachher-HTML bis auf den entfernten Hinweis und normalisierte CSRF-Zufallswerte identisch. PHP-Syntax bestanden. Grafikcheck durchgeführt: 468 bestehende projektweite Risikosignale, keine neuen Styles; kein pauschaler Bestandsumbau.

Zusätzliche Bestandsprüfungen: `offer_freight_new_structure_test.php` scheitert vor und nach der Änderung identisch an „offer matrix zone and row labels must come from the central tariff matrix“ (Zeile 84). `offer_freight_conversion_skip_from_test.php` wegen fehlendem lokalen MariaDB-Socket nicht ausführbar. Keine Änderung an diesen fremden Punkten; keine produktiven Schreibtests. Kein neuer automatisierter Test für die rein statische Entfernung.

Uploadumfang: nur `app/Views/offers/freight.php`, im normalen Projektordner bereitgestellt. Keine Migration, Aktivierung, CSS-/JS-Änderung oder Assetversion nötig. Nutzer führt den Upload aus. Vor Upload Datei sichern; Rückweg ist das gezielte Wiederherstellen des Hinweisblocks unter Erhalt zwischenzeitlicher Änderungen, kein Datenbankrestore.

Offen: Nutzerupload und anschließende produktive Desktop-/Mobilabnahme nach normalem Neuladen. Abschlusskriterium: Hinweis fehlt, Matrix/Sperrigkeit und Speicherleiste unverändert vorhanden. Lokal geprüft und bereitgestellt bedeutet nicht produktiv abgenommen.

## NIS2 im betroffenen Umfang

Reine Entfernung statischer Anzeige; keine neuen Zugriffe, Abhängigkeiten, Secrets, Datenverarbeitung oder Änderungen an Authentifizierung, Mandantentrennung und Protokollierung. Risikogerechte Maßnahmen: isolierte Vorbereitung, lesender Serververgleich, begrenztes Delta und Dateirückweg. Organisatorische Zuständigkeiten und Vorfallprozesse bleiben gemäß `07-sicherheit-und-notfall.md` bestehen. Keine Konformitätsbehauptung oder neue rechtliche Einstufung.

Offizielle Grundlagen am 12.10.2026 geprüft: [Richtlinie (EU) 2022/2555](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de) und [NISG 2026 im RIS](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065), insbesondere §§ 24–28 (Betroffenheit), 31–35 (Pflichten) und 51 (gestaffeltes Inkrafttreten/Übergänge). Die konkrete organisatorische Betroffenheit wird durch diese statische Textentfernung nicht entschieden.
