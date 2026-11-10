# Matrix-Import: Hilfetext zu Sendungspreisen korrigiert

Stand 09.11.2026 · Nutzerauftrag 09.11.2026 (O1 aus `_docs/frachtmatrix-import-vereinheitlichung-konzept.md`).

## Änderung

Hilfetext unter „Preisbasis der Importdaten“ im Matriximport der Einstellungen (`app/Views/settings/tariff-matrix-import-options.php`):

- alt: „Sendungspreise werden durch die jeweilige Palettenanzahl geteilt; bei Palettenstaffeln mit „bis“/„Komplett“ bleiben die Gesamtpreise unverändert.“
- neu: „Sendungspreise bleiben unverändert je Sendung erhalten.“

Nur der Text, kein Verhalten. Grund: Seit 14.10.2026 teilt kein Importformat Sendungspreise (CHANGELOG „Frachtmatrix: Sendungspreise unverändert“); der Text war veraltet. Wortlaut wie im Angebotsimport (`app/Views/offers/freight.php`), ohne dessen Satz zur Preisumrechnung, die es im Einstellungsimport nicht gibt.

## Prüfung (lokal)

- Verhalten belegt: `FreightMatrixImportSelection::validate()` mit Preisbasis VP liefert für „2 | 90,00“ den Preis 90,00 (nicht 45,00), identisch zu FP.
- `php -l`, Darstellung des Teil-Templates ausgegeben (neuer Text enthalten). Gleiches Element und gleiche Klasse; keine Layoutänderung. Visuelle Browserprüfung Desktop/Mobil nicht durchgeführt (reine Textkürzung).
- Kein Test prüft diesen Text.

## Upload

- Datei: `app/Views/settings/tariff-matrix-import-options.php` (SHA-256 `253030ac…57b6`), keine Migration.
- Serverstand vorher = lokaler Stand vorher = HEAD (lesender Hashabgleich 09.11.2026).
- Sicherung: `../WeConnect-Sicherungen/20261109-matrix-import-hilfetext-sendungspreise/` (SHA256SUMS, LIESMICH).
- Status: im Projektordner bereitgestellt; Upload und Sichtprüfung im Zielsystem offen.
