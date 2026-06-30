# Installation v1427

1. Paket vollständig über den bestehenden Programmstand kopieren.
2. Keine Datenbankmigration ausführen.
3. PHP-FPM beziehungsweise den Hosting-PHP-Cache bei Bedarf neu laden.
4. Seite `/admin/leads/show?id=<ID>` neu öffnen.
5. Folgende Funktionen prüfen:
   - Aktivität speichern
   - Status und Wiedervorlage ändern
   - Verlauf bearbeiten und kommentieren
   - Folgetermin anlegen
   - Dokument hochladen und herunterladen
   - Outlook synchronisieren
   - Telefonnummer und E-Mail des Kunden beziehungsweise Ansprechpartners öffnen

## Geänderte Kerndateien
- `public/index.php`
- `app/Admin/lead_detail_view.php`

Keine Datenbankänderung erforderlich.
