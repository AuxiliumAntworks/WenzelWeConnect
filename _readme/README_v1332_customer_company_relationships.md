# Installation v1332

## Datenbank

Die Anwendung versucht, die benötigte Spalte und den Index automatisch anzulegen. Für einen kontrollierten Produktiv-Rollout sollte die Migration vor dem ersten Aufruf manuell ausgeführt werden:

```bash
mysql -u wenzel_u -p wenzel_db < _database/migrations/155_customer_company_relationships.sql
```

## Bedienung

1. Kundenstammdatensatz öffnen.
2. **Kundendaten bearbeiten** wählen.
3. Im Abschnitt **Unternehmensstruktur** die direkte Muttergesellschaft über die Livesuche auswählen.
4. Speichern.
5. Auf der Kundendetailseite werden sämtliche daraus ableitbaren Beziehungen und die vollständige Konzernstruktur angezeigt.

## Datenmodell

Pro Unternehmen ist maximal eine direkte Muttergesellschaft vorgesehen. Mehrstufige Strukturen entstehen dadurch, dass eine Muttergesellschaft selbst wiederum einer übergeordneten Gesellschaft zugeordnet werden kann.

Es werden keine separaten Datensätze für Schwester-, Enkel- oder Konzernobergesellschaften gespeichert. Diese Beziehungen werden bei der Anzeige automatisch aus der Parent-Child-Struktur berechnet.
