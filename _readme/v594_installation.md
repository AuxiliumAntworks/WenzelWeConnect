# Installation v594

1. Paket vollständig einspielen.
2. Migration `database/migrations/098_lead_documents_reports_mail.sql` ausführen. Alternativ legt der Runtime-Bootstrap die Tabellen beim ersten Aufruf an.
3. Der PHP-/Webserver-User benötigt Schreibrechte im Verzeichnis `storage`. Das Unterverzeichnis `storage/lead_documents` wird automatisch angelegt.
4. Für den PDF-Bericht muss mPDF installiert sein.
5. Die maximale Uploadgröße des Servers (`upload_max_filesize`, `post_max_size`) muss mindestens der gewünschten Dateigröße entsprechen. Die Anwendung begrenzt jede Datei auf 20 MB.

Dokumente werden nicht direkt öffentlich ausgeliefert. Downloads erfolgen ausschließlich über `/admin/leads/document-download` nach Authentifizierung und Berechtigungsprüfung.
