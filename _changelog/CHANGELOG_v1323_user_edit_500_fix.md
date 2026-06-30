# v1323 – Benutzer bearbeiten: Fehler 500 behoben

## Behoben

- Die Route `/admin/users/edit/` bricht bei einem historisch abweichenden oder unvollständigen Produktivschema nicht mehr mit HTTP 500 ab.
- Benutzer-, Rollen- und Ansprechpartnerdaten werden fehlertolerant geladen.
- Optionale Benutzerspalten werden nur verwendet, wenn sie tatsächlich vorhanden sind.
- Fehlende optionale Ansprechpartner- oder Rollendaten blockieren das Benutzerformular nicht mehr.
- Zugriffe auf nicht vorhandene Array-Schlüssel wurden entfernt.

## Speichern

- Benutzer und Rollenzuordnungen werden gemeinsam in einer Datenbanktransaktion gespeichert.
- Sämtliche PDO-Platzhalter sind eindeutig benannt, um `SQLSTATE[HY093]` zu vermeiden.
- E-Mail-, Reply-To- und Send-as-Adressen werden vor dem Speichern validiert.
- Doppelte Benutzernamen oder E-Mail-Adressen erhalten eine verständliche Formularmeldung.
- Unerwartete Speicherfehler erzeugen eine eindeutige Fehlerreferenz im PHP-Error-Log, statt eine unkommentierte Fehlerseite auszugeben.

## Kompatibilität

- Keine verpflichtende Datenbankmigration.
- Bestehende Benutzer-, Rollen-, 2FA-, Ansprechpartner- und Mailidentitätsfunktionen bleiben erhalten.
- Build-ID: `v1323_user_edit_500_fix`
