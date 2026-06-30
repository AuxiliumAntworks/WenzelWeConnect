# v472 – Ansprechpartner-Editor öffnen

## Änderung
- Button `+ Mitarbeiter anlegen` öffnet den zugeklappten Ansprechpartner-Editor zuverlässig.
- Direkter Aufruf `/admin/settings/contacts?new=contact#contact-editor` öffnet den Editor ebenfalls.
- Fokus springt nach dem Öffnen automatisch ins Feld `Name`.

## Ursache
Der Button verlinkte nur auf den Anchor `#contact-editor`. Ein HTML-`details`-Element wird dadurch nicht automatisch geöffnet.
