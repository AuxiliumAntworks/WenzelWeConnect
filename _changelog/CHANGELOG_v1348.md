# v1348 – Globales WeConnect Design-System

## Neu

- Zentrale Design-Tokens unter `public/assets/design-system/wc-design-system.css`.
- Verbindliche `wc-*`-Komponenten für Buttons, Formulare, Checkboxen, Radio-Buttons, Schalter, Karten, Status, Hinweise, Tabellen, leere Zustände und Registerkarten.
- Kompatibilitätsschicht für bestehende UIkit- und `w-*`-Komponenten.
- Wiederverwendbare PHP-Komponenten in `App\Admin\Ui`.
- Interner UI-Katalog unter `Einstellungen → Design & Ausgabe → Design-System`.
- Dokumentierte Entwicklungsregeln unter `_readme/DESIGN_SYSTEM.md`.
- CLI-Prüfung `tools/design-system-audit.php` gegen neue Inline-Styles und direkte Designwerte.

## Integration

- Design-System wird nach UIkit und `admin-pro.css` global geladen.
- Öffentliches Anfrageformular erhält dieselbe Token- und Fokusgrundlage.
- Design-/Branding-Seite verlinkt direkt zum UI-Katalog.
- Build-ID und Asset-Version auf v1348 aktualisiert.

## Datenbank

Keine Datenbankmigration erforderlich.
