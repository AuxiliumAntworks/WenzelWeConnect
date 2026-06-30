# v1239 – Ausschreibungen: Löschen für Superadmin

## Neu
- Ausschreibungen können von Superadmins endgültig gelöscht werden.
- Löschbutton in der Ausschreibungsdetailseite ergänzt.
- Löschbutton in der Ausschreibungsübersicht ergänzt.
- Löschaktion nur per POST + CSRF + JavaScript-Sicherheitsabfrage.

## Technisch
- Neue Route: `/admin/tenders/delete`.
- Löschung entfernt konsistent:
  - Ausschreibungs-Hauptdatensatz
  - Dokumentdatensätze und gespeicherte Dateien
  - Preisanfragen
  - freigegebene Dokumentverknüpfungen
  - Chatnachrichten
  - Reminder
  - Mail-Log zur Ausschreibung
  - Aktivitätsprotokoll zur Ausschreibung
- Löschaktion wird zusätzlich im Audit-Log protokolliert.

## Sicherheit
- Zugriff ausschließlich für Superadmin über `current_user_is_superadmin()`.
- Bei fehlender Berechtigung wird HTTP 403 ausgegeben.
