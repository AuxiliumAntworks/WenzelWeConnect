# PDF-Prüfung: linker Matrixrand und bedingte Sperrigkeitslinie

12.10.2026. Isolierte synthetische PDF-Ausgaben; keine produktiven Angebotsänderungen.

Bestanden:
- PHP-Syntax aller fünf Laufzeitdateien und neuer Regression.
- `offer_freight_pdf_flush_left_test.php`: echte PDF-Koordinaten von Überschrift, PLZs und Zeilenbeschriftungen bei fünf/neun Zonen exakt am 15-mm-Seitenrand; tatsächlicher nativer Angebotsrenderer ebenfalls bündig. Vorheriger Produktivrenderer scheitert am gleichen Geometrietest.
- Enthaltene `offer_freight_bulkiness_layout_test.php` / `offer_freight_bulkiness_pdf_test.php`: beide Engines, leere/eine/zwei/100 Angaben, gemeinsame Seitenumbrüche, vollständige Inhalte ohne Abschneiden. Trennlinie bei null/leer nicht ausgegeben und kein zusätzlicher Vorschub; bei befüllten Daten genau einmal vor der ersten Gruppe.
- Optionale native Tabellenausrichtung: Standardaufrufe behalten drei Punkte Innenabstand; Opt-in-Aufrufe beginnen bei null.
- `parcel_country_simple_pdf_test.php`, `tenant_offer_pdf_bulkiness_test.php`, `offer_freight_pdf_loading_legend_test.php`, `offer_freight_pdf_single_line_prices_test.php` bestanden.
- Alle 22 erzeugten Nachher-Seiten visuell gesichtet, zusätzlich 390-px-Vorschau. Linien, gemeinsamer linker Rand, leere Fälle, lange Listen und Seitenwechsel geprüft. Festes PDF-Seitenformat, keine Änderung an Webformularen oder Rücksprungaktionen.
- Ausgangsdateien und erneut gelesener Serverstand vor Bereitstellung identisch. Bestehende IBC-/Paket-/Preisänderungen erhalten.

Bekannte PHP-8.5-Deprecation in SimplePdf::text unverändert; Tests mit error_reporting=22527. Produktiver Upload und Zielsystemabnahme offen.
