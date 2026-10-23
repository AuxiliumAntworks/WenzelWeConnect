# Sperrigkeitseinheiten – lokale Nachweise vom 20.10.2026

Alle Daten und Screenshots dieses Ordners sind synthetisch. Vollständiger Umfang, Quellen, Wiederholbarkeit, Bereitstellung und offene Zielsystemabnahme: `_manual/sperrigkeitseinheiten.md`.

- `verification.txt`: finale PHP-/MariaDB-Regressionsausgabe.
- `settings-new-1440.png`, `settings-new-390.png`, `settings-edit-320.png`, `settings-required-320.png`: vollständige neue Verwaltungsfläche, lange Namen, schmale Ansicht und Pflichtfeldfehler.
- `matrix-before-1440.png`, `matrix-after-1440.png`: gleiche Bestandsfläche vor/nach Anbindung; im Browser Feldgrößen und Formularwerte verglichen.
- `matrix-custom-390.png`, `matrix-required-1440.png`: erhaltene historische Einheit, neue Auswahl und Pflichtfeldmarkierung.
- `custom-native.pdf` / `custom-mpdf.pdf` und gleichnamige PNGs: unveränderte Renderer mit neuer und langer Einheit, keine Layoutänderung.

Browserlauf: `BULKINESS_BASELINE_ROOT=<gesicherter Ausgangsstand mit app und public> BULKINESS_UNITS_VISUAL_DIR=<Ausgabeordner> node tests/freight_bulkiness_units_browser_test.cjs`. Der Ausgangsstand muss die bisherige kompakte Sperrigkeitsmaske enthalten. Playwright/Chrome werden benötigt. Datenbanktests verwenden ausschließlich eine mit `weconnect-local-synthetic-only-v1` markierte, dem Benutzer gehörende Socket-Instanz ohne Netzwerk/Event-Scheduler; `BULKINESS_TEST_RUNTIME` kann deren Verzeichnis setzen. Eigene zufällige Testdatenbanken werden im `finally` entfernt.

Produktiver Bestand wurde nur gelesen. Nutzerupload und Zielsystemprüfung stehen aus.
