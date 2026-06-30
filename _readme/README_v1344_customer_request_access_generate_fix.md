# Installation v1344

1. Paket vollständig über den bestehenden Anwendungsstand kopieren.
2. Es ist keine neue SQL-Migration erforderlich.
3. Im Unternehmensprofil unter **Basiseinstellungen → Anfragezugang** erneut auf **Kundencode generieren** klicken.
4. Bei einem weiteren Fehler wird im Kundenprofil eine Fehlerreferenz angezeigt. Der vollständige Fehler steht im PHP-Error-Log unter dieser Referenz.

Der interne kryptografische Schlüssel wird bei der ersten Nutzung automatisch und dauerhaft in `offer_settings` gespeichert. Der Eintrag darf nach Erzeugung nicht manuell verändert oder gelöscht werden, da bestehende Kundencodes sonst ungültig werden.
