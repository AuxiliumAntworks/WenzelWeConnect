# v1175 – Vorstellungsmail Editor.js/Signatur-Fix

## Behoben

Die Seite `/admin/customer-contact/introduction` hat den Inhalt der Vorstellungsmail unter Umständen als rohes Editor.js-JSON angezeigt oder versendet.

## Ursache

Platzhalter wie `{user.signature}` wurden direkt im rohen Editor.js-JSON ersetzt. Mehrzeilige Signaturen können dadurch das JSON beschädigen oder als zusammengeklebter Text ohne Zeilenumbrüche erscheinen.

## Änderung

- Platzhalter werden bei Editor.js-Vorlagen jetzt blockweise innerhalb der Editor.js-Datenstruktur ersetzt.
- Mehrzeilige Werte wie `{user.signature}` werden mit `<br>` in den Editor.js-Block übernommen.
- Die Mailvorschau und der Versand erzeugen wieder formatiertes HTML statt JSON.
- Der Mail-Log speichert für Vorstellungsmails den lesbaren finalen Mailtext statt rohem Editor.js-JSON.

## Prüfung

- `public/index.php`: PHP-Syntaxprüfung erfolgreich
