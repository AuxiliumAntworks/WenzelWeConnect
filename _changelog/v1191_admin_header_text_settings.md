# v1191 Admin-Headertexte wartbar

## Neu
- Texte im Admin-Header sind unter `Einstellungen → Design & PDF` wartbar.
- Neue Design-Einstellungen:
  - `admin_brand_title`
  - `admin_brand_subtitle`
  - `login_brand_subtitle`

## Wirkung
- Der Header zeigt nicht mehr hartcodiert `Wenzel Admin` und `Angebots- und Kalkulationstool`, sondern liest die Werte aus `design_settings`.
- Login-/Auth-Branding verwendet denselben Haupttitel und einen separat wartbaren Login-Untertitel.

## Migration
- `database/migrations/140_admin_header_text_settings.sql`
