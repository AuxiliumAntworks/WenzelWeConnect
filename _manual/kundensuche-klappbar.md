# Klappbare Kundensuche – 10.10.2026

## Umfang und Bedienung

Kundenübersicht `/system/customers`: Livesuche, Suchen, Suche zurücksetzen und Kunde anlegen bleiben immer sichtbar. Zusätzliche Filter, Excel-Export und Stichtagshinweis stehen im nativen gemeinsamen `wc-accordion` („Suche & Filter“). Ohne Zusatzfilter zunächst geschlossen, mit aktiven Zusatzfiltern zunächst offen. Einklappen verändert keine Filterwerte; geschlossene Felder werden weiterhin bei Suche und Export berücksichtigt. Eine reine Livesuche öffnet die Zusatzfilter nicht. Alphabet, Ergebnisliste, Sortierung, Paginierung, Ziele und Suchlogik bleiben erhalten.

Gemeinsame Muster: `wc-accordion`, bestehende Aktionsfläche und `wc-filter-surface__form--extended`; Filter zweispaltig, mobil einspaltig. Tag-Feld verwendet denselben Labelabstand wie seine Nachbarfelder. Rücksprungprüfung vor/nach: Übersicht ohne Seitenrücksprung; „Zurück“ in der Paginierung bleibt Seitennavigation, Reset bleibt Filteraktion. Kein zusätzlicher Seitenrücksprung.

## Bereitstellung und Rückweg

Zwei Laufzeitdateien im normalen Projektordner, Upload durch Nutzer:

1. `public/assets/admin/customer-search.css` zuerst hochladen.
2. `app/Views/customers/index.php` danach hochladen.

CSS-URL verwendet den Inhalts-Hash. Keine Datenbankmigration, keine Aktivierungsoption, keine Änderung von Daten oder Berechtigungen. Vor Upload bestehende View sichern; Rückweg ausschließlich Wiederherstellung dieser View, kein Datenbank-Restore. Der Serverstand der View wurde vor Umsetzung und unmittelbar vor Bereitstellung lesend heruntergeladen und mit dem lokalen Ausgangsstand identisch verglichen. Änderungen wurden außerhalb des Uploadordners vorbereitet. Tests und Dokumentation sind keine Laufzeit-Uploaddateien.

## Nachweise und Grenzen

- PHP-Syntax und gerenderter Formularvertrag (`customer_search_accordion_test.php`) bestanden: Standard-/Filterstartzustand, eindeutige Formularfelder, Exportziel, immer sichtbare Aktionen.
- Bestehende PHP-Tests für Adressfilter, Export, Tags und Paginierung bestanden.
- Browserprüfung mit isolierter SQLite-Testdatenbank und synthetischen Kunden: Desktop 1440 px, Mobil 390 px, vollständige Filterfläche leer/befüllt, Einklappen/Aufklappen mit Maus, Enter und Leertaste, Livesuche bei geschlossenen Filtern, kombinierte PLZ-/Ortsfilter, Kundenbetreuer auswählen/entfernen, Datum, Tag-Mehrfachauswahl, Land/abhängige Region, Reload, Reset und leeres Ergebnis. Keine Browserfehler. Benachbarte Feldkanten und 44-px-Eingabehöhen gemessen; kein horizontaler Seitenüberlauf mobil.
- Zwei bestehende Browser-Testdateien an das Accordion angepasst, JavaScript-Syntax geprüft; deren Playwright-CLI-Suites in diesem Auftrag nicht gestartet. Die genannten Browserabläufe wurden über die Browsersteuerung durchgeführt.
- Design-Audit: drei bereits bestehende dynamische Tag-Farbstile; keine neuen Inline-Stile. Grafikcheck mit Bestandswarnungen in unbeteiligten Dateien, ohne Treffer in den beiden geänderten Laufzeitdateien.
- Kombinierter statischer Test `mobile_offer_customer_lists_test.php` scheitert vor und nach dieser Änderung an der unveränderten Angebotsdatums-Erwartung `date('d.m.y'`. Kundenspezifische Erwartungen auf das neue Accordion angepasst; Angebotsbestand nicht geändert.
- Produktive Ausgangsansicht auf Desktop/Mobil lesend aufgenommen. Upload und Prüfung des danach tatsächlich ausgelieferten Zielstands noch offen. Abschlusskriterium: nach normalem Neuladen CSS-Hash, kompakte/geöffnete Ansicht, Livesuche und Reset auf Desktop/Mobil kontrollieren. Keine produktiven Schreib-/Versandtests durchgeführt.

## Sicherheit / NIS2

Darstellungsänderung ohne neue Endpunkte, Runtime-Dienste, Abhängigkeiten, Schreibwege oder Rechte. Vorhandene Authentifizierung, Mandantengrenzen, Sysadmin-Prüfungen, Suchparameter-Escaping und Exportkontrollen bleiben unberührt. Testdaten isoliert; keine Secrets in Nachweisen; Rückweg ohne Datenverlust. Betriebszuständigkeiten, Vorfall-/Meldewege und Backups bleiben gemäß `07-sicherheit-und-notfall.md` bestehen.

Offizielle Grundlagen am 10.10.2026 geprüft: [Richtlinie (EU) 2022/2555, insbesondere Art. 21](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de) und [NISG 2026 im RIS, insbesondere §§ 24–28 und 51](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065). Anwendungsbereich ist von Einrichtung/Sektor/Größe abhängig; § 51 regelt gestaffeltes Inkrafttreten und Übergänge. Betreiberbezogene rechtliche Einstufung bleibt offen, wird durch diesen UI-Auftrag nicht entschieden. Keine NIS2-Konformitätsbehauptung.
