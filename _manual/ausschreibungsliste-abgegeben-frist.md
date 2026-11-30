# Ausschreibungsliste: Abgegeben gegen Frist (30.11.2026)

Anlass: #317 stand auf „Abgegeben“ und zeigte trotzdem „3 Tage überfällig“ (rote Ampel).

## Entscheidungen (Nutzer, 30.11.2026)
- Gilt für alle Mandanten, nur Status „Abgegeben“ (`submitted`).
- Fristtext: „Fristgerecht eingereicht“, wenn der dokumentierte Abgabezeitpunkt (letzte nicht zurückgenommene Abgabe) ≤ Abgabefrist; sonst „Nach Fristende eingereicht“. Ohne dokumentierte Abgabe oder ohne Frist: „Abgegeben“.
- Ampel und Legendenfilter: grau „Abgeschlossen“ (Anzeige und Filter deckungsgleich).
- Gewonnen/Verloren/Nicht angeboten/Erledigt sowie die Ampel auf den Detailseiten bleiben unverändert.

## Fakten
- #317: Frist 27.11.2026 09:00, Abgabe 27.11.2026 12:17 → „Nach Fristende eingereicht“.
- Live 30.11.2026 (Abgegeben/Gewonnen/Verloren): 128 rechtzeitig, 6 nach Frist, 69 ohne dokumentierte Abgabe.

## Umsetzung und Prüfung
- `App\Services\TenderSubmittedDeadline` (eine Abfrage je Seite für die angezeigten Zeilen), Filter in `TenderSignalFilterService`, Anzeige in `app/Views/tenders/index.php`.
- Tests: `tests/tender_submitted_deadline_test.php` (neu), `tender_signal_filter_test.php`, `tenant_tender_list_mariadb_test.php` grün. `tenant_tender_list_view_test.php` und `tender_list_sorting_test.php` sind schon im Ausgangsstand rot.
- Sichtprüfung Desktop/Mobil mit synthetischen Daten: `_manual/nachweise/ausschreibungsliste-abgegeben-frist-20261130/`.
- Keine Migration. Upload laut `_manual/ausschreibungsliste-abgegeben-frist-upload.json`.
