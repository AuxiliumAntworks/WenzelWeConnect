# v1202 – 500-Fehlerseite testen

## Neu

- Superadmin-Testseite `/admin/system/test-500` ergänzt.
- Sichere Vorschau der statischen Fehlerseite über `/admin/system/test-500?preview=1`.
- Echte Testfunktion löst absichtlich einen HTTP-500-Fehler aus, damit der Fatal-Error-Fallback geprüft werden kann.
- Link im Einstellungsbereich unter **System & Kontrolle** ergänzt.

## Schutz

- Zugriff nur für Superadmins.
- Echter Test nur per CSRF-geschütztem POST.
- Aktionen werden im Audit-Log protokolliert.
