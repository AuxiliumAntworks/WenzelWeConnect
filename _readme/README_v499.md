# v499 – Bausteinsperre bei bereits versendetem Angebot

## Änderung

Wenn der Kunde ein Angebot bereits erhalten hat, werden jetzt auch die Angebotsbausteine geschützt.

## Verhalten auf der Angebotsseite

- Hinweis:
  „Achtung: Kunde hat dieses Angebot bereits erhalten
  Änderungen an diesem Angebot können zu Abweichungen zwischen Kundenstand und internem Stand führen.
  Empfohlen: neue Version anlegen oder Angebot duplizieren.“

- Bausteinliste wird ausgegraut.
- Bearbeiten, Frachtbearbeitung und Entfernen werden gesperrt.
- Bausteine laden / Vorlagen laden wird gesperrt.
- Aktionen verweisen auf neue Version oder Duplikat.

## Server-seitige Sperren

Geschützt gegen Direktaufruf/POST:

- `/admin/offers/block-edit`
- `/admin/offers/remove-block`
- `/admin/offers/clear-blocks`
- `/admin/offers/load-block`
- `/admin/offers/load-block-template`
- `/admin/offers/load-block-group`
- `/admin/offers/renumber-blocks`
- `/admin/offers/freight`

## Zweck

Kundenstand und interner Stand dürfen nach dem Versand nicht unbemerkt auseinanderlaufen.
