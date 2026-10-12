# Globaler kompakter Akkordeon-Standard

Stand 07.10.2026: vom Nutzer nach Freigabe der Zusatzleistungen ausdrücklich als globaler Standard beauftragt. Lokal geprüft und im Projektordner zum Nutzerupload bereitgestellt. Kein Upload; Zielsystemabnahme offen.

## Umfang

`wc-accordion` übernimmt die leichte Gestaltung direkt: 16-px-Titel mit Schriftgewicht 600, neutrale 20-px-Icons ohne Kacheln, keine Schatten oder Farbstreifen, kompakte Token-Abstände und mindestens 44 px Kopf-Klickfläche. Optionale Zusatzinformationen stehen über 800 px rechts neben dem Titel, darunter unter dem Titel. Ohne Zusatzinformation steht dem Titel die ganze Inhaltsspalte zur Verfügung. Lange Inhalte umbrechen; Inhaltspadding, Fokus, Chevron und native Details-Bedienung bleiben erhalten.

Benachbarte Akkordeons erhalten den zentralen 8-px-Abstand. `wc-accordion-list` ist die gemeinsame Liste; die frühere `wc-accordion-list--compact` bleibt als Alias verfügbar. Übergeordnete Seiten-/Formularraster und deren Abstände bleiben bestehen. `wc-accordion--compact` ist nicht mehr erforderlich; bestehende Klassennamen müssen nicht entfernt werden. Standard und Beispiel sind im UI-Katalog aktualisiert. Die Nutzerfreigabe ist in `AGENTS.md` und `_docs/grafik-und-designregeln.md` festgehalten.

Alle vorhandenen `wc-accordion`-Verwendungen übernehmen das CSS. Andere Details-Auswahlkomponenten und fachliche JavaScript-/PHP-Abläufe wurden nicht umgebaut. Keine Änderung von Öffnungszuständen, Rechten, Speicherung, PDF oder Formularfeldern.

## Upload

Zwei Laufzeitdateien gemeinsam bereitstellen, zuerst CSS:

1. `public/assets/design-system/wc-design-system.css`
2. `app/Views/settings/design-system.php`

Manifest: `akkordeon-global-kompakt-upload.json`. Keine Migration oder gesonderte Aktivierung. Das gemeinsame Layout verwendet bereits einen CSS-Inhalts-Hash; normales Neuladen muss das neue Asset laden. Vor Upload beide Serverdateien sichern und seit Bereitstellung erfolgte Änderungen vergleichen. Rückweg: genau diese beiden gesicherten Dateien gemeinsam zurücknehmen. Kein Datenbank-Restore. Der Nutzer führt den Upload aus.

## Prüfung und Grenzen

- Beide aktuellen Serverdateien vor Umsetzung und vor Bereitstellung ausschließlich lesend verglichen; identisch mit dem isolierten Ausgangsstand. Parallele lokale Änderungen beim Übernehmen geschützt.
- Lokale synthetische Browserprüfung bei 1440 und 390 px: Katalogabschnitt, Ansprechpartner und Lagerlogistik; Vorher-/Nachhervergleich mobil an Ansprechpartnern und Lagerlogistik, Desktop-Vergleich zum aufgenommenen Standard aus dem Vorgängerpaket. Geöffnete/geschlossene Bereiche, lange Titel, Titel ohne Unterzeile, Zusatzinformationen, verschachtelte PDF-Einstellungen, Maus, Enter/Leertaste, unabhängige Zustände. Kein horizontaler Seitenüberlauf. Standardköpfe ohne Kompaktklasse auf Desktop 44 px, Titel 16 px/600; mobile lange Titel dürfen höher werden. Formularwerte der Ansprechpartner beim Umschalten unverändert.
- PHP-Syntax und bestehende Regressionen `offer_service_options_renderer_test.php`, `offer_warehouse_renderer_test.php`, `tenant_tender_approval_view_test.php`, `ai_settings_page_test.php` sowie `offer_block_header_back_test.php` bestanden. Design-System-Audit bestanden; Grafikprüfung unverändert 468 bestehende Risikosignale, keine neue Fundstelle in der Änderung.
- Kein neuer Speicherpfad; kein operativer Datensatz gespeichert. Vollständige produktive Fach-/Rechteprüfungen und alle Seiten mit Akkordeons sind nicht einzeln abgenommen. Der Katalog wurde als tatsächlicher View-Abschnitt isoliert geprüft, nicht als vollständig ausgelieferte Einstellungsseite.
- Rücksprungprüfung: Katalog enthält keine eigene Seiten-Rücksprungaktion; gemeinsame Angebotsrücksprungregression bestanden. Unveränderter unabhängiger Befund in der Ansprechpartner-Referenz: Rücksprung steht in deren Aktionsfläche. Die hier nur als Stichprobe verwendete Kontaktseite wurde nicht bearbeitet; Verlagerung bei einem eigenen Seitenauftrag prüfen.
- Unveränderter unabhängiger Befund in der mobilen Lagerlogistik-Fixture: „Modul hinzufügen“ bricht im schmalen bestehenden Flexlayout stark um. Mit Ausgangs-CSS identisch; kein Effekt der Akkordeonänderung. Abschluss bei beauftragter Überarbeitung der Modulaktionsleiste.

## Offene Zielsystemabnahme

Nach Nutzerupload neues CSS-Hash-Asset bei normalem Neuladen sowie Katalog, Ansprechpartner, Lagerlogistik und Zusatzleistungen auf Desktop/Mobil prüfen. Abschlusskriterium: kompakte Köpfe ohne Überlagerung, bisherige Öffnungszustände, Formularzugriff, Tastaturfokus und Chevron korrekt. Weitere seltene Akkordeon-Kontexte sind mit den dortigen realen Daten zu prüfen; keine pauschale produktive Gesamtfreigabe durch lokale Stichproben.
