# v1321 – Europaweite Entfernungsberechnung

## Neu

- Eigene Adminseite **Kunden → Entfernungsberechnung** unter `/admin/tools/route-distance`.
- Tatsächlich fahrbare Straßenentfernung zwischen vollständiger Absender- und Empfängeradresse.
- Europaweite Länderauswahl.
- Kunden-Livesuche für Hauptadressen und sämtliche Subadressen, darunter Liefer-, Abhol-, Lager-, Versand- und Rechnungsadressen.
- Kundendaten-Livesuche steht sowohl beim Absender als auch beim Empfänger zur Verfügung.
- Mehrere Relationen können auf einer Seite angelegt und einzeln berechnet werden.
- Gesamtsumme der berechneten Relationen.
- Anzeige von Entfernung und Richtwert-Fahrzeit.
- Route kann per Klick direkt beim ausgewählten Absender-Kunden gespeichert werden.
- Identische Kundenroute wird beim erneuten Speichern aktualisiert statt doppelt angelegt.
- Gespeicherte Routen erscheinen als eigener Abschnitt im Kundenprofil.
- Gespeicherte Route kann erneut geöffnet, neu berechnet und gelöscht werden.
- Schnellzugriff „Entfernung“ im Kundenprofil.

## Technik

- Neuer Service `App\Services\RouteDistanceService`.
- Geocoding über Nominatim/OpenStreetMap mit lokalem Cache.
- Straßenrouting über konfigurierbaren OSRM-Endpunkt mit lokalem Routen-Cache.
- Unveränderliche Adress-Snapshots je gespeicherter Route.
- Verknüpfung zu Kunde, Kunden-Hauptadresse und Kunden-Subadressen.
- Runtime-Schema-Absicherung sowie Migration `154_route_distance_tool.sql`.
- Audit-Log für Speichern und Löschen von Kundenrouten.
- PDO-/Audit-sichere Verifikation der neu erzeugten Routen-ID.
- Eindeutige PDO-Platzhalter für Livesuche sowie getrennte Insert-/Update-Parameter gegen `HY093`.
- Warnhinweis, wenn eine Adresse nur auf Straßen- oder Orts-/PLZ-Ebene geokodiert werden konnte.

## Konfiguration

Optional in `.env`:

```env
ROUTE_OSRM_BASE_URL=https://router.project-osrm.org
ROUTE_NOMINATIM_EMAIL=
```

Für den Produktivbetrieb wird ein eigener oder vertraglich abgesicherter Routing-Endpunkt empfohlen.
