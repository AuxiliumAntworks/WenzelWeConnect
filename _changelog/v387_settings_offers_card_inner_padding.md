# v387 Einstellungen Angebote: Card-Innenabstand

## Korrektur
- Die Elemente auf `/admin/settings/offers` wurden als klickbare Cards erkannt, nicht als Badges.
- `uk-card-body` und eigene Klasse `w-settings-offer-card` ergänzt.
- Innenabstand direkt an der Card erzwungen: `padding:22px 24px`.
- CSS-Cache-Busting auf `admin-pro.css?v=387` erhöht.

## Betroffene Dateien
- `public/index.php`
- `public/assets/admin/admin-pro.css`
- `app/Admin/Layout.php`
