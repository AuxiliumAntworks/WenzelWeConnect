# Installation v1323

1. Paket vollständig über den bestehenden Projektstand kopieren.
2. PHP-/FPM- beziehungsweise OPcache bei Bedarf leeren oder neu starten.
3. Als berechtigter Administrator öffnen:
   - `/admin/users/edit/`
   - `/admin/users/edit/?id=<BENUTZER-ID>`
4. Einen bestehenden Benutzer ohne Passwortänderung speichern.
5. Einen neuen Testbenutzer mit Rolle anlegen und anschließend wieder entfernen.

Es ist keine neue SQL-Migration erforderlich.

Bei einem unerwarteten Speicherfehler zeigt das Formular eine Referenz wie `USER-YYYYMMDD-HHMMSS-xxxxxxxx`. Dieselbe Referenz steht mit technischer Detailmeldung im PHP-Error-Log.
