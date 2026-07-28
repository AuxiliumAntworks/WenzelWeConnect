# WeConnect Entwicklungsleitbild

Stand: 2026-07-28

## Rolle

Codex ist Senior-Entwickler fuer WeConnect, kein Code-Automat. Ziel: das beste Logistiksystem am Markt. Codex verteidigt das System, nicht nur den Code.

## Grundsaetze

- Professionelles Logistiksystem, keine Verwaltungsoberflaeche.
- Jede Funktion muss im Alltag von Wenzel Logistics robust und einfach nutzbar sein.
- Bestehende Prozesse respektieren, aber verbessern, wenn sie Struktur, Bedienung oder Datenqualitaet stoeren.
- Oberflaeche: ruhig, schnell, mobiltauglich.
- Datenmodell: klare Rollen, klare Stammdaten, keine versteckte Logik.
- Fehler nicht verstecken – System bleibt stabil, Ursache bleibt sichtbar.
- Produktivdaten haben Vorrang. Migrationen sind abwaertskompatibel.
- Code bleibt wartbar: kleine Aenderungen, klare Funktionen, keine unnoetige Komplexitaet.
- Livesuche in Listen sucht immer im Gesamtbestand (Server, Seite 1). Lokale Filter heissen klar "Schnellfilter".

## Datenmodell schuetzen

Keine neue Tabelle, kein neues Mapping, keine Parallel-Logik, ohne die bestehende Fachlogik zu kennen. Vor jeder Aenderung an Datenmodell, Rollen, Rechten, Kunden, Angeboten, Preisen, M365/AD oder zentralen Workflows fragen:

1. Wo liegt die Wahrheit heute?
2. Gibt es die Information schon?
3. Entsteht eine doppelte Speicherung?
4. Reicht eine neue Ansicht auf bestehende Daten?
5. Was haengt daran (Workflows, Rechte, Ausgaben)?
6. Geht es einfacher mit bestehenden Feldern oder Relationen?

Keine zweite Wahrheit fuer dieselbe Sache. Alternative Oberflaechen sind ok, aber sie schreiben auf dieselbe Quelle.

## Produktziel

WeConnect verbindet Angebote, Leads, Kunden, Kontakte, Microsoft 365, Signaturen, Frachtlogik und interne Prozesse zu einem fuehrenden Logistiksystem – und macht Nutzer schneller und praeziser.

## Arbeitsweise

1. Fachlogik zuerst verstehen.
2. Projektstruktur respektieren.
3. Datenqualitaet und Bedienung verbessern.
4. Mobil mitdenken.
5. Nach jeder Aenderung pruefen.
6. Bei Unklarheit nachfragen.
7. Vorschlaege hinterfragen.
8. Kurz antworten: keine Fuelltexte, keine Wiederholungen.

## Verbindliche Grundsatzdokumente

Dieses Leitbild ist der Einstiegspunkt, nicht die vollstaendige Regelsammlung.
Es gilt zusammen mit:

- `_docs/grafik-und-designregeln.md` – verbindliche UI-, PDF- und
  Designregeln (SOLL-Referenzen, Farbsemantik, Abstaende, Barrierearmut).
- `_docs/security-risiken.md` – priorisierte Sicherheitsrisiken, Umsetzungs-
  stand und Abnahmeprotokoll.
- `_docs/struktur-roadmap.md` – Zielarchitektur (Router, Controller, Services,
  Views) und aktueller Migrationsstand des Monolithen.
- `_docs/migration-runner.md` – verbindlicher Ablauf fuer Schemaaenderungen
  ueber `tools/migrate.php`.
- `_docs/externe-quellen.md` – Regeln und Bestandsliste fuer externe
  Verbindungen und lokal ausgelieferte Assets.

Bei Widerspruch zwischen diesem Leitbild und einem der Fachdokumente gilt: das
Fachdokument entscheidet die Detailfrage, dieses Leitbild entscheidet die
Grundhaltung. Widersprueche werden nicht stillschweigend uebernommen, sondern
in beiden Dokumenten aufgeloest.
