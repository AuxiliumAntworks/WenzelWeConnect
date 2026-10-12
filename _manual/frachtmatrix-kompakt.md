# Frachtmatrix: kompakte Darstellung und sichtbare Pfeile

Stand: 07.10.2026. Nutzerauftrag: Matrix zarter gestalten, Icons verkleinern und fehlende Pfeilicons wiederherstellen. Lokal geprüft und im Projektordner für den Nutzerupload bereitgestellt; noch nicht hochgeladen oder produktiv abgenommen.

## Umfang und gemeinsames Muster

Die bestehende kundenspezifische Matrix auf `/system/offers/freight` verwendet die gemeinsamen `wc-button--ghost`, `wc-button--icon` und `wc-check` sowie die vorhandenen Design-Tokens. Die zentralen CSS-Ergänzungen sind ausschließlich auf `.wc-design-system .w-customer-matrix-table` begrenzt. Grundlage: `_docs/grafik-und-designregeln.md`, Vorgaben zu gemeinsamen Komponenten, Icons, Abständen, Fokus und Mindestklickflächen.

- Pfeile und Papierkorb: 16 px große UIkit-Icons, transparente Schaltflächen ohne schwere Schatten; Löschsymbol weiterhin rot.
- Ursache der fehlenden Pfeile: zu schmale feste Werkzeugspalte ließ die SVGs auf unter 1 px zusammenschrumpfen. Die Spalte erhält jetzt den benötigten Platz; das gemeinsame Iconbutton-Muster hält die Icongröße stabil.
- Kompaktere Preisfelder, kleinere und weniger kräftige Schrift, dezente 16-px-Checkbox. Klickflächen der Schaltflächen und Checkboxbeschriftung bleiben mindestens 44 px hoch.
- Desktop: erste Spalte mindestens 18 rem. Mobil: 14,5 rem, damit neben der festen Zeilenbezeichnung eine vollständige Preisspalte sichtbar bleibt. Weitere Zonen bleiben horizontal scrollbar. Lange Bezeichnungen werden mit Auslassung dargestellt; vollständiger Wert und vorhandener Titel bleiben erhalten.
- Ausschließlich Darstellung geändert. Formularaktionen, Reihenfolge, Löschen-Bestätigung, Berechtigungen, Preise, Berechnung sowie die Wirkung von „ab Menge“ bleiben erhalten.

## Upload

Diese drei Laufzeitdateien aus dem normalen Projektordner als zusammengehöriges Paket hochladen:

1. `public/assets/design-system/wc-design-system.css`
2. `app/Views/offers/freight-row-label.php`
3. `app/Views/offers/freight.php`

Prüfsummen: `frachtmatrix-kompakt-upload.json`. Keine Migration, kein Aktivierungsschalter. Die bestehende Inhalts-Hash-Versionierung in `App\Admin\Layout` ändert die CSS-URL automatisch. Vor dem Upload die bisherigen drei Serverdateien sichern. Rückweg: dieses zusammengehörige Dateipaket zurücknehmen; keine Datenbankänderung und kein Datenbank-Restore.

## Prüfungen und Nachweisgrenzen

- Vor und unmittelbar vor Bereitstellung wurden die drei Serverdateien nur lesend abgeglichen: identisch mit dem lokalen Ausgangsstand. Parallele Projektänderungen erhalten.
- PHP-Syntax beider Views, `offer_freight_row_label_test.php` und `tools/design-system-audit.php` bestanden. `tools/graphics-guidelines-check.php` meldet 468 bestehende Risikosignale; keine neu hinzugefügten Signale im geänderten Bereich.
- Isolierte Browserprüfung mit echter View, gemeinsamen Assets und synthetischen Daten bei 1440 × 950 und 390 × 844: acht Zonen, lange Bezeichnung, ausgewählte/nicht ausgewählte Checkbox, positive/negative/Nullpreise und fehlende Preise. Keine Überdeckung; Pfeile und Papierkorb jeweils 16 × 16 px, Schaltflächen jeweils 44 × 44 px; 4 px Abstand zwischen Titel- und Werkzeugbereich.
- „ab Menge“ lokal gespeichert und nach Neuladen erhalten; Ausgabe und Preise kontrolliert. Keine operative Zeile verändert. Die weitere Angebotsseite außerhalb der betroffenen Tabelle wird nicht umgestaltet und wurde in dieser Nachbesserung nicht vollständig erneut abgenommen. PDF-Darstellung unverändert; die vorherige PDF-Prüfung gehört zum Arbeitspaket `frachtmatrix-ab-menge.md`.
- Offen nach Nutzerupload: Zielseite normal neu laden; geänderte CSS-URL, sichtbare Pfeile, kompakte Darstellung und Checkbox auf Desktop/Mobil im tatsächlich ausgelieferten Stand kontrollieren. Bis dahin keine produktive Layoutabnahme.
