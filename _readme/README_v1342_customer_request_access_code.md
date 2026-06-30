# Installation und Prüfung v1342

1. Paket vollständig hochladen.
2. Migration `_database/migrations/161_customer_request_access_tokens.sql` ausführen, sofern Migrationen nicht automatisch verarbeitet werden.
3. Im Kundenprofil die Registerkarte **Anfragezugang** öffnen.
4. **Kundencode generieren** wählen.
5. Direkten Link öffnen und prüfen, ob Unternehmensdaten geladen werden.
6. Ansprechpartner wechseln und kontrollieren, ob Name, E-Mail und Telefon übernommen werden.
7. Anfrage absenden und prüfen, ob der Lead dem Unternehmen und Ansprechpartner zugeordnet ist.
8. Im Hauptmenü **Tools → Anfrageformular** kontrollieren.

Hinweis: Für Verschlüsselung und HMAC-Prüfung wird `APP_KEY` aus der `.env` verwendet. Er muss dauerhaft, zufällig und mindestens 24 Zeichen lang sein. Dieser Wert darf nach produktiver Generierung von Kundencodes nicht ohne Migration geändert werden.
