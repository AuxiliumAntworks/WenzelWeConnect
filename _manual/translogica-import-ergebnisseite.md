# Translogica-Import: Ergebnis eines Laufs als eigene Seite (20.11.2026)

Nutzerauftrag 20.11.2026: Die Seiteneinteilung war zu unübersichtlich, das Ergebnis eines Import-Laufs bekommt deshalb eine eigene Seite. Gilt für alle Mandanten (gemeinsamer Code).

- **Neue Seite:** `/system/settings/translogica-sync/import-run?id=N`, nur aktive Sysadmins.
  - Seitenkopf „Import-Lauf #N“ mit Art, Mandant und Stufe, Rücksprung „Zurück zum Translogica-Abgleich“ über `page_back_action()`.
  - Bereich „Lauf“: Status, Meldung, Start, Dauer, Anzahl, angelegte bzw. ergänzte Unternehmen, Fehlertext.
  - Filter nach Ergebnis (Alle, Geschrieben, Geplant, Unverändert, Übersprungen, Fehler mit Anzahl) im Muster der Kategorie-Buttons, dazu die gemeinsame Paginierung (50/100/250 je Seite).
  - Liste je TL-Nummer mit Aktionen, Hinweisen, Fehlern und dem Link „Unternehmen öffnen“.
  - Bei Rücknahmen stehen dort die Hinweise.
- **Nachtrag 20.11.2026 (Nutzer): Nur die letzten 3 Import-Läufe** auf der Abgleichseite („Letzte 3 Import-Läufe“), darunter „Alle Import-Läufe (N)“. Der Link öffnet die eigene Seite `/system/settings/translogica-sync/import-runs`: alle Läufe seitenweise (25/50/100), gleiche Tabelle mit „Ergebnis“ und „Zurücknehmen“, Rücksprung „Zurück zum Translogica-Abgleich“. Die Tabelle liegt als gemeinsamer Baustein in `translogica-import-runs-table.php`. Die Liste lädt die Einzelergebnisse nicht mit (`JSON_REMOVE`), große Läufe bleiben beim Blättern also klein.
- **Abgleichseite:** Das aufklappbare Ergebnis im Bereich „Import“ entfällt. Der Button „Ergebnis“ in „Letzte Import-Läufe“ öffnet die neue Seite, jetzt auch für Rücknahmen.
- Der zentrale Rücksprung „Zurück zu den Einstellungen“ ist für diesen Pfad ausgenommen (`SettingsNavigation::backButton`, wie bei `mail-log/show`), damit es keinen doppelten Rücksprung gibt.
- **Geprüft (lokal, synthetische Daten):**
  - Desktop 1440 px und Mobil 390 px.
  - Ein Rücksprung im Kopf, Filter, Paginierung.
  - Kein horizontaler Überlauf, keine JS-Fehler.
  - `translogica_import_mariadb_test` und `composer check` grün.
  - `router_declarative_permissions_test` ist wie im Ausgangsstand rot, mit einer unveränderten fremden Meldung.
- **Nicht geprüft:** das Zielsystem.
- Keine Migration. Sicherung: `../WeConnect-Sicherungen/20261120-translogica-import-ergebnisseite/`.
