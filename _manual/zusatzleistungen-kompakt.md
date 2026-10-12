# Zusatzleistungen: kompakte Akkordeons

Stand 07.10.2026: lokal geprüft und im normalen Projektordner für den Nutzerupload bereitgestellt. Nicht hochgeladen; Zielsystemabnahme offen.

## Beauftragte Darstellung

Die Zusatzleistungen nutzen die globale, gezielt aktivierte Variante `wc-accordion--compact` und `wc-accordion-list--compact`. Kleine neutrale Icons ohne dunkle Kacheln, Titel 16 px/600, keine Schatten oder seitlichen Farbstreifen, 8 px Listenabstand. Auf Desktop stehen Titel und Preis nebeneinander, bis 800 px untereinander. Der hinterlegte Kopf bleibt mit mindestens 44 px vollständig anklickbar. Das Muster ist im bestehenden UI-Katalog unter `/system/settings/design-system#akkordeon` ergänzt.

Die Änderung beschränkt sich auf die Akkordeonhülle. Formularfelder, Preiszusammenfassungen, Start-/Öffnungszustände, unabhängige Bedienung, Speicherung, Rechte und PDF bleiben erhalten. Die bestehenden Textareas und Ländereingaben werden dabei nicht überarbeitet. Andere Akkordeons behalten ihren bisherigen Stil.

## Upload und Rückweg

Vier Laufzeitdateien aus `zusatzleistungen-kompakt-upload.json` zusammen bereitstellen:

1. `public/assets/design-system/wc-design-system.css`
2. `app/Views/offers/service-options/row.php`
3. `app/Views/offers/service-options/edit-form.php`
4. `app/Views/settings/design-system.php`

Keine Migration oder gesonderte Aktivierung. Die gemeinsame Layout-Komponente versioniert das CSS bereits per SHA-256-Inhalts-Hash; JavaScript ist unverändert. Vor Upload die vier vorhandenen Serverdateien sichern und zwischenzeitliche Änderungen abgleichen. Rückweg: die gesicherten vier Dateien gemeinsam wiederherstellen; keine Datenbankrücknahme. Upload durch den Nutzer. Testseiten und isolierte Arbeitskopie nicht hochladen.

## Nachweise

- Produktive Zusatzleistungen Angebot 658/Baustein 9023 lesend aufgenommen, einschließlich bestehendem Rücksprung im gemeinsamen Seitenkopf. Vier betroffene Dateien vor Umsetzung und unmittelbar vor Bereitstellung lesend mit dem Server verglichen.
- Isolierte synthetische Vorschau mit lokalem SQLite-Fixture und eigener Testsession. Keine Produktivdaten geändert, kein Versand, keine Migration.
- Desktop 1440 px und Mobil 390 px visuell geprüft: geschlossene/offene Köpfe, vollständige erste Formularfläche, langer Titel und Mindestpreis, Null-/Anfragepreis, leere neue Leistung, Hinzufügen/Entfernen, unabhängige Öffnungszustände sowie Enter/Leertaste. Kein horizontaler Seitenüberlauf. Desktop-Feldpaare Titel/Laufzeit und Parameter/Aufpreis/Mindestwert fluchten bei 44 px Eingabehöhe.
- Normale Desktop-Zeile inklusive Rahmen 46 statt 83 px; lange Inhalte dürfen höher werden. Mobile normale Köpfe circa 60 px, lange Inhalte umbrechen vollständig. Bestehendes Standardmuster und neues Kompaktmuster im isoliert gerenderten Katalogabschnitt visuell auf Desktop/Mobil verglichen.
- Preisänderung aktualisiert die Kopfzeile; synthetisches Speichern über `optionsFromPost` und Wiederladen aus Testsession behält den geänderten Preis, bestehende Beschreibung, Staffel, Laufzeit und Länder bei. Kein produktiver Datenbank-Speichertest. Keine Browserwarnungen/-fehler.
- PHP-Syntax, `offer_service_options_renderer_test.php`, `offer_service_options_service_test.php`, `offer_block_header_back_test.php` und `tenant_offer_pdf_service_scales_test.php` bestanden. Design-System-Audit bestanden. Grafikprüfung: 468 bestehende repositoryweite Risikosignale; keine neue Fundstelle in der Ergänzung. Keine pauschale Konformitätsbehauptung für den Gesamtbestand.

## Offene Abnahme

Nach Nutzerupload die tatsächlich ausgelieferte Seite nach normalem Neuladen auf Desktop/Mobil kontrollieren: neues CSS-Hash-Asset, kompakte Köpfe, erreichbare Formularfelder und unveränderter Rücksprung im gemeinsamen Seitenkopf. Erst dann produktiv abgenommen. Lokale Vorschau und Katalogabschnitt ersetzen keine Prüfung der vollständigen ausgelieferten Seiten. Berechtigungen und PDF-Layouts wurden nicht verändert; keine erneute produktive Fach-/Rechte- oder PDF-Abnahme in diesem rein visuellen Paket.
