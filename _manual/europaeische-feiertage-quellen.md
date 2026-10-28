# Feiertagsquellen in den KI-Einstellungen – Ergänzung 27.10.2026

Lokal implementiert, isoliert geprüft und im normalen Projektordner bereitgestellt. **Diese Ergänzung wurde nicht hochgeladen oder produktiv abgenommen.** Keine Online-Konfiguration, keine Cron-Ausführung und kein Kalenderimport durch die Diagnose.

## Umfang und Verwendung

Unter **KI-Einstellungen → Europäische Feiertage → Amtliche Quellen je Land** sind für alle 32 unterstützten Länder jeweils bis zu acht HTTPS-Quellen bearbeitbar. Vorbelegung: die bisher verwendeten amtlichen Domainwurzeln. Eine Freigabe der Domain ist noch kein Feiertagsnachweis.

Nager.Date bleibt als fester unabhängiger Gegenprüfungsanbieter sichtbar. Die amtlichen Quellen werden im bestehenden KI-Einstellungsdatensatz gespeichert; kein zusätzlicher Schlüssel, keine neue Tabelle und keine `.env`-Änderung. Speichern über „KI-Einstellungen speichern“. Die Versionsaktionen betreffen weiterhin die KI-Anweisungen; sie setzen Quellenangaben nicht zurück.

- Nur die beim jeweiligen Land angezeigten amtlichen Domains und deren Subdomains sind zulässig. Neue, noch nicht im geprüften Register enthaltene Domains erfordern eine gesonderte Prüfung/Codeergänzung.
- Eine URL umfasst ihren Pfad und darunterliegende Seiten; ein eingetragener Query-Teil muss exakt übereinstimmen. Keine Zugangsdaten, Ports, URL-Fragmente oder mehrdeutigen/übergeordneten Pfade.
- Leere Eingabefelder entfernen Quellen. Sind alle Quellen eines Landes leer, entstehen dort keine neuen Importe; die KI wird für dieses Land nicht aufgerufen. Bestehende Einträge bleiben erhalten.
- Neu beginnende Cronläufe verwenden den gespeicherten Stand. Laufende Recherchen arbeiten mit ihrem zu Beginn geladenen Einstellungsstand. Die bestehenden Wiederholfristen werden durch Speichern nicht zurückgesetzt.
- Die eingestellten URLs begrenzen sowohl die Rechercheanweisung als auch den tatsächlichen amtlichen Belegabruf. Ein von der KI behaupteter, aber nicht zugelassener Quellenpfad wird vor dem Abruf verworfen.
- Die bestehenden strengen Datums-/Namens-/Geltungsbereichs- und Originalbelegprüfungen bleiben wirksam. Nicht belegbare Kalender bleiben offen. Keine Zusicherung vollständiger Länderjahre bis 2029.

## Nachgewiesener Cronfehler und Korrektur

Die lesende Serverdiagnose fand beim AT/2026-Versuch HTTP 400. Eine isolierte Wiederholung ausschließlich der öffentlichen Recherche mit dem tatsächlich konfigurierten Modell lieferte: `Parameter 'filters' not supported with model 'gpt-4.1-mini'`.

Die Korrektur lässt bei genau diesem Modell den nicht unterstützten Websuchparameter weg. Andere Modelle behalten den bisherigen Domainfilter. Die Beschränkung auf zugelassene amtliche Quellen wird unabhängig vom Modell serverseitig beim Belegabruf durchgesetzt. Für `gpt-4.1-mini` ist die Websuche selbst nur per Anweisung auf diese Domains gerichtet; eine technische Suchfilterung wird nicht behauptet.

Eine echte öffentliche Anfrage mit der korrigierten Parameterbehandlung lieferte HTTP 200. Dabei zeigte sich zusätzlich: OpenAI hängt in den Suchquellen `utm_source=openai` an, während die strukturierte Antwort dieselbe URL ohne diesen Zusatz nennen kann. Beim Identitätsvergleich wird ausschließlich dieser bekannte Attributionsparameter sowie ein Fragment ignoriert; andere Query-Werte bleiben relevant.

Die gespeicherte öffentliche Antwort wurde mit tatsächlichem AT/2026-Bestand lesend nachgeprüft: 13 Vorschläge, **0 belastbare Einzelbelege**, 13 verworfen. Es wurde kein Import ausgeführt. HTTP 200 ist damit kein Nachweis erfolgreicher oder vollständiger Feiertagsbefüllung. Die aktuelle Belegprüfung akzeptiert nur kompakte Originalzeilen/JSON-Ereignisse mit vollem Datum und passendem Referenznamen; deutsche Altbestandsnamen, abweichende Übersetzungen oder reine Regeltexte werden nicht ohne passenden Nachweis bestätigt.

## Upload

Die folgenden **12 Laufzeitdateien gemeinsam** an ihren relativen Pfaden hochladen; genaue SHA-256-Werte: [Uploadmanifest](europaeische-feiertage-quellen-upload.json).

- `app/Services/EuropeanHolidaySourceSettings.php`
- `app/Services/EuropeanHolidaySourceValidationException.php`
- `app/Services/EuropeanHolidayAiService.php`
- `app/Services/EuropeanHolidayVerificationService.php`
- `app/Services/EuropeanHolidayRefreshService.php`
- `app/Services/AiRecognitionCatalog.php`
- `app/Services/AiSettingsService.php`
- `app/Http/Controller/AiSettingsController.php`
- `app/Views/settings/ai.php`
- `app/Views/settings/ai-recognition.php`
- `app/Views/settings/ai-holiday-sources.php`
- `public/assets/admin/ai-instruction-versions.js`

Die ursprüngliche Migration 468 bleibt Voraussetzung und war bei der lesenden Fehlerdiagnose bereits vorhanden. **Keine neue Migration für diese Ergänzung.** Vor Upload die bisherigen Dateien sichern; Paket zusammenhängend hochladen. Danach KI-Einstellungen normal neu laden, Quellen kontrollieren/speichern und die nächste fällige Cronausführung einschließlich Nachweisprotokoll prüfen. JavaScript verwendet einen Inhalts-Hash in der Asset-URL; kein manuelles Hard-Reload erforderlich.

Der AT/2026-Fehler hatte bei der Diagnose eine Wiederholfrist bis 28.10.2026 08:42:19 UTC. Dieser Zustand wurde nicht geändert; nachfolgende Cronläufe können zunächst andere Länderjahre bearbeiten. Der gegenwärtige Scheduler-Takt wurde nicht erneut in Plesk geprüft. Den PHP-Cron als PHP-Skript mit separatem bestehenden `--key`-Argument ausführen, nicht als direkt ausführbare Shell-Datei. Keine Schlüssel im Handbuch ablegen.

## Lokale Prüfungen und Grenzen

- Quelleneinstellungen: alle 32 Länder, Pfad-/Host-/Port-/Fragment-/Trunkierungsprüfungen, Sperre vor HTTP-Abruf, konfigurierte KI-Nutzlast, leere Quellen ohne KI-Aufruf, Speichern/erneutes Laden über SQLite, ungültige/veraltete Formulare, ältere Formulare ohne neue Felder und Erhalt der Quellen bei Versionsaktivierung bestanden.
- KI-/Belegparser: nicht unterstützter Modellparameter, unveränderter Filter anderer Modelle, OpenAI-Attributionsparameter, abweichende Query-Werte, unabhängige Kalender und Originalbelege bestanden.
- Importregression mit normalem PDO und AuditedPDO gegen isolierte MariaDB (Netzwerk/Event-Scheduler aus): Bestand/Historie/Inaktivität, Quelle und ID, fehlender Beleg ohne Import, atomarer Audit-Rollback, Sperren, konkurrierender Kalenderstand und Jahreswechsel bestanden.
- Bestehende KI-Einstellungen, Controllerzugriff/CSRF, fehlerhafte POST-Werte, Anweisungsbearbeitung/-versionen, HTML und Einstellungsnavigation geprüft. Keine neue Route oder Berechtigungsregel. Bestehende Sysadmin-/Superadmin-Prüfung und gemeinsame Secret-Aufbewahrung erhalten.
- Gemeinsame `wc-accordion`, `wc-form-grid`, `wc-field`/`wc-input` und globale Fehlerdarstellung. Chrome-Vorschau bei 1440 × 1000 und 390 × 844: zweispaltig/einspaltig, fluchtende 44-px-Felder, lange URL, leere Felder, Formularende, native und serverseitige Fehlermeldungen, Fokus/Öffnen des richtigen Profils und Entfernen der Fehler nach Korrektur geprüft. Rücksprung einmal im gemeinsamen Kopf, Bestand der anderen Profile erhalten. Keine Browser-JavaScriptfehler beobachtet. Die lokale Vorschau lieferte für das unbeteiligte `/favicon.ico` einen HTTP-500-Fehler aus dem nicht eingerichteten Frontcontroller; die geprüfte Formularroute und ihre Assets waren davon getrennt. Asset-Hash nach normalem Neuladen aktualisiert.
- Design-System-Audit der drei betroffenen Views bestanden. Globaler Grafikcheck enthält bestehende Warnungen außerhalb dieses Pakets; keine neue Warnung in den betroffenen Dateien. Lokale Layoutvorschau verwendet den vorhandenen Testheader; die gesamte produktive Shell und die ausgelieferte Oberfläche sind **noch nicht abgenommen**.
- Performance: begrenzt auf 32 × 8 lokale URL-Prüfungen ohne zusätzliche DB-Abfrage oder Quellenabruf beim Speichern/Rendern; Formular unter PHP-Standardgrenze von 1000 Eingabevariablen. Keine Behauptung einer gemessenen allgemeinen Beschleunigung. Bestehende Ein-Länderjahr-Jobs und Abrufgrenzen bleiben erhalten.
- Sicherheitsumfang/NIS2: keine neuen Abhängigkeiten, Zugangsdaten oder Rechte; ausschließlich freigegebene HTTPS-Hosts, keine Weiterleitungen, URL-Ausgabe HTML-escaped, persistierte Konfiguration gegen veraltete Formulare geschützt. Bestehende Protokollierung und atomare Importnachweise erhalten. Betriebliche Sicherung, Meldeprozesse und rechtliche Betroffenheit bleiben nach `_manual/07-sicherheit-und-notfall.md` organisatorisch zu prüfen; keine NIS2-Konformitätszusage.

Rückweg: Feiertagsprofil abschalten oder die bisherige Dateisicherung des zusammengehörigen Pakets wiederherstellen. Gespeicherte neue Quellenkonfiguration nicht durch ein altes Einstellungsformular überschreiben; Rückfall auf die alten Dateien kennt die neue Quellenbeschränkung nicht. Kein pauschales Datenbank-Restore und keine Kalenderlöschung.

![Lokale Desktopvorschau](nachweise/europaeische-feiertage-quellen-20261027/desktop-quellen.png)
