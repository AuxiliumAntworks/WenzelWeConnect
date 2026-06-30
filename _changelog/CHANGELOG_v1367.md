# v1367 – SQL-Kompatibilität Umsatzimport

- Fehler `#1064` in Migration 164 behoben.
- Reservierten Bezeichner `row_number` durch `source_row_number` ersetzt.
- Importservice, Fehleranzeige, Sortierung und Index auf den neuen Spaltennamen umgestellt.
- Migration 164 bleibt nach einem abgebrochenen Teillauf erneut ausführbar, da die vorherigen Tabellen mit `CREATE TABLE IF NOT EXISTS` angelegt werden.
- Keine fachliche Änderung an Umsatz-, Kosten- oder Deckungsbeitragsdaten.
