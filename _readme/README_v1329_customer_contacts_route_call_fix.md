# Deployment v1329

Paket vollständig über den bestehenden Stand kopieren. Es ist keine Datenbankmigration erforderlich.

Nach dem Deployment prüfen:

1. `/admin/customer-contacts/` öffnet ohne Fehler 500.
2. `/admin/customers/show?id=<KUNDEN-ID>` zeigt weiterhin den Abschnitt „Gespeicherte Routen“.
3. Ansprechpartner-Livesuche und Neuanlage funktionieren.
