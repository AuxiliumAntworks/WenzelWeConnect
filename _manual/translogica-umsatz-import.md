# Translogica-Umsatzimport je Auftrag und „Umsätze einlesen“ (20.11.2026)

Status: lokal geprüft, im Projektordner bereitgestellt. Nicht hochgeladen, Migration 528 nicht ausgeführt, Schalter nicht gesetzt, nicht produktiv abgenommen.

## Auftrag und Entscheidungen
Konzept `_docs/translogica-umsatz-konzept.md` (Freigabe 20.11.2026): Volumen je Kunde aus Translogica, alle Mandanten, ein Datensatz je Auftrag ab 01.01.2022; Kunde = Auftraggeber, Volumen = Auftragswert, Monat = erstes Ladedatum; zusätzlich Kosten/DB, km (Tour anteilig nach Sendungs-km), Gewicht, Relation, Team/Disponent, Dieselzuschlag (vorläufig Variante a), verrechneter Betrag mit Vorzeichen der Belegart, Rechnungsnummern. Täglich 1:00 Uhr, sonntags Vollabgleich. Button „Umsätze einlesen“ im Reiter „Umsätze“ (Aktionsleiste rechts, Statuszeile, Recht `revenue.manage`, alle TL-Adressen, alle Mandanten).

Befund: Der alte CSV-Umsatzimporter ist bereits entfernt (Kapitel 22); „abschalten“ erforderte keine Änderung.

## Umsetzung
- Migration 528: `translogica_revenue_runs`, `translogica_orders`, `translogica_order_sendings`, `translogica_order_tours`, `translogica_order_prices`, `translogica_order_documents` (additiv).
- `TranslogicaRevenueSource` (nur lesend, TL_WEU), `TranslogicaRevenueRules` (alle Rechenregeln an einer Stelle), `TranslogicaRevenueSync` (Läufe, Zeitplan, Rohdaten, Ableitung nach `revenue_facts`, Sperre, Zeitbudget 40 s je Aufruf).
- Worker: `SystemCronService::translogicaSyncWorker()` ruft den Umsatzimport auf, wenn kein Testlauf wartet und `TRANSLOGICA_REVENUE_ENABLED=1`.
- Unternehmensseite: Button + Statuszeile (`CustomerDetailSections`, `customers/show.php`, `CustomerController` liefert `revenue.manage`), Endpunkt `POST /system/revenue/translogica-read` (`RevenueController::translogicaRead`, CSRF, `revenue.manage`, Mandanten-Umsatzbereich, Audit-Eintrag `revenue.translogica_read_requested`).
- Buchungsdetails über die vorhandene Karte „Quelldaten“ (keine Layoutänderung).

## Prüfungen
- `tests/translogica_revenue_mariadb_test.php` (isolierte MariaDB, produktive Tabellenstruktur): Regeln (Storno/Neurechnung, Kosten nur gleiche Firma, Haupt-/Teilsendung, Tour-km anteilig, storniert), Erstbefüllung, Mandant/Zuordnung, Tageslauf mit Neuberechnung, Zeitplan (vor 1:00 nichts, ein Lauf je Tag, sonntags Vollabgleich), gelöschte Aufträge, Idempotenz, Einzellauf, Sperre, Fehlerprotokoll, kein Änderungsprotokoll für Rohdaten. Migration 528 zweimal ausgeführt.
- Echte Translogica-Abfragen (lesend) für Kundennummer 210594: 11 Aufträge, 13.545,42 € = Translogica-Auftragsliste.
- Messung und Bildschirmaufnahmen: `_manual/nachweise/translogica-umsatz-import-20261120/`.
- Bestandstests unverändert grün bzw. unverändert rot wie im Ausgangsstand (siehe Manifest).
- `migrate.php --dry-run` nicht aussagekräftig (Register der Testdatenbank und produktiv unvollständig); Migration wie üblich einzeln ausführen.

## Übergabe
Manifest `translogica-umsatz-import-upload.json`. Reihenfolge: Migration 528 einzeln ausführen → Dateien hochladen → `TRANSLOGICA_REVENUE_ENABLED=1` in der Server-.env → Erstbefüllung abwarten (Cron-Status `translogica_revenue_worker`, Tabelle `translogica_revenue_runs`) → Unternehmen 22 prüfen.
Sicherung: `../WeConnect-Sicherungen/20261120-translogica-umsatz-import/`.

## Offen
- Einstellungsbereich „Umsatz“ auf der Translogica-Abgleichseite (Laufübersicht, „Neu berechnen“) – eigene Designfreigabe.
- Diesel-Pauschalen auf manuellen Gutschriften (Belegart 4) fachlich ungeklärt; Regel änderbar ohne Neuladen.
- Button in der vereinfachten Mandantenansicht des Reiters (GlobalMind/WeCombi) nicht beauftragt.
- Server-Laufzeit der Erstbefüllung ungeprüft.
