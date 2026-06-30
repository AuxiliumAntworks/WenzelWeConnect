# v449 – Kundenanlage 500 + Benutzereinladung-ID-Fix

## Behoben
- Kundenanlage `/admin/customers/create` gegen unterschiedliche/ältere Datenbankstände abgesichert.
- Speicherung von Kunden nutzt dynamische Spaltenerkennung statt fixe INSERT-/UPDATE-Spaltenliste.
- Optionale Felder wie `legal_name`, `uid_number`, `source`, `created_by`, `updated_by`, `customer_logo_path` werden nur verwendet, wenn sie in der Datenbank tatsächlich existieren.
- SN/TL-Systemnummern werden nur gespeichert, wenn die Tabelle `customer_system_numbers` vorhanden ist.
- Benutzereinladung liest die Benutzer-ID robuster aus `id`, `user_id`, GET und POST.
- Einladungsformular enthält die Benutzer-ID zusätzlich in der Action-URL, damit sie auch bei problematischer POST-Verarbeitung erhalten bleibt.

## Ziel
- Kein HTTP 500 mehr beim Anlegen neuer Kunden wegen abweichender DB-Struktur.
- Kein Fehler „Benutzer-ID fehlt“ mehr beim Senden der Einladungsmail aus der Benutzerliste.
