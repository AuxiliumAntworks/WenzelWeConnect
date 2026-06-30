# v1339 – Verlauf-Wiedervorlagen zuverlässig mit Wenzel WeLead synchronisieren

- Neue oder geänderte Wiedervorlagen aus einem Bearbeitungsverlaufseintrag werden unmittelbar mit **Wenzel WeLead** abgeglichen.
- Der Speichervorgang zeigt nun getrennt an, ob die Wiedervorlage nur im Wenzel-System gespeichert oder auch erfolgreich in Outlook aktualisiert wurde.
- Microsoft-/Graph-Fehler werden nicht mehr stillschweigend unterdrückt, sondern mit verständlicher Meldung und Audit-Protokoll ausgegeben.
- Der periodische Kalenderabgleich wiederholt fehlgeschlagene oder noch nicht mögliche Wiedervorlagen-Synchronisierungen automatisch.
- Wird bei einem bereits erledigten oder abgesagten Lead eine neue Wiedervorlage aus dem Bearbeitungsverlauf eingetragen, wird der Lead wieder auf **Offen** gesetzt.
- Bereits erledigte oder abgesagte Leads mit einer expliziten künftigen Verlauf-Wiedervorlage werden beim Nachsynchronisieren berücksichtigt.
- Entfernen oder Verschieben einer Verlauf-Wiedervorlage aktualisiert beziehungsweise löscht den zugehörigen Outlook-Eintrag direkt.
- Keine Datenbankmigration erforderlich; die mit v1338 eingeführte Zuordnungstabelle wird weiterverwendet.
