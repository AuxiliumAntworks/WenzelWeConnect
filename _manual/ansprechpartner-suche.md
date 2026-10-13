# Ansprechpartner: Suche wiederherstellen – 13.10.2026

Status: isoliert geprüft und im Projektordner zum Nutzerupload bereitgestellt. Noch nicht hochgeladen oder produktiv abgenommen.

## Ursache und Änderung

Produktiv auf `/system/customer-contacts` reproduziert: `SyntaxError: Unexpected token '<'`. Im Inline-Skript wurde die PHP-Ausgabe der Seitengröße innerhalb eines Nowdoc-Strings wörtlich ausgeliefert. Dadurch initialisierten weder Suchfeld noch Statusfilter oder Suchpaginierung. Die View beendet den Nowdoc nun für die typisierte JSON-Ausgabe der Seitengröße und setzt ihn danach fort; ohne Vorgabe gilt 25. Der bestehende JavaScript-Filter auf 25/50/100 bleibt wirksam.

Eine Laufzeitdatei: `app/Views/customer-contacts/index.php`. Keine Änderung an Suchendpunkt, Rechten, Datenauswahl, Styles, Routen oder Datenbank. Kein neues Asset: das korrigierte Inline-Skript wird mit der PHP-Seite bei normalem Neuladen ausgeliefert. Kein Hard-Reload und keine Migration erforderlich.

## Prüfungen und Grenzen

- Serverdatei vor Entwicklung und unmittelbar vor Bereitstellung ausschließlich per SFTP gelesen, jeweils bytegleich zum lokalen Ausgangsstand. Keine produktive Schreib-/Versandaktion.
- Neuer Test `node tests/customer_contact_search_initialization_test.js`: tatsächliche PHP-Ausgabe vollständig in JavaScript ausführen; Seitengrößen 25/50/100 und ungültige Größe, kodierte Suchbegriffe, Statusfilter, Seite 2, Request-Abbruch, Treffer, Leer-/Fehlerzustand und Zurücksetzen. Der Test scheitert am unveränderten Ausgangsstand mit demselben Syntaxfehler und besteht mit der Korrektur.
- PHP-Syntax sowie bestehende Tests `customer_contact_pagination_test.js`, `customer_contact_sync_status_render_test.js`, `customer_contact_create_button_test.php` bestanden.
- Browserprüfung mit 32 synthetischen Kontakten, ohne Datenbank/Produktivkonfiguration: Desktop 1440 × 900 und Mobil 390 × 844; Einzel-/Mehrfachtreffer, langer Unternehmensname, Archivfilter, Seite 2 und Leermeldung geprüft. Leeren per Tastatur nach normalem Neuladen stellt ursprüngliche Zeilen und Paginierung wieder her. Testvorschau verwendet den vorhandenen Listen-Fixture mit vereinfachtem Seitenkopf und ohne vollständige globale Icon-/Navigationsinitialisierung; keine Behauptung vollständiger Zielsystemparität.
- Gestaltung gemäß `_docs/grafik-und-designregeln.md`, Abschnitte Seitenstruktur und Prüfcheckliste: bestehende Aktionsleiste, Kontaktliste und `wc-pagination` bleiben unverändert. Produktive Desktop-/Mobilansicht lesend aufgenommen. Die Übersicht besitzt keine Seiten-Rücksprungaktion; „Zurück“ gehört ausschließlich zur Paginierung. Keine zusätzliche Rücksprungaktion eingeführt.
- `graphics-guidelines-check.php`: 459 bestehende globale Risikosignale, kein Treffer in der betroffenen View. Strikter Design-Audit meldet das unveränderte HTML-Escape `&#039;` als vermeintliche Hexfarbe; kein neu eingeführter Designwert.
- Produktive Suche nach Upload, echte Datenbankantworten, vollständige globale Komponenten und Rollen-/Mandantenmatrix sind in diesem Paket nicht abgenommen. Der direkte JSON-Aufruf im Browser wurde vom Browserclient blockiert. Berechtigungs-/SQL-Code bleibt bytegleich; keine Rechteausweitung.

## Upload und Rückweg

Nur `app/Views/customer-contacts/index.php` an denselben relativen Serverpfad hochladen, vorher aktuelle Serverdatei sichern und spätere Änderungen abgleichen. Nutzer führt den Upload aus. Anschließend Seite normal neu laden und Suche/Statusfilter/Seitengröße auf Desktop und Mobil lesend prüfen; Console darf den genannten Syntaxfehler nicht mehr zeigen. Keine Migration, Aktivierung oder Wartung erforderlich. Bei Regression genau die gesicherte View zurückspielen; keine Datenbank zurücksetzen. Uploadliste: `ansprechpartner-suche-upload.json`.

## Sicherheit und NIS2

Risikogerechte sichere Wartung und Verfügbarkeit: isolierte Entwicklung, synthetische Daten, vollständige gerenderte Regression, lesender Serverabgleich und einzeldateibasierter Rückweg. Keine Abhängigkeit, externe Runtime-URL, Geheimnis-, MFA-, Zugriffs- oder Mandantenänderung. Bestehende Authentifizierung und Zugriffskontrollen bleiben erforderlich; keine neue personenbezogene Protokollierung.

Offizielle Grundlage: [Richtlinie (EU) 2022/2555, insbesondere Art. 20, 21 und 23](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de). Abruf der Richtlinie war durch die EUR-Lex-Browserprüfung eingeschränkt. [Österreichisches NISG 2026 im RIS](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065), insbesondere §§ 24–29, 32–35 und 51, am 13.10.2026 eingesehen (angezeigte konsolidierte Fassung 12.10.2026). [Kundmachung 23.12.2025](https://www.ris.bka.gv.at/eli/bgbl/I/2025/94); daraus ergibt sich nach § 51 Abs. 2 der allgemeine Inkrafttritt am 01.10.2026. Registrierungs- und Nachweisfristen sind einrichtungsbezogen zu bewerten. Rechtliche Betroffenheit, organisatorische Verantwortlichkeiten und Meldeprozesse bleiben betreiberseitig gemäß `_manual/07-sicherheit-und-notfall.md` zu klären; dieser technische Fehlerfix ändert sie nicht und ist keine Konformitätsbestätigung.
