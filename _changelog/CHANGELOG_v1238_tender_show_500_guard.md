# v1238 – Ausschreibungen: Detailseite gegen Error 500 abgesichert

## Behoben
- `/admin/tenders/show?id=...` ist fehlertoleranter und soll nicht mehr mit Error 500 abbrechen.
- Detailseite verwendet bei Ausschreibungen robuste LEFT-JOIN-Logik, damit fehlende oder unvollständige verknüpfte Kunden-/Kontakt-/Userdaten die Seite nicht mehr blockieren.
- Auswahlfelder für Kunden, Kundenansprechpartner, Wenzel-Ansprechpartner und User sind gegen fehlende optionale Spalten wie `sort_order`, `role_title`, `email`, `status` abgesichert.
- Ausschreibungs-Schema ergänzt fehlende Spalten bei bereits existierenden Teilständen automatisch, weil `CREATE TABLE IF NOT EXISTS` keine fehlenden Spalten nachzieht.
- Fehler in der Detailseite werden mit Fehlerreferenz protokolliert und als saubere Admin-Fehlerseite angezeigt, statt weißem 500.

## Build
- `v1238_tender_show_500_guard`
