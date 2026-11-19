# Angebotsübersicht: Bausteintitel und Frachtzeile (12.11.2026)

Nutzerauftrag 12.11.2026, Entscheidungen: alle Bausteine; Titel direkt unter dem Bausteinnamen, vor der Frachtzeile; kein Eintrag bei leerem Titel oder Titel gleich Bausteinname (ohne Groß-/Kleinschreibung); Leistungsgruppen zeigen ihren Titel bereits als Überschrift.

- Frachtzeile (`freight_matrix_basis_country_scope`) wird in der Übersicht aufgeteilt: jeder Teil (Land, Maße, Gewicht, Lademittel) eigene Zeile; der Bausteintitel steht mit „ · “ vor dem Land (z. B. „Frachtkosten · Österreich“). Ohne Titel beginnt die Zeile mit dem Land. Historischer Freitext ohne „ · “ bleibt einzeilig. Gespeicherter Text, Frachtseite und PDF unverändert (`OfferFreightBasisScope::overviewLines()`).
- Keine Migration, keine `.env`-Änderung. Uploadumfang: `bausteintitel-uebersicht-upload.json`.
- Geprüft lokal: `php -l`, `tests/offer_overview_block_title_test.php`, `tests/offer_freight_scope_test.php`, `tests/offer_show_new_structure_test.php`, `tests/offer_detail_header_test.php`. `tests/monolith_growth_guard_test.php` ist rot wegen der parallelen Änderung an `app/Views/offers/freight/matrix-pdf.php`, nicht wegen dieses Pakets.
- Offen: visuelle Prüfung Desktop/Mobil im Browser, Zielsystemabnahme nach Upload.
- Sicherung: `../WeConnect-Sicherungen/20261112-bausteintitel-uebersicht/` (Server-show.php bytegleich mit Sicherung).
