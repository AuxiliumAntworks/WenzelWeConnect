# v1135 – Frachtkostenbaustein: Stammmatrix-Übernahme Kontextfix

## Behoben

- Beim Klick auf **Stammmatrix übernehmen** im Frachtkostenbaustein konnte die Seite `/admin/offers/freight` ohne Angebotskontext geöffnet werden.
- Dadurch erschien fälschlich der Hinweis **Kein Angebot ausgewählt**.

## Änderung

- Das Übernahmeformular sendet Angebots-ID, Baustein-ID und Matrix-ID jetzt zusätzlich direkt in der Formular-URL.
- Falls ein POST dennoch ohne Hidden-Felder ankommt, rekonstruiert die Frachtkosten-Seite den Angebots-/Bausteinkontext robust aus dem Referrer.
- Die bestehende Prüfung, ob der Baustein tatsächlich zum Angebot gehört, bleibt erhalten.

## Geändert

- `public/index.php`
