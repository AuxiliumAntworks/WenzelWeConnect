# SVG-Uploads: Standard-DOCTYPE zulassen (03.11.2026)

## Anlass

Das Kundenlogo `stec.svg` (Adobe Illustrator 15) ließ sich bei Kunde 15808 nicht speichern. Lokal belegte Ursache: Die Datei enthält `<!DOCTYPE svg PUBLIC "-//W3C//DTD SVG 1.1//EN" "…/svg11.dtd">`. `SvgSanitizer` lehnte bisher jede DOCTYPE mit „SVG-Dokumente mit DTD oder Entitäten sind nicht erlaubt.“ ab.

## Änderung (Nutzerfreigabe 03.11.2026)

`App\Services\SvgSanitizer::sanitize()` entfernt vor der bisherigen Prüfung genau eine reine DOCTYPE der Form `<!DOCTYPE svg>`, `… PUBLIC "…" "…">` oder `… SYSTEM "…">` ohne internen Teil. Die DTD wird nie geladen (`LIBXML_NONET`, kein DTD-Laden). Weiterhin abgelehnt werden: interne Teile `[ … ]`, `<!ENTITY`, eine zweite DOCTYPE und DOCTYPEs mit anderem Wurzelnamen.

Die Änderung gilt für alle SVG-Uploads, die den zentralen Sanitizer verwenden: Kundenlogo, Kontaktfoto/Signatur, Mandanten-Design, Branding, PDF-Bilder und Icons.

## Prüfung

- `php tests/svg_branding_sanitizer_test.php` grün, mit neuen Fällen für Illustrator-DOCTYPE und die gesperrten Varianten.
- `php tests/tenant_offer_pdf_signature_test.php` grün.
- Kopfbereich von `stec.svg` lokal bereinigt; das Ergebnis enthält keine DOCTYPE mehr. Die vollständige Datei wurde lokal nicht hochgeladen.

## Upload

Nur `app/Services/SvgSanitizer.php` (Manifest `svg-doctype-upload.json`), keine Migration. Danach das Logo bei Kunde 15808 erneut hochladen. Sicherung und Rückweg: `../WeConnect-Sicherungen/20261103-svg-doctype/`.

## Offen: kurz sichtbare Fehlermeldung

Fehlermeldungen oben auf der Seite wandelt `global-toast.js` beim Laden in einen Toast um (unten rechts, rund 5 Sekunden). Das kurze Aufblitzen oben ist dieses Umwandeln. In der lokal nachgestellten Kundenseite erscheint der Toast (`nachweise/svg-doctype-20261103/fehlermeldung-toast-1440.png`). Laut Nutzer erscheint er online nicht. Die Ursache dafür ist ungeklärt; die Prüfung im Live-System steht aus.
