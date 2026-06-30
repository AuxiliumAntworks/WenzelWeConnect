# v403 – Protokollierung fachlich neu aufgebaut

## Problem
Die bisherige Änderungsprotokollierung war zu ungenau:

- POST-Felder wurden als Änderungsbasis verwendet.
- globale SQL-Fallbacks konnten falsche oder zu viele Änderungen anzeigen.
- technische Felder wie `updated_at`, `updated_by` oder Hilfswerte wurden mitgezählt.
- Editor.js-/JSON-Inhalte konnten als technische Metadaten statt als sichtbarer Text verglichen werden.

## Umsetzung
Die Protokollierung wurde auf eine feldgenaue DB-Logik umgestellt:

- keine POST-Feld-Diff-Ermittlung mehr
- keine Shutdown-/Request-Feldzählung mehr
- bei `UPDATE` werden nur die tatsächlich im SQL-`SET` enthaltenen fachlichen Spalten verglichen
- Vergleich erfolgt DB-Vorher gegen DB-Nachher
- technische Felder werden konsequent ignoriert
- sensible Felder wie Passwörter, Tokens, Secrets werden nicht protokolliert
- Sammeländerungen ohne eindeutige Datensatz-ID werden nur als technische Aktion protokolliert, ohne falsche Feldliste

## Ziel
Das Änderungsprotokoll zeigt nur noch echte fachliche Änderungen. Eine Änderung an `Interne Notiz` darf daher genau als eine Änderung erscheinen – nicht als 16 scheinbare Änderungen.
