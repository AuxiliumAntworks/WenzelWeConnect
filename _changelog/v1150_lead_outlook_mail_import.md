# v1150 Lead-Outlook-Mailimport

- Neuer Lead-Button „E-Mail aus Outlook hinzufügen“.
- Microsoft-Graph-Mailzugriff über bestehende Microsoft-365-Userverbindung erweitert.
- Scope um `Mail.Read` ergänzt; bestehende Verbindungen müssen ggf. neu verbunden werden.
- Outlook-Mails können gesucht und ausgewählt werden.
- Importierte Mail wird als Lead-Verlaufseintrag gespeichert.
- Mailanhänge werden als Lead-Dokumente gespeichert.
- Import wird in `lead_email_imports` protokolliert.
- Dokumente erhalten optionale Herkunftsmetadaten (`source_type`, `source_email_import_id`, `source_meta_json`).
