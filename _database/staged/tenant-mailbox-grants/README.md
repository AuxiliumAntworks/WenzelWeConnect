# Absenderpostfach-Zuordnung: nummerierte Migration

Die maßgebliche Datei ist jetzt `_database/migrations/383_tenant_m365_sender_grants.sql`. Die frühere unnummerierte Schema-Datei wurde entfernt. Reguläre Ausführung und Protokollierung über `tools/migrate.php`; `tools/install-tenant-mailbox-grants.php` bleibt als kompatible Vorschau/Einzelinstallation erhalten und liest dieselbe Datei. Keine automatische Postfachfreigabe oder Aktivierung. Anleitung: `_manual/mandanten-postfachfreigaben.md` und `_manual/05-deployment-und-updates.md`.
