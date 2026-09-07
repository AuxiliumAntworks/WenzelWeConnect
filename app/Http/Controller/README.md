# Controller

Neue fachliche Einstiegspunkte werden hier angelegt statt als weitere grosse
`if ($path === ...)`-Bloecke in `public/index.php`.

Alle HTTP-Pfade werden bereits zentral in `app/Http/routes.php` mit expliziter
Zugriffsregel registriert. Controller koordinieren Request, Zugriff und Antwort;
Fachlogik und Datenzugriff gehören in benannte Services, Darstellung in Views.
Bestehende Übergangs-Handler dürfen nicht um Fachlogik erweitert werden.

Der [aktuelle Zerlegungsplan](../../../_docs/monolith-zerlegungsplan.md) beschreibt
den verbleibenden Bestand und die nächsten Arbeitspakete.
